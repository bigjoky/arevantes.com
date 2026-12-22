<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxReturn extends Model
{
    protected $fillable = ['tax_type', 'year', 'quarter', 'period_from', 'period_to', 'status', 'settlement_status', 'output_vat', 'input_vat', 'result', 'result_option', 'paid_amount', 'snapshot', 'journal_entry_id', 'prepared_by', 'prepared_at', 'filing_reference', 'filed_on', 'filed_by', 'receipt_path', 'receipt_original_name', 'receipt_sha256',
        'carried_in', 'carried_applied', 'carried_out', 'declared_due', 'filed_tax_declaration_id'];

    protected function casts(): array
    {
        return ['period_from' => 'date', 'period_to' => 'date', 'output_vat' => 'decimal:2', 'input_vat' => 'decimal:2', 'result' => 'decimal:2', 'paid_amount' => 'decimal:2', 'carried_in' => 'decimal:2', 'carried_applied' => 'decimal:2', 'carried_out' => 'decimal:2', 'declared_due' => 'decimal:2', 'snapshot' => 'array', 'prepared_at' => 'datetime', 'filed_on' => 'date:Y-m-d'];
    }

    /**
     * What is paid to (or claimed from) the tax agency: the declared box 71 or, until it is filed, the result of the
     * quarter less the VAT carried in. `result` stays the quarter's own result (box 46).
     */
    public function due(): string
    {
        $due = $this->declared_due ?? BigDecimal::of((string) $this->result)->minus((string) ($this->carried_applied ?? '0'));

        return (string) BigDecimal::of((string) $due)->toScale(2);
    }

    /** The same amount for queries that never load the model. */
    public const DUE_SQL = 'coalesce(declared_due, result - carried_applied)';

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** The AEAT receipt and boxes this settlement was filed with; null for filings made before both records were joined. */
    public function filing(): BelongsTo
    {
        return $this->belongsTo(FiledTaxDeclaration::class, 'filed_tax_declaration_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(TaxReturnPayment::class)->orderByDesc('paid_on');
    }
}
