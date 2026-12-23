<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Received invoices and expenses have no internal number until their quarter is filed or their year is closed
 * (ReceivedInvoiceNumbering). Until then the column is null and `number` reads as the supplier's own reference, so
 * every list, search result and export still names the document. Use registrationNumber() for the real one.
 */
trait NumberedAtClosing
{
    public const PENDING_NUMBER = 'Pendiente de numerar #';

    /** Column holding the number the supplier printed on the document. */
    abstract public static function supplierReferenceColumn(): string;

    protected function number(): Attribute
    {
        return Attribute::get(function (?string $value, array $attributes): ?string {
            if ($value !== null) {
                return $value;
            }
            $reference = $attributes[static::supplierReferenceColumn()] ?? null;

            return filled($reference) ? 'S/ fra. '.$reference : (isset($attributes['id']) ? self::PENDING_NUMBER.$attributes['id'] : null);
        });
    }

    /** The definitive internal number; null while the period is open. */
    public function registrationNumber(): ?string
    {
        return $this->getRawOriginal('number');
    }

    /** The same reading of `number` for queries that never load the model. */
    public static function numberSql(string $table): string
    {
        $reference = $table.'.'.static::supplierReferenceColumn();

        return "coalesce($table.number, 'S/ fra. ' || nullif($reference, ''), '".self::PENDING_NUMBER."' || cast($table.id as varchar(20)))";
    }
}
