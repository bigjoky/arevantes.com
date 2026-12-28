<?php

namespace App\Http\Controllers;

use App\Models\EnergyStudy;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SupplyPoint;
use App\Services\Energy\DemandCurve;
use App\Services\Energy\EnergyStudies;
use App\Services\Energy\TariffSchedule;
use App\Services\Geocoding\NominatimGeocoder;
use App\Services\Security\AssignedRecordAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class EnergyStudyController extends Controller
{
    public function __construct(private readonly EnergyStudies $studies, private readonly AssignedRecordAccess $access) {}

    public function store(Request $request, Person $person, SupplyPoint $supplyPoint): RedirectResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        $this->studies->create($supplyPoint, $this->validated($request, $supplyPoint), $request->user());

        return $this->done(__('Energy study saved.'));
    }

    /** Solo se consulta la población: basta para el sol y no se envía la dirección del cliente. */
    public function locate(Person $person, SupplyPoint $supplyPoint, NominatimGeocoder $geocoder): JsonResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        $town = trim("{$supplyPoint->postal_code} {$supplyPoint->city}");
        if ($town === '') {
            throw ValidationException::withMessages(['latitude' => __('Record the town of the supply point first, or write the coordinates.')]);
        }
        try {
            $place = $geocoder->search("{$town}, España")[0] ?? null;
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => __('The address could not be located right now.')], 502);
        }
        if ($place === null) {
            throw ValidationException::withMessages(['latitude' => __('The town was not found. Write the coordinates.')]);
        }

        return response()->json(['latitude' => round((float) $place['latitude'], 2), 'longitude' => round((float) $place['longitude'], 2), 'name' => $place['display_name']]);
    }

    public function review(Request $request, Person $person, SupplyPoint $supplyPoint, EnergyStudy $study): RedirectResponse
    {
        $this->ensureStudy($person, $supplyPoint, $study);
        $id = $request->validate(['opportunity_id' => ['nullable', 'integer']])['opportunity_id'] ?? null;
        $installation = null;
        if ($id !== null) {
            $opportunity = Opportunity::query()->where('person_id', $person->id)->findOrFail($id);
            abort_unless($this->access->ownsOpportunity($request->user(), $opportunity), 403);
        } elseif ($supplyPoint->installation_id && $request->user()->can('view-installations') && $this->access->ownsInstallation($request->user(), $supplyPoint->installation_id)) {
            $installation = $supplyPoint->installation_id;
        } else {
            throw ValidationException::withMessages(['opportunity_id' => __('Choose the opportunity this study belongs to.')]);
        }
        $this->studies->requestReview($study, $id, $installation, $request->user());

        return $this->done(__('Study sent to engineering for review.'));
    }

    public function quote(Request $request, Person $person, SupplyPoint $supplyPoint, EnergyStudy $study): RedirectResponse
    {
        $this->ensureStudy($person, $supplyPoint, $study);
        $id = $request->validate(['quote_id' => ['present', 'nullable', 'integer']])['quote_id'];
        $quote = $id === null ? null : $this->access->quotes(Quote::query(), $request->user())->where('person_id', $person->id)->findOrFail($id);
        $this->studies->linkQuote($study, $quote);

        return $this->done($quote ? __('Study linked to the quote.') : __('Study unlinked from the quote.'));
    }

    public function destroy(Person $person, SupplyPoint $supplyPoint, EnergyStudy $study): RedirectResponse
    {
        $this->ensureStudy($person, $supplyPoint, $study);
        $this->studies->delete($study);

        return $this->done(__('Energy study deleted.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, SupplyPoint $point): array
    {
        $periods = $point->access_tariff ? TariffSchedule::periods($point->access_tariff) : [];
        $single = $request->input('price_mode') === 'single';
        $battery = $request->boolean('with_battery');
        $extension = app(DemandCurve::class)->status($point)['extension'];
        $price = ['required', 'numeric', 'gt:0', 'max:5'];
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'surfaces' => ['required', 'array', 'list', 'between:1,4'],
            'surfaces.*.kwp' => ['required', 'numeric', 'between:0.1,10000'],
            'surfaces.*.tilt' => ['required', 'integer', 'between:0,90'],
            'surfaces.*.azimuth' => ['required', 'integer', 'between:-180,180'],
            'existing_kwp' => [$extension ? 'required' : 'exclude', 'numeric', 'between:0.1,10000'],
            'inverter_kw' => ['nullable', 'numeric', 'between:0.1,10000'],
            'loss_percent' => ['required', 'numeric', 'between:0,50'],
            'price_mode' => ['required', Rule::in($periods === [] ? ['single'] : ['single', 'periods'])],
            'prices' => ['required', 'array'],
            ...($single ? ['prices.single' => $price] : array_fill_keys(array_map(fn (string $period) => "prices.{$period}", $periods), $price)),
            'surplus_price' => ['required', 'numeric', 'between:0,5'],
            'taxes_included' => ['required', 'boolean'],
            'investment' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'maintenance' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'degradation_percent' => ['required', 'numeric', 'between:0,5'],
            'horizon_years' => ['required', 'integer', 'between:1,30'],
            'with_battery' => ['nullable', 'boolean'],
            ...($battery ? [
                'battery.usable_kwh' => ['required', 'numeric', 'between:0.1,100000'],
                'battery.power_kw' => ['required', 'numeric', 'between:0.1,100000'],
                'battery.efficiency_percent' => ['required', 'numeric', 'between:50,100'],
                'battery.investment' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            ] : []),
        ]);
        $zone = TariffSchedule::zone(round((float) $data['latitude'], 2), round((float) $data['longitude'], 2));
        if ($zone === null) {
            throw ValidationException::withMessages(['latitude' => __('These coordinates are not in Spain. Check them.')]);
        }
        $surfaces = array_map(fn (array $surface) => ['kwp' => (float) $surface['kwp'], 'tilt' => (int) $surface['tilt'], 'azimuth' => (int) $surface['azimuth']], $data['surfaces']);
        $kwp = array_sum(array_column($surfaces, 'kwp'));
        if ($kwp + (float) ($data['existing_kwp'] ?? 0) > 100 && $data['surplus_price'] > 0) {
            throw ValidationException::withMessages(['surplus_price' => __('Simplified compensation is only for installations up to 100 kW. Set the surplus price to zero.')]);
        }

        $number = fn (string $key) => (float) data_get($data, $key);

        return [
            'latitude' => round($number('latitude'), 2), 'longitude' => round($number('longitude'), 2), 'zone' => $zone,
            'surfaces' => $surfaces, 'kwp' => $kwp, 'existing_kwp' => $extension ? $number('existing_kwp') : null,
            'inverter_kw' => filled($data['inverter_kw'] ?? null) ? $number('inverter_kw') : null, 'loss_percent' => $number('loss_percent'),
            'price_mode' => $data['price_mode'],
            'prices' => array_map('floatval', collect($data['prices'])->only($single ? ['single'] : $periods)->all()),
            'surplus_price' => $number('surplus_price'), 'taxes_included' => (bool) $data['taxes_included'],
            'investment' => $number('investment'), 'maintenance' => $number('maintenance'),
            'degradation_percent' => $number('degradation_percent'), 'horizon_years' => (int) $data['horizon_years'],
            'battery' => $battery ? array_map('floatval', $data['battery']) : null,
        ];
    }

    private function ensureStudy(Person $person, SupplyPoint $supplyPoint, EnergyStudy $study): void
    {
        $this->ensureOwned($person, $supplyPoint);
        abort_unless($study->supply_point_id === $supplyPoint->id, 404);
    }

    private function ensureOwned(Person $person, SupplyPoint $supplyPoint): void
    {
        abort_unless($person->category === 'customer' && $supplyPoint->person_id === $person->id, 404);
    }

    private function done(string $message): RedirectResponse
    {
        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
