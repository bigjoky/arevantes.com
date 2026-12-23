<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\PurchaseDocument;
use App\Models\PurchaseDocumentLine;
use App\Models\UnexpectedReceipt;
use App\Models\Warehouse;
use App\Rules\SafeUpload;
use App\Services\Inventory\ExpectedReceipts;
use App\Services\Inventory\GoodsReceiving;
use App\Services\Inventory\UnexpectedReceipts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Recepción de compras desde la app (can:receive-purchases). Sin precios ni importes. */
class PurchaseReceiptController extends Controller
{
    public function expected(Request $request, ExpectedReceipts $expected): JsonResponse
    {
        $page = $expected->query($request->validate(ExpectedReceipts::FILTERS))->simplePaginate(50);

        return response()->json([
            'data' => collect($page->items())->map($expected->present(...))->all(),
            'has_more' => $page->hasMorePages(),
            'warehouses' => $this->warehouses(),
        ]);
    }

    public function show(PurchaseDocument $purchaseDocument): JsonResponse
    {
        return response()->json(['data' => $this->order($purchaseDocument), 'warehouses' => $this->warehouses()]);
    }

    public function receive(Request $request, PurchaseDocument $purchaseDocument, GoodsReceiving $receiving): JsonResponse
    {
        abort_unless($purchaseDocument->type === 'purchase_order', 404);
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'supplier_delivery_note' => ['nullable', 'string', 'max:255'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['file', new SafeUpload(['jpg', 'jpeg', 'png'], 10240)],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.accepted' => ['nullable', 'numeric', 'decimal:0,3', 'min:0'],
            'lines.*.rejected' => ['nullable', 'numeric', 'decimal:0,3', 'min:0'],
            'lines.*.rejection_reason' => ['nullable', Rule::in(['damaged', 'wrong_item', 'defective', 'incomplete', 'documentation', 'other'])],
            'lines.*.rejection_severity' => ['nullable', Rule::in(['minor', 'major', 'critical'])],
            'lines.*.rejection_notes' => ['nullable', 'string', 'max:2000'],
            'lines.*.serials' => ['nullable', 'array'],
            'lines.*.serials.*' => ['required', 'string', 'max:255', 'distinct'],
        ]);
        $lines = collect($data['lines'])->keyBy('line_id');
        // Editar el pedido vuelve a crear sus líneas: una app con datos antiguos debe recargar, no perder cantidades.
        if ($purchaseDocument->lines()->whereIn('id', $lines->keys())->count() !== $lines->count()) {
            throw ValidationException::withMessages(['lines' => __('The order has changed. Reload it and check the quantities.')]);
        }
        $result = $receiving->receive($purchaseDocument, [
            'operation_key' => strtolower($request->header('Idempotency-Key')),
            'warehouse_id' => $data['warehouse_id'],
            'supplier_delivery_note' => $data['supplier_delivery_note'] ?? null,
            'quantities' => $lines->map(fn (array $line) => $line['accepted'] ?? 0)->all(),
            'serials' => $lines->map(fn (array $line) => implode("\n", $line['serials'] ?? []))->filter()->all(),
            'rejected_quantities' => $lines->map(fn (array $line) => $line['rejected'] ?? 0)->all(),
            'rejection_reasons' => $lines->map(fn (array $line) => $line['rejection_reason'] ?? null)->filter()->all(),
            'rejection_severities' => $lines->map(fn (array $line) => $line['rejection_severity'] ?? null)->filter()->all(),
            'rejection_notes' => $lines->map(fn (array $line) => $line['rejection_notes'] ?? null)->filter()->all(),
        ], $request->user(), $request->file('photos', []));

        return response()->json(['data' => [
            'receipt' => $result['receipt']?->only(['id', 'number']),
            'incident_count' => $result['incident_count'],
            'order' => $this->order($purchaseDocument->fresh()),
        ]], 201);
    }

    public function unexpectedIndex(Request $request): JsonResponse
    {
        $data = $request->validate(['cursor' => ['nullable', 'string', 'max:2048'], 'limit' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = UnexpectedReceipt::with('warehouse:id,code,name')->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate($data['limit'] ?? 30, ['*'], 'cursor', $data['cursor'] ?? null);

        return response()->json(['data' => collect($page->items())->map($this->unexpected(...))->all(), 'next_cursor' => $page->nextCursor()?->encode()]);
    }

    public function unexpectedStore(Request $request, UnexpectedReceipts $receipts): JsonResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'file', new SafeUpload(['jpg', 'jpeg', 'png'], 10240)],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'supplier_delivery_note' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        unset($data['photo']);

        return response()->json(['data' => $this->unexpected($receipts->submit($request->user(), $data, $request->file('photo')))], 201);
    }

    /** @return array<string, mixed> */
    private function order(PurchaseDocument $order): array
    {
        abort_unless($order->type === 'purchase_order' && in_array($order->status, ['ordered', 'partially_received', 'received', 'closed'], true), 404);
        $order->load(['lines.product:id,sku,name,unit_id,track_stock,track_serials', 'lines.product.unit:id,symbol', 'receipts' => fn ($query) => $query->latest('received_at')]);
        $open = in_array($order->status, ['ordered', 'partially_received'], true);

        return [
            ...app(ExpectedReceipts::class)->present($order),
            'can_receive' => $open,
            'lines' => $order->lines->map(fn (PurchaseDocumentLine $line) => [
                'id' => $line->id,
                'description' => $line->description,
                'product' => $line->product ? [...$line->product->only(['id', 'sku', 'name']), 'unit' => $line->product->unit?->symbol] : null,
                'track_serials' => (bool) $line->product?->track_serials,
                'quantity' => (float) $line->quantity,
                'received' => (float) $line->received_quantity,
                'pending' => ExpectedReceipts::pending($line),
                'receivable' => $open && ExpectedReceipts::pending($line) > 0,
            ])->values()->all(),
            'receipts' => $order->receipts->map(fn (GoodsReceipt $receipt) => ['id' => $receipt->id, 'number' => $receipt->number, 'supplier_delivery_note' => $receipt->supplier_delivery_note, 'received_at' => $receipt->received_at->toIso8601String()])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function unexpected(UnexpectedReceipt $receipt): array
    {
        return [
            ...$receipt->only(['id', 'supplier_name', 'supplier_delivery_note', 'notes', 'status', 'decision_notes']),
            'warehouse' => $receipt->warehouse?->only(['id', 'code', 'name']),
            'created_at' => $receipt->created_at->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function warehouses(): array
    {
        return Warehouse::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name', 'is_usable', 'is_default'])->toArray();
    }
}
