<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountingFixedAsset extends Model
{
    protected $fillable = ['expense_id', 'supplier_id', 'ledger_account_id', 'journal_entry_id', 'created_by', 'name', 'acquired_on', 'acquisition_cost', 'status'];

    protected function casts(): array
    {
        return ['acquired_on' => 'date:Y-m-d', 'acquisition_cost' => 'decimal:2'];
    }
}
