<?php

namespace App\Services\Inventory;

use App\Models\Installation;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestLine;
use App\Models\Product;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\MaterialRequestNotification;
use App\Services\Documents\DocumentNumber;
use App\Services\Documents\PurchaseWorkflow;
use App\Services\Operations\FinancialClearanceGuard;
use App\Services\Security\PermissionResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Ciclo de la solicitud: pedir, decidir línea a línea (servir, comprar o rechazar) y anotar lo que llega. */
class MaterialRequests
{
    public function __construct(
        private StockLedger $ledger,
        private StockReservations $reservations,
        private DocumentNumber $numbers,
        private PurchaseWorkflow $workflow,
        private FinancialClearanceGuard $clearance,
        private PermissionResolver $permissions,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{product_id?: ?int, free_text?: ?string, quantity: float|string}>  $lines
     */
    public function create(User $user, array $data, array $lines): MaterialRequest
    {
        if (empty($data['warehouse_id']) && empty($data['installation_id'])) {
            $data['warehouse_id'] = $this->defaultWarehouse()?->id
                ?? throw ValidationException::withMessages(['warehouse_id' => __('Select the warehouse that needs the material.')]);
        }
        $request = DB::transaction(function () use ($user, $data, $lines): MaterialRequest {
            $request = MaterialRequest::create([...$data, 'urgency' => $data['urgency'] ?? 'normal', 'user_id' => $user->id, 'status' => 'pending']);
            $request->lines()->createMany($lines);

            return $request;
        });
        $reviewers = User::query()->with(['permissionProfile.permissions', 'permissionOverrides'])->whereKeyNot($user->id)->get()
            ->filter(fn (User $candidate) => $this->permissions->allows($candidate, 'manage-purchases') || $this->permissions->allows($candidate, 'manage-catalog'));
        Notification::send($reviewers, new MaterialRequestNotification($request, 'submitted'));

        return $request;
    }

    /** Cancela una solicitud pendiente. Repetirlo sobre una ya cancelada no es un error. */
    public function cancel(MaterialRequest $request): MaterialRequest
    {
        return DB::transaction(function () use ($request): MaterialRequest {
            $locked = MaterialRequest::lockForUpdate()->findOrFail($request->id);
            if ($locked->status !== 'cancelled') {
                $this->assertPending($locked);
                $locked->update(['status' => 'cancelled']);
            }

            return $locked;
        });
    }

    /** Quita una línea antes de que la oficina decida. Sin líneas, la solicitud se cancela y conserva la última. */
    public function cancelLine(MaterialRequest $request, MaterialRequestLine $line): MaterialRequest
    {
        return DB::transaction(function () use ($request, $line): MaterialRequest {
            $locked = MaterialRequest::lockForUpdate()->findOrFail($request->id);
            $this->assertPending($locked);
            if ($locked->lines()->whereKeyNot($line->id)->exists()) {
                $locked->lines()->findOrFail($line->id)->delete();
                $locked->touch();
            } else {
                $locked->update(['status' => 'cancelled']);
            }

            return $locked;
        });
    }

    public function reject(MaterialRequest $request, User $reviewer, string $reason): MaterialRequest
    {
        $rejected = DB::transaction(function () use ($request, $reviewer, $reason): MaterialRequest {
            $locked = MaterialRequest::lockForUpdate()->findOrFail($request->id);
            $this->assertPending($locked);
            $locked->lines()->update(['decision' => 'reject', 'approved_quantity' => 0]);
            $locked->update(['status' => 'rejected', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'decision_notes' => $reason]);

            return $locked;
        });
        $this->notifyRequester($rejected, $reviewer, 'rejected');

        return $rejected;
    }

    /**
     * Decide todas las líneas de una vez: o se aplica la decisión completa o no cambia nada.
     *
     * @param  list<array{line_id: int, decision: string, quantity?: float|string|null, product_id?: ?int, warehouse_id?: ?int, supplier_id?: ?int, serials?: ?string}>  $decisions
     */
    public function approve(MaterialRequest $request, User $reviewer, array $decisions, ?string $notes = null): MaterialRequest
    {
        $approved = DB::transaction(function () use ($request, $reviewer, $decisions, $notes): MaterialRequest {
            $locked = MaterialRequest::lockForUpdate()->with(['lines', 'installation'])->findOrFail($request->id);
            $this->assertPending($locked);
            $decisions = collect($decisions)->keyBy('line_id');
            if ($decisions->keys()->sort()->values()->all() !== $locked->lines->pluck('id')->sort()->values()->all()) {
                throw ValidationException::withMessages(['lines' => __('Decide every line of the request.')]);
            }
            $purchases = collect();
            foreach ($locked->lines as $line) {
                $decision = $decisions[$line->id];
                if ($decision['decision'] === 'reject') {
                    $line->update(['decision' => 'reject', 'approved_quantity' => 0]);

                    continue;
                }
                $product = $this->product($line, $decision);
                $quantity = $this->quantity($line, $product, $decision);
                $line->update(['product_id' => $product->id, 'decision' => $decision['decision'], 'approved_quantity' => $quantity]);
                if ($decision['decision'] === 'stock') {
                    $line->update(['fulfilled_quantity' => $quantity, 'stock_movement_id' => $this->serve($locked, $line, $quantity, $decision, $reviewer)]);
                } else {
                    $purchases->push(['line' => $line, 'product' => $product, 'quantity' => $quantity, ...$this->source($product, $decision['supplier_id'] ?? null)]);
                }
            }
            if ($locked->lines->every(fn (MaterialRequestLine $line) => $line->decision === 'reject') && blank($notes)) {
                throw ValidationException::withMessages(['decision_notes' => __('Explain why the request is rejected.')]);
            }
            $this->purchase($locked, $purchases, $reviewer);
            $locked->update(['reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'decision_notes' => $notes]);
            $this->refreshStatus($locked);

            return $locked;
        });
        $this->notifyRequester($approved, $reviewer, $approved->status === 'rejected' ? 'rejected' : 'approved');

        return $approved;
    }

    /**
     * Anota en las solicitudes lo recibido de un pedido. Debe llamarse dentro de la transacción de la recepción.
     *
     * @param  Collection<int, float>  $received  cantidad aceptada por producto
     * @return Collection<int, MaterialRequest> solicitudes que han avanzado
     */
    public function recordArrival(PurchaseDocument $order, Collection $received): Collection
    {
        $lines = MaterialRequestLine::whereIn('purchase_document_id', array_filter([$order->id, $order->source_document_id]))
            ->whereIn('product_id', $received->keys())->whereColumn('fulfilled_quantity', '<', 'approved_quantity')
            ->orderBy('id')->lockForUpdate()->get();
        $changed = collect();
        foreach ($lines as $line) {
            $quantity = min((float) $received[$line->product_id], (float) $line->approved_quantity - (float) $line->fulfilled_quantity);
            if ($quantity <= 0) {
                continue;
            }
            $line->update(['fulfilled_quantity' => round((float) $line->fulfilled_quantity + $quantity, 3)]);
            $received[$line->product_id] = round((float) $received[$line->product_id] - $quantity, 3);
            $changed->push($line->material_request_id);
        }

        return MaterialRequest::whereIn('id', $changed->unique())->get()->each($this->refreshStatus(...));
    }

    /** @param  Collection<int, MaterialRequest>  $requests */
    public function notifyArrival(Collection $requests, User $receiver): void
    {
        $requests->each(fn (MaterialRequest $request) => $this->notifyRequester($request, $receiver, 'arrived'));
    }

    private function assertPending(MaterialRequest $request): void
    {
        abort_unless($request->status === 'pending', 422, __('This material request has already been reviewed or cancelled.'));
    }

    private function refreshStatus(MaterialRequest $request): void
    {
        $lines = $request->lines()->where('decision', '!=', 'reject')->get();
        $request->update(['status' => match (true) {
            $lines->isEmpty() => 'rejected',
            $lines->every(fn ($line) => (float) $line->fulfilled_quantity >= (float) $line->approved_quantity) => 'fulfilled',
            $lines->contains(fn ($line) => (float) $line->fulfilled_quantity > 0) => 'partially_fulfilled',
            default => 'approved',
        }]);
    }

    /** @param  array<string, mixed>  $decision */
    private function product(MaterialRequestLine $line, array $decision): Product
    {
        return Product::where('track_stock', true)->where('is_active', true)->find($line->product_id ?? $decision['product_id'] ?? null)
            ?? throw ValidationException::withMessages(['lines' => __('Choose a catalog product for «:text» or reject that line.', ['text' => $line->free_text ?? $line->product?->name])]);
    }

    /** @param  array<string, mixed>  $decision */
    private function quantity(MaterialRequestLine $line, Product $product, array $decision): float
    {
        $quantity = round((float) ($decision['quantity'] ?? $line->quantity), 3);
        if ($quantity <= 0 || $quantity > (float) $line->quantity) {
            throw ValidationException::withMessages(['lines' => __('The approved quantity must be between zero and the requested quantity.')]);
        }
        if ($product->track_serials && floor($quantity) !== $quantity) {
            throw ValidationException::withMessages(['lines' => __('Serialized products must use whole quantities.')]);
        }

        return $quantity;
    }

    /**
     * Lleva el material a su destino y, si es para una instalación, se lo reserva allí.
     *
     * @param  array<string, mixed>  $decision
     */
    private function serve(MaterialRequest $request, MaterialRequestLine $line, float $quantity, array $decision, User $reviewer): ?int
    {
        $source = Warehouse::where('is_usable', true)->where('is_active', true)->find($decision['warehouse_id'] ?? null)
            ?? throw ValidationException::withMessages(['lines' => __('Select the warehouse the material comes from.')]);
        $moves = $request->warehouse_id !== null && $request->warehouse_id !== $source->id;
        if (! $moves && ! $request->installation_id) {
            throw ValidationException::withMessages(['lines' => __('The material is already in the requested warehouse. Choose another source or buy it.')]);
        }
        $movement = $moves ? $this->ledger->post([
            'type' => 'transfer',
            'operation_key' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'material-request-line-'.$line->id)->toString(),
            'source_warehouse_id' => $source->id,
            'destination_warehouse_id' => $request->warehouse_id,
            'installation_id' => $request->installation_id,
            'work_order_id' => $request->work_order_id,
            'reference' => __('Material request #:id', ['id' => $request->id]),
            'lines' => [['product_id' => $line->product_id, 'quantity' => $quantity, 'serials' => $decision['serials'] ?? null]],
        ], $reviewer->id) : null;
        if ($request->installation_id) {
            $this->reservations->reserve([
                'installation_id' => $request->installation_id,
                'work_order_id' => $request->work_order_id,
                'warehouse_id' => $moves ? $request->warehouse_id : $source->id,
                'product_id' => $line->product_id,
                'quantity' => $quantity,
            ]);
        }

        return $movement?->id;
    }

    /** @return array{supplier_id: int, price: float, lead_time: int} */
    private function source(Product $product, ?int $supplierId): array
    {
        $catalog = SupplierProduct::where('product_id', $product->id)->where('is_active', true)
            ->whereHas('supplier', fn ($query) => $query->where('is_active', true))
            ->when($supplierId, fn ($query) => $query->where('supplier_id', $supplierId))
            ->orderByDesc('is_preferred')->orderBy('last_unit_price')->orderBy('id')->first();
        $supplierId ??= $catalog?->supplier_id;
        if (! $supplierId || ! Supplier::whereKey($supplierId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['lines' => __('Select an active supplier for :product.', ['product' => $product->name])]);
        }

        return ['supplier_id' => $supplierId, 'price' => (float) ($catalog?->last_unit_price ?: $product->cost_price), 'lead_time' => (int) $catalog?->lead_time_days];
    }

    /**
     * Crea un borrador de petición de compra por proveedor. El envío y el pedido siguen su circuito habitual.
     *
     * @param  Collection<int, array<string, mixed>>  $purchases
     */
    private function purchase(MaterialRequest $request, Collection $purchases, User $reviewer): void
    {
        if ($purchases->isEmpty()) {
            return;
        }
        if ($request->installation_id) {
            $this->clearance->assertAllows(Installation::findOrFail($request->installation_id), 'procure');
        }
        $purchases->pluck('product')->each->loadMissing('taxRate:id,rate');
        foreach ($purchases->groupBy('supplier_id') as $supplierId => $rows) {
            $lines = $rows->values()->map(function (array $row, int $index): array {
                $base = round($row['quantity'] * $row['price'], 2);
                $rate = (float) ($row['product']->taxRate?->rate ?? 0);
                $tax = round($base * $rate / 100, 2);

                return ['product_id' => $row['product']->id, 'position' => $index + 1, 'description' => $row['product']->name, 'quantity' => $row['quantity'], 'unit_price' => $row['price'], 'estimated_unit_price' => $row['price'], 'discount_percent' => 0, 'tax_percent' => $rate, 'subtotal' => $base, 'tax_amount' => $tax, 'total' => $base + $tax];
            });
            $issued = $this->numbers->next('purchase_rfq', now());
            $leadTime = (int) $rows->max('lead_time');
            $document = PurchaseDocument::create([
                'type' => 'purchase_rfq',
                'supplier_id' => $supplierId,
                'destination_warehouse_id' => $request->warehouse_id ?? $this->defaultWarehouse()?->id,
                'installation_id' => $request->installation_id,
                'work_order_id' => $request->work_order_id,
                'document_series_id' => $issued['series']->id,
                'created_by' => $reviewer->id,
                'number' => $issued['number'],
                'status' => 'draft',
                'issue_date' => today(),
                'expected_delivery_date' => $leadTime > 0 ? today()->addDays($leadTime) : null,
                'subtotal' => round($lines->sum('subtotal'), 2),
                'tax_amount' => round($lines->sum('tax_amount'), 2),
                'shipping_cost' => 0,
                'amount' => round($lines->sum('total'), 2),
                'notes' => __('Material request #:id', ['id' => $request->id]),
            ]);
            $document->lines()->createMany($lines->all());
            $this->workflow->record($document, 'created_from_material_request', $reviewer->id, null, 'draft', ['material_request' => $request->id]);
            $rows->each(fn (array $row) => $row['line']->update(['purchase_document_id' => $document->id]));
        }
    }

    private function defaultWarehouse(): ?Warehouse
    {
        return Warehouse::where('is_usable', true)->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first();
    }

    private function notifyRequester(MaterialRequest $request, User $actor, string $event): void
    {
        if ($request->user_id !== $actor->id) {
            $request->user->notify(new MaterialRequestNotification($request, $event));
        }
    }
}
