<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingFixedAsset extends Model
{
    protected $fillable = ['expense_id', 'supplier_id', 'ledger_account_id', 'journal_entry_id', 'created_by', 'name', 'acquired_on', 'acquisition_cost', 'status'];

    protected function casts(): array
    {
        return ['acquired_on' => 'date:Y-m-d', 'acquisition_cost' => 'decimal:2'];
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
