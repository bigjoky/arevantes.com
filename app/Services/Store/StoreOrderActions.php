<?php

namespace App\Services\Store;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Lunar\Models\Order;
use Lunar\Models\Transaction;

/**
 * Acciones sobre un pedido web desde Arevantes, con el mismo efecto que en el
 * panel de Lunar: cambiar su estado y devolver un cobro por la pasarela (la
 * pasarela registra la devolución y la factura rectificativa sale sola).
 */
class StoreOrderActions
{
    /** @return array<string, string> estado => rótulo, en el orden de la configuración */
    public function statuses(): array
    {
        return collect(config('lunar.orders.statuses', []))->map(fn (array $status, string $key) => (string) ($status['label'] ?? $key))->all();
    }

    public function updateStatus(Order $order, string $status): void
    {
        if (! array_key_exists($status, $this->statuses())) {
            throw ValidationException::withMessages(['status' => 'Ese estado no existe en la tienda.']);
        }
        $order->update(['status' => $status]);
    }

    /**
     * Recogida preparada: el pedido pasa a «Listo para recoger» y el comprador
     * recibe aviso (si los correos a clientes están aprobados).
     *
     * @return bool si se ha avisado por correo
     */
    public function readyForPickup(Order $order): bool
    {
        if (! StoreBuyerMail::isPickup($order)) {
            throw ValidationException::withMessages(['status' => 'Este pedido no es de recogida.']);
        }
        if ($order->status !== 'payment-received') {
            throw ValidationException::withMessages(['status' => 'Solo un pedido pagado y sin entregar puede estar listo para recoger.']);
        }
        $order->forceFill(['status' => 'ready-for-pickup', 'meta' => [...(array) ($order->meta ?? []), 'ready_for_pickup_at' => now()->toIso8601String()]])->save();

        return app(StoreBuyerMail::class)->send($order, 'ready');
    }

    /** @return Collection<int, Transaction> cobros con éxito del pedido */
    public function charges(Order $order): Collection
    {
        return $order->transactions()->where('type', 'capture')->where('success', true)->orderBy('id')->get();
    }

    /** Céntimos que aún se pueden devolver de un cobro. */
    public function refundable(Transaction $charge): int
    {
        $refunded = (int) Transaction::query()->where('parent_transaction_id', $charge->id)->where('type', 'refund')->where('success', true)->sum('amount');

        return max(0, $charge->amount->value - $refunded);
    }

    /** Devuelve parte o todo un cobro por su pasarela. */
    public function refund(Order $order, int $transactionId, int $cents, ?string $notes): void
    {
        $charge = $this->charges($order)->firstWhere('id', $transactionId);
        if (! $charge) {
            throw ValidationException::withMessages(['transaction' => 'Ese cobro no pertenece al pedido.']);
        }
        if ($cents < 1 || $cents > $this->refundable($charge)) {
            throw ValidationException::withMessages(['amount' => 'El importe supera lo que queda por devolver de ese cobro.']);
        }
        $response = $charge->refund($cents, $notes);
        if (! $response->success) {
            throw ValidationException::withMessages(['amount' => $response->message ?: 'La pasarela no aceptó la devolución.']);
        }
    }
}
