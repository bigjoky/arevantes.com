<?php

namespace App\Services\Finance;

use App\Models\BankFinancialProduct;
use App\Models\BankTransactionPosting;
use App\Models\SalesDocumentPayment;
use App\Models\SupplierPayment;
use App\Models\TaxReturnPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Money that really entered or left the company in a year, by financial category.
 *
 * It adds the registered collections and payments to the bank movements posted directly to an
 * account. Movements still to be reviewed and transfers between own accounts are left out, and so
 * are payments made with a credit card or by an employee: that money leaves later, with the card
 * receipt or the reimbursement.
 */
class CashFlowActuals
{
    /** First matching prefix wins: [incoming category, outgoing category]. */
    private const ACCOUNT_CATEGORIES = [
        '57' => null,
        '43' => ['customer_collections', 'customer_collections'], '44' => ['customer_collections', 'customer_collections'],
        '70' => ['customer_collections', 'customer_collections'],
        '40' => ['supplier_payments', 'supplier_payments'], '41' => ['supplier_payments', 'supplier_payments'],
        '173' => ['supplier_payments', 'supplier_payments'], '523' => ['supplier_payments', 'supplier_payments'],
        '626' => ['other_cash_in', 'other_cash_out'],
        '60' => ['supplier_payments', 'supplier_payments'], '62' => ['supplier_payments', 'supplier_payments'],
        '46' => ['payroll_payments', 'payroll_payments'], '64' => ['payroll_payments', 'payroll_payments'],
        '471' => ['payroll_payments', 'payroll_payments'], '476' => ['payroll_payments', 'payroll_payments'],
        '47' => ['tax_payments', 'tax_payments'], '63' => ['tax_payments', 'tax_payments'],
        '10' => ['financing_inflows', 'other_cash_out'], '11' => ['financing_inflows', 'other_cash_out'], '13' => ['financing_inflows', 'other_cash_out'],
        '15' => ['financing_inflows', 'debt_service'], '16' => ['financing_inflows', 'debt_service'], '17' => ['financing_inflows', 'debt_service'],
        '50' => ['financing_inflows', 'debt_service'], '51' => ['financing_inflows', 'debt_service'], '52' => ['financing_inflows', 'debt_service'],
        '66' => ['debt_service', 'debt_service'],
    ];

    /** @return Collection<int, array{id: string, date: string, month: int, category: string, net: float, reference: string, description: string, href: ?string}> */
    public function forYear(int $year): Collection
    {
        $range = [CarbonImmutable::create($year, 1, 1)->toDateString(), CarbonImmutable::create($year, 12, 31)->toDateString()];

        $collections = SalesDocumentPayment::with('document:id,number')->whereDate('paid_at', '>=', $range[0])->whereDate('paid_at', '<=', $range[1])->get()
            ->map(fn (SalesDocumentPayment $payment) => $this->row('customer-payment-'.$payment->id, $payment->paid_at, 'customer_collections', (float) $payment->amount,
                $payment->document?->number ?: (string) $payment->id, __('Customer collection'), $payment->sales_document_id ? '/sales/'.$payment->sales_document_id : null));

        $payments = SupplierPayment::with(['expense:id,number,document_number', 'purchaseDocument:id,number,supplier_number', 'ledgerAccount:id,code'])
            ->whereDate('paid_at', '>=', $range[0])->whereDate('paid_at', '<=', $range[1])->get()
            ->filter(fn (SupplierPayment $payment) => ! $payment->ledgerAccount || str_starts_with($payment->ledgerAccount->code, '57'))
            ->map(fn (SupplierPayment $payment) => $this->row('supplier-payment-'.$payment->id, $payment->paid_at, 'supplier_payments', -(float) $payment->amount,
                $payment->expense?->number ?? $payment->purchaseDocument?->number ?? (string) $payment->id, __('Supplier payment'),
                $payment->expense_id ? '/expenses/'.$payment->expense_id : ($payment->purchase_document_id ? '/purchases/'.$payment->purchase_document_id : null)));

        $taxes = TaxReturnPayment::with('taxReturn')->whereDate('paid_on', '>=', $range[0])->whereDate('paid_on', '<=', $range[1])->get()
            ->map(fn (TaxReturnPayment $payment) => $this->row('tax-payment-'.$payment->id, $payment->paid_on, 'tax_payments',
                ((float) $payment->taxReturn?->result < 0 ? 1 : -1) * (float) $payment->amount, $payment->reference ?: (string) $payment->id, __('Tax settlement payment'), null));

        $cards = BankFinancialProduct::whereNotNull('ledger_account_id')->whereIn('type', ['credit_card', 'credit_facility'])->pluck('ledger_account_id')->flip();
        $movements = BankTransactionPosting::with(['transaction', 'counterpart:id,code'])->whereNull('reversed_at')
            ->whereHas('transaction', fn ($query) => $query->where('currency', 'EUR')->whereDate('booked_on', '>=', $range[0])->whereDate('booked_on', '<=', $range[1]))->get()
            ->flatMap(function (BankTransactionPosting $posting) use ($cards) {
                $transaction = $posting->transaction;
                $incoming = (float) $transaction->amount > 0;
                $allocations = $posting->allocation_data ?: [['account_id' => $posting->counterpart_account_id, 'code' => $posting->counterpart?->code, 'amount' => abs((float) $transaction->amount)]];

                return collect($allocations)->map(function (array $allocation, int $index) use ($posting, $transaction, $incoming, $cards) {
                    // A returned card charge lowers what the card cost; it is not new financing.
                    $category = $cards->has($allocation['account_id'] ?? 0) ? 'debt_service' : $this->category((string) ($allocation['code'] ?? ''), $incoming);

                    return $category === null ? null : $this->row('bank-'.$posting->id.'-'.$index, $transaction->booked_on, $category, ($incoming ? 1 : -1) * (float) $allocation['amount'],
                        $transaction->reference ?: (string) $transaction->id, $transaction->description, '/banking?account='.$transaction->bank_account_id.'&tab=movements');
                })->filter();
            });

        return $collections->concat($payments)->concat($taxes)->concat($movements)->values();
    }

    /** Positive totals by category code, in the direction of its group. */
    public function totals(Collection $rows, Collection $categories): Collection
    {
        $groups = $categories->pluck('reporting_group', 'code');

        return $rows->groupBy('category')->map(fn (Collection $items, string $code) => round(($groups[$code] ?? 'cash_in') === 'cash_out' ? -$items->sum('net') : $items->sum('net'), 2) + 0.0);
    }

    private function category(string $code, bool $incoming): ?string
    {
        foreach ([3, 2] as $length) {
            $prefix = substr($code, 0, $length);
            if (array_key_exists($prefix, self::ACCOUNT_CATEGORIES)) {
                return self::ACCOUNT_CATEGORIES[$prefix][$incoming ? 0 : 1] ?? null;
            }
        }

        return $incoming ? 'other_cash_in' : 'other_cash_out';
    }

    private function row(string $id, mixed $date, string $category, float $net, string $reference, string $description, ?string $href): array
    {
        $date = CarbonImmutable::parse($date);

        return ['id' => $id, 'date' => $date->toDateString(), 'month' => $date->month, 'category' => $category, 'net' => round($net, 2), 'reference' => $reference, 'description' => $description, 'href' => $href];
    }
}
