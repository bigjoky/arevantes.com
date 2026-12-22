<?php

namespace App\Services\Tax\Calendar;

use App\Models\CompanyProfile;
use App\Models\FiscalCalendarDeadline;
use App\Models\FiscalObligation;
use App\Models\FiscalObligationEvent;
use App\Models\User;
use App\Services\Tax\CompanyCensus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Explicit, audited registration of a company's fiscal obligation. Never infers that the company is obliged or exempt. */
final class FiscalObligationRegistry
{
    /** Authorized portfolio and the periodicities each model can have. */
    public const MODELS = ['303' => ['quarterly', 'monthly'], '111' => ['quarterly', 'monthly'], '115' => ['quarterly', 'monthly'],
        '390' => ['annual'], '190' => ['annual'], '200' => ['annual']];

    /** @return list<string> Model codes as strings (PHP stores numeric array keys as integers). */
    public static function models(): array
    {
        return array_map('strval', array_keys(self::MODELS));
    }

    public function __construct(private readonly CompanyCensus $census) {}

    public function register(array $data, User $user): FiscalObligation
    {
        abort_unless($user->hasRole('admin') && $user->can('manage-tax'), 403);
        $model = (string) ($data['model'] ?? '');
        $periodicity = (string) ($data['periodicity'] ?? '');
        $period = (string) ($data['period'] ?? '');
        $year = (int) ($data['fiscal_year'] ?? 0);
        if (! in_array($periodicity, self::MODELS[$model] ?? [], true) || ! self::periodMatches($period, $periodicity)
            || $year < 2000 || $year > 2100) {
            $this->fail('model', 'The model, period and periodicity do not form a valid obligation.');
        }
        if (! filled($data['reason'] ?? null)) {
            $this->fail('reason', 'Explain the reason for registering the obligation.');
        }

        return DB::transaction(function () use ($data, $user, $model, $periodicity, $period, $year) {
            // One company row lock serializes every registration of the company.
            $company = CompanyProfile::lockForUpdate()->firstOrFail();
            $existing = FiscalObligation::where(['company_profile_id' => $company->id, 'model' => $model, 'fiscal_year' => $year]);
            if ((clone $existing)->where('period', $period)->exists()) {
                $this->fail('period', 'This obligation is already registered for the company.');
            }
            if ((clone $existing)->where('periodicity', '!=', $periodicity)->exists()) {
                $this->fail('periodicity', 'The model already has obligations with another periodicity in this fiscal year.');
            }
            [$applicability, $censusVersionId] = $this->applicability($company, $model, $year, $periodicity);
            $deadline = self::filingDeadline($model, $year, $period, $periodicity);
            $obligation = FiscalObligation::create(['company_profile_id' => $company->id, 'model' => $model,
                'fiscal_year' => $year, 'period' => $period, 'periodicity' => $periodicity,
                'filing_deadline_id' => $deadline?->id, 'applicability' => $applicability,
                'census_version_id' => $censusVersionId, 'status' => 'open', 'created_by' => $user->id,
                'author_name' => $user->name, 'reason' => $data['reason']]);
            FiscalObligationEvent::create(['fiscal_obligation_id' => $obligation->id, 'event' => 'created',
                'payload' => $obligation->only(['model', 'fiscal_year', 'period', 'periodicity', 'filing_deadline_id',
                    'applicability', 'census_version_id', 'status', 'reason']) + [
                        'deadline_source_hash' => $deadline?->source_hash],
                'user_id' => $user->id, 'author_name' => $user->name]);

            return $obligation;
        });
    }

    /**
     * Only an explicit answer in a current reviewed census decides applicability (today the census only covers 303).
     *
     * @return array{0: string, 1: ?int}
     */
    public function applicability(CompanyProfile $company, string $model, int $year, ?string $periodicity = null): array
    {
        $check = $this->census->check($company, $year);
        if ($model !== '303' || ! $check['current']) {
            return ['pending_census', null];
        }
        if ($check['settings']['model303'] === 'no') {
            return ['not_applicable', $check['version_id']];
        }
        if ($periodicity !== null && $check['settings']['periodicity'] !== $periodicity) {
            $this->fail('periodicity', 'The periodicity contradicts the reviewed census for this fiscal year.');
        }

        return ['applicable', $check['version_id']];
    }

    /** A verified, unconditional filing deadline; conditional ones depend on company facts not yet modelled. */
    public static function filingDeadline(string $model, int $year, string $period, string $periodicity): ?FiscalCalendarDeadline
    {
        return FiscalCalendarDeadline::where(['status' => 'published', 'model' => $model, 'fiscal_year' => $year,
            'period' => $period, 'periodicity' => $periodicity, 'deadline_kind' => 'filing'])->whereNull('condition')->first();
    }

    public static function periodMatches(string $period, string $periodicity): bool
    {
        return match ($periodicity) {
            'quarterly' => in_array($period, ['1T', '2T', '3T', '4T'], true),
            'monthly' => (bool) preg_match('/^(0[1-9]|1[0-2])$/D', $period),
            'annual' => $period === '0A',
            default => false,
        };
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __($message)]);
    }
}
