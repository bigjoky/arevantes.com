<?php

namespace App\Services\AfterSales;

use App\Models\Installation;
use App\Models\InstallationAsset;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Alta y sustitución de equipos de una instalación (web y API móvil). */
class InstallationAssetRegistry
{
    /** @param array<string, mixed> $data */
    public function register(Installation $installation, array $data, int $userId, ?CarbonInterface $occurredAt = null, ?int $workOrderId = null, ?string $details = null): InstallationAsset
    {
        return DB::transaction(function () use ($installation, $data, $userId, $occurredAt, $workOrderId, $details): InstallationAsset {
            $asset = $this->create($installation, $data);
            $asset->events()->create([
                'work_order_id' => $workOrderId,
                'recorded_by' => $userId,
                'type' => 'commissioned',
                'summary' => __('Asset commissioned'),
                'details' => $details,
                'occurred_at' => $asset->commissioned_at ?: ($occurredAt ?? now()),
            ]);

            return $asset;
        });
    }

    /** @param array<string, mixed> $data */
    public function replace(Installation $installation, InstallationAsset $asset, array $data, int $userId, ?CarbonInterface $occurredAt = null, ?string $reason = null, ?int $workOrderId = null): InstallationAsset
    {
        return DB::transaction(function () use ($installation, $asset, $data, $userId, $occurredAt, $reason, $workOrderId): InstallationAsset {
            $locked = InstallationAsset::lockForUpdate()->findOrFail($asset->id);
            abort_if($locked->replaced_by_asset_id || in_array($locked->status, ['removed', 'replaced'], true), 422, __('This asset has already been removed or replaced.'));
            $occurredAt ??= now();
            $replacement = $this->create($installation, $data);
            $locked->update(['status' => 'replaced', 'removed_at' => $occurredAt, 'replaced_by_asset_id' => $replacement->id]);
            $locked->events()->create([
                'work_order_id' => $workOrderId,
                'recorded_by' => $userId,
                'type' => 'replacement',
                'summary' => __('Replaced by :tag', ['tag' => $replacement->asset_tag]),
                'details' => $reason,
                'occurred_at' => $occurredAt,
            ]);
            $replacement->events()->create([
                'work_order_id' => $workOrderId,
                'recorded_by' => $userId,
                'type' => 'commissioned',
                'summary' => __('Replacement asset commissioned'),
                'occurred_at' => $replacement->commissioned_at ?: $occurredAt,
            ]);

            return $replacement;
        });
    }

    /** @param array<string, mixed> $data */
    private function create(Installation $installation, array $data): InstallationAsset
    {
        $asset = $installation->assets()->create([
            ...$data,
            'asset_tag' => $data['asset_tag'] ?? 'TMP-'.str()->uuid(),
        ]);
        if (blank($data['asset_tag'] ?? null)) {
            $asset->update([
                'asset_tag' => 'AST-'.now()->format('Y').'-'.str_pad((string) $asset->id, 6, '0', STR_PAD_LEFT),
            ]);
        }

        return $asset;
    }
}
