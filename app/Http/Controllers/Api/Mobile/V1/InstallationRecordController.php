<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\AssetRma;
use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\ServiceTicket;
use App\Services\AfterSales\AssetRmaOpener;
use App\Services\AfterSales\InstallationAssetRegistry;
use App\Services\AfterSales\ServiceTicketIntake;
use App\Services\Mobile\InstallationSheetPresenter;
use App\Services\Mobile\MobileInstallationAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Altas desde la calle en la ficha de instalación (cola sin conexión de la app). */
class InstallationRecordController extends Controller
{
    public function __construct(private readonly MobileInstallationAccess $access) {}

    public function storeAsset(Request $request, Installation $installation, InstallationAssetRegistry $registry): JsonResponse
    {
        $this->access->authorize($request->user(), $installation);
        if ($existing = $this->alreadyRegistered(InstallationAsset::class, $request)) {
            return $this->duplicate(InstallationSheetPresenter::asset($existing));
        }
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'category' => ['required', 'string', 'max:50'],
            'manufacturer' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['required', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'commissioned_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(5)->toISOString()],
            'warranty_ends_on' => ['nullable', 'date'],
            'work_order_id' => ['nullable', 'integer', Rule::exists('work_orders', 'id')->where('installation_id', $installation->id)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $asset = DB::transaction(function () use ($installation, $data, $request, $registry): InstallationAsset {
            Installation::query()->lockForUpdate()->findOrFail($installation->id);
            $this->ensureSerialIsFree($installation, $data['serial_number']);

            return $registry->register($installation, [
                'client_uuid' => $data['client_uuid'],
                'name' => $data['name'] ?? $this->defaultName($data),
                'category' => $data['category'],
                'manufacturer' => $data['manufacturer'] ?? null,
                'model' => $data['model'] ?? null,
                'serial_number' => trim($data['serial_number']),
                'status' => 'active',
                'commissioned_at' => isset($data['commissioned_at']) ? self::moment($data['commissioned_at']) : now(),
                'warranty_ends_on' => $data['warranty_ends_on'] ?? null,
            ], $request->user()->id, null, $data['work_order_id'] ?? null, $data['notes'] ?? null);
        });

        return response()->json(['data' => InstallationSheetPresenter::asset($asset)], 201);
    }

    public function replaceAsset(Request $request, Installation $installation, InstallationAsset $asset, InstallationAssetRegistry $registry): JsonResponse
    {
        $this->access->authorize($request->user(), $installation);
        abort_unless($asset->installation_id === $installation->id, 404);
        if ($existing = $this->alreadyRegistered(InstallationAsset::class, $request)) {
            return $this->duplicate(['removed' => InstallationSheetPresenter::asset($asset->refresh()), 'replacement' => InstallationSheetPresenter::asset($existing)]);
        }
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'occurred_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toISOString()],
            'reason' => ['required', 'string', 'max:2000'],
            'work_order_id' => ['nullable', 'integer', Rule::exists('work_orders', 'id')->where('installation_id', $installation->id)],
            'replacement' => ['required', 'array'],
            'replacement.manufacturer' => ['nullable', 'string', 'max:100'],
            'replacement.model' => ['nullable', 'string', 'max:100'],
            'replacement.serial_number' => ['required', 'string', 'max:255'],
            'replacement.warranty_ends_on' => ['nullable', 'date'],
        ]);
        $occurredAt = self::moment($data['occurred_at']);

        $replacement = DB::transaction(function () use ($installation, $asset, $data, $occurredAt, $request, $registry): InstallationAsset {
            Installation::query()->lockForUpdate()->findOrFail($installation->id);
            $this->ensureSerialIsFree($installation, $data['replacement']['serial_number'], 'replacement.serial_number', $asset->id);

            return $registry->replace($installation, $asset, [
                'client_uuid' => $data['client_uuid'],
                'name' => $asset->name,
                'category' => $asset->category,
                'manufacturer' => $data['replacement']['manufacturer'] ?? null,
                'model' => $data['replacement']['model'] ?? null,
                'serial_number' => trim($data['replacement']['serial_number']),
                'status' => 'active',
                'commissioned_at' => $occurredAt,
                'warranty_ends_on' => $data['replacement']['warranty_ends_on'] ?? null,
            ], $request->user()->id, $occurredAt, $data['reason'], $data['work_order_id'] ?? null);
        });

        return response()->json(['data' => [
            'removed' => InstallationSheetPresenter::asset($asset->refresh()),
            'replacement' => InstallationSheetPresenter::asset($replacement),
        ]], 201);
    }

    public function storeServiceTicket(Request $request, Installation $installation, ServiceTicketIntake $intake): JsonResponse
    {
        $this->access->authorize($request->user(), $installation);
        if ($existing = $this->alreadyRegistered(ServiceTicket::class, $request)) {
            return $this->duplicate(InstallationSheetPresenter::ticket($existing));
        }
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'kind' => ['required', Rule::in(ServiceTicketIntake::KINDS)],
            'priority' => ['required', Rule::in(ServiceTicketIntake::PRIORITIES)],
            'asset_id' => ['nullable', 'integer', Rule::exists('installation_assets', 'id')->where('installation_id', $installation->id)],
            'reported_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toISOString()],
            'work_order_id' => ['nullable', 'integer', Rule::exists('work_orders', 'id')->where('installation_id', $installation->id)],
        ]);

        $ticket = DB::transaction(function () use ($installation, $data, $request, $intake): ServiceTicket {
            $ticket = $intake->open([
                'client_uuid' => $data['client_uuid'],
                'installation_id' => $installation->id,
                'work_order_id' => $data['work_order_id'] ?? null,
                'kind' => $data['kind'],
                'priority' => $data['priority'],
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
            ], $request->user());
            if (filled($data['asset_id'] ?? null)) {
                InstallationAsset::findOrFail($data['asset_id'])->events()->create([
                    'work_order_id' => $ticket->work_order_id,
                    'service_ticket_id' => $ticket->id,
                    'recorded_by' => $request->user()->id,
                    'type' => 'fault',
                    'summary' => $ticket->number.' · '.$ticket->title,
                    'details' => $ticket->description,
                    'occurred_at' => self::moment($data['reported_at']),
                ]);
            }

            return $ticket;
        });

        return response()->json(['data' => InstallationSheetPresenter::ticket($ticket)], 201);
    }

    public function storeRma(Request $request, Installation $installation, InstallationAsset $asset, AssetRmaOpener $opener): JsonResponse
    {
        $this->access->authorize($request->user(), $installation);
        abort_unless($asset->installation_id === $installation->id, 404);
        if ($this->alreadyRegistered(AssetRma::class, $request)) {
            return $this->duplicate(InstallationSheetPresenter::asset($asset->refresh()));
        }
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:2000'],
            'fault_description' => ['nullable', 'string', 'max:5000'],
            'reported_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toISOString()],
            'service_ticket_id' => ['nullable', 'integer', Rule::exists('service_tickets', 'id')->where('installation_id', $installation->id)],
        ]);

        $opener->open($asset, [
            'client_uuid' => $data['client_uuid'],
            'service_ticket_id' => $data['service_ticket_id'] ?? null,
            'reason' => collect([$data['reason'], $data['fault_description'] ?? null])->filter()->join("\n\n"),
        ], $request->user()->id, self::moment($data['reported_at']));

        return response()->json(['data' => InstallationSheetPresenter::asset($asset->refresh())], 201);
    }

    /**
     * Mismo client_uuid con otra Idempotency-Key: la app ya lo envió y no se duplica.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return TModel|null
     */
    private function alreadyRegistered(string $model, Request $request): ?Model
    {
        $uuid = $request->input('client_uuid');

        return is_string($uuid) && Str::isUuid($uuid) ? $model::query()->where('client_uuid', $uuid)->first() : null;
    }

    /** @param array<string, mixed> $data */
    private function duplicate(array $data): JsonResponse
    {
        return response()->json(['message' => __('This record was already registered from the app.'), 'data' => $data], 409);
    }

    private function ensureSerialIsFree(Installation $installation, string $serial, string $field = 'serial_number', ?int $ignoreAssetId = null): void
    {
        $normalized = self::normalizeSerial($serial);
        $taken = InstallationAsset::query()
            ->where('installation_id', $installation->id)
            ->whereNotIn('status', ['removed', 'replaced'])
            ->whereNotNull('serial_number')
            ->when($ignoreAssetId, fn ($query) => $query->whereKeyNot($ignoreAssetId))
            ->pluck('serial_number')
            ->contains(fn (string $existing) => self::normalizeSerial($existing) === $normalized);
        if ($taken) {
            throw ValidationException::withMessages([$field => __('An active asset with this serial number is already registered at this installation.')]);
        }
    }

    /** La app manda ISO-8601 (a menudo en UTC); se guarda en la zona de la aplicación. */
    private static function moment(string $value): Carbon
    {
        return Carbon::parse($value)->setTimezone(config('app.timezone'));
    }

    /** Mayúsculas y sin espacios ni guiones, igual que la app al escanear. */
    private static function normalizeSerial(string $serial): string
    {
        return mb_strtoupper(preg_replace('/[\s\-]+/u', '', $serial) ?? $serial);
    }

    /** @param array<string, mixed> $data */
    private function defaultName(array $data): string
    {
        return collect([$data['manufacturer'] ?? null, $data['model'] ?? null])->filter()->join(' ') ?: $data['category'];
    }
}
