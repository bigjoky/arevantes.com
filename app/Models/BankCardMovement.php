<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankCardMovement extends Model
{
    protected $fillable = ['bank_financial_product_id', 'bank_card_import_id', 'booked_on', 'amount', 'currency', 'description', 'reference', 'import_hash', 'status', 'supplier_payment_id', 'counterpart_account_id', 'journal_entry_id', 'resolution_reason', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['booked_on' => 'date', 'amount' => 'decimal:2', 'resolved_at' => 'datetime'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(BankFinancialProduct::class, 'bank_financial_product_id');
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(BankCardImport::class, 'bank_card_import_id');
    }

    public function supplierPayment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class);
    }

    public function counterpart(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'counterpart_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
