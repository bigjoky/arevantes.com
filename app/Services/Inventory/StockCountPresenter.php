<?php

namespace App\Services\Inventory;

use App\Models\ProductBarcode;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Recuento ciego: lo esperado y las diferencias solo salen para la oficina y una vez enviado. */
class StockCountPresenter
{
    public const RELATIONS = ['warehouse', 'assignee:id,name', 'submitter:id,name'];

    public function __construct(private StockCounts $counts) {}

    /** @return array<string, mixed> */
    public function summary(StockCount $count, User $viewer): array
    {
        $count->loadMissing(self::RELATIONS)->loadCount(['lines', 'lines as differences_count' => fn ($query) => $query->where('discrepancy_count', '>', 0)]);

        return [
            'id' => $count->id,
            'number' => $count->number,
            'origin' => $count->origin,
            'status' => $count->status,
            'warehouse' => $count->warehouse->only(['id', 'name']),
            'assigned' => $count->assignee?->only(['id', 'name']),
            'due_on' => $count->due_on?->toDateString(),
            'created_at' => $count->created_at->toIso8601String(),
            'submitted_at' => $count->submitted_at?->toIso8601String(),
            'submitted_by' => $count->submitter?->only(['id', 'name']),
            'notes' => $count->notes,
            'review_notes' => $count->review_notes,
            'lines_count' => $count->lines_count,
            'differences_count' => $this->reveals($count, $viewer) ? $count->differences_count : null,
            'can_count' => $this->counts->canCount($viewer, $count),
            'can_review' => $count->status === 'review' && Gate::forUser($viewer)->allows('manage-catalog'),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(StockCount $count, User $viewer): array
    {
        $reveals = $this->reveals($count, $viewer);
        $lines = $count->lines()->with('product.unit:id,symbol')->orderBy('id')->get();
        $barcodes = ProductBarcode::whereIn('product_id', $lines->pluck('product_id'))->orderBy('code')->get(['product_id', 'code'])->groupBy('product_id');

        return [
            ...$this->summary($count, $viewer),
            'lines' => $lines->map(fn (StockCountLine $line) => [
                'product' => [...$line->product->only(['id', 'sku', 'name']), 'unit' => $line->product->unit?->symbol, 'track_serials' => (bool) $line->product->track_serials],
                'barcodes' => ($barcodes[$line->product_id] ?? collect())->pluck('code')->all(),
                'needs_count' => $line->needs_count,
                'counted_at' => $line->counted_at?->toIso8601String(),
                'counted_quantity' => $line->counted_quantity === null ? null : (float) $line->counted_quantity,
                'counted_serials' => $line->counted_serials ?? [],
                'expected_quantity' => $reveals && $line->system_quantity !== null ? (float) $line->system_quantity : null,
                'difference' => $reveals && $line->difference_quantity !== null ? (float) $line->difference_quantity : null,
                'missing_serials' => $reveals ? $line->missing_serials ?? [] : [],
                'unexpected_serials' => $reveals ? $line->unexpected_serials ?? [] : [],
            ])->all(),
        ];
    }

    private function reveals(StockCount $count, User $viewer): bool
    {
        return in_array($count->status, ['review', 'posted'], true) && Gate::forUser($viewer)->allows('manage-catalog');
    }
}
