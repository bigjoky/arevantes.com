<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\SerialNumberEvent;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockCountPlan;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\StockCountNotification;
use App\Services\Security\PermissionResolver;
use App\Services\Supply\SupplyNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * Recuentos cortos y ciegos. Cada producto se compara con el libro a la hora en que se contó,
 * y la oficina aplica la diferencia. Los errores de envío nunca dicen lo esperado.
 */
class StockCounts
{
    public const MAX_PRODUCTS = 200;

    /** Margen para relojes de móvil algo desajustados. */
    private const CLOCK_MARGIN_MINUTES = 5;

    public function __construct(
        private StockCountSchedule $schedule,
        private StockLedger $ledger,
        private SupplyNumber $numbers,
        private PermissionResolver $permissions,
    ) {}

    /** Crea las listas que tocan. Repetirlo no duplica: solo hay un recuento programado abierto por almacén. @return Collection<int, StockCount> */
    public function prepare(): Collection
    {
        return StockCountPlan::where('is_active', true)->whereHas('warehouse', fn ($query) => $query->where('is_active', true))->orderBy('id')->pluck('id')
            ->map(function (int $planId): ?StockCount {
                $count = DB::transaction(function () use ($planId): ?StockCount {
                    $plan = StockCountPlan::findOrFail($planId);
                    Warehouse::whereKey($plan->warehouse_id)->lockForUpdate()->firstOrFail();
                    if (StockCount::where('warehouse_id', $plan->warehouse_id)->where('origin', 'scheduled')->whereIn('status', StockCount::OPEN)->exists()) {
                        return null;
                    }
                    $products = $this->schedule->due($plan)->pluck('product_id')->diff($this->schedule->busy($plan->warehouse_id))->take($plan->max_products);

                    return $products->isEmpty() ? null : $this->create($plan->warehouse, $products, [
                        'origin' => 'scheduled',
                        'assigned_user_id' => $plan->counter()?->id,
                        'due_on' => today()->addDays($plan->days_to_complete),
                    ]);
                });
                if ($count) {
                    $count->assignee
                        ? $count->assignee->notify(new StockCountNotification($count, 'assigned'))
                        : Notification::send($this->reviewers(), new StockCountNotification($count, 'unassigned'));
                }

                return $count;
            })->filter()->values();
    }

    /** Recuento por iniciativa propia. Sin productos, todo lo que hay y no se está contando ya. @param  list<int>|null  $productIds */
    public function start(User $user, Warehouse $warehouse, ?array $productIds): StockCount
    {
        abort_unless($warehouse->is_active, 422, __('Select an active warehouse.'));

        return DB::transaction(function () use ($user, $warehouse, $productIds): StockCount {
            Warehouse::whereKey($warehouse->id)->lockForUpdate()->firstOrFail();
            $busy = $this->schedule->busy($warehouse->id);
            if ($productIds !== null && ($taken = collect($productIds)->intersect($busy))->isNotEmpty()) {
                throw ValidationException::withMessages(['product_ids' => __(':product is already in another open stock count of this warehouse.', ['product' => Product::find($taken->first())->name])]);
            }
            $products = $productIds !== null ? collect($productIds) : $this->schedule->products($warehouse, activeOnly: false)->pluck('product_id')->diff($busy)->take(self::MAX_PRODUCTS);
            if ($products->isEmpty()) {
                throw ValidationException::withMessages(['warehouse_id' => __('There is nothing left to count in this warehouse.')]);
            }

            return $this->create($warehouse, $products, ['origin' => 'manual', 'assigned_user_id' => $user->id, 'created_by' => $user->id]);
        });
    }

    public function canCount(User $user, StockCount $count): bool
    {
        return in_array($count->status, ['pending', 'recount'], true)
            && ($count->assigned_user_id === $user->id || $count->warehouse->isVanOf($user) || Gate::forUser($user)->allows('manage-catalog'));
    }

    /** @param  list<array{product_id: int, quantity: int|float|string, serials?: list<string>|null, counted_at: string}>  $lines */
    public function submit(StockCount $count, User $user, array $lines, ?string $notes): StockCount
    {
        $count = DB::transaction(function () use ($count, $user, $lines, $notes): StockCount {
            $locked = $this->lock($count);
            if (! in_array($locked->status, ['pending', 'recount'], true)) {
                throw ValidationException::withMessages(['status' => __('This stock count can no longer be sent.')]);
            }
            $existing = $locked->lines()->with('product')->get()->keyBy('product_id');
            $missing = $existing->where('needs_count', true)->reject(fn (StockCountLine $line) => in_array($line->product_id, array_column($lines, 'product_id'), false))->first();
            if ($missing) {
                throw ValidationException::withMessages(['lines' => __('Count :product before sending.', ['product' => $missing->product->name])]);
            }
            $busy = $this->schedule->busy($locked->warehouse_id, $locked->id);
            $products = Product::whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
            $seen = [];
            foreach ($lines as $index => $input) {
                $product = $products[$input['product_id']];
                if (! $existing->has($product->id) && $busy->contains($product->id)) {
                    throw ValidationException::withMessages(["lines.{$index}.product_id" => __(':product is already in another open stock count of this warehouse.', ['product' => $product->name])]);
                }
                $countedAt = $this->countedAt($input['counted_at'], $locked, $index);
                $serials = $this->serials($product, $input, $index, $seen);
                $line = $existing[$product->id] ?? $locked->lines()->make(['product_id' => $product->id]);
                $line->fill([
                    'counted_at' => $countedAt,
                    'counted_quantity' => round((float) $input['quantity'], 3),
                    'counted_serials' => $serials,
                    'unit_cost' => $product->cost_price,
                    ...$this->compare($locked->warehouse_id, $product, $countedAt, round((float) $input['quantity'], 3), $serials),
                ])->save();
            }
            $differences = $locked->lines()->where('discrepancy_count', '>', 0)->exists();
            $repeat = $differences && $locked->submissions === 0;
            // El primer envío con diferencias se repasa, sin decir cuánto falta o sobra.
            $locked->lines()->update(['needs_count' => false]);
            if ($repeat) {
                $locked->lines()->where('discrepancy_count', '>', 0)->update(['needs_count' => true]);
            }
            $locked->update([
                'status' => $repeat ? 'recount' : ($differences ? 'review' : 'posted'),
                'submissions' => $locked->submissions + 1,
                'submitted_by' => $user->id,
                'submitted_at' => now(),
                'posted_at' => $differences ? null : now(),
                'notes' => $notes ?? $locked->notes,
            ]);

            return $locked;
        });
        if ($count->status === 'review') {
            Notification::send($this->reviewers()->where('id', '!=', $user->id), new StockCountNotification($count, 'review'));
        }

        return $count;
    }

    /** Publica la diferencia de cada producto, aunque haya habido movimientos normales después de contar. */
    public function approve(StockCount $count, User $reviewer, ?string $notes): StockCount
    {
        $count = DB::transaction(function () use ($count, $reviewer, $notes): StockCount {
            $locked = $this->lockForReview($count);
            $lines = $locked->lines()->with('product')->where('discrepancy_count', '>', 0)->orderBy('id')->get();
            $errors = $lines->map(fn (StockCountLine $line) => $this->blocker($locked, $line))->filter()->values()->all();
            if ($errors) {
                throw ValidationException::withMessages(['lines' => $errors]);
            }
            $movement = $this->ledger->post([
                'type' => 'adjustment',
                'operation_key' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'stock-count-'.$locked->id)->toString(),
                'warehouse_id' => $locked->warehouse_id,
                'reference' => $locked->number,
                'notes' => __('Physical stock count adjustment'),
                'lines' => $lines->flatMap(fn (StockCountLine $line) => $this->adjustments($line))->all(),
            ], $reviewer->id);
            $locked->update(['status' => 'posted', 'stock_movement_id' => $movement->id, 'posted_by' => $reviewer->id, 'posted_at' => now(), 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_notes' => $notes ?? $locked->review_notes]);

            return $locked;
        });
        $this->notifyCounter($count->submitter, $count, $reviewer, 'confirmed');

        return $count;
    }

    /** @param  list<int>  $productIds */
    public function recount(StockCount $count, User $reviewer, array $productIds, string $notes): StockCount
    {
        $count = DB::transaction(function () use ($count, $reviewer, $productIds, $notes): StockCount {
            $locked = $this->lockForReview($count);
            if ($locked->lines()->whereIn('product_id', $productIds)->count() !== count($productIds)) {
                throw ValidationException::withMessages(['product_ids' => __('The count contains products outside this session.')]);
            }
            $locked->lines()->whereIn('product_id', $productIds)->update(['needs_count' => true]);
            $locked->update(['status' => 'recount', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_notes' => $notes]);

            return $locked;
        });
        $this->notifyCounter($count->assignee ?? $count->submitter, $count, $reviewer, 'recount');

        return $count;
    }

    public function cancel(StockCount $count): void
    {
        DB::transaction(function () use ($count): void {
            $locked = $this->lock($count);
            abort_unless(in_array($locked->status, StockCount::OPEN, true), 422, __('This stock count is already closed.'));
            $locked->update(['status' => 'cancelled']);
        });
    }

    /** @return Collection<int, User> */
    public function reviewers(): Collection
    {
        return User::query()->with(['permissionProfile.permissions', 'permissionOverrides'])->get()->filter(fn (User $user) => $this->permissions->allows($user, 'manage-catalog'))->values();
    }

    /** @param  Collection<int, int>  $productIds @param  array<string, mixed>  $attributes */
    private function create(Warehouse $warehouse, Collection $productIds, array $attributes): StockCount
    {
        $period = now()->format('Ym');
        $count = StockCount::create([
            ...$attributes,
            'warehouse_id' => $warehouse->id,
            'number' => $this->numbers->next("stock_count:CTRL:{$period}", "CTRL-{$period}-", 'stock_counts'),
            'mode' => 'mixed',
            'status' => 'pending',
            'started_at' => now(),
        ]);
        $count->lines()->createMany($productIds->map(fn (int $id) => ['product_id' => $id, 'needs_count' => true])->values()->all());

        return $count;
    }

    /** Siempre el almacén antes que el recuento, como el libro de existencias. */
    private function lock(StockCount $count): StockCount
    {
        Warehouse::whereKey($count->warehouse_id)->lockForUpdate()->firstOrFail();

        return StockCount::whereNotNull('origin')->lockForUpdate()->findOrFail($count->id);
    }

    private function lockForReview(StockCount $count): StockCount
    {
        $locked = $this->lock($count);
        if ($locked->status !== 'review') {
            throw ValidationException::withMessages(['status' => __('This stock count is not waiting for review.')]);
        }

        return $locked;
    }

    private function countedAt(string $value, StockCount $count, int $index): CarbonImmutable
    {
        $at = CarbonImmutable::parse($value)->setTimezone(config('app.timezone'));
        if ($at->gt(now()->addMinutes(self::CLOCK_MARGIN_MINUTES)) || $at->lt($count->created_at->copy()->subMinutes(self::CLOCK_MARGIN_MINUTES))) {
            throw ValidationException::withMessages(["lines.{$index}.counted_at" => __('The counting time is not valid. Check the clock of your phone.')]);
        }

        return $at->min(now());
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, true>  $seen
     * @return list<string>|null
     */
    private function serials(Product $product, array $input, int $index, array &$seen): ?array
    {
        $serials = array_values(array_filter(array_map('trim', $input['serials'] ?? []), fn (string $serial) => $serial !== ''));
        $fail = fn (string $message) => throw ValidationException::withMessages(["lines.{$index}.serials" => $message]);
        if (! $product->track_serials) {
            return $serials === [] ? null : $fail(__(':product does not use serial numbers.', ['product' => $product->name]));
        }
        if (abs((float) $input['quantity'] - count($serials)) > 0.0005) {
            $fail(__('Provide one serial number per unit for :product.', ['product' => $product->name]));
        }
        foreach ($serials as $serial) {
            if (isset($seen[$serial])) {
                $fail(__('Each serial number may only appear once in an audit.'));
            }
            $seen[$serial] = true;
        }

        return $serials;
    }

    /** @param  list<string>|null  $serials @return array<string, mixed> */
    private function compare(int $warehouseId, Product $product, CarbonImmutable $at, float $counted, ?array $serials): array
    {
        if ($serials !== null) {
            $expected = $this->serialsAt($warehouseId, $product->id, $at);
            $missing = array_values(array_diff($expected, $serials));
            $unexpected = array_values(array_diff($serials, $expected));

            return ['system_quantity' => count($expected), 'difference_quantity' => count($serials) - count($expected), 'snapshot_serials' => $expected, 'missing_serials' => $missing, 'unexpected_serials' => $unexpected, 'discrepancy_count' => count($missing) + count($unexpected)];
        }
        $expected = round((float) StockMovementLine::where('warehouse_id', $warehouseId)->where('product_id', $product->id)
            ->whereHas('movement', fn ($query) => $query->where('posted_at', '<=', $at))->sum('quantity'), 3);
        $difference = round($counted - $expected, 3);

        return ['system_quantity' => $expected, 'difference_quantity' => $difference, 'discrepancy_count' => abs($difference) > 0.0005 ? 1 : 0];
    }

    /** Las series de ahora, deshaciendo los movimientos posteriores a la cuenta. @return list<string> */
    private function serialsAt(int $warehouseId, int $productId, CarbonImmutable $at): array
    {
        $present = SerialNumber::where('product_id', $productId)->where('warehouse_id', $warehouseId)->where('status', 'available')->pluck('serial_number', 'id')->all();
        $later = SerialNumberEvent::with('serialNumber:id,serial_number')->where('occurred_at', '>', $at)
            ->where(fn ($query) => $query->where('from_warehouse_id', $warehouseId)->orWhere('to_warehouse_id', $warehouseId))
            ->whereHas('serialNumber', fn ($query) => $query->where('product_id', $productId))->orderByDesc('id')->get();
        foreach ($later as $event) {
            if ($event->from_warehouse_id === $warehouseId) {
                $present[$event->serial_number_id] = $event->serialNumber->serial_number;
            } else {
                unset($present[$event->serial_number_id]);
            }
        }
        sort($present, SORT_STRING);

        return $present;
    }

    /** Por qué no se puede aplicar la diferencia de esta línea, o null. */
    private function blocker(StockCount $count, StockCountLine $line): ?string
    {
        $product = ['product' => $line->product->name];
        if ($line->counted_serials !== null) {
            $serials = SerialNumber::whereIn('serial_number', [...$line->missing_serials, ...$line->unexpected_serials])->get()->keyBy('serial_number');
            foreach ($line->missing_serials as $serial) {
                $item = $serials[$serial] ?? null;
                if (! $item || $item->warehouse_id !== $count->warehouse_id || $item->status !== 'available') {
                    return __(':product: serial number :serial has already left this warehouse. Ask for it to be counted again.', [...$product, 'serial' => $serial]);
                }
            }
            foreach ($line->unexpected_serials as $serial) {
                $item = $serials[$serial] ?? null;
                if ($item && ($item->product_id !== $line->product_id || $item->status !== 'missing')) {
                    return __(':product: serial number :serial is registered elsewhere. Transfer it or ask for it to be counted again.', [...$product, 'serial' => $serial]);
                }
            }
        } elseif (StockMovementLine::where('warehouse_id', $count->warehouse_id)->where('product_id', $line->product_id)
            ->whereHas('movement', fn ($query) => $query->whereIn('type', ['adjustment', 'quarantine', 'quarantine_release', 'write_off'])->where('posted_at', '>', $line->counted_at))->exists()) {
            // Una merma, que sale a cuarentena al registrarla, u otro recuento posterior ya pudo corregir esta misma diferencia.
            return __('The stock of :product was corrected after it was counted. Ask for it to be counted again.', $product);
        }
        if ((float) $line->difference_quantity >= 0) {
            return null;
        }
        $left = (float) StockMovementLine::where('warehouse_id', $count->warehouse_id)->where('product_id', $line->product_id)->sum('quantity') + (float) $line->difference_quantity;
        $reserved = (float) StockReservation::where('warehouse_id', $count->warehouse_id)->where('product_id', $line->product_id)->where('status', 'active')->sum(DB::raw('quantity - consumed_quantity'));

        return match (true) {
            $left < -0.0005 => __('There is not enough stock of :product left to apply the difference.', $product),
            $left - $reserved < -0.0005 => __('Release reservations of :product before confirming: there would not be enough left.', $product),
            default => null,
        };
    }

    /** @return list<array<string, mixed>> */
    private function adjustments(StockCountLine $line): array
    {
        $base = ['product_id' => $line->product_id, 'unit_cost' => $line->unit_cost];
        if ($line->counted_serials === null) {
            return [[...$base, 'quantity' => (float) $line->difference_quantity]];
        }

        // Primero lo que aparece, para que el saldo no baje de lo reservado entre medias.
        return array_values(array_filter([
            $line->unexpected_serials ? [...$base, 'quantity' => count($line->unexpected_serials), 'serials' => implode("\n", $line->unexpected_serials)] : null,
            $line->missing_serials ? [...$base, 'quantity' => -count($line->missing_serials), 'serials' => implode("\n", $line->missing_serials)] : null,
        ]));
    }

    private function notifyCounter(?User $counter, StockCount $count, User $reviewer, string $event): void
    {
        if ($counter && $counter->id !== $reviewer->id) {
            $counter->notify(new StockCountNotification($count, $event));
        }
    }
}
