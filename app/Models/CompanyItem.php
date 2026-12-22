<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Herramienta, equipo o material de uso propio de la empresa. */
class CompanyItem extends Model
{
    /** Prefijo del código interno por tipo. */
    public const KINDS = ['tool' => 'HER', 'equipment' => 'EQU', 'material' => 'MAT'];

    public const STATUSES = ['available', 'assigned', 'repair', 'consumed', 'lost', 'retired'];

    protected $fillable = ['code', 'kind', 'name', 'brand', 'model', 'serial_number', 'quantity', 'remaining_quantity', 'unit_cost', 'purchased_on', 'supplier_id', 'vendor_name', 'expense_id', 'purchase_document_id', 'warranty_until', 'status', 'holder_id', 'location', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'remaining_quantity' => 'decimal:3', 'unit_cost' => 'decimal:2', 'purchased_on' => 'date:Y-m-d', 'warranty_until' => 'date:Y-m-d'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function purchaseDocument(): BelongsTo
    {
        return $this->belongsTo(PurchaseDocument::class);
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CompanyItemEvent::class);
    }
}
