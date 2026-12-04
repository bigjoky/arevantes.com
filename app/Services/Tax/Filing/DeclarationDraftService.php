<?php

namespace App\Services\Tax\Filing;

use App\Models\CompanyProfile;
use App\Models\TaxDeclarationDraft;
use App\Models\TaxDeclarationExport;
use App\Models\User;
use App\Services\Tax\FiledDeclarationRegistry;
use App\Services\Tax\Model303Design;
use App\Services\Tax\Model347Design;
use App\Services\Tax\Model390Design;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Drafts of 303, 390 and 347 filings, from 2026. Every save is a new version that keeps the origin of each value; a
 * value typed by the person carries a reason. A version is confirmed only when every check passes, and only a
 * confirmed version produces a file, kept with its hash. Nothing here files, pays or books anything.
 */
final class DeclarationDraftService
{
    private const ZERO_RATE_BOXES = ['59', '60', '120', '122', '150', '152'];

    public function __construct(private readonly DeclarationProposal $proposals, private readonly DeclarationFile $files) {}

    public static function latest(int $companyId, string $model, int $year, string $period): ?TaxDeclarationDraft
    {
        return TaxDeclarationDraft::where(['company_profile_id' => $companyId, 'model' => $model, 'fiscal_year' => $year, 'period' => $period])
            ->orderByDesc('version')->first();
    }

    public function save(array $data, User $user): TaxDeclarationDraft
    {
        $this->authorize($user);
        [$model, $year, $period, $kind, $corrected] = $this->target($data);
        $layout = AeatLayout::for($model, $year);
        $proposal = $this->proposals->make($model, $year, $period, $kind, $corrected);
        $editable = $model === '347' ? ['R1#7' => $layout['pages']['R1'][6], 'R1#8' => $layout['pages']['R1'][7]] : AeatLayout::editable($layout);
        $fields = $proposal['fields'];
        $writer = new AeatRecordWriter;
        foreach ((array) ($data['fields'] ?? []) as $key => $input) {
            $key = (string) $key;
            if (! isset($editable[$key])) {
                $this->fail("fields.{$key}", 'This field cannot be typed in this declaration.');
            }
            $value = is_array($input) ? ($input['value'] ?? null) : null;
            $reason = trim((string) (is_array($input) ? ($input['reason'] ?? '') : ''));
            if ($value === null || $value === '') {
                continue;
            }
            if (mb_strlen($reason) < 10) {
                $this->fail("fields.{$key}", 'Explain where the typed value comes from (at least 10 characters).');
            }
            $writer->errors = [];
            $writer->field($editable[$key], (string) $value, $key);
            if ($writer->errors !== []) {
                $this->fail("fields.{$key}", 'The value does not fit the official design of this field.');
            }
            $fields[$key] = ['value' => (string) $value, 'origin' => 'manual', 'reason' => $reason];
        }
        if ($model === '303') {
            $fields = Model303Formulas::apply($layout, $fields);
        }
        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 10) {
            $this->fail('reason', 'Explain the reason for this version (at least 10 characters).');
        }

        return DB::transaction(function () use ($data, $user, $model, $year, $period, $kind, $corrected, $layout, $proposal, $fields, $reason) {
            $company = CompanyProfile::lockForUpdate()->firstOrFail();
            $latest = self::latest($company->id, $model, $year, $period);
            $this->revision($latest, $data['revision'] ?? null);

            return TaxDeclarationDraft::create(['company_profile_id' => $company->id, 'model' => $model, 'fiscal_year' => $year,
                'period' => $period, 'filing_kind' => $kind, 'corrected_receipt_number' => $corrected, 'version' => ($latest?->version ?? 0) + 1,
                'status' => 'draft', 'layout_version' => $layout['version'], 'layout_sha256' => $layout['sha256'],
                'content' => ['fields' => $fields, 'records' => $proposal['records'], 'required' => $proposal['required']],
                'proposal_fingerprint' => $proposal['fingerprint'], 'created_by' => $user->id, 'author_name' => $user->name, 'reason' => $reason]);
        });
    }

    /** Every check a version must pass before it may produce a file; an empty list means it passes. */
    public function checks(TaxDeclarationDraft $draft): array
    {
        $layout = AeatLayout::for($draft->model, (int) $draft->fiscal_year);
        $proposal = $this->proposals->make($draft->model, (int) $draft->fiscal_year, $draft->period, $draft->filing_kind, $draft->corrected_receipt_number);
        $failures = array_map(fn ($code) => ['code' => $code], $proposal['blockers']);
        if (! hash_equals($draft->proposal_fingerprint, $proposal['fingerprint'])) {
            $failures[] = ['code' => 'erp_changed_since_saved'];
        }
        $fields = $draft->content['fields'] ?? [];
        foreach ($draft->content['required'] ?? [] as $key) {
            if ($key === 'zero_rate_documents') {
                $typed = collect(self::ZERO_RATE_BOXES)->contains(fn ($box) => ($fields[AeatLayout::boxKey($layout, $box) ?? '']['origin'] ?? null) === 'manual');
                if (! $typed) {
                    $failures[] = ['code' => 'zero_rate_not_classified', 'boxes' => self::ZERO_RATE_BOXES];
                }
            } elseif (($fields[$key]['value'] ?? null) === null || trim((string) $fields[$key]['value']) === '') {
                $failures[] = ['code' => 'required_field_missing', 'field' => $key];
            }
        }
        if ($draft->model === '303') {
            foreach (Model303Formulas::mismatches($layout, $fields) as $box => $difference) {
                $failures[] = ['code' => 'formula_mismatch', 'box' => $box] + $difference;
            }
            $failures = [...$failures, ...$this->paymentChecks($layout, $fields, $draft->period)];
        }
        if (! $this->periodFinished($draft)) {
            $failures[] = ['code' => 'period_not_finished'];
        }
        $current = FiledDeclarationRegistry::current($draft->company_profile_id, (int) $draft->fiscal_year, $draft->period, $draft->model);
        if ($draft->filing_kind === 'original' && $current) {
            $failures[] = ['code' => 'original_already_filed'];
        }
        if ($draft->filing_kind !== 'original' && $current?->receipt_number !== $draft->corrected_receipt_number) {
            $failures[] = ['code' => 'corrected_filing_not_current'];
        }
        $file = $this->files->build($draft);
        foreach ($file['errors'] as $error) {
            $failures[] = ['code' => 'layout_error', 'detail' => $error];
        }

        return $failures;
    }

    public function confirm(TaxDeclarationDraft $draft, ?string $revision, User $user): TaxDeclarationDraft
    {
        $this->authorize($user);

        return DB::transaction(function () use ($draft, $revision, $user) {
            $company = CompanyProfile::lockForUpdate()->firstOrFail();
            $latest = self::latest($company->id, $draft->model, (int) $draft->fiscal_year, $draft->period);
            $this->revision($latest, $revision);
            if ($latest->status !== 'draft') {
                $this->fail('revision', 'Only a draft version can be confirmed.');
            }
            $failures = $this->checks($latest);
            if ($failures !== []) {
                // Codes, not prose: the screen lists each failed check with its own explanation.
                throw ValidationException::withMessages(['checks' => collect($failures)->pluck('code')->unique()->values()->all()]);
            }

            return TaxDeclarationDraft::create([...$latest->only(['company_profile_id', 'model', 'fiscal_year', 'period', 'filing_kind',
                'corrected_receipt_number', 'layout_version', 'layout_sha256', 'content', 'proposal_fingerprint']),
                'version' => $latest->version + 1, 'status' => 'confirmed', 'checks' => ['passed_at' => now()->toIso8601String()],
                'created_by' => $user->id, 'author_name' => $user->name, 'reason' => 'Confirmed: every check passed']);
        });
    }

    public function export(TaxDeclarationDraft $draft, User $user): TaxDeclarationExport
    {
        $this->authorize($user);
        $latest = self::latest($draft->company_profile_id, $draft->model, (int) $draft->fiscal_year, $draft->period);
        if ($latest?->id !== $draft->id || $draft->status !== 'confirmed') {
            $this->fail('draft', 'Only the latest confirmed version produces a file.');
        }
        // Checked again: the ERP or the filings may have changed since the confirmation.
        if ($this->checks($draft) !== []) {
            $this->fail('draft', 'The draft does not pass the checks required to produce a file.');
        }
        $file = $this->files->build($draft);
        $disk = config('filesystems.private');
        $path = "tax-declaration-exports/{$draft->fiscal_year}/".Str::uuid().'.txt';
        Storage::disk($disk)->put($path, $file['bytes']);

        return TaxDeclarationExport::create(['tax_declaration_draft_id' => $draft->id, 'file_name' => $file['name'], 'path' => $path,
            'sha256' => hash('sha256', $file['bytes']), 'bytes' => strlen($file['bytes']), 'created_by' => $user->id, 'author_name' => $user->name]);
    }

    /** Type of declaration against the result (note 1 of page 1) and the bank account it needs. */
    private function paymentChecks(array $layout, array $fields, string $period): array
    {
        $result = BigDecimal::of($fields[AeatLayout::boxKey($layout, '71')]['value'] ?? '0' ?: '0');
        $type = $fields['DP30301#6']['value'] ?? null;
        $allowed = match (true) {
            $result->isPositive() => ['I', 'U'],
            $result->isNegative() => $period === '4T' ? ['C', 'D'] : ['C'],
            default => ['N'],
        };
        $failures = in_array($type, $allowed, true) ? [] : [['code' => 'declaration_type_not_allowed', 'allowed' => $allowed]];
        $iban = strtoupper(str_replace(' ', '', (string) ($fields['DP303DID#6']['value'] ?? '')));
        if (in_array($type, ['U', 'D'], true) && ! preg_match('/^ES\d{22}$/D', $iban)) {
            $failures[] = ['code' => 'spanish_iban_required'];
        }

        return $failures;
    }

    private function periodFinished(TaxDeclarationDraft $draft): bool
    {
        $year = (int) $draft->fiscal_year;
        $end = preg_match('/^([1-4])T$/D', $draft->period, $match)
            ? CarbonImmutable::create($year, (int) $match[1] * 3, 1)->endOfMonth() : CarbonImmutable::create($year, 12, 31);

        return today()->gt($end);
    }

    /** @return array{0: string, 1: int, 2: string, 3: string, 4: ?string} */
    private function target(array $data): array
    {
        $model = (string) ($data['model'] ?? '');
        $year = (int) ($data['fiscal_year'] ?? 0);
        $period = (string) ($data['period'] ?? '');
        $kind = (string) ($data['filing_kind'] ?? 'original');
        if (! AeatLayout::for($model, $year)) {
            $this->fail('fiscal_year', 'Filing files are produced from 2026 for models 303, 390 and 347.');
        }
        $kinds = match ($model) {
            '303' => preg_match('/^([1-4])T$/D', $period, $match) ? Model303Design::filingKinds($year, (int) $match[1]) : [],
            '390' => $period === '0A' ? Model390Design::FILING_KINDS : [],
            '347' => $period === '0A' ? Model347Design::FILING_KINDS : [],
            default => [],
        };
        if ($kinds === []) {
            $this->fail('period', 'The period does not exist for this model.');
        }
        if (! in_array($kind, $kinds, true)) {
            $this->fail('filing_kind', 'This type of filing does not exist in the official design for the period.');
        }
        $corrected = $kind === 'original' ? null : trim((string) ($data['corrected_receipt_number'] ?? ''));
        if ($kind !== 'original' && ! preg_match('/^\d{13}$/D', (string) $corrected)) {
            $this->fail('corrected_receipt_number', 'Indicate the 13-digit receipt number of the filing being corrected.');
        }

        return [$model, $year, $period, $kind, $corrected];
    }

    private function revision(?TaxDeclarationDraft $latest, mixed $revision): void
    {
        if ((string) ($latest?->id ?? 'new') !== (string) $revision) {
            $this->fail('revision', 'The draft has changed. Reload it before continuing.');
        }
    }

    private function authorize(User $user): void
    {
        abort_unless($user->hasRole('admin') && $user->can('manage-tax'), 403);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __($message)]);
    }
}
