<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Gasto comunicado desde la app. No contabiliza nada: un administrador lo revisa y crea el Expense. */
class ExpenseClaim extends Model
{
    public const CONCEPTS = ['fuel', 'material', 'meals', 'parking_toll', 'lodging', 'other'];

    public const PAYMENT_METHODS = ['company_card', 'own_money', 'company_account'];

    protected $fillable = [
        'user_id', 'work_order_id', 'installation_id', 'expense_id', 'expense_date', 'amount', 'currency', 'concept',
        'merchant_name', 'merchant_tax_id', 'paid_with', 'notes', 'status', 'receipt_name', 'receipt_path',
        'receipt_mime_type', 'receipt_size', 'active_receipt_hash', 'reviewed_by', 'reviewed_at', 'decision_notes', 'reimbursed_at',
    ];

    protected $hidden = ['receipt_path', 'active_receipt_hash'];

    protected function casts(): array
    {
        return ['expense_date' => 'date:Y-m-d', 'amount' => 'decimal:2', 'reviewed_at' => 'datetime', 'reimbursed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
