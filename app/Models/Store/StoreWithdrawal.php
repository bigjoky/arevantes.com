<?php

namespace App\Models\Store;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Lunar\Models\Order;

/** Declaración de desistimiento enviada desde la tienda (art. 106 bis TRLGDCU). */
class StoreWithdrawal extends Model
{
    protected $fillable = ['lunar_order_id', 'reference', 'name', 'email', 'scope', 'items', 'submitted_at', 'acknowledged_at', 'resolved_at', 'resolved_by', 'resolution'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function lunarOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'lunar_order_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isFull(): bool
    {
        return $this->scope === 'full';
    }

    /** Fecha y hora de presentación tal como constan en el acuse. */
    public function submittedLabel(): string
    {
        return $this->submitted_at->timezone('Europe/Madrid')->format('d/m/Y H:i:s').' (hora peninsular española)';
    }

    /**
     * Contenido de la declaración, igual en pantalla, en el correo y en el justificante.
     *
     * @return list<array{label: string, value: string}>
     */
    public function statement(): array
    {
        return array_values(array_filter([
            ['label' => 'Declaración', 'value' => $this->isFull() ? 'Desisto del contrato de compra de todo el pedido.' : 'Desisto del contrato de compra de los artículos indicados.'],
            ['label' => 'Pedido', 'value' => $this->reference],
            $this->isFull() ? null : ['label' => 'Artículos', 'value' => (string) $this->items],
            ['label' => 'Nombre', 'value' => $this->name],
            ['label' => 'Correo para la confirmación', 'value' => $this->email],
            ['label' => 'Fecha y hora de presentación', 'value' => $this->submittedLabel()],
        ]));
    }
}
