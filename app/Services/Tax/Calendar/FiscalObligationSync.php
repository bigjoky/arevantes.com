<?php

namespace App\Services\Tax\Calendar;

use App\Models\CompanyProfile;
use App\Models\FiscalObligation;
use App\Models\FiscalObligationLink;
use App\Models\TaxReturn;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Joins each filed quarterly 303 to its official deadline, so that treasury shows what is left to pay without anyone
 * registering the obligation by hand. It only acts when the deadline is loaded and the reviewed census says the company
 * files the 303 quarterly: otherwise nothing is created and treasury keeps saying that the date is not available.
 */
final class FiscalObligationSync
{
    public function __construct(private readonly FiscalObligationRegistry $registry, private readonly FiscalObligationLinks $links) {}

    public function link(TaxReturn $return, User $user): bool
    {
        $company = CompanyProfile::count() === 1 ? CompanyProfile::first() : null;
        $period = $return->quarter.'T';
        if (! $company || $return->tax_type !== 'vat' || $return->status !== 'filed'
            || FiscalObligationLink::where(['status' => 'active', 'tax_return_id' => $return->id])->exists()
            || ! FiscalObligationRegistry::filingDeadline('303', (int) $return->year, $period, 'quarterly')) {
            return false;
        }
        try {
            if ($this->registry->applicability($company, '303', (int) $return->year, 'quarterly')[0] !== 'applicable') {
                return false;
            }
        } catch (ValidationException) {
            return false; // The reviewed census says monthly.
        }
        $reason = __('Quarterly 303 filed and recorded with its receipt.');
        $scope = ['company_profile_id' => $company->id, 'model' => '303', 'fiscal_year' => $return->year];
        $obligation = FiscalObligation::where([...$scope, 'period' => $period])->first();
        // What a person registered or linked in another way is left as it is.
        if ($obligation ? ($obligation->status !== 'open' || $obligation->periodicity !== 'quarterly'
                || $obligation->links()->where(['status' => 'active', 'target_type' => FiscalObligationLinks::TAX_RETURN])->exists())
            : FiscalObligation::where($scope)->where('periodicity', '!=', 'quarterly')->exists()) {
            return false;
        }
        $obligation ??= $this->registry->register(['model' => '303', 'fiscal_year' => $return->year, 'period' => $period,
            'periodicity' => 'quarterly', 'reason' => $reason], $user);
        $this->links->link($obligation, FiscalObligationLinks::TAX_RETURN, $return->id, $reason, $user);

        return true;
    }

    /** Quarters filed before their calendar was loaded. */
    public function linkFiled(User $user): int
    {
        return TaxReturn::where(['tax_type' => 'vat', 'status' => 'filed'])->orderBy('year')->orderBy('quarter')->get()
            ->filter(fn (TaxReturn $return) => $this->link($return, $user))->count();
    }
}
