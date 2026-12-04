<?php

namespace App\Services\Commercial;

use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssignmentWorkflow
{
    /** @param list<array{commercial_user_id:int, share:string, agreement_version_id?:int|null}> $members */
    public function draft(User $actor, string $targetType, int $targetId, string $effectiveFrom, string $reason, array $members, ?string $commissionMode = null, ?int $poolCommercialUserId = null): int
    {
        abort_unless($actor->can('manage-commercial-assignments'), 403);
        $model = match ($targetType) {
            'installation' => Installation::class,
            'opportunity' => Opportunity::class,
            default => throw ValidationException::withMessages(['target' => __('Tipo de operación no válido.')]),
        };
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $effectiveFrom);
            if (! $date || $date->format('Y-m-d') !== $effectiveFrom || mb_strlen(trim($reason)) < 10) {
                throw new \InvalidArgumentException;
            }
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['assignment' => __('Indica una fecha y un motivo válidos.')]);
        }
        if (! in_array($commissionMode, ['pool', 'individual'], true) || ($commissionMode === 'individual' && $poolCommercialUserId !== null)) {
            throw ValidationException::withMessages(['commission_mode' => __('Selecciona una modalidad de comisión válida.')]);
        }
        $ids = [];
        foreach ($members as $member) {
            $id = $member['commercial_user_id'] ?? 0;
            $share = $member['share'] ?? '';
            if (! is_int($id) || isset($ids[$id]) || ! is_string($share) || ! preg_match('/\A\d{1,3}(?:\.\d{1,4})?\z/', $share) || BigDecimal::of($share)->isGreaterThan('100')) {
                throw ValidationException::withMessages(['members' => __('Revisa los comerciales y sus porcentajes.')]);
            }
            $ids[$id] = true;
        }
        if ($commissionMode === 'pool' && (! $poolCommercialUserId || ! isset($ids[$poolCommercialUserId]))) {
            throw ValidationException::withMessages(['commission_mode' => __('La bolsa común requiere un comercial participante cuyo acuerdo define la bolsa.')]);
        }
        if (User::whereIn('id', array_keys($ids))->where('role', 'commercial')->count() !== count($ids)) {
            throw ValidationException::withMessages(['members' => __('Los participantes deben ser comerciales existentes.')]);
        }

        return DB::transaction(function () use ($actor, $model, $targetType, $targetId, $effectiveFrom, $reason, $members, $commissionMode, $poolCommercialUserId) {
            $model::whereKey($targetId)->lockForUpdate()->firstOrFail();
            DB::table('commercial_assignment_groups')->insertOrIgnore(['target_type' => $targetType, 'target_id' => $targetId, 'created_at' => now(), 'updated_at' => now()]);
            $group = DB::table('commercial_assignment_groups')->where('target_type', $targetType)->where('target_id', $targetId)->lockForUpdate()->first();
            $number = (int) DB::table('commercial_assignment_versions')->where('group_id', $group->id)->max('version') + 1;
            $id = DB::table('commercial_assignment_versions')->insertGetId(['group_id' => $group->id, 'commission_mode' => $commissionMode, 'pool_commercial_user_id' => $poolCommercialUserId, 'version' => $number, 'status' => 'draft', 'effective_from' => $effectiveFrom, 'reason' => trim($reason), 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($members as $member) {
                DB::table('commercial_assignment_members')->insert(['assignment_version_id' => $id, 'commercial_user_id' => $member['commercial_user_id'], 'share' => $member['share'], 'agreement_version_id' => $member['agreement_version_id'] ?? null]);
            }

            return $id;
        });
    }

    public function confirm(User $actor, int $versionId): void
    {
        abort_unless($actor->can('manage-commercial-assignments'), 403);
        DB::transaction(function () use ($actor, $versionId) {
            $candidate = DB::table('commercial_assignment_versions')->where('id', $versionId)->first();
            abort_unless($candidate, 404);
            DB::table('commercial_assignment_groups')->where('id', $candidate->group_id)->lockForUpdate()->first();
            $version = DB::table('commercial_assignment_versions')->where('id', $versionId)->lockForUpdate()->first();
            if ($version->status === 'confirmed') {
                return;
            }
            if (! in_array($version->commission_mode, ['pool', 'individual'], true)) {
                throw ValidationException::withMessages(['assignment' => __('Este reparto histórico requiere una nueva versión con modalidad explícita.')]);
            }
            $members = DB::table('commercial_assignment_members')->where('assignment_version_id', $versionId)->get();
            if (($version->commission_mode === 'pool' && ! $members->contains('commercial_user_id', $version->pool_commercial_user_id)) || ($version->commission_mode === 'individual' && $version->pool_commercial_user_id !== null)) {
                throw ValidationException::withMessages(['assignment' => __('La modalidad y el acuerdo de referencia no son coherentes.')]);
            }
            $sum = BigDecimal::zero();
            foreach ($members as $member) {
                $sum = $sum->plus($member->share);
                if ($member->agreement_version_id !== null) {
                    $agreement = DB::table('commercial_agreement_versions as v')->join('commercial_agreements as a', 'a.id', '=', 'v.agreement_id')->where('v.id', $member->agreement_version_id)->where('a.commercial_user_id', $member->commercial_user_id)->where('v.status', 'approved')->whereDate('v.effective_from', '<=', $version->effective_from)->where(fn ($q) => $q->whereNull('v.effective_until')->orWhereDate('v.effective_until', '>=', $version->effective_from))->first(['a.id as agreement_id', 'v.effective_from']);
                    $newer = $agreement && DB::table('commercial_agreement_versions')->where('agreement_id', $agreement->agreement_id)->where('status', 'approved')->whereDate('effective_from', '>', $agreement->effective_from)->whereDate('effective_from', '<=', $version->effective_from)->exists();
                    if (! $agreement || $newer) {
                        throw ValidationException::withMessages(['members' => __('El acuerdo seleccionado no está vigente para el comercial.')]);
                    }
                }
            }
            $latest = DB::table('commercial_assignment_versions')->where('group_id', $version->group_id)->where('status', 'confirmed')->max('effective_from');
            if ($version->status !== 'draft' || $members->isEmpty() || ! $sum->isEqualTo('100') || $version->effective_from < now()->toDateString() || ($latest && $version->effective_from <= $latest)) {
                throw ValidationException::withMessages(['assignment' => __('El reparto debe sumar exactamente el 100 % y tener una vigencia compatible.')]);
            }
            DB::table('commercial_assignment_versions')->where('id', $versionId)->update(['status' => 'confirmed', 'confirmed_by' => $actor->id, 'confirmed_at' => now(), 'updated_at' => now()]);
        });
    }
}
