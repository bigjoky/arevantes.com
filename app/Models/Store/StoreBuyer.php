<?php

namespace App\Models\Store;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Lunar\Models\Customer;

/** Cuenta de comprador de la tienda online (guard `store`), sin acceso a Arevantes. */
class StoreBuyer extends Authenticatable
{
    protected $fillable = ['customer_type', 'name', 'company_name', 'tax_identifier', 'email', 'phone', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'lunar_customer_id');
    }

    public function isBusiness(): bool
    {
        return $this->customer_type === 'business';
    }
}
