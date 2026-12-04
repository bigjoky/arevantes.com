<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One declared-party record of a filed 347, as its receipt shows it. Append-only, like the filing it belongs to. */
class Filed347Record extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'filed_declared_party_records';

    protected $fillable = ['filed_tax_declaration_id', 'declared_tax_id', 'representative_tax_id', 'name', 'province_code',
        'country_code', 'operation_key', 'lease_premises', 'cash_basis', 'reverse_charge', 'customs_deposit', 'annual_amount',
        'q1_amount', 'q2_amount', 'q3_amount', 'q4_amount', 'cash_amount', 'cash_year', 'property_transfer_amount', 'cash_basis_amount'];

    protected function casts(): array
    {
        return ['lease_premises' => 'boolean', 'cash_basis' => 'boolean', 'reverse_charge' => 'boolean', 'customs_deposit' => 'boolean',
            'annual_amount' => 'decimal:2', 'q1_amount' => 'decimal:2', 'q2_amount' => 'decimal:2', 'q3_amount' => 'decimal:2',
            'q4_amount' => 'decimal:2', 'cash_amount' => 'decimal:2', 'cash_year' => 'integer', 'property_transfer_amount' => 'decimal:2',
            'cash_basis_amount' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Filed 347 records are append-only.'));
        static::deleting(fn () => throw new \LogicException('Filed 347 records are append-only.'));
    }

    public function filing(): BelongsTo
    {
        return $this->belongsTo(FiledTaxDeclaration::class, 'filed_tax_declaration_id');
    }
}
