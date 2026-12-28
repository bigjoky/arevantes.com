<?php

namespace App\Models;

use App\Models\Concerns\NumberedAtClosing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Expense extends Model
{
    use NumberedAtClosing;

    public static function supplierReferenceColumn(): string
    {
        return 'document_number';
    }

    protected $fillable = ['accounting_overrides',
        'expense_category_id', 'supplier_id', 'creditor_account_code', 'installation_id', 'created_by', 'number',
        'type', 'document_number', 'invoice_series', 'merchant_name', 'issuer_legal_name',
        'issuer_tax_id', 'issuer_country', 'expense_date', 'operation_date', 'due_date', 'currency_code',
        'tax_regime', 'subtotal', 'tax_amount', 'withholding_rate', 'withholding_amount',
        'deductible_expense_percent', 'amount', 'paid_amount', 'status', 'notes',
        'tax_calculation_version', 'tax_calculation_snapshot',
        'accounting_date', 'registered_on', 'document_reference', 'intake_source',
        'original_currency_code', 'exchange_rate', 'original_amount',
    ];

    protected function casts(): array
    {
        return ['accounting_overrides' => 'array',
            'expense_date' => 'date:Y-m-d', 'operation_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d', 'accounting_date' => 'date:Y-m-d', 'registered_on' => 'date:Y-m-d', 'subtotal' => 'decimal:2', 'tax_amount' => 'decimal:2',
            'withholding_rate' => 'decimal:3', 'withholding_amount' => 'decimal:2',
            'deductible_expense_percent' => 'decimal:2', 'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2', 'exchange_rate' => 'decimal:6', 'original_amount' => 'decimal:2',
            'tax_calculation_snapshot' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ExpenseAttachment::class);
    }

    public function taxLines(): HasMany
    {
        return $this->hasMany(ExpenseTaxLine::class)->orderBy('position');
    }

    /** What the invoice charges for, when it was typed. Never a source of amounts. */
    public function lines(): HasMany
    {
        return $this->hasMany(ExpenseLine::class)->orderBy('position');
    }

    public function fiscalClassification(): HasOne
    {
        return $this->hasOne(ExpenseFiscalClassification::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class)->orderByDesc('paid_at');
    }

    public function accountingEntry(): MorphOne
    {
        return $this->morphOne(JournalEntry::class, 'source')->where('event', 'document');
    }
}
