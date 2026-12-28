<?php

namespace App\Http\Controllers;

use App\Models\Opportunity;
use App\Models\Person;
use App\Models\SupplyPoint;
use App\Models\SupplyPointConsumption;
use App\Models\SupplyPointDocument;
use App\Models\SupplyPointImport;
use App\Rules\SafeUpload;
use App\Rules\ValidSupplyPointCode;
use App\Services\Energy\HourlyCurveImporter;
use App\Services\Energy\HourlyCurveReader;
use App\Services\Security\AssignedRecordAccess;
use App\Support\SupplyPointCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SupplyPointController extends Controller
{
    public function store(Request $request, Person $person): RedirectResponse
    {
        $this->ensureCustomer($person);
        $opportunity = null;
        if ($request->filled('opportunity_id')) {
            $id = $request->validate(['opportunity_id' => ['integer']])['opportunity_id'];
            $opportunity = Opportunity::query()->where('person_id', $person->id)->findOrFail($id);
            abort_unless(app(AssignedRecordAccess::class)->ownsOpportunity($request->user(), $opportunity), 403);
        }
        $data = $this->validated($request, $person);

        $this->guardingCups(fn () => DB::transaction(function () use ($person, $data, $request, $opportunity): void {
            $point = SupplyPoint::create([...$data, 'person_id' => $person->id, 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
            $opportunity?->supplyPoints()->attach($point);
        }));

        return $this->done(__('Supply point added.'));
    }

    public function update(Request $request, Person $person, SupplyPoint $supplyPoint): RedirectResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        $data = $this->validated($request, $person, $supplyPoint);
        $this->guardingCups(fn () => $supplyPoint->update([...$data, 'updated_by' => $request->user()->id]));

        return $this->done(__('Supply point updated.'));
    }

    /** Solo se borra lo creado por error; con datos o vínculos se indica la fecha de fin de titularidad. */
    public function destroy(Person $person, SupplyPoint $supplyPoint): RedirectResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        DB::transaction(function () use ($supplyPoint): void {
            $locked = SupplyPoint::query()->lockForUpdate()->findOrFail($supplyPoint->id);
            if ($locked->consumptions()->exists() || $locked->documents()->exists() || $locked->studies()->exists() || $locked->opportunities()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['supply_point' => __('This supply point has consumption, documents, studies or opportunities. Set the date the customer stopped being its holder instead of deleting it.')]);
            }
            $locked->delete();
        });

        return $this->done(__('Supply point removed.'));
    }

    public function storeConsumption(Request $request, Person $person, SupplyPoint $supplyPoint): RedirectResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:today'],
            'kwh' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'source' => ['required', Rule::in(SupplyPointConsumption::SOURCES)],
        ]);
        DB::transaction(function () use ($supplyPoint, $data, $request): void {
            $locked = SupplyPoint::query()->lockForUpdate()->findOrFail($supplyPoint->id);
            if ($locked->consumptions()->whereDate('starts_on', '<=', $data['ends_on'])->whereDate('ends_on', '>=', $data['starts_on'])->exists()) {
                throw ValidationException::withMessages(['starts_on' => __('These dates overlap consumption already recorded. Review the period or delete the previous one.')]);
            }
            $locked->consumptions()->create([...$data, 'created_by' => $request->user()->id]);
        });

        return $this->done(__('Consumption added.'));
    }

    public function destroyConsumption(Person $person, SupplyPoint $supplyPoint, SupplyPointConsumption $consumption): RedirectResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        abort_unless($consumption->supply_point_id === $supplyPoint->id, 404);
        if ($consumption->import_id !== null) {
            throw ValidationException::withMessages(['consumption' => __('This consumption comes from an imported file. Delete the whole import instead.')]);
        }
        $consumption->delete();

        return $this->done(__('Consumption removed.'));
    }

    /** Lee el fichero y dice qué se guardaría, sin escribir nada. */
    public function previewImport(Request $request, Person $person, SupplyPoint $supplyPoint, HourlyCurveImporter $importer): JsonResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        $data = $this->validatedImport($request);

        return response()->json($importer->preview($supplyPoint, $data['file'], (bool) ($data['replace'] ?? false)));
    }

    public function storeImport(Request $request, Person $person, SupplyPoint $supplyPoint, HourlyCurveImporter $importer): RedirectResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        $data = $this->validatedImport($request, ['token' => ['required', 'string', 'size:64']]);
        $importer->import($supplyPoint, $data['file'], (bool) ($data['replace'] ?? false), $data['token'], $request->user());

        return $this->done(__('Consumption imported.'));
    }

    public function destroyImport(Person $person, SupplyPoint $supplyPoint, SupplyPointImport $import): RedirectResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        abort_unless($import->supply_point_id === $supplyPoint->id, 404);
        $import->delete();

        return $this->done(__('Import removed with its consumption.'));
    }

    public function storeDocument(Request $request, Person $person, SupplyPoint $supplyPoint): RedirectResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        $data = $request->validate([
            'kind' => ['required', Rule::in(SupplyPointDocument::KINDS)],
            'file' => ['required', new SafeUpload(['pdf', 'jpg', 'jpeg', 'png', 'webp'])],
        ]);
        $file = $data['file'];
        $disk = config('filesystems.private');
        $hash = hash_file('sha256', $file->getRealPath());
        $duplicate = fn () => ValidationException::withMessages(['file' => __('This document is already attached to the supply point.')]);
        if ($supplyPoint->documents()->where('file_hash', $hash)->exists()) {
            throw $duplicate();
        }
        $path = $file->store('supply-points/'.$supplyPoint->id, $disk);
        if (! $path) {
            throw ValidationException::withMessages(['file' => __('The document could not be saved. Try again.')]);
        }
        try {
            $supplyPoint->documents()->create([
                'uploaded_by' => $request->user()->id,
                'kind' => $data['kind'],
                'original_name' => mb_substr($file->getClientOriginalName(), -255),
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'file_hash' => $hash,
            ]);
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($path);

            throw $exception instanceof UniqueConstraintViolationException ? $duplicate() : $exception;
        }

        return $this->done(__('Document added.'));
    }

    public function downloadDocument(Person $person, SupplyPoint $supplyPoint, SupplyPointDocument $document): StreamedResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        abort_unless($document->supply_point_id === $supplyPoint->id, 404);
        $disk = Storage::disk(config('filesystems.private'));
        abort_unless($disk->exists($document->path), 404);

        return $disk->download($document->path, $document->original_name, ['Content-Type' => $document->mime_type, 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroyDocument(Person $person, SupplyPoint $supplyPoint, SupplyPointDocument $document): RedirectResponse
    {
        $this->ensureOwned($person, $supplyPoint);
        abort_unless($document->supply_point_id === $supplyPoint->id, 404);
        $document->delete();
        Storage::disk(config('filesystems.private'))->delete($document->path);

        return $this->done(__('Document removed.'));
    }

    /** Marca o desmarca un suministro del cliente como parte de la oportunidad. */
    public function link(Request $request, Opportunity $opportunity, SupplyPoint $supplyPoint): RedirectResponse
    {
        abort_unless($opportunity->person_id !== null && $supplyPoint->person_id === $opportunity->person_id, 404);
        if ($request->validate(['linked' => ['required', 'boolean']])['linked']) {
            $opportunity->supplyPoints()->syncWithoutDetaching([$supplyPoint->id]);

            return $this->done(__('Supply point linked to the opportunity.'));
        }
        $opportunity->supplyPoints()->detach($supplyPoint->id);

        return $this->done(__('Supply point unlinked from the opportunity.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Person $person, ?SupplyPoint $current = null): array
    {
        $request->merge(['cups' => SupplyPointCode::normalize(is_string($request->input('cups')) ? $request->input('cups') : null)]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'cups' => ['nullable', 'string', 'max:22', new ValidSupplyPointCode],
            'installation_id' => ['nullable', 'integer'],
            'address' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'city' => ['nullable', 'string', 'max:120'],
            'distributor' => ['nullable', 'string', 'max:120'],
            'retailer' => ['nullable', 'string', 'max:120'],
            'access_tariff' => ['nullable', Rule::in(SupplyPoint::TARIFFS)],
            'contracted_power_kw' => ['nullable', 'array:P1,P2,P3,P4,P5,P6'],
            'contracted_power_kw.*' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'data_source' => ['nullable', Rule::in(SupplyPoint::DATA_SOURCES)],
            'data_verified_on' => ['nullable', 'required_with:data_source', 'date_format:Y-m-d', 'before_or_equal:today'],
            'electrical_phase' => ['nullable', Rule::in(SupplyPoint::PHASES)],
            'phase_source' => ['nullable', 'required_with:electrical_phase', Rule::in(SupplyPoint::PHASE_SOURCES)],
            'phase_verified_on' => ['nullable', 'required_with:electrical_phase', 'date_format:Y-m-d', 'before_or_equal:today'],
            'has_self_consumption' => ['nullable', 'boolean'],
            'holder_from' => ['nullable', 'date_format:Y-m-d'],
            'holder_until' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', ...($request->filled('holder_from') ? ['after_or_equal:holder_from'] : [])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $powers = collect($data['contracted_power_kw'] ?? [])
            ->only(SupplyPoint::powerPeriods($data['access_tariff'] ?? null))
            ->filter(fn ($value) => filled($value))->map(fn ($value) => (float) $value);
        $data['contracted_power_kw'] = $powers->isEmpty() ? null : $powers->all();
        if (blank($data['electrical_phase'] ?? null)) {
            $data['phase_source'] = $data['phase_verified_on'] = null;
        }

        if (! $request->user()->can('view-installations')) {
            // No ve la instalación vinculada, así que tampoco la cambia sin saberlo.
            unset($data['installation_id']);
        } elseif (filled($data['installation_id'] ?? null) && (int) $data['installation_id'] !== $current?->installation_id) {
            $valid = $person->installations()->whereKey($data['installation_id'])->exists()
                && app(AssignedRecordAccess::class)->ownsInstallation($request->user(), $data['installation_id']);
            if (! $valid) {
                throw ValidationException::withMessages(['installation_id' => __('The installation must belong to the selected customer.')]);
            }
        }

        if ($data['cups'] !== null && blank($data['holder_until'] ?? null)
            && SupplyPoint::query()->where('cups_key', substr($data['cups'], 0, 20))->whereNull('holder_until')->when($current, fn ($query) => $query->whereKeyNot($current->id))->exists()) {
            throw $this->cupsTaken();
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function validatedImport(Request $request, array $extra = []): array
    {
        return $request->validate([
            'file' => ['bail', 'required', new SafeUpload(['csv'], HourlyCurveReader::MAX_KILOBYTES)],
            'replace' => ['nullable', 'boolean'],
            ...$extra,
        ]);
    }

    private function guardingCups(callable $save): void
    {
        try {
            $save();
        } catch (UniqueConstraintViolationException) {
            throw $this->cupsTaken();
        }
    }

    /** No dice de qué cliente es: puede llevarlo otro comercial. */
    private function cupsTaken(): ValidationException
    {
        return ValidationException::withMessages(['cups' => __('This CUPS already has a current holder. If the holder changed, first set the end date on the previous record.')]);
    }

    private function ensureOwned(Person $person, SupplyPoint $supplyPoint): void
    {
        $this->ensureCustomer($person);
        abort_unless($supplyPoint->person_id === $person->id, 404);
    }

    private function ensureCustomer(Person $person): void
    {
        abort_unless($person->category === 'customer', 404);
    }

    private function done(string $message): RedirectResponse
    {
        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
