<?php

namespace App\Services\Energy;

use App\Models\EnergyStudy;
use App\Models\Quote;
use App\Models\SolarProfile;
use App\Models\SupplyPoint;
use App\Models\User;
use App\Services\Engineering\EngineeringDossierWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Crea estudios de ahorro y los lleva a la revisión técnica y al presupuesto. */
class EnergyStudies
{
    public function __construct(
        private readonly DemandCurve $curve,
        private readonly PvgisClient $pvgis,
        private readonly StudyCalculator $calculator,
        private readonly EngineeringDossierWorkflow $dossiers,
    ) {}

    /** @param array<string, mixed> $inputs */
    public function create(SupplyPoint $point, array $inputs, User $actor): EnergyStudy
    {
        $status = $this->curve->status($point);
        $this->ensureReady($status);
        $demand = $this->curve->hours($point, $status['from'], $status['to'], $inputs['zone']);
        if ($demand === null) {
            $this->fail(__('The hourly consumption has whole months missing. Import them to make the study.'));
        }
        if (array_sum(array_column($demand['hours'], 'kwh')) <= 0) {
            $this->fail(__('The imported curve has no consumption, so there is nothing to save.'));
        }
        $profiles = array_map(fn (array $surface) => $this->pvgis->profile($inputs['latitude'], $inputs['longitude'], $surface['tilt'], $surface['azimuth']), $inputs['surfaces']);
        $profile = $profiles[0];
        $results = $this->calculator->calculate($demand['hours'], array_map(fn (SolarProfile $profile) => $profile->hourly_w, $profiles), $inputs);

        return EnergyStudy::create([
            'supply_point_id' => $point->id,
            // El de la primera superficie; los demás se encuentran por lugar y orientación.
            'solar_profile_id' => $profile->id,
            'created_by' => $actor->id,
            'method_version' => StudyCalculator::METHOD,
            'inputs' => [...$inputs, 'tariff' => $point->access_tariff],
            'results' => [
                ...$results,
                'from' => $status['from'], 'to' => $status['to'],
                'filled_days' => $demand['filled_days'], 'estimated_hours' => $demand['estimated_hours'],
                'extension' => $status['extension'],
                'self_consumption_unknown' => ! $status['extension'] && $point->has_self_consumption === null,
                'solar_source' => $profile->source, 'radiation_database' => $profile->radiation_database,
            ],
            'data_fingerprint' => $status['fingerprint'],
        ]);
    }

    /** Abre un expediente técnico con el estudio y lo deja en revisión. */
    public function requestReview(EnergyStudy $study, ?int $opportunityId, ?int $installationId, User $actor): void
    {
        DB::transaction(function () use ($study, $opportunityId, $installationId, $actor): void {
            $locked = EnergyStudy::query()->lockForUpdate()->findOrFail($study->id);
            if ($locked->engineering_dossier_id !== null) {
                $this->fail(__('This study already has a technical dossier.'));
            }
            $status = $this->curve->status($locked->supplyPoint);
            if ($status['fingerprint'] !== $locked->data_fingerprint) {
                $this->fail(__('The supply data have changed since this study. Make a new one before requesting the review.'));
            }
            $text = StudyReport::calculations($locked);
            $dossier = $this->dossiers->create([
                'opportunity_id' => $opportunityId,
                'installation_id' => $installationId,
                'title' => mb_substr("Estudio energético {$locked->id} · {$locked->supplyPoint->name}", 0, 255),
                'business_line' => 'solar',
                'kind' => 'calculation',
                'scope' => 'Revisar las hipótesis y el resultado del estudio de ahorro antes de usarlo en una propuesta.',
                'calculations' => $text,
                'proposed_solution' => StudyReport::solution($locked),
                'risks' => StudyReport::LIMITS,
            ], $actor);
            $this->dossiers->transition($dossier, 'submit', 1, null, __('Review requested from the energy study.'), $actor);
            $locked->update(['engineering_dossier_id' => $dossier->id, 'review_text' => $text]);
        });
    }

    public function linkQuote(EnergyStudy $study, ?Quote $quote): void
    {
        DB::transaction(function () use ($study, $quote): void {
            $locked = EnergyStudy::query()->with('dossier')->lockForUpdate()->findOrFail($study->id);
            if ($quote && ! $locked->isApproved()) {
                $this->fail(__('Only a study approved by engineering can be linked to a quote.'));
            }
            $locked->update(['quote_id' => $quote?->id]);
        });
    }

    public function delete(EnergyStudy $study): void
    {
        DB::transaction(function () use ($study): void {
            $locked = EnergyStudy::query()->lockForUpdate()->findOrFail($study->id);
            if ($locked->engineering_dossier_id !== null || $locked->quote_id !== null) {
                $this->fail(__('A study with a technical dossier or a quote is kept.'));
            }
            $locked->delete();
        });
    }

    /** @param array<string, mixed> $status */
    private function ensureReady(array $status): void
    {
        match ($status['blocker']) {
            'no_curve' => $this->fail(__('Import the hourly consumption first. With totals only, the savings cannot be calculated.')),
            'missing_days' => $this->fail(__('Too many days are missing from the last twelve months. Import them to make the study.')),
            'no_exports' => $this->fail(__('This supply already has self-consumption, and the imported curve has no surplus. Import a file that includes it to study the extension.')),
            default => null,
        };
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['study' => $message]);
    }
}
