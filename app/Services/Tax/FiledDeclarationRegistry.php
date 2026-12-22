<?php

namespace App\Services\Tax;

use App\Models\CompanyProfile;
use App\Models\FiledTaxDeclaration;
use App\Models\TaxDeclarationExport;
use App\Models\User;
use App\Services\Tax\Filing\DeclarationFileBoxes;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Records a 303, 390 or 347 already filed with the AEAT exactly as its receipt shows it. Reference only: never touches
 * books, settlements, closings or treasury, and never derives a box the receipt does not show. A filing imported from an
 * Arevantes file may name that file: its boxes are then proposed from the file and the person confirms that they match
 * the receipt (user decision, 15/12/2026); any difference typed stays visible in the comparison with the file.
 */
final class FiledDeclarationRegistry
{
    public function record(array $data, UploadedFile $receipt, User $user): FiledTaxDeclaration
    {
        abort_unless($user->hasRole('admin') && $user->can('manage-tax'), 403);
        $year = (int) ($data['fiscal_year'] ?? 0);
        $period = (string) ($data['period'] ?? '');
        $model = (string) ($data['model'] ?? '');
        $kind = (string) ($data['filing_kind'] ?? '');
        $export = $this->export($data, $model, $year, $period, $kind);
        if ($export && $model === '347' && empty($data['records'])) {
            $data['records'] = app(DeclarationFileBoxes::class)->fromExport($export)['records'];
        }
        $records = [];
        if ($model === '390') {
            // The annual summary has one period, "0A", and its own design per fiscal year.
            $design = $period === '0A' ? Model390Design::for($year) : null;
            if (! $design) {
                $this->fail('period', 'There is no official 390 design for this fiscal year.');
            }
            $periodicity = 'annual';
            $kinds = $design['filing_kinds'];
            $allowed = Model390Design::declaredBoxes($year);
            $periodEnd = CarbonImmutable::create($year, 12, 31);
        } elseif ($model === '347') {
            // Annual informative return: period "0A", summary boxes of the declarant record and declared-party records.
            $design = $period === '0A' ? Model347Design::for($year) : null;
            if (! $design) {
                $this->fail('period', 'There is no official 347 design for this fiscal year.');
            }
            $periodicity = 'annual';
            $kinds = $design['filing_kinds'];
            $allowed = Model347Design::SUMMARY_BOXES;
            $periodEnd = CarbonImmutable::create($year, 12, 31);
            $records = Model347Design::records($data['records'] ?? null, $year);
            foreach (['declared_count', 'annual_total'] as $summary) {
                if (! filled($data['boxes'][$summary] ?? null)) {
                    $this->fail('boxes', 'Type the number of declared parties and the annual total from the receipt.');
                }
            }
        } else {
            $monthly = (bool) preg_match('/^(0[1-9]|1[0-2])$/D', $period);
            $periodicity = $monthly ? 'monthly' : 'quarterly';
            // A month uses the design the AEAT instructions apply to it (e.g. 09/2024 with 3T, 10-12/2024 with 4T).
            $quarter = Model303Design::designQuarter($year, $period) ?? 0;
            $design = $quarter ? Model303Design::for($year, $quarter) : null;
            if ($model !== '303' || ! $design) {
                $this->fail('period', 'There is no official 303 design for this fiscal year and period.');
            }
            $kinds = Model303Design::filingKinds($year, $quarter);
            $allowed = in_array($kind, $kinds, true) ? Model303Design::declaredBoxes($year, $quarter, $kind) : [];
            $periodEnd = CarbonImmutable::create($year, $monthly ? (int) $period : (int) $period[0] * 3, 1)->endOfMonth()->startOfDay();
        }
        if (! in_array($kind, $kinds, true)) {
            $this->fail('filing_kind', 'This type of filing does not exist in the official design for the period.');
        }
        foreach (['receipt_number', 'csv', 'reason'] as $field) {
            if (! filled($data[$field] ?? null)) {
                $this->fail($field, 'This field is required to record a filed declaration.');
            }
        }
        $filedOn = $this->date($data['filed_on'] ?? null);
        if (! $filedOn || $filedOn->lt($periodEnd) || $filedOn->gt(today())) {
            $this->fail('filed_on', 'The filing date must be after the end of the period and not in the future.');
        }
        $boxes = $this->boxes($data['boxes'] ?? null, $allowed);
        // A 390 box typed "Num" in the layout is unsigned.
        foreach ($model === '390' ? $boxes : [] as $box => $value) {
            if (str_starts_with($value, '-') && ! Model390Design::signed($year, (string) $box)) {
                $this->fail('boxes', __('Box :box cannot be negative in the official design.', ['box' => $box]));
            }
        }
        // Judge the bytes, not the client name or extension.
        $header = $receipt->isValid() ? (string) file_get_contents($receipt->getRealPath(), length: 5) : '';
        if ($header !== '%PDF-' || $receipt->getSize() > 10 * 1024 * 1024) {
            $this->fail('receipt', 'Attach the PDF receipt of the filing (10 MB maximum).');
        }
        if ($kind !== 'original' && ! filled($data['corrected_receipt_number'] ?? null)) {
            $this->fail('corrected_receipt_number', 'Indicate the receipt number of the filing being corrected.');
        }

        $disk = Storage::disk(config('filesystems.private'));
        $path = $receipt->storeAs("filed-tax-declarations/{$year}", Str::uuid().'.pdf', config('filesystems.private'));

        try {
            return DB::transaction(function () use ($data, $user, $model, $year, $period, $periodicity, $kind, $design, $filedOn, $boxes, $receipt, $path, $disk, $records, $export) {
                // One company row lock serializes every filing of the company, so a chain never forks.
                $company = CompanyProfile::lockForUpdate()->firstOrFail();
                if ($model === '303' && FiledTaxDeclaration::where(['company_profile_id' => $company->id, 'model' => '303', 'fiscal_year' => $year])
                    ->where('periodicity', '!=', $periodicity)->exists()) {
                    $this->fail('period', 'The fiscal year already has filings with another periodicity.');
                }
                // Only an explicit answer in a current reviewed census can contradict the periodicity.
                $census = app(CompanyCensus::class)->check($company, $year);
                if ($model === '303' && $census['current'] && in_array($census['settings']['periodicity'] ?? null, ['quarterly', 'monthly'], true)
                    && $census['settings']['periodicity'] !== $periodicity) {
                    $this->fail('period', 'The periodicity contradicts the reviewed census for this fiscal year.');
                }
                $chain = FiledTaxDeclaration::where(['company_profile_id' => $company->id, 'model' => $model,
                    'fiscal_year' => $year, 'period' => $period]);
                if ($export && FiledTaxDeclaration::where('tax_declaration_export_id', $export->id)->exists()) {
                    $this->fail('tax_declaration_export_id', 'A filing is already recorded for this file.');
                }
                if (FiledTaxDeclaration::where(['model' => $model, 'receipt_number' => $data['receipt_number']])->exists()) {
                    $this->fail('receipt_number', 'This receipt number is already recorded.');
                }
                $corrects = null;
                if ($kind === 'original') {
                    if ((clone $chain)->where('filing_kind', 'original')->exists()) {
                        $this->fail('filing_kind', 'The original filing of this period is already recorded.');
                    }
                } else {
                    $corrects = (clone $chain)->where('receipt_number', $data['corrected_receipt_number'])->first();
                    if (! $corrects) {
                        $this->fail('corrected_receipt_number', 'The corrected filing is not recorded for this period.');
                    }
                    if ($corrects->correctedBy()->exists()) {
                        $this->fail('corrected_receipt_number', 'Only the latest filing of the period can be corrected.');
                    }
                    if ($filedOn->lt($corrects->filed_on)) {
                        $this->fail('filed_on', 'A correction cannot be filed before the filing it corrects.');
                    }
                }

                $filing = FiledTaxDeclaration::create(['company_profile_id' => $company->id, 'model' => $model,
                    'fiscal_year' => $year, 'period' => $period, 'periodicity' => $periodicity, 'filing_kind' => $kind,
                    'corrects_filing_id' => $corrects?->id, 'receipt_number' => $data['receipt_number'], 'csv' => $data['csv'],
                    'filed_on' => $filedOn->toDateString(), 'design_version' => $design['version'], 'design_source' => $design['source'],
                    'boxes' => $boxes, 'receipt_path' => $path, 'receipt_original_name' => $receipt->getClientOriginalName(),
                    'receipt_sha256' => hash('sha256', $disk->get($path)),
                    'created_by' => $user->id, 'author_name' => $user->name, 'reason' => $data['reason'],
                    'tax_declaration_export_id' => $export?->id]);
                foreach ($model === '347' ? $records : [] as $record) {
                    $filing->records()->create($record);
                }

                return $filing;
            });
        } catch (\Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }
    }

    /** The Arevantes file the filing was imported from: a file of a confirmed version of this same declaration. */
    private function export(array $data, string $model, int $year, string $period, string $kind): ?TaxDeclarationExport
    {
        if (! filled($data['tax_declaration_export_id'] ?? null)) {
            return null;
        }
        $export = TaxDeclarationExport::with('draft')->find((int) $data['tax_declaration_export_id']);
        $draft = $export?->draft;
        if (! $draft || $draft->status !== 'confirmed' || $draft->model !== $model || (int) $draft->fiscal_year !== $year
            || $draft->period !== $period || $draft->filing_kind !== $kind
            || ($kind !== 'original' && $draft->corrected_receipt_number !== ($data['corrected_receipt_number'] ?? null))) {
            $this->fail('tax_declaration_export_id', 'The file does not belong to this declaration, period and type of filing.');
        }
        if (! filter_var($data['matches_export'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->fail('matches_export', 'Confirm that the boxes match the receipt of the AEAT.');
        }

        return $export;
    }

    /** The latest filing of the period: the one no other filing corrects. */
    public static function current(int $companyId, int $year, string $period, string $model = '303'): ?FiledTaxDeclaration
    {
        return FiledTaxDeclaration::where(['company_profile_id' => $companyId, 'model' => $model, 'fiscal_year' => $year, 'period' => $period])
            ->whereDoesntHave('correctedBy')->first();
    }

    /** @return array<string, string> Only boxes typed from the receipt; a missing box stays "not informed", never zero. */
    private function boxes(mixed $boxes, array $allowed): array
    {
        if (! is_array($boxes) || $boxes === []) {
            $this->fail('boxes', 'Type at least one box from the receipt.');
        }
        $clean = [];
        foreach ($boxes as $box => $value) {
            $box = (string) $box;
            if (! in_array($box, $allowed, true)) {
                $this->fail('boxes', __('Box :box is not recorded for this design and type of filing.', ['box' => $box]));
            }
            if ($value === null || $value === '') {
                continue;
            }
            if (! is_string($value) && ! is_int($value) || ! preg_match('/^-?\d{1,12}(\.\d{1,2})?$/D', (string) $value)) {
                $this->fail('boxes', __('Box :box must be an amount with at most two decimals.', ['box' => $box]));
            }
            $clean[$box] = (string) BigDecimal::of((string) $value)->toScale(2);
        }
        if ($clean === []) {
            $this->fail('boxes', 'Type at least one box from the receipt.');
        }
        ksort($clean, SORT_NATURAL);

        return $clean;
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __($message)]);
    }
}
