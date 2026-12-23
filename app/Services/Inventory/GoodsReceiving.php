<?php

namespace App\Services\Inventory;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptPhoto;
use App\Models\PurchaseDocument;
use App\Models\SupplierQualityIncident;
use App\Models\User;
use App\Services\Documents\DocumentNumber;
use App\Services\Documents\PurchaseInvoiceMatcher;
use App\Services\Documents\PurchaseWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Recepción de un pedido de compra, total o parcial. La comparten la web y la API móvil. */
class GoodsReceiving
{
    public function __construct(
        private StockLedger $ledger,
        private ProjectMaterialAllocator $allocator,
        private DocumentNumber $numbers,
        private PurchaseInvoiceMatcher $matcher,
        private PurchaseWorkflow $workflow,
        private MaterialRequests $materialRequests,
        private PrivatePhotos $photos,
    ) {}

    /**
     * @param  array<string, mixed>  $data  almacén, albarán y, por línea, cantidades, series y rechazos
     * @param  list<UploadedFile>  $photos
     * @return array{receipt: ?GoodsReceipt, incident_count: int, status: string, replayed?: bool}
     */
    public function receive(PurchaseDocument $purchaseDocument, array $data, User $user, array $photos = []): array
    {
        $stored = [];
        try {
            foreach ($photos as $photo) {
                $stored[] = $this->photos->store($photo, 'goods-receipts/'.$purchaseDocument->id);
            }
            $result = $this->post($purchaseDocument, $data, $user, $stored);
        } catch (Throwable $exception) {
            $this->photos->delete(array_column($stored, 'path'));
            throw $exception;
        }
        if ($result['replayed'] ?? false) {
            $this->photos->delete(array_column($stored, 'path'));

            return $result;
        }

        $this->matcher->refresh($purchaseDocument->fresh());
        if ($result['receipt']) {
            $this->workflow->record($purchaseDocument, 'goods_received', $user->id, $purchaseDocument->status, $result['status'], ['receipt' => $result['receipt']->number]);
        }
        if ($result['incident_count'] > 0) {
            $this->workflow->record($purchaseDocument, 'quality_incident_reported', $user->id, $result['status'], $result['status'], ['incidents' => $result['incident_count']]);
        }
        $this->materialRequests->notifyArrival($result['arrived'], $user);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{path: string, name: string, mime_type: string}>  $stored
     * @return array<string, mixed>
     */
    private function post(PurchaseDocument $purchaseDocument, array $data, User $user, array $stored): array
    {
        return DB::transaction(function () use ($user, $purchaseDocument, $data, $stored) {
            $order = PurchaseDocument::lockForUpdate()->with('lines.product')->findOrFail($purchaseDocument->id);
            if (! empty($data['operation_key'])) {
                $existing = DB::table('purchase_receipt_requests')->where('operation_key', $data['operation_key'])->first();
                if ($existing) {
                    abort_unless($existing->purchase_document_id === $order->id && $existing->created_by === $user->id && $existing->operation_hash === SupplyOperationFingerprint::for($data), 409);

                    return ['receipt' => $existing->goods_receipt_id ? GoodsReceipt::findOrFail($existing->goods_receipt_id) : null, 'incident_count' => $existing->incident_count, 'status' => $order->status, 'replayed' => true];
                }
            }
            abort_unless(in_array($order->status, ['ordered', 'partially_received'], true), 422);
            $acceptedLines = collect();
            $rejectedLines = collect();

            foreach ($order->lines as $line) {
                $quantity = round((float) ($data['quantities'][$line->id] ?? 0), 3);
                $rejectedQuantity = round((float) ($data['rejected_quantities'][$line->id] ?? 0), 3);
                $pending = (float) $line->quantity - (float) $line->received_quantity;
                abort_if($quantity + $rejectedQuantity > $pending + 0.0005, 422, __('Accepted and rejected quantities exceed the pending quantity.'));
                abort_if(($quantity > 0 || $rejectedQuantity > 0) && ! $line->product?->track_stock, 422, __('Only stock-tracked products can be received.'));

                if ($quantity > 0) {
                    $acceptedLines->push(['line' => $line, 'product_id' => $line->product_id, 'quantity' => $quantity, 'unit_cost' => $line->unit_price, 'serials' => $data['serials'][$line->id] ?? null]);
                }

                if ($rejectedQuantity > 0) {
                    $reason = $data['rejection_reasons'][$line->id] ?? null;
                    abort_if(! $reason, 422, __('Select a rejection reason for every rejected quantity.'));
                    $rejectedLines->push([
                        'line' => $line,
                        'quantity' => $rejectedQuantity,
                        'reason' => $reason,
                        'severity' => $data['rejection_severities'][$line->id] ?? 'minor',
                        'notes' => $data['rejection_notes'][$line->id] ?? null,
                    ]);
                }
            }

            abort_if($acceptedLines->isEmpty() && $rejectedLines->isEmpty(), 422, __('Enter at least one accepted or rejected quantity.'));

            $receipt = null;
            if ($acceptedLines->isNotEmpty()) {
                $movement = $this->ledger->post(['type' => 'receipt', 'warehouse_id' => $data['warehouse_id'], 'purchase_document_id' => $order->id, 'installation_id' => $order->installation_id, 'work_order_id' => $order->work_order_id, 'reference' => $order->number, 'lines' => $acceptedLines->map(fn ($line) => collect($line)->except('line')->all())->all()], $user->id);
                foreach ($acceptedLines as $item) {
                    $item['line']->increment('received_quantity', $item['quantity']);
                }
                $this->allocator->allocate($order, (int) $data['warehouse_id'], $acceptedLines->map(fn ($line) => collect($line)->only(['product_id', 'quantity'])->all()));
                $complete = $order->lines()->with('product')->get()->every(fn ($line) => (float) $line->received_quantity >= (float) $line->quantity || ! $line->product?->track_stock);
                $order->update(['status' => $complete ? 'received' : 'partially_received']);
                $issued = $this->numbers->next('goods_receipt', now());
                $receipt = GoodsReceipt::create(['operation_key' => $data['operation_key'] ?? null, 'purchase_document_id' => $order->id, 'stock_movement_id' => $movement->id, 'warehouse_id' => $data['warehouse_id'], 'created_by' => $user->id, 'number' => $issued['number'], 'supplier_delivery_note' => $data['supplier_delivery_note'] ?? null, 'received_at' => now()]);
            }

            foreach ($stored as $photo) {
                GoodsReceiptPhoto::create([...$photo, 'purchase_document_id' => $order->id, 'goods_receipt_id' => $receipt?->id, 'user_id' => $user->id]);
            }
            $arrived = $this->materialRequests->recordArrival($order, $acceptedLines->groupBy('product_id')->map(fn ($lines) => (float) $lines->sum('quantity')));

            foreach ($rejectedLines as $item) {
                SupplierQualityIncident::create([
                    'purchase_document_id' => $order->id,
                    'goods_receipt_id' => $receipt?->id,
                    'product_id' => $item['line']->product_id,
                    'warehouse_id' => $data['warehouse_id'],
                    'reported_by' => $user->id,
                    'rejected_quantity' => $item['quantity'],
                    'reason' => $item['reason'],
                    'severity' => $item['severity'],
                    'notes' => $item['notes'],
                    'status' => 'open',
                ]);
            }

            if (! empty($data['operation_key'])) {
                DB::table('purchase_receipt_requests')->insert(['operation_key' => $data['operation_key'], 'operation_hash' => SupplyOperationFingerprint::for($data), 'purchase_document_id' => $order->id, 'created_by' => $user->id, 'goods_receipt_id' => $receipt?->id, 'incident_count' => $rejectedLines->count(), 'created_at' => now(), 'updated_at' => now()]);
            }

            return ['receipt' => $receipt, 'incident_count' => $rejectedLines->count(), 'status' => $order->fresh()->status, 'arrived' => $arrived];
        });
    }
}
