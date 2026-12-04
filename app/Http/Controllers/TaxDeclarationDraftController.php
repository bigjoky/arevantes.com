<?php

namespace App\Http\Controllers;

use App\Models\CompanyProfile;
use App\Models\TaxDeclarationDraft;
use App\Models\TaxDeclarationExport;
use App\Services\Tax\Filing\AeatLayout;
use App\Services\Tax\Filing\DeclarationDraftService;
use App\Services\Tax\Filing\DeclarationProposal;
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
        $year = (int) ($request->query('year') ?: 2026);
        $period = (string) ($request->query('period') ?: ($model === '303' ? '1T' : '0A'));
        $kind = (string) ($request->query('filing_kind') ?: 'original');
        $corrected = $request->query('corrected_receipt_number');
        $target = ['model' => $model, 'year' => $year, 'period' => $period, 'filing_kind' => $kind, 'corrected_receipt_number' => $corrected];
        $layout = AeatLayout::for($model, $year);
        $available = Schema::hasTable('tax_declaration_drafts') && $layout !== null;
        $company = CompanyProfile::first();
        if (! $available || ! $company) {
            return Inertia::render('tax/declaration-drafts', ['target' => $target, 'available' => false, 'layout_available' => $layout !== null,
                'revision' => 'new', 'rows' => [], 'records' => [], 'blockers' => [], 'checks' => [], 'draft' => null, 'history' => [], 'exports' => []]);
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
                    'version' => $drafts->firstWhere('id', $export->tax_declaration_draft_id)?->version])->values(),
        ]);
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
