<?php

namespace App\Services\Store;

use App\Models\Store\StoreBuyer;
use App\Models\Store\StoreWithdrawal;
use App\Models\User;
use App\Notifications\Store\StoreWithdrawalReceived;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Lunar\Models\Order;

/**
 * Función de desistimiento de la tienda. Toda declaración se guarda, aunque no se
 * reconozca el pedido o parezca fuera de plazo: la valora el personal, nunca el
 * formulario. Devolver el dinero sigue siendo una acción aparte y expresa.
 */
class StoreWithdrawals
{
    /**
     * Días tras la salida del almacén en que «Mi cuenta» ofrece desistir: los 14 del
     * plazo más los 30 que puede tardar la entrega, porque la fecha en que el
     * comprador recibe el envío no consta. El formulario público no caduca.
     */
    private const OFFERED_DAYS = 44;

    public function __construct(private StoreStaffAlerts $alerts) {}

    /** @param  array{reference: string, name: string, email: string, scope: string, items?: ?string}  $data */
    public function submit(array $data, ?StoreBuyer $buyer = null): StoreWithdrawal
    {
        $attributes = [
            'reference' => trim($data['reference']), 'name' => trim($data['name']), 'email' => mb_strtolower(trim($data['email'])),
            'scope' => $data['scope'], 'items' => $data['scope'] === 'partial' ? trim((string) ($data['items'] ?? '')) : null,
        ];
        // Doble pulsación o recarga: la misma declaración no se registra dos veces.
        $existing = StoreWithdrawal::query()->where($attributes)->where('submitted_at', '>=', now()->subMinutes(10))->latest('id')->first();
        if ($existing) {
            return $existing;
        }
        $withdrawal = StoreWithdrawal::create([...$attributes, 'lunar_order_id' => $this->match($attributes['reference'], $attributes['email'], $buyer)?->id, 'submitted_at' => now()]);
        if (config('automation.approved.store_customer_mail')) {
            Notification::route('mail', $withdrawal->email)->notify(new StoreWithdrawalReceived($withdrawal->id));
            $withdrawal->update(['acknowledged_at' => now()]);
        }
        $this->alerts->send('withdrawal', ['reference' => $withdrawal->reference]);

        return $withdrawal;
    }

    /** El pedido, solo si el correo es el de la compra o es del comprador que ha entrado. */
    private function match(string $reference, string $email, ?StoreBuyer $buyer): ?Order
    {
        $order = Order::query()->whereNotNull('placed_at')->where('reference', $reference)->first();
        if (! $order) {
            return null;
        }
        $own = $buyer?->lunar_customer_id && (int) $order->customer_id === (int) $buyer->lunar_customer_id;

        return $own || mb_strtolower((string) data_get($order->meta, 'checkout.email')) === $email ? $order : null;
    }

    /**
     * Lo que «Mi cuenta» enseña en un pedido: si ofrece desistir y lo ya presentado.
     *
     * @return array{available: bool, submitted: list<array{full: bool, submitted_at: string}>}
     */
    public function forBuyer(Order $order): array
    {
        $submitted = StoreWithdrawal::query()->where('lunar_order_id', $order->id)->orderBy('id')->get();
        $dispatched = data_get($order->meta, 'dispatched_at');
        $consumer = data_get($order->meta, 'checkout.customer_type', 'retail') !== 'business';

        return [
            'available' => $consumer && $order->status !== 'refunded' && ! $submitted->contains(fn (StoreWithdrawal $row) => $row->isFull())
                && (! $dispatched || now()->lte(now()->parse($dispatched)->addDays(self::OFFERED_DAYS)->endOfDay())),
            'submitted' => $submitted->map(fn (StoreWithdrawal $row) => ['full' => $row->isFull(), 'submitted_at' => $row->submittedLabel()])->values()->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function forOrder(int $orderId): array
    {
        return StoreWithdrawal::query()->where('lunar_order_id', $orderId)->with('resolver:id,name')->latest('id')->get()
            ->map(fn (StoreWithdrawal $row) => $this->row($row))->all();
    }

    /** Sin resolver y sin pedido reconocido: hay que buscarlo a mano. @return list<array<string, mixed>> */
    public function unmatched(): array
    {
        $rows = StoreWithdrawal::query()->whereNull('lunar_order_id')->whereNull('resolved_at')->latest('id')->limit(100)->get();
        $orders = Order::query()->whereNotNull('placed_at')->whereIn('reference', $rows->pluck('reference'))->pluck('id', 'reference');

        return $rows->map(fn (StoreWithdrawal $row) => [...$this->row($row), 'order_id' => $orders->get($row->reference)])->all();
    }

    /** @return Collection<int, Collection<int, StoreWithdrawal>> */
    public function openByOrder(Collection $orderIds): Collection
    {
        return StoreWithdrawal::query()->whereIn('lunar_order_id', $orderIds)->whereNull('resolved_at')->orderBy('id')->get()->groupBy('lunar_order_id');
    }

    public function resolve(StoreWithdrawal $withdrawal, User $user, string $resolution): void
    {
        if ($withdrawal->resolved_at === null) {
            $withdrawal->update(['resolved_at' => now(), 'resolved_by' => $user->id, 'resolution' => $resolution]);
        }
    }

    /** @return array<string, mixed> */
    private function row(StoreWithdrawal $row): array
    {
        return [
            'id' => $row->id, 'reference' => $row->reference, 'name' => $row->name, 'email' => $row->email,
            'full' => $row->isFull(), 'items' => $row->items, 'submitted_at' => $row->submitted_at->toIso8601String(),
            'acknowledged' => $row->acknowledged_at !== null, 'resolved_at' => $row->resolved_at?->toIso8601String(),
            'resolved_by' => $row->resolver?->name, 'resolution' => $row->resolution,
        ];
    }
}
