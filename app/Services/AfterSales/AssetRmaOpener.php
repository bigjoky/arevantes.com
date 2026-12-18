<?php

namespace App\Services\AfterSales;

use App\Models\AssetRma;
use App\Models\InstallationAsset;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Apertura de devoluciones (RMA) de equipos (web y API móvil). */
class AssetRmaOpener
{
    /** @param array<string, mixed> $data */
    public function open(InstallationAsset $asset, array $data, int $userId, ?CarbonInterface $requestedAt = null): AssetRma
    {
        return DB::transaction(function () use ($asset, $data, $userId, $requestedAt): AssetRma {
            $requestedAt ??= now();
            $lockedAsset = InstallationAsset::lockForUpdate()->findOrFail($asset->id);
            abort_if(in_array($lockedAsset->status, ['removed', 'replaced'], true), 422, __('Removed or replaced assets cannot start an RMA.'));
            abort_if($lockedAsset->rmas()->whereIn('status', AssetRma::ACTIVE_STATUSES)->exists(), 422, __('This asset already has an active RMA.'));

            $rma = $lockedAsset->rmas()->create([
                ...$data,
                'opened_by' => $userId,
                'status' => 'requested',
                'requested_at' => $requestedAt,
            ]);
            $rma->update(['number' => 'RMA-'.now()->format('Y').'-'.str_pad((string) $rma->id, 5, '0', STR_PAD_LEFT)]);
            $lockedAsset->update(['status' => 'rma']);
            $lockedAsset->events()->create([
                'work_order_id' => $data['work_order_id'] ?? null,
                'service_ticket_id' => $data['service_ticket_id'] ?? null,
                'recorded_by' => $userId,
                'type' => 'rma',
                'summary' => __('RMA :number requested', ['number' => $rma->number]),
                'details' => $data['reason'],
                'occurred_at' => $requestedAt,
            ]);

            return $rma;
        });
    }
}
