<?php

namespace App\Services\Commercial;

use App\Models\CommercialAgreement;
use App\Models\CommercialAgreementVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Workflow for one agreement per commercial and scope; never creates payments. */
final class AgreementWorkflow
{
    public function applicable(User $actor, User $commercial, string $date): ?CommercialAgreementVersion
    {
        abort_unless($actor->can('view-commercial-sensitive-amounts') && ($actor->is($commercial) ? $actor->can('view-own-commercial-agreements') : $actor->can('view-other-commercial-agreements')), 403);
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        if (! $day || $day->format('Y-m-d') !== $date) {
            throw ValidationException::withMessages(['date' => __('La fecha no es válida.')]);
        }
        $agreement = CommercialAgreement::where('commercial_user_id', $commercial->id)->where('scope', 'all')->first();
        $version = $agreement?->versions()->where('status', 'approved')->whereDate('effective_from', '<=', $date)->orderByDesc('effective_from')->first();

        return $version && (! $version->effective_until || $version->effective_until->greaterThanOrEqualTo($day)) ? $version : null;
    }

    public function draft(User $actor, User $commercial, string $scope, array $conditions, string $from, ?string $until, string $reason, ?string $notes = null): CommercialAgreementVersion
    {
        abort_unless($actor->can('edit-commercial-agreements'), 403);
        if ($commercial->role !== 'commercial' || $scope !== 'all' || mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['agreement' => __('Indica un comercial y un motivo válido.')]);
        }
        $this->validateConditions($conditions, $from, $until);

        return DB::transaction(function () use ($actor, $commercial, $scope, $conditions, $from, $until, $reason, $notes) {
            User::whereKey($commercial->id)->lockForUpdate()->firstOrFail();
            $agreement = CommercialAgreement::firstOrCreate(['commercial_user_id' => $commercial->id, 'scope' => $scope], ['created_by' => $actor->id]);
            $agreement = CommercialAgreement::whereKey($agreement->id)->lockForUpdate()->firstOrFail();
            $version = $agreement->versions()->create([
                'version' => ((int) $agreement->versions()->max('version')) + 1,
                'status' => 'draft', 'effective_from' => $from, 'effective_until' => $until,
                'conditions' => $conditions, 'reason' => trim($reason), 'notes' => $notes, 'created_by' => $actor->id,
            ]);
            $this->record($version, $actor, 'created', $reason);

            return $version;
        });
    }

    public function edit(User $actor, CommercialAgreementVersion $version, array $conditions, string $from, ?string $until, string $reason, ?string $notes = null, ?int $revision = null): CommercialAgreementVersion
    {
        abort_unless($actor->can('edit-commercial-agreements'), 403);
        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['reason' => __('Explica la modificación.')]);
        }
        $this->validateConditions($conditions, $from, $until);

        return DB::transaction(function () use ($actor, $version, $conditions, $from, $until, $reason, $notes, $revision) {
            $version = CommercialAgreementVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            $this->checkRevision($version, $revision);
            if ($version->status !== 'draft') {
                throw ValidationException::withMessages(['version' => __('Solo se puede editar un borrador.')]);
            }
            $before = $version->toArray();
            $version->update(['conditions' => $conditions, 'effective_from' => $from, 'effective_until' => $until, 'reason' => trim($reason), 'notes' => $notes, 'revision' => $version->revision + 1]);
            $this->record($version, $actor, 'edited', $reason, $before);

            return $version;
        });
    }

    private function validateConditions(array $conditions, string $from, ?string $until): void
    {
        try {
            app(AgreementSimulation::class)->calculate($conditions, null, null, null);
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $from);
            $end = $until === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $until);
            if (! $start || $start->format('Y-m-d') !== $from || ($until !== null && (! $end || $end->format('Y-m-d') !== $until)) || ($end && $end->lessThan($start))) {
                throw new InvalidArgumentException;
            }
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['agreement' => __('Las condiciones o las fechas no son válidas.')]);
        }
    }

    public function submit(User $actor, CommercialAgreementVersion $version, string $reason, ?int $revision = null): CommercialAgreementVersion
    {
        abort_unless($actor->can('edit-commercial-agreements'), 403);

        return $this->transition($actor, $version, 'draft', 'pending', 'submitted', $reason, $revision);
    }

    public function reject(User $actor, CommercialAgreementVersion $version, string $reason, ?int $revision = null): CommercialAgreementVersion
    {
        abort_unless($actor->can('approve-commercial-agreements'), 403);

        return $this->transition($actor, $version, 'pending', 'draft', 'rejected', $reason, $revision);
    }

    public function approve(User $actor, CommercialAgreementVersion $version, string $reason, ?int $revision = null): CommercialAgreementVersion
    {
        abort_unless($actor->can('approve-commercial-agreements'), 403);
        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['reason' => __('Explica la decisión.')]);
        }

        return DB::transaction(function () use ($actor, $version, $reason, $revision) {
            $agreement = CommercialAgreement::whereKey($version->agreement_id)->lockForUpdate()->firstOrFail();
            $version = CommercialAgreementVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            if ($version->status === 'approved') {
                return $version;
            }
            $this->checkRevision($version, $revision);
            $latest = $agreement->versions()->where('status', 'approved')->orderByDesc('effective_from')->first();
            if ($version->status !== 'pending' || $version->effective_from->isBefore(now()->startOfDay()) || ($latest && ! $version->effective_from->isAfter($latest->effective_from))) {
                throw ValidationException::withMessages(['version' => __('La versión no está pendiente o su vigencia es retroactiva o incompatible.')]);
            }
            $version->update(['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now(), 'revision' => $version->revision + 1]);
            $this->record($version, $actor, 'approved', $reason);

            return $version;
        });
    }

    private function transition(User $actor, CommercialAgreementVersion $version, string $from, string $to, string $decision, string $reason, ?int $revision): CommercialAgreementVersion
    {
        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['reason' => __('Explica la decisión.')]);
        }

        return DB::transaction(function () use ($actor, $version, $from, $to, $decision, $reason, $revision) {
            $version = CommercialAgreementVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            $this->checkRevision($version, $revision);
            if ($version->status !== $from) {
                throw ValidationException::withMessages(['version' => __('La versión ya ha cambiado de estado.')]);
            }
            $version->update(['status' => $to, 'revision' => $version->revision + 1]);
            $this->record($version, $actor, $decision, $reason);

            return $version;
        });
    }

    private function checkRevision(CommercialAgreementVersion $version, ?int $revision): void
    {
        if ($revision !== null && $revision !== $version->revision) {
            throw ValidationException::withMessages(['version' => __('El acuerdo ha cambiado. Recarga antes de continuar.')]);
        }
    }

    private function record(CommercialAgreementVersion $version, User $actor, string $decision, string $reason, ?array $before = null): void
    {
        DB::table('commercial_agreement_decisions')->insert(['version_id' => $version->id, 'actor_id' => $actor->id, 'decision' => $decision, 'reason' => trim($reason), 'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($version->toArray(), JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}
