<?php

namespace App\Http\Controllers;

use App\Models\CompanyProfile;
use App\Models\FiledTaxDeclaration;
use App\Models\TaxDeclarationDraft;
use App\Models\TaxDeclarationExport;
use App\Services\Tax\Filing\AeatFilingLinks;
use App\Services\Tax\Filing\AeatLayout;
use App\Services\Tax\Filing\DeclarationDraftPdf;
use App\Services\Tax\Filing\DeclarationDraftService;
use App\Services\Tax\Filing\DeclarationFileBoxes;
use App\Services\Tax\Filing\DeclarationProposal;
use App\Services\Tax\FiscalOverview;
use App\Services\Tax\Model303Design;
use App\Services\Tax\Model347Design;
use App\Services\Tax\Model390Design;
use App\Services\Tax\VatFiling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/**
 * Minimal screen for the drafts of models 303, 390 and 347 and the files the AEAT forms import. Every value shows
 * where it comes from; typed values need a reason; a file is only produced from a confirmed version that passes the
 * checks again at the moment of export.
 */
class TaxDeclarationDraftController extends Controller
{
    private const MODELS = ['303', '390', '347'];

    public function show(Request $request, DeclarationProposal $proposals, DeclarationDraftService $service)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        abort_if(CompanyProfile::count() > 1, 409);
        $model = in_array($request->query('model'), self::MODELS, true) ? $request->query('model') : '303';
        $year = (int) ($request->query('year') ?: today()->year);
        $period = (string) ($request->query('period') ?: ($model === '303' ? FiscalOverview::defaultQuarter($year).'T' : '0A'));
        $kind = (string) ($request->query('filing_kind') ?: 'original');
        $corrected = $request->query('corrected_receipt_number');
        $target = ['model' => $model, 'year' => $year, 'period' => $period, 'filing_kind' => $kind, 'corrected_receipt_number' => $corrected];
        $layout = AeatLayout::for($model, $year);
        $available = Schema::hasTable('tax_declaration_drafts') && $layout !== null;
        $company = CompanyProfile::first();
        if (! $available || ! $company) {
            return Inertia::render('tax/declaration-drafts', ['target' => $target, 'available' => false, 'layout_available' => $layout !== null,
                'revision' => 'new', 'rows' => [], 'records' => [], 'blockers' => [], 'checks' => [], 'draft' => null, 'history' => [], 'exports' => [],
                'aeat' => AeatFilingLinks::for($model, $year), 'filing' => null, 'filings' => []]);
        }

        $latest = DeclarationDraftService::latest($company->id, $model, $year, $period);
        $proposal = $proposals->make($model, $year, $period, $latest?->filing_kind ?? $kind, $latest?->corrected_receipt_number ?? $corrected);
        $content = $latest?->content ?? ['fields' => $proposal['fields'], 'records' => $proposal['records'], 'required' => $proposal['required']];
        $editable = $model === '347'
            ? ['R1#7' => $layout['pages']['R1'][6] + ['page' => 'R1'], 'R1#8' => $layout['pages']['R1'][7] + ['page' => 'R1']]
            : AeatLayout::editable($layout);
        $shown = $model === '347'
            ? collect($layout['pages']['R1'])->filter(fn ($field) => in_array($field['kind'], ['field', 'box'], true))
                ->mapWithKeys(fn ($field) => ["R1#{$field['n']}" => $field + ['page' => 'R1']])->all()
            : $editable;
        $rows = [];
        foreach ($shown as $key => $field) {
            $value = $content['fields'][$key] ?? null;
            $rows[] = ['key' => $key, 'page' => $field['page'], 'n' => $field['n'], 'box' => $field['box'] ?? null, 'type' => $field['type'],
                'length' => $field['len'], 'description' => $field['desc'], 'value' => $value['value'] ?? null, 'origin' => $value['origin'] ?? null,
                'reason' => $value['reason'] ?? null, 'editable' => isset($editable[$key]), 'required' => in_array($key, $content['required'] ?? [], true)];
        }
        $drafts = TaxDeclarationDraft::where(['company_profile_id' => $company->id, 'model' => $model, 'fiscal_year' => $year, 'period' => $period])
            ->orderByDesc('version')->get();

        return Inertia::render('tax/declaration-drafts', [
            'target' => $target,
            'available' => true,
            'layout_available' => true,
            'layout' => ['version' => $layout['version'], 'sha256' => $layout['sha256']],
            'revision' => (string) ($latest?->id ?? 'new'),
            'rows' => $rows,
            'records' => $content['records'] ?? [],
            'zero_rate_required' => in_array('zero_rate_documents', $content['required'] ?? [], true),
            'blockers' => $proposal['blockers'],
            'checks' => $latest ? $service->checks($latest) : [],
            'draft' => $latest ? ['id' => $latest->id, 'version' => $latest->version, 'status' => $latest->status, 'filing_kind' => $latest->filing_kind,
                'corrected_receipt_number' => $latest->corrected_receipt_number] : null,
            'history' => $drafts->map(fn (TaxDeclarationDraft $draft) => ['id' => $draft->id, 'version' => $draft->version, 'status' => $draft->status,
                'filing_kind' => $draft->filing_kind, 'author' => $draft->author_name, 'reason' => $draft->reason,
                'created_at' => $draft->created_at->toIso8601String()])->values(),
            'exports' => TaxDeclarationExport::whereIn('tax_declaration_draft_id', $drafts->pluck('id'))->latest('id')->get()
                ->map(fn (TaxDeclarationExport $export) => ['id' => $export->id, 'file_name' => $export->file_name, 'sha256' => $export->sha256,
                    'bytes' => $export->bytes, 'author' => $export->author_name, 'created_at' => $export->created_at->toIso8601String(),
                    'version' => $drafts->firstWhere('id', $export->tax_declaration_draft_id)?->version,
                    'filed' => $export->filing()->exists()])->values(),
            'aeat' => AeatFilingLinks::for($model, $year),
            'filing' => $this->filingForm($model, $year, $period, $layout, $drafts),
            'filings' => $this->filings($company->id, $model, $year, $period),
        ]);
    }

    public function pdf(Request $request, TaxDeclarationDraft $draft, DeclarationDraftPdf $pdf)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $file = $pdf->render($draft, null, $request->user());

        return response($file['bytes'], 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$file['name'].'"']);
    }

    public function exportPdf(Request $request, TaxDeclarationExport $export, DeclarationDraftPdf $pdf)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $file = $pdf->render($export->draft, $export, $request->user());

        return response($file['bytes'], 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$file['name'].'"']);
    }

    public function storeFiling(Request $request, VatFiling $filing)
    {
        abort_unless(Schema::hasColumn('filed_tax_declarations', 'tax_declaration_export_id'), 503);
        $data = $request->validate(['model' => 'required|string', 'fiscal_year' => 'required|integer', 'period' => 'required|string',
            'filing_kind' => 'required|string', 'corrected_receipt_number' => 'nullable|string|max:32', 'receipt_number' => 'required|string|max:32',
            'csv' => 'required|string|max:64', 'filed_on' => 'required|string', 'boxes' => 'required|array', 'boxes.*' => 'nullable|string|max:32',
            'reason' => 'required|string|max:1000', 'tax_declaration_export_id' => 'nullable|integer', 'matches_export' => 'nullable|boolean',
            'receipt' => 'required|file|max:10240', 'negative_result_option' => 'nullable|in:compensate,refund']);
        $result = $filing->record($data, $request->file('receipt'), $request->user());
        $message = match (true) {
            $result['issues'] !== [] => __('Filing recorded and period protected. The settlement entry is pending: :issues', ['issues' => implode(' ', $result['issues'])]),
            $result['return'] !== null => __('Filing recorded: the period is protected and its settlement entry posted.'),
            default => __('Filing recorded with its receipt.'),
        };
        if ($result['numbered'] > 0) {
            $message .= ' '.__(':count received invoices and expenses have been numbered by date.', ['count' => $result['numbered']]);
        }

        return back()->with('toast', ['type' => $result['issues'] === [] ? 'success' : 'warning', 'message' => $message]);
    }

    /** What the person needs to record a filing of this declaration: types, boxes and the files that can be linked. */
    private function filingForm(string $model, int $year, string $period, array $layout, $drafts): ?array
    {
        if (! Schema::hasColumn('filed_tax_declarations', 'tax_declaration_export_id')) {
            return null;
        }
        $quarter = $model === '303' ? (Model303Design::designQuarter($year, $period) ?? 0) : 0;
        $kinds = match ($model) {
            '303' => $quarter ? Model303Design::filingKinds($year, $quarter) : [],
            '390' => Model390Design::for($year)['filing_kinds'] ?? [],
            default => Model347Design::for($year)['filing_kinds'] ?? [],
        };
        $boxes = [];
        foreach ($kinds as $kind) {
            $codes = match ($model) {
                '303' => Model303Design::declaredBoxes($year, $quarter, $kind),
                '390' => Model390Design::declaredBoxes($year),
                default => Model347Design::SUMMARY_BOXES,
            };
            $boxes[$kind] = array_map(fn ($code) => ['box' => (string) $code, 'description' => $this->boxDescription($model, $layout, (string) $code)], $codes);
        }
        $confirmed = $drafts->where('status', 'confirmed')->pluck('id');
        $exports = TaxDeclarationExport::with('draft')->whereIn('tax_declaration_draft_id', $confirmed)->whereDoesntHave('filing')->latest('id')->get()
            ->map(function (TaxDeclarationExport $export) {
                $file = app(DeclarationFileBoxes::class)->fromExport($export);

                return ['id' => $export->id, 'file_name' => $export->file_name, 'version' => $export->draft->version,
                    'filing_kind' => $export->draft->filing_kind, 'corrected_receipt_number' => $export->draft->corrected_receipt_number,
                    'boxes' => (object) $file['boxes'], 'errors' => $file['errors']];
            })->values();

        return ['kinds' => $kinds, 'boxes' => $boxes, 'exports' => $exports];
    }

    private function boxDescription(string $model, array $layout, string $code): string
    {
        if ($model === '347') {
            return ['declared_count' => 'Número total de personas y entidades', 'annual_total' => 'Importe total anual de las operaciones',
                'property_count' => 'Número total de inmuebles', 'property_total' => 'Importe total de las operaciones de arrendamiento de locales de negocio'][$code] ?? $code;
        }
        foreach ($layout['writable'] as $page) {
            foreach ($layout['pages'][$page] as $field) {
                if (($field['box'] ?? null) === $code) {
                    return $field['desc'];
                }
            }
        }

        return '';
    }

    private function filings(int $companyId, string $model, int $year, string $period): array
    {
        if (! Schema::hasColumn('filed_tax_declarations', 'tax_declaration_export_id')) {
            return [];
        }
        $comparison = app(DeclarationFileBoxes::class);

        return FiledTaxDeclaration::with('export.draft')->where(['company_profile_id' => $companyId, 'model' => $model,
            'fiscal_year' => $year, 'period' => $period])->orderBy('id')->get()
            ->map(fn (FiledTaxDeclaration $filing) => ['id' => $filing->id, 'filing_kind' => $filing->filing_kind,
                'receipt_number' => $filing->receipt_number, 'csv' => $filing->csv, 'filed_on' => $filing->filed_on->toDateString(),
                'author' => $filing->author_name, 'file_name' => $filing->export?->file_name, 'version' => $filing->export?->draft?->version,
                'comparison' => $comparison->compare($filing)])->all();
    }

    public function store(Request $request, DeclarationDraftService $service)
    {
        abort_unless(Schema::hasTable('tax_declaration_drafts'), 503);
        $data = $request->validate(['model' => 'required|string', 'fiscal_year' => 'required|integer', 'period' => 'required|string',
            'filing_kind' => 'required|string', 'corrected_receipt_number' => 'nullable|string', 'revision' => 'required|string',
            'reason' => 'required|string|max:1000', 'fields' => 'array', 'fields.*.value' => 'nullable|string|max:255',
            'fields.*.reason' => 'nullable|string|max:1000']);
        $service->save($data, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Draft version saved.')]);
    }

    public function confirm(Request $request, TaxDeclarationDraft $draft, DeclarationDraftService $service)
    {
        $data = $request->validate(['revision' => 'required|string']);
        $service->confirm($draft, $data['revision'], $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Draft confirmed: every check passed.')]);
    }

    public function export(Request $request, TaxDeclarationDraft $draft, DeclarationDraftService $service)
    {
        $service->export($draft, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('File generated. Import it in the AEAT form to review and file it.')]);
    }

    public function download(Request $request, TaxDeclarationExport $export)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        return Storage::disk(config('filesystems.private'))->download($export->path, $export->file_name, ['Content-Type' => 'text/plain; charset=ISO-8859-1']);
    }
}
