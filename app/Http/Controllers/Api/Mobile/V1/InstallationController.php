<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InstallationAiController;
use App\Models\AiGeneration;
use App\Models\AssetEvent;
use App\Models\AssetRma;
use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\MonitoringAlert;
use App\Models\ServiceTicket;
use App\Models\WorkOrder;
use App\Services\AfterSales\ServiceTicketIntake;
use App\Services\Deye\DeyeCloudClient;
use App\Services\Huawei\FusionSolarClient;
use App\Services\Mobile\InstallationSheetPresenter;
use App\Services\Mobile\MobileInstallationAccess;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Throwable;

class InstallationController extends Controller
{
    private const HISTORY_LIMIT = 20;

    private const SYSTEM_FIELDS = [
        'system_power_kw' => 'float', 'panel_count' => 'int', 'inverter_brand' => 'string',
        'battery_capacity_kwh' => 'float', 'charger_power_kw' => 'float', 'charger_connector_type' => 'string',
        'contracted_power_kw' => 'float', 'electrical_phase' => 'string', 'electrical_voltage_v' => 'int',
        'hvac_system_type' => 'string', 'security_system_type' => 'string',
    ];

    public function __construct(private readonly MobileInstallationAccess $access) {}

    public function show(Request $request, Installation $installation): JsonResponse
    {
        $this->access->authorize($request->user(), $installation);
        $installation->load([
            'customer:id,first_name,last_name,company_name,phone,email,do_not_contact',
            'technician:id,name',
            'commercial:id,name',
            'remoteStation:id,installation_id,provider,connection_status,last_seen_at',
        ]);

        return response()->json(['data' => [
            'id' => $installation->id,
            'project_reference' => $installation->project_reference,
            'site_name' => $installation->site_name,
            'service_type' => $installation->service_type,
            'status' => $installation->status,
            'address' => [
                'line_1' => $installation->site_address_line_1,
                'street_number' => $installation->site_street_number,
                'line_2' => $installation->site_address_line_2,
                'city' => $installation->site_city,
                'locality' => $installation->site_locality,
                'province' => $installation->site_province_state,
                'postal_code' => $installation->site_postal_code,
                'country' => $installation->site_country,
            ],
            'latitude' => $installation->site_latitude !== null ? (float) $installation->site_latitude : null,
            'longitude' => $installation->site_longitude !== null ? (float) $installation->site_longitude : null,
            'cadastral_reference' => $installation->cadastral_reference,
            'customer' => $installation->customer ? [
                'name' => $this->customerName($installation),
                // Como en avisos y «Hoy»: sin datos de contacto si el cliente pidió que no se le contacte.
                'phone' => $installation->customer->do_not_contact ? null : $installation->customer->phone,
                'email' => $installation->customer->do_not_contact ? null : $installation->customer->email,
            ] : null,
            'technician' => $installation->technician?->only(['id', 'name']),
            'commercial' => $installation->commercial?->only(['id', 'name']),
            'system' => $this->system($installation),
            'site_notes' => $installation->site_notes,
            'technical_notes' => $installation->technical_notes,
            'monitoring' => $this->monitoring($request, $installation),
            'alerts' => $this->alerts($installation),
            'assets' => $this->assets($installation),
            'service_tickets' => ServiceTicket::query()
                ->where('installation_id', $installation->id)
                ->whereNull('resolved_at')
                ->orderByRaw('case when resolution_due_at is null then 1 else 0 end')
                ->orderBy('resolution_due_at')
                ->get(['id', 'client_uuid', 'number', 'kind', 'priority', 'status', 'title', 'resolution_due_at'])
                ->map(fn (ServiceTicket $ticket) => InstallationSheetPresenter::ticket($ticket))->all(),
            'history' => $this->history($installation),
            'briefing' => $this->briefing($installation->aiGenerations()
                ->whereIn('status', ['queued', 'processing', 'completed'])
                ->latest('id')
                ->first()),
            'can_request_briefing' => Gate::forUser($request->user())->allows('use-ai'),
            'can_manage_assets' => Gate::forUser($request->user())->allows('manage-installation-assets'),
            'can_open_tickets' => Gate::forUser($request->user())->allows('manage-operations'),
            'can_request_rma' => Gate::forUser($request->user())->allows('manage-installation-assets'),
            'options' => $this->options(),
            'updated_at' => $installation->updated_at?->toISOString(),
        ]]);
    }

    public function requestBriefing(Request $request, Installation $installation): JsonResponse
    {
        $this->access->authorize($request->user(), $installation);
        $mode = $request->validate(['mode' => ['nullable', 'in:quick,operational']])['mode'] ?? 'quick';
        $generation = InstallationAiController::queueBriefing($installation, $request->user(), $mode);
        if (! $generation) {
            return response()->json(['message' => __('The AI provider is not configured.')], 422);
        }

        return response()->json(['data' => $this->briefing($generation)], 202);
    }

    public function briefingStatus(Request $request, Installation $installation, AiGeneration $aiGeneration): JsonResponse
    {
        $this->access->authorize($request->user(), $installation);
        abort_unless($aiGeneration->installation_id === $installation->id, 404);

        return response()->json(['data' => $this->briefing($aiGeneration)]);
    }

    public function refreshMonitoring(Request $request, Installation $installation): JsonResponse
    {
        $this->access->authorize($request->user(), $installation);
        $provider = $this->provider($installation);
        if (! $provider) {
            return response()->json(['message' => __('This installation has no monitoring station.')], 422);
        }

        try {
            $provider === 'huawei'
                ? app(FusionSolarClient::class)->sync($installation)
                : app(DeyeCloudClient::class)->sync($installation);
        } catch (Throwable $exception) {
            report($exception);
            $rateLimited = ($exception instanceof RequestException && $exception->response->status() === 429)
                || str_contains($exception->getMessage(), 'error 407');

            return response()->json([
                'message' => $rateLimited
                    ? __('The monitoring provider is limiting requests. Try again in a few minutes.')
                    : __('The monitoring provider could not be synchronized.'),
                'detail' => $exception->getMessage(),
            ], $rateLimited ? 429 : 502);
        }

        $installation->refresh()->load('remoteStation:id,installation_id,provider,connection_status,last_seen_at');

        return response()->json(['data' => [
            'monitoring' => $this->monitoring($request, $installation),
            'alerts' => $this->alerts($installation),
        ]]);
    }

    private function customerName(Installation $installation): ?string
    {
        $customer = $installation->customer;

        return filled($customer->company_name)
            ? $customer->company_name
            : (trim(($customer->first_name ?? '').' '.($customer->last_name ?? '')) ?: null);
    }

    /** @return array<string, float|int|string> */
    private function system(Installation $installation): array
    {
        return collect(self::SYSTEM_FIELDS)
            ->map(fn (string $type, string $field) => $installation->{$field})
            ->filter(fn ($value) => filled($value))
            ->map(fn ($value, string $field) => match (self::SYSTEM_FIELDS[$field]) {
                'float' => (float) $value,
                'int' => (int) $value,
                default => (string) $value,
            })
            ->all();
    }

    private function provider(Installation $installation): ?string
    {
        return match (true) {
            filled($installation->huawei_station_code) => 'huawei',
            filled($installation->deye_station_id) => 'deye',
            default => null,
        };
    }

    /** @return array<string, mixed>|null */
    private function monitoring(Request $request, Installation $installation): ?array
    {
        $provider = $this->provider($installation);
        if (! $provider) {
            return null;
        }

        $station = $installation->remoteStation?->provider === $provider ? $installation->remoteStation : null;
        $power = $installation->{"{$provider}_current_power_kw"};
        $energy = $installation->{"{$provider}_today_energy_kwh"};

        return [
            'provider' => $provider,
            'station_name' => $installation->{"{$provider}_station_name"},
            'status' => $installation->{"{$provider}_status"},
            'status_message' => $installation->{"{$provider}_status_message"},
            'current_power_kw' => $power !== null ? (float) $power : null,
            'today_energy_kwh' => $energy !== null ? (float) $energy : null,
            'synced_at' => $installation->{"{$provider}_synced_at"}?->toISOString(),
            'connection_status' => $station?->connection_status,
            'last_seen_at' => $station?->last_seen_at?->toISOString(),
            'can_refresh' => Gate::forUser($request->user())->allows('sync-installations'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function alerts(Installation $installation): array
    {
        return MonitoringAlert::query()
            ->where('installation_id', $installation->id)
            ->whereNull('resolved_at')
            ->latest('last_seen_at')
            ->latest('id')
            ->get()
            ->map(fn (MonitoringAlert $alert) => [
                'id' => $alert->id, 'provider' => $alert->provider, 'status' => $alert->status,
                'message' => $alert->message, 'occurrences' => (int) $alert->occurrences,
                'started_at' => $alert->started_at?->toISOString(), 'last_seen_at' => $alert->last_seen_at?->toISOString(),
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function assets(Installation $installation): array
    {
        return InstallationAsset::query()
            ->where('installation_id', $installation->id)
            ->with(['rmas' => fn ($query) => $query->whereIn('status', AssetRma::ACTIVE_STATUSES)->latest('id')])
            ->orderByRaw('case when removed_at is null then 0 else 1 end')
            ->orderBy('category')
            ->orderBy('id')
            ->get()
            ->map(fn (InstallationAsset $asset) => InstallationSheetPresenter::asset($asset))
            ->all();
    }

    /** @return array<string, list<array{value: string, label: string}>> */
    private function options(): array
    {
        $labels = fn (array $values) => array_map(fn (string $value) => ['value' => $value, 'label' => __(ucfirst($value))], $values);

        return [
            // Categorías ya usadas en equipos: la web admite texto libre, la app puede proponer estas.
            'asset_categories' => InstallationAsset::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')
                ->map(fn (string $category) => ['value' => $category, 'label' => $category])->values()->all(),
            'ticket_kinds' => $labels(ServiceTicketIntake::KINDS),
            'ticket_priorities' => $labels(ServiceTicketIntake::PRIORITIES),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function history(Installation $installation): array
    {
        $orders = WorkOrder::query()
            ->with('assignedUser:id,name')
            ->where('installation_id', $installation->id)
            ->whereIn('status', ['completed', 'cancelled'])
            ->orderByDesc('completed_at')
            ->orderByDesc('updated_at')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->map(fn (WorkOrder $order) => [
                'type' => 'work_order',
                'occurred_at' => ($order->completed_at ?? $order->updated_at)?->toISOString(),
                'title' => collect([$order->number, $order->title])->filter()->join(' · '),
                'summary' => collect([$order->status, $order->assignedUser?->name])->filter()->join(' / '),
                'work_order_id' => $order->id,
            ]);
        $events = AssetEvent::query()
            ->with('asset:id,name')
            ->whereHas('asset', fn ($query) => $query->where('installation_id', $installation->id))
            ->latest('occurred_at')
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->map(fn (AssetEvent $event) => [
                'type' => 'asset_event',
                'occurred_at' => $event->occurred_at?->toISOString(),
                'title' => collect([$event->asset?->name, $event->type])->filter()->join(' · '),
                'summary' => $event->summary,
                'work_order_id' => $event->work_order_id,
            ]);

        return $this->latestFirst($orders->concat($events));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function latestFirst(Collection $items): array
    {
        return $items->sortByDesc(fn (array $item) => $item['occurred_at'] ?? '')
            ->take(self::HISTORY_LIMIT)
            ->values()
            ->all();
    }

    /** @return array<string, mixed>|null */
    private function briefing(?AiGeneration $generation): ?array
    {
        $payload = InstallationAiController::payload($generation);

        return $payload === null ? null : [
            'uuid' => $payload['uuid'],
            // El job guarda «processing»; el contrato móvil lo expone como «running».
            'status' => $payload['status'] === 'processing' ? 'running' : $payload['status'],
            'mode' => $payload['mode'],
            'result' => $payload['result'],
            'message' => $payload['message'],
            'created_at' => $generation->created_at?->toISOString(),
            'completed_at' => $generation->completed_at?->toISOString(),
        ];
    }
}
