<?php

namespace App\Models\Store;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Lunar\Models\Customer;

/** Cuenta de comprador de la tienda online (guard `store`), sin acceso a Arevantes. */
class StoreBuyer extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['customer_type', 'name', 'company_name', 'tax_identifier', 'email', 'phone', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'business_notified_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'lunar_customer_id');
    }

    /**
     * Acceso de empresa concedido: el personal mete al cliente de Lunar en el grupo
     * «Empresas» desde el panel. Solo entonces ve precios sin IVA y las tarifas y
     * descuentos de ese grupo.
     */
    public function isBusiness(): bool
    {
        return (bool) $this->customer?->customerGroups->contains('handle', 'business');
    }

    /** Pidió cuenta de empresa al registrarse y aún no se le ha concedido. */
    public function businessPending(): bool
    {
        return $this->customer_type === 'business' && ! $this->isBusiness();
    }
}
