<?php

namespace App\Services\Energy;

use App\Models\EnergyStudy;
use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SupplyPoint;
use App\Models\SupplyPointConsumption;
use App\Models\SupplyPointDocument;
use App\Models\SupplyPointImport;
use App\Models\User;
use App\Services\Security\AssignedRecordAccess;
use Illuminate\Support\Collection;

/** Presenta los suministros de un cliente con la fecha, el origen y la cobertura de cada dato. */
class SupplyPointSummary
{
    /** Con menos días, multiplicar hasta el año diría más de la estación que del cliente. */
    private const MIN_DAYS_TO_ESTIMATE = 28;

    public function __construct(private readonly AssignedRecordAccess $access, private readonly DemandCurve $curve) {}

    /** @return array<string, mixed> */
    public function forCustomer(Person $person, User $user, ?Opportunity $opportunity = null): array
    {
        $points = SupplyPoint::query()->where('person_id', $person->id)
            ->with(['consumptions', 'imports.creator:id,name', 'documents.uploader:id,name', 'installation', 'studies.creator:id,name', 'studies.dossier', 'studies.quote:id,number'])
            ->withCount('opportunities')
            ->orderByRaw('CASE WHEN holder_until IS NULL THEN 0 ELSE 1 END')->orderBy('name')->orderBy('id')->get();
        $linked = $opportunity ? $opportunity->supplyPoints()->pluck('supply_points.id')->all() : [];
        $seesInstallations = $user->can('view-installations');

        return [
            'points' => $points->map(fn (SupplyPoint $point) => $this->present($point, $seesInstallations) + ['linked' => in_array($point->id, $linked, true)])->all(),
            'installations' => $seesInstallations
                ? $this->access->installations(Installation::query(), $user)->where('person_id', $person->id)->latest()->get(['id', 'project_reference', 'site_name'])
                    ->map(fn (Installation $installation) => ['id' => $installation->id, 'name' => $this->installationName($installation)])->all()
                : [],
            'tariffs' => SupplyPoint::TARIFFS,
            'opportunities' => $this->opportunities($person, $user),
            'quotes' => $user->can('manage-quotes')
                ? $this->access->quotes(Quote::query(), $user)->where('person_id', $person->id)->latest('id')->limit(100)->get(['id', 'number'])->map->only(['id', 'number'])->all()
                : [],
        ];
    }

    /**
     * Consumo de los doce meses que acaban en la última lectura. Si faltan días,
     * el total es parcial y la cifra anual va aparte, como estimación.
     *
     * @param  Collection<int, SupplyPointConsumption>  $consumptions
     * @return array<string, mixed>|null
     */
    public function consumption(Collection $consumptions): ?array
    {
        $end = $consumptions->max('ends_on');
        if ($end === null) {
            return null;
        }
        $start = $end->copy()->subYearNoOverflow()->addDay();
        $windowDays = (int) $start->diffInDays($end) + 1;
        $kwh = 0.0;
        $covered = 0;
        $prorated = false;
        $first = $end;
        foreach ($consumptions as $row) {
            if ($row->ends_on->lt($start)) {
                continue;
            }
            $from = $row->starts_on->max($start);
            $days = (int) $from->diffInDays($row->ends_on) + 1;
            $total = (int) $row->starts_on->diffInDays($row->ends_on) + 1;
            $kwh += (float) $row->kwh * $days / $total;
            $covered += $days;
            $prorated = $prorated || $days < $total;
            $first = $from->min($first);
        }
        $complete = $covered >= $windowDays;

        return [
            'kwh' => round($kwh, 1),
            'from' => $first->toDateString(),
            'to' => $end->toDateString(),
            'covered_days' => $covered,
            'window_days' => $windowDays,
            'complete' => $complete,
            'prorated' => $prorated,
            'annual_estimate_kwh' => ! $complete && $covered >= self::MIN_DAYS_TO_ESTIMATE ? round($kwh / $covered * 365) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function opportunities(Person $person, User $user): array
    {
        return $this->access->scope(Opportunity::query(), $user, 'owner_user_id')->where('person_id', $person->id)
            ->whereNotIn('stage', ['won', 'lost'])->latest('id')->limit(100)->get(['id', 'code', 'title'])->map->only(['id', 'code', 'title'])->all();
    }

    /** @return array<string, mixed> */
    private function study(EnergyStudy $study, ?string $fingerprint, bool $seesInstallations): array
    {
        return [
            ...$study->only(['id', 'inputs', 'results']),
            'created_at' => $study->created_at?->toIso8601String(), 'creator' => $study->creator?->name,
            'stale' => $study->data_fingerprint !== $fingerprint,
            'approved' => $study->isApproved(),
            'dossier' => $study->dossier ? [...$study->dossier->only(['code', 'status']), 'visible' => $seesInstallations] : null,
            'quote' => $study->quote?->only(['id', 'number']),
        ];
    }

    /** @return array<string, mixed> */
    private function present(SupplyPoint $point, bool $seesInstallations): array
    {
        $installation = $seesInstallations ? $point->installation : null;

        $curve = $this->curve->status($point);

        return [
            ...$point->only(['id', 'name', 'cups', 'address', 'postal_code', 'city', 'distributor', 'retailer', 'access_tariff', 'contracted_power_kw', 'data_source', 'electrical_phase', 'phase_source', 'has_self_consumption', 'notes']),
            'data_verified_on' => $point->data_verified_on?->toDateString(),
            'phase_verified_on' => $point->phase_verified_on?->toDateString(),
            'holder_from' => $point->holder_from?->toDateString(),
            'holder_until' => $point->holder_until?->toDateString(),
            'installation' => $installation ? ['id' => $installation->id, 'name' => $this->installationName($installation)] : null,
            'discrepancies' => $installation ? $this->discrepancies($point, $installation) : [],
            'opportunities_count' => $point->opportunities_count,
            'consumption' => $this->consumption($point->consumptions),
            'consumptions' => $point->consumptions->map(fn (SupplyPointConsumption $row) => [
                'id' => $row->id, 'starts_on' => $row->starts_on->toDateString(), 'ends_on' => $row->ends_on->toDateString(), 'kwh' => (float) $row->kwh, 'source' => $row->source, 'imported' => $row->import_id !== null,
            ])->all(),
            'imports' => $point->imports->map(fn (SupplyPointImport $import) => [
                ...$import->only(['id', 'original_name', 'days', 'estimated_hours']),
                'starts_on' => $import->starts_on->toDateString(), 'ends_on' => $import->ends_on->toDateString(),
                'kwh' => (float) $import->kwh,
                'export_kwh' => $import->export_kwh === null ? null : (float) $import->export_kwh,
                'self_consumption_kwh' => $import->self_consumption_kwh === null ? null : (float) $import->self_consumption_kwh,
                'missing_days' => (int) ($import->quality['missing_days'] ?? 0),
                'created_at' => $import->created_at?->toIso8601String(), 'creator' => $import->creator?->name,
            ])->all(),
            'study_data' => [
                ...collect($curve)->except('fingerprint')->all(),
                'periods' => $point->access_tariff ? TariffSchedule::periods($point->access_tariff) : [],
                'latitude' => $installation?->site_latitude === null ? null : round((float) $installation->site_latitude, 2),
                'longitude' => $installation?->site_longitude === null ? null : round((float) $installation->site_longitude, 2),
            ],
            'studies' => $point->studies->map(fn (EnergyStudy $study) => $this->study($study, $curve['fingerprint'], $seesInstallations))->all(),
            'documents' => $point->documents->map(fn (SupplyPointDocument $document) => [
                ...$document->only(['id', 'kind', 'original_name', 'size']), 'created_at' => $document->created_at?->toIso8601String(), 'uploader' => $document->uploader?->name,
            ])->all(),
        ];
    }

    /**
     * Datos que la instalación y el suministro tienen distintos. Se avisa; ninguno corrige al otro.
     *
     * @return array<int, string>
     */
    private function discrepancies(SupplyPoint $point, Installation $installation): array
    {
        $power = collect($point->contracted_power_kw)->filter(fn ($value) => $value !== null);

        return array_keys(array_filter([
            'cups' => $point->cups && $installation->cups && substr($installation->cups, 0, 20) !== $point->cups_key,
            'electrical_phase' => $point->electrical_phase && $installation->electrical_phase && $installation->electrical_phase !== $point->electrical_phase,
            'contracted_power_kw' => $power->isNotEmpty() && $installation->contracted_power_kw !== null
                && ! $power->contains(fn ($value) => abs((float) $value - (float) $installation->contracted_power_kw) < 0.01),
        ]));
    }

    private function installationName(Installation $installation): string
    {
        return $installation->project_reference ?: $installation->site_name ?: 'Instalación #'.$installation->id;
    }
}
