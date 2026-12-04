<?php

namespace App\Services\Commercial;

use App\Models\CommercialAgreement;
use App\Models\CommercialAgreementException;
use App\Models\CommercialAgreementVersion;
use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ExceptionWorkflow
{
    public function draft(User $actor, CommercialAgreementVersion $version, string $scope, ?int $scopeId, int $priority, string $from, ?string $until, array $conditions, string $reason): CommercialAgreementException
    {
        abort_unless($actor->can('edit-commercial-agreements') && $actor->can('view-other-commercial-agreements') && $actor->can('view-commercial-sensitive-amounts'), 403);
        $target = match ($scope) {
            'all' => null, 'installation' => Installation::class, 'opportunity' => Opportunity::class, default => false
        };
        if ($target === false || ($target === null && $scopeId !== null) || ($target !== null && (! $scopeId || ! $target::whereKey($scopeId)->exists())) || $priority < 1 || $priority > 1000 || mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['exception' => 'El alcance, la prioridad o el motivo no son válidos.']);
        }
        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $from);
            $end = $until === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $until);
            if (! $start || $start->format('Y-m-d') !== $from || ($until !== null && (! $end || $end->format('Y-m-d') !== $until)) || ($end && $end->lessThan($start))) {
                throw new \InvalidArgumentException;
            }
            if (($conditions['type'] ?? '') !== 'fixed' && ($conditions['base'] ?? null) !== 'issued_invoice_net') {
                throw new \InvalidArgumentException;
            }
            app(AgreementSimulation::class)->calculate($conditions, null, null, null);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['exception' => 'Las condiciones o las fechas de la excepción no son válidas.']);
        }

        return DB::transaction(function () use ($actor, $version, $scope, $scopeId, $priority, $from, $until, $conditions, $reason) {
            $version = CommercialAgreementVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            if ($version->status !== 'approved' || $from < $version->effective_from->toDateString() || ($version->effective_until && ($until === null || $until > $version->effective_until->toDateString()))) {
                throw ValidationException::withMessages(['exception' => 'La excepción debe estar dentro de una versión aprobada.']);
            }
            $entry = CommercialAgreementException::create(['agreement_version_id' => $version->id, 'scope_type' => $scope, 'scope_id' => $scopeId, 'priority' => $priority, 'effective_from' => $from, 'effective_until' => $until, 'conditions' => $conditions, 'status' => 'draft', 'reason' => trim($reason), 'created_by' => $actor->id]);
            $this->record($entry, $actor, 'created', $reason);

            return $entry;
        });
    }

    public function approve(User $actor, CommercialAgreementException $exception, string $reason, int $revision): CommercialAgreementException
    {
        abort_unless($actor->can('approve-commercial-agreements') && $actor->can('view-other-commercial-agreements') && $actor->can('view-commercial-sensitive-amounts'), 403);
        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['exception' => 'Explica la aprobación de la excepción.']);
        }

        return DB::transaction(function () use ($actor, $exception, $reason, $revision) {
            $base = CommercialAgreementVersion::whereKey($exception->agreement_version_id)->firstOrFail();
            CommercialAgreement::whereKey($base->agreement_id)->lockForUpdate()->firstOrFail();
            $base = CommercialAgreementVersion::whereKey($base->id)->lockForUpdate()->firstOrFail();
            $exception = CommercialAgreementException::whereKey($exception->id)->lockForUpdate()->firstOrFail();
            if ($exception->status === 'approved') {
                return $exception;
            }
            if (! in_array($exception->status, ['draft', 'pending'], true) || $exception->revision !== $revision || $exception->effective_from->isBefore(now()->startOfDay())) {
                throw ValidationException::withMessages(['exception' => 'La excepción ha cambiado o tiene vigencia retroactiva.']);
            }
            $nextVersion = CommercialAgreementVersion::where('agreement_id', $base->agreement_id)->where('status', 'approved')->whereDate('effective_from', '>', $base->effective_from->toDateString())->orderBy('effective_from')->first();
            if ($nextVersion && ($exception->effective_from->greaterThanOrEqualTo($nextVersion->effective_from) || ! $exception->effective_until || $exception->effective_until->greaterThanOrEqualTo($nextVersion->effective_from))) {
                throw ValidationException::withMessages(['exception' => 'La excepción debe terminar antes de la siguiente versión aprobada.']);
            }
            $conflict = CommercialAgreementException::where('agreement_version_id', $exception->agreement_version_id)->where('status', 'approved')->where('scope_type', $exception->scope_type)->where('priority', $exception->priority)->where('scope_id', $exception->scope_id)
                ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $exception->effective_from->toDateString()))
                ->when($exception->effective_until, fn ($query) => $query->whereDate('effective_from', '<=', $exception->effective_until->toDateString()))->exists();
            if ($conflict) {
                throw ValidationException::withMessages(['exception' => 'Hay otra excepción ambigua con la misma prioridad y vigencia.']);
            }
            $exception->update(['status' => 'approved', 'revision' => $exception->revision + 1, 'approved_by' => $actor->id, 'approved_at' => now()]);
            $this->record($exception, $actor, 'approved', $reason);

            return $exception;
        });
    }

    public function submit(User $actor, CommercialAgreementException $exception, string $reason, int $revision): CommercialAgreementException
    {
        abort_unless($actor->can('edit-commercial-agreements') && $actor->can('view-other-commercial-agreements') && $actor->can('view-commercial-sensitive-amounts'), 403);

        return $this->transition($actor, $exception, 'draft', 'pending', 'submitted', $reason, $revision);
    }

    public function reject(User $actor, CommercialAgreementException $exception, string $reason, int $revision): CommercialAgreementException
    {
        abort_unless($actor->can('approve-commercial-agreements') && $actor->can('view-other-commercial-agreements') && $actor->can('view-commercial-sensitive-amounts'), 403);

        return $this->transition($actor, $exception, 'pending', 'rejected', 'rejected', $reason, $revision);
    }

    private function transition(User $actor, CommercialAgreementException $exception, string $from, string $to, string $decision, string $reason, int $revision): CommercialAgreementException
    {
        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['exception' => 'Indica un motivo de al menos 10 caracteres.']);
        }

        return DB::transaction(function () use ($actor, $exception, $from, $to, $decision, $reason, $revision) {
            $exception = CommercialAgreementException::whereKey($exception->id)->lockForUpdate()->firstOrFail();
            if ($exception->status !== $from || $exception->revision !== $revision) {
                throw ValidationException::withMessages(['exception' => 'La excepción ha cambiado o no está pendiente de esta decisión.']);
            }
            $exception->update(['status' => $to, 'revision' => $exception->revision + 1]);
            $this->record($exception, $actor, $decision, $reason);

            return $exception;
        });
    }

    public function applicable(CommercialAgreementVersion $version, string $targetType, int $targetId, string $date): ?CommercialAgreementException
    {
        return CommercialAgreementException::where('agreement_version_id', $version->id)->where('status', 'approved')->whereDate('effective_from', '<=', $date)->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date))->where(fn ($q) => $q->where('scope_type', 'all')->orWhere(fn ($specific) => $specific->where('scope_type', $targetType)->where('scope_id', $targetId)))->orderByRaw("CASE WHEN scope_type = 'all' THEN 1 ELSE 0 END")->orderByDesc('priority')->first();
    }

    private function record(CommercialAgreementException $exception, User $actor, string $decision, string $reason): void
    {
        DB::table('commercial_exception_decisions')->insert(['exception_id' => $exception->id, 'actor_id' => $actor->id, 'decision' => $decision, 'reason' => trim($reason), 'snapshot' => json_encode($exception->toArray(), JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}
