<?php

namespace App\Services\Mobile;

use App\Models\AssetRma;
use App\Models\InstallationAsset;
use App\Models\ServiceTicket;

/** Forma de equipos e incidencias en la ficha móvil, compartida por lectura y escritura. */
class InstallationSheetPresenter
{
    /** @return array<string, mixed> */
    public static function asset(InstallationAsset $asset): array
    {
        $rma = $asset->relationLoaded('rmas')
            ? $asset->rmas->first()
            : $asset->rmas()->whereIn('status', AssetRma::ACTIVE_STATUSES)->latest('id')->first();

        return [
            'id' => $asset->id, 'client_uuid' => $asset->client_uuid, 'asset_tag' => $asset->asset_tag, 'name' => $asset->name,
            'category' => $asset->category, 'manufacturer' => $asset->manufacturer, 'model' => $asset->model,
            'serial_number' => $asset->serial_number, 'status' => $asset->status,
            'commissioned_at' => $asset->commissioned_at?->toISOString(), 'removed_at' => $asset->removed_at?->toISOString(),
            'warranty_starts_on' => $asset->warranty_starts_on?->toDateString(),
            'warranty_ends_on' => $asset->warranty_ends_on?->toDateString(),
            'last_serviced_at' => $asset->last_serviced_at?->toISOString(),
            'service_count' => (int) $asset->service_count,
            'open_rma' => $rma ? ['number' => $rma->number, 'status' => $rma->status] : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function ticket(ServiceTicket $ticket): array
    {
        return [
            'id' => $ticket->id, 'client_uuid' => $ticket->client_uuid, 'number' => $ticket->number, 'kind' => $ticket->kind,
            'priority' => $ticket->priority, 'status' => $ticket->status, 'title' => $ticket->title,
            'resolution_due_at' => $ticket->resolution_due_at?->toISOString(),
        ];
    }
}
