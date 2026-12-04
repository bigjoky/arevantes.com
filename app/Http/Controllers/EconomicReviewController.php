<?php

namespace App\Http\Controllers;

use App\Models\CommercialAgreementVersion;
use App\Models\EconomicReview;
use App\Models\Expense;
use App\Models\Installation;
use App\Models\JournalEntry;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use App\Models\SalesDocumentPayment;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Rules\SafeUpload;
use App\Services\EconomicReview\CommissionReview;
use App\Services\EconomicReview\DocumentReview;
use App\Services\EconomicReview\ReviewDashboard;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class EconomicReviewController extends Controller
{
    public const NATURES = ['unclassified' => 'Sin clasificar', 'customer_receipt' => 'Cobro de cliente', 'supplier_payment' => 'Pago a proveedor', 'commercial_commission' => 'Comisión comercial', 'other' => 'Otra naturaleza'];

    public const STATES = ['documentation' => 'Pendiente de documentación', 'reconciliation' => 'Pendiente de conciliación', 'accounting' => 'Pendiente de revisión contable', 'regularized' => 'Regularizado', 'discarded' => 'Descartado por duplicidad o error'];

    public const DOCUMENTS = ['invoice' => 'Factura disponible', 'receipt' => 'Justificante no equivalente a factura', 'pending' => 'Documento pendiente', 'tax_review' => 'Régimen fiscal pendiente de verificar'];

    public const LINKS = ['sale' => SalesDocument::class, 'expense' => Expense::class, 'entry' => JournalEntry::class, 'receipt' => SalesDocumentPayment::class, 'payment' => SupplierPayment::class, 'purchase' => PurchaseDocument::class];

    private function authorizeAdmin(Request $r): void
    {
        abort_unless($r->user()?->role === 'admin' && Gate::allows('manage-admin'), 403);
        abort_unless(Schema::hasTable('economic_reviews'), 503, 'Control y Regularización pendiente de activación local.');
    }

    private function options(): array
    {
        $canCommissions = CommissionReview::allowed(auth()->user());
        $commercials = $canCommissions ? User::where('role', 'commercial')->get(['id', 'name']) : collect();
        $versions = $canCommissions ? CommercialAgreementVersion::with('agreement')->where('status', 'approved')->orderByDesc('id')->get()->map(fn ($v) => ['id' => $v->id, 'agreement_id' => $v->agreement_id, 'commercial_user_id' => $v->agreement->commercial_user_id, 'version' => $v->version, 'from' => $v->effective_from->format('Y-m-d'), 'until' => $v->effective_until?->format('Y-m-d')]) : collect();

        return ['natures' => self::NATURES, 'canCommissions' => $canCommissions, 'commercials' => $commercials, 'agreementVersions' => $versions, 'states' => self::STATES, 'documents' => self::DOCUMENTS, 'installations' => Installation::orderByDesc('id')->get(['id', 'project_reference', 'site_name'])];
    }

    public function index(Request $r)
    {
        $this->authorizeAdmin($r);
        $f = $r->validate(['economic_nature' => ['nullable', Rule::in(array_keys(self::NATURES))], 'commercial_user_id' => ['nullable', 'integer'], 'third_party' => ['nullable', 'string', 'max:255'], 'month' => ['nullable', 'date_format:Y-m'], 'age_band' => ['nullable', Rule::in(['0-30', '31-90', '91+'])], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'installation_id' => ['nullable', 'integer'], 'type' => ['nullable', Rule::in(['in', 'out'])], 'status' => ['nullable', Rule::in(array_keys(self::STATES))], 'method' => ['nullable', Rule::in(['cash', 'transfer', 'card', 'other'])], 'bucket' => ['nullable', Rule::in(['pending', 'documentation', 'reconciliation', 'discrepancy', 'duplicates', 'accounting', 'regularized', 'registered', 'documented', 'reconciled', 'reviewed', 'accredited', 'commission_pending', 'commission_documented', 'commission_differences', 'commission_unreconciled', 'posted_reference', 'unposted_reference'])]]);
        $q = EconomicReview::query();
        if (! CommissionReview::allowed($r->user())) {
            abort_if(($f['economic_nature'] ?? '') === 'commercial_commission' || ! empty($f['commercial_user_id']) || str_starts_with($f['bucket'] ?? '', 'commission_'), 403);
            $q->where(fn ($q) => $q->whereNull('economic_nature')->orWhere('economic_nature', '!=', 'commercial_commission'));
        }
        foreach (['installation_id', 'type', 'status', 'method', 'economic_nature', 'commercial_user_id', 'third_party'] as $k) {
            if (! empty($f[$k])) {
                if ($k === 'economic_nature' && $f[$k] === 'unclassified') {
                    $q->where(fn ($q) => $q->whereNull($k)->orWhere($k, 'unclassified'));
                } else {
                    $q->where($k, $f[$k]);
                }
            }
        }
        if (array_key_exists('installation_id', $f) && (string) $f['installation_id'] === '0') {
            $q->whereNull('installation_id');
        }
        if (! empty($f['month'])) {
            $month = Carbon::createFromFormat('!Y-m', $f['month']);
            $q->whereBetween('effective_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()]);
        }
        if (! empty($f['age_band'])) {
            [$min,$max] = match ($f['age_band']) {
                '0-30' => [0, 30],'31-90' => [31, 90],default => [91, null]
            };
            $q->where('created_at', '<=', now()->endOfDay()->subDays($min));
            if ($max !== null) {
                $q->where('created_at', '>', now()->endOfDay()->subDays($max + 1));
            }
        }
        if (! empty($f['from'])) {
            $q->whereDate('effective_date', '>=', $f['from']);
        } if (! empty($f['to'])) {
            $q->whereDate('effective_date', '<=', $f['to']);
        }

        return app(ReviewDashboard::class)->render($q, $f, $this->options());
    }

    public function create(Request $r)
    {
        $this->authorizeAdmin($r);

        return Inertia::render('economic-review/form', [...$this->options(), 'operationKey' => (string) Str::uuid()]);
    }

    public function show(Request $r, EconomicReview $economicReview)
    {
        $this->authorizeAdmin($r);
        $this->authorizeCommission($economicReview);
        $m = $economicReview->load('installation.customer');
        $sales = $m->installation_id ? SalesDocument::where('installation_id', $m->installation_id)->get(['id', 'number', 'type', 'status', 'amount', 'paid_amount']) : collect();
        $related = $m->installation_id ? EconomicReview::where('installation_id', $m->installation_id)->when(! CommissionReview::allowed($r->user()), fn ($q) => $q->where(fn ($q) => $q->whereNull('economic_nature')->orWhere('economic_nature', '!=', 'commercial_commission')))->get() : collect();
        $relatedReview = new DocumentReview;
        $relatedReview->prime($related);
        $relatedChecks = $related->where('status', '!=', 'discarded')->map(fn ($x) => $relatedReview->inspect($x));
        $installationReview = ['incoming' => $related->where('type', 'in')->where('status', '!=', 'discarded')->sum('amount'), 'outgoing' => $related->where('type', 'out')->where('status', '!=', 'discarded')->sum('amount'), 'reconciled' => $relatedChecks->where('reconciliation', true)->count(), 'pending' => $relatedChecks->where('regularization', false)->count(), 'discrepancies' => $relatedChecks->where('discrepancy', true)->count()];
        $installationDocuments = [];
        if ($m->installation_id) {
            $salesIds = SalesDocument::where('installation_id', $m->installation_id)->where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled'])->pluck('id');
            $purchaseIds = PurchaseDocument::where('installation_id', $m->installation_id)->where('type', 'supplier_invoice')->whereNotIn('status', ['draft', 'cancelled'])->pluck('id');
            $expenseIds = Expense::where('installation_id', $m->installation_id)->whereNotIn('status', ['draft', 'cancelled'])->pluck('id');
            $queries = ['sale' => SalesDocument::whereIn('id', $salesIds), 'purchase' => PurchaseDocument::whereIn('id', $purchaseIds), 'expense' => Expense::whereIn('id', $expenseIds), 'receipt' => SalesDocumentPayment::whereIn('sales_document_id', $salesIds)->whereNull('voided_at'), 'payment' => SupplierPayment::where(fn ($q) => $q->whereIn('purchase_document_id', $purchaseIds)->orWhereIn('expense_id', $expenseIds))->whereNull('voided_at')];
            foreach ($queries as $type => $query) {
                foreach ($query->orderByDesc('id')->limit(20)->get() as $doc) {
                    $installationDocuments[] = ['type' => $type, 'id' => $doc->id, 'reference' => $doc->number ?? $doc->reference ?? '#'.$doc->id, 'date' => ($doc->paid_at ?? $doc->issue_date ?? $doc->expense_date)?->format('Y-m-d'), 'amount' => $doc->amount];
                }
            }
        }
        $link = null;
        if ($m->linked_type && isset(self::LINKS[$m->linked_type])) {
            $doc = self::LINKS[$m->linked_type]::find($m->linked_id);
            $link = $doc ? ['id' => $doc->id, 'reference' => $doc->number ?? $doc->reference ?? '#'.$doc->id, 'status' => $doc->status ?? 'registrado', 'amount' => $doc->amount ?? null] : ['missing' => true];
        }

        return Inertia::render('economic-review/show', [...$this->options(), 'movement' => $m, 'commission' => $m->economic_nature === 'commercial_commission' ? app(CommissionReview::class)->inspect($m->attributesToArray()) : null, 'installationReview' => $installationReview, 'installationDocuments' => $installationDocuments, 'linkedRecord' => $link, 'verification' => app(DocumentReview::class)->inspect($m), 'events' => DB::table('economic_review_events')->join('users', 'users.id', '=', 'economic_review_events.user_id')->where('economic_review_id', $m->id)->orderByDesc('economic_review_events.id')->get(['economic_review_events.*', 'users.name as actor']), 'attachments' => DB::table('economic_review_attachments')->where('economic_review_id', $m->id)->get(['id', 'name', 'sha256']), 'sales' => $sales, 'related' => $related, 'duplicates' => EconomicReview::when(! CommissionReview::allowed($r->user()), fn ($q) => $q->where(fn ($q) => $q->whereNull('economic_nature')->orWhere('economic_nature', '!=', 'commercial_commission')))->where('id', '!=', $m->id)->where('type', $m->type)->where('amount', $m->amount)->whereDate('effective_date', $m->effective_date)->get(['id', 'concept', 'status'])]);
    }

    public function store(Request $r)
    {
        return $this->save($r);
    }

    public function update(Request $r, EconomicReview $economicReview)
    {
        return $this->save($r, $economicReview);
    }

    private function save(Request $r, ?EconomicReview $movement = null)
    {
        $this->authorizeAdmin($r);
        if ($movement) {
            $this->authorizeCommission($movement);
        }
        if ($r->input('economic_nature') === 'commercial_commission' || $r->filled('commercial_user_id') || array_filter((array) $r->input('commission_details', []))) {
            abort_unless(CommissionReview::allowed($r->user()), 403);
        }
        $data = $r->validate(['economic_nature' => ['nullable', Rule::in(array_keys(self::NATURES))], 'commercial_user_id' => ['nullable', 'required_if:economic_nature,commercial_commission', Rule::exists('users', 'id')->where('role', 'commercial')], 'commission_details' => ['nullable', 'array:opportunity_id,agreement_version_id,assignment_version_id,invoice_id,reference_date,receipt_reference,funding_source,fiscal_reference'], 'commission_details.opportunity_id' => ['nullable', 'integer', 'exists:opportunities,id'], 'commission_details.agreement_version_id' => ['nullable', 'integer', 'exists:commercial_agreement_versions,id'], 'commission_details.assignment_version_id' => ['nullable', 'integer', 'exists:commercial_assignment_versions,id'], 'commission_details.invoice_id' => ['nullable', 'integer', 'exists:sales_documents,id'], 'commission_details.reference_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'commission_details.receipt_reference' => ['nullable', 'string', 'max:2000'], 'commission_details.funding_source' => ['nullable', 'string', 'max:2000'], 'commission_details.fiscal_reference' => ['nullable', 'string', 'max:2000'],
            'operation_key' => [$movement ? 'nullable' : 'required', 'uuid'], 'version' => [$movement ? 'required' : 'nullable', 'integer'],
            'type' => ['required', Rule::in(['in', 'out'])], 'effective_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:1900-01-01'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'], 'concept' => ['required', 'string', 'max:255'], 'third_party' => ['required', 'string', 'max:255'],
            'method' => ['required', Rule::in(['cash', 'transfer', 'card', 'other'])], 'installation_id' => ['nullable', 'integer', 'exists:installations,id'],
            'document_reference' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:10000'], 'document_status' => ['required', Rule::in(array_keys(self::DOCUMENTS))],
            'status' => ['required', Rule::in(array_keys(self::STATES))], 'review_reason' => [$movement ? 'required' : 'nullable', 'string', 'max:10000'], 'needs_correction' => ['required', 'boolean'],
            'linked_type' => ['nullable', Rule::in(array_keys(self::LINKS))], 'linked_id' => ['nullable', 'required_with:linked_type', 'integer', 'min:1'],
            'confirm_stage' => ['nullable', Rule::in(['documentation', 'reconciliation', 'accounting', 'regularization'])],
            'attachment' => ['nullable', 'file', new SafeUpload(['pdf', 'jpg', 'jpeg', 'png', 'webp'], 10240)], ]);
        if ($movement) {
            $data += ['economic_nature' => $movement->economic_nature, 'commercial_user_id' => $movement->commercial_user_id, 'commission_details' => $movement->commission_details];
        }
        if ($movement?->economic_nature === 'commercial_commission' && ($data['economic_nature'] ?? '') !== 'commercial_commission') {
            throw ValidationException::withMessages(['economic_nature' => 'Conserva la clasificación de comisión; corrige mediante revisión o descarte motivado.']);
        }
        if (($data['economic_nature'] ?? '') === 'commercial_commission') {
            $data['commission_details'] = collect($data['commission_details'] ?? [])->map(fn ($v, $k) => str_ends_with($k, '_id') && $v ? (int) $v : $v)->all();
            app(CommissionReview::class)->validate($data);
            $data['third_party'] = User::findOrFail($data['commercial_user_id'])->name;
        } elseif (! empty($data['commercial_user_id']) || array_filter($data['commission_details'] ?? [])) {
            throw ValidationException::withMessages(['economic_nature' => 'Los datos de comisión requieren clasificar la operación como comisión comercial.']);
        }
        if (! $movement && $existing = EconomicReview::where('operation_key', $data['operation_key'])->first()) {
            return to_route('economic-review.show', $existing);
        }
        if (empty($data['linked_type']) !== empty($data['linked_id'])) {
            throw ValidationException::withMessages(['linked_id' => 'Indica tipo e identificador del documento.']);
        }
        if (! empty($data['linked_type']) && ! self::LINKS[$data['linked_type']]::find($data['linked_id'])) {
            throw ValidationException::withMessages(['linked_id' => 'El registro no existe o no está activo.']);
        }
        if ($data['status'] === 'discarded' && empty($data['review_reason'])) {
            throw ValidationException::withMessages(['review_reason' => 'Explica el motivo del descarte.']);
        }
        if ($data['status'] === 'regularized' && empty($data['linked_id']) && empty($data['review_reason'])) {
            throw ValidationException::withMessages(['review_reason' => 'Vincula un registro verificable o documenta la decisión y su tratamiento.']);
        }
        if ($movement) {
            $data += ['economic_nature' => $movement->economic_nature, 'commercial_user_id' => $movement->commercial_user_id, 'commission_details' => $movement->commission_details];
        }
        $document = app(DocumentReview::class)->resolve($data);
        if (($data['status'] === 'regularized' || ! empty($data['confirm_stage'])) && (empty($data['review_reason']) || ! $document)) {
            throw ValidationException::withMessages(['review_reason' => 'La verificación requiere documento compatible y decisión motivada.']);
        }
        $fingerprint = hash('sha256', json_encode([$data['type'], $data['effective_date'], number_format((float) $data['amount'], 2, '.', ''), mb_strtolower(trim($data['concept'])), mb_strtolower(trim($data['third_party'])), $data['method'], (int) ($data['installation_id'] ?? 0)]));
        if (EconomicReview::where('fingerprint', $fingerprint)->when($movement, fn ($q) => $q->where('id', '!=', $movement->id))->exists()) {
            throw ValidationException::withMessages(['concept' => 'Posible duplicado exacto: consulta el movimiento existente.']);
        }
        $path = null;
        try {
            $movement = DB::transaction(function () use ($r, $data, $movement, $fingerprint, $document, &$path) {
                $new = ! $movement;
                if ($movement) {
                    $movement = EconomicReview::lockForUpdate()->findOrFail($movement->id);
                    if ($movement->version !== (int) $data['version']) {
                        throw ValidationException::withMessages(['version' => 'Otro administrador ha modificado el movimiento. Recarga la ficha.']);
                    }
                } else {
                    $movement = new EconomicReview(['created_by' => $r->user()->id, 'operation_key' => $data['operation_key']]);
                }
                $evidence = $movement->review_evidence ?? [];
                if (($evidence['signature'] ?? null) !== ($document['signature'] ?? null)) {
                    $evidence = [];
                }
                $stage = $data['confirm_stage'] ?? null;
                if ($stage && ($data['economic_nature'] ?? '') === 'commercial_commission') {
                    $cr = app(CommissionReview::class)->inspect($data);
                    $details = $data['commission_details'] ?? [];
                    $hasReceipt = ! empty($details['receipt_reference']) && ($r->hasFile('attachment') || ($movement->exists && DB::table('economic_review_attachments')->where('economic_review_id', $movement->id)->exists()));
                    if ($data['method'] === 'cash' && ! $hasReceipt) {
                        throw ValidationException::withMessages(['commission_details.receipt_reference' => 'El efectivo requiere referencia de recepción y justificante privado.']);
                    }
                    if ($stage !== 'documentation' && (! $cr['contract_valid'] || $cr['missing'] || ($cr['difference'] !== null && abs($cr['difference']) >= 0.01))) {
                        throw ValidationException::withMessages(['confirm_stage' => 'Comisión pendiente: revisa acuerdo vigente, simulación y diferencias.']);
                    }
                    if (in_array($stage, ['accounting', 'regularization']) && empty($details['fiscal_reference'])) {
                        throw ValidationException::withMessages(['commission_details.fiscal_reference' => 'Falta referencia documental del tratamiento fiscal revisado.']);
                    }
                    if (! in_array($data['linked_type'] ?? '', ['expense', 'payment', 'entry'])) {
                        throw ValidationException::withMessages(['linked_type' => 'La simulación o factura de venta no justifican un pago de comisión: vincula gasto, pago o asiento.']);
                    }
                }
                if ($stage) {
                    if (in_array($data['document_status'], ['pending', 'tax_review'])) {
                        throw ValidationException::withMessages(['document_status' => 'Comprueba primero la documentación y su naturaleza.']);
                    }
                    $previous = ['reconciliation' => 'documentation', 'accounting' => 'reconciliation', 'regularization' => 'accounting'][$stage] ?? null;
                    if ($previous && ! isset($evidence[$previous])) {
                        throw ValidationException::withMessages(['confirm_stage' => 'Verifica primero la etapa anterior.']);
                    }
                    if ($stage === 'reconciliation' && $document['difference'] !== null && abs($document['difference']) >= 0.01) {
                        throw ValidationException::withMessages(['confirm_stage' => 'La diferencia debe resolverse por los circuitos oficiales antes de conciliar.']);
                    }
                    if (in_array($stage, ['reconciliation', 'regularization'])) {
                        self::LINKS[$data['linked_type']]::whereKey($data['linked_id'])->lockForUpdate()->firstOrFail();
                        if (EconomicReview::where('linked_type', $data['linked_type'])->where('linked_id', $data['linked_id'])->where('id', '!=', $movement->id ?? 0)->where('status', '!=', 'discarded')->whereNotNull('review_evidence->reconciliation')->exists()) {
                            throw ValidationException::withMessages(['linked_id' => 'Este documento ya tiene conciliación en otra operación. Revisa el posible duplicado.']);
                        }
                    }
                    $evidence['signature'] = $document['signature'];
                    $evidence['document'] = $document;
                    $evidence[$stage] = ['user_id' => $r->user()->id, 'name' => $r->user()->name, 'at' => now()->toIso8601String(), 'reason' => $data['review_reason']];
                }
                if ($stage === 'regularization') {
                    $data['status'] = 'regularized';
                }
                if ($data['status'] === 'regularized' && ! isset($evidence['regularization'])) {
                    throw ValidationException::withMessages(['status' => 'Falta acreditar las cuatro etapas de revisión.']);
                }
                $movement->review_evidence = $evidence;
                $movement->fill(collect($data)->except(['attachment', 'operation_key', 'version', 'confirm_stage'])->all());
                $movement->fingerprint = $fingerprint;
                $movement->reviewed_by = $new ? null : $r->user()->id;
                if (! $new) {
                    $movement->version++;
                } $movement->save();
                if ($file = $r->file('attachment')) {
                    $path = $file->store('economic-review/'.$movement->id, 'local');
                    DB::table('economic_review_attachments')->insert(['economic_review_id' => $movement->id, 'path' => $path, 'name' => $file->getClientOriginalName(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('economic_review_events')->insert(['economic_review_id' => $movement->id, 'user_id' => $r->user()->id, 'action' => $new ? 'Alta' : 'Revisión / modificación', 'snapshot' => json_encode([...$movement->getAttributes(), 'attachment_added' => $path !== null]), 'created_at' => now()]);

                return $movement;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            } if ($e instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['concept' => 'Operación ya registrada; revisa el listado.']);
            } throw $e;
        }

        return to_route('economic-review.show', $movement);
    }

    private function authorizeCommission(EconomicReview $m): void
    {
        if ($m->economic_nature === 'commercial_commission') {
            abort_unless(CommissionReview::allowed(auth()->user()), 403);
        }
    }

    public function download(Request $r, EconomicReview $economicReview, int $attachment)
    {
        $this->authorizeAdmin($r);
        $this->authorizeCommission($economicReview);
        $a = DB::table('economic_review_attachments')->where('economic_review_id', $economicReview->id)->where('id', $attachment)->first();
        abort_unless($a, 404);

        return Storage::disk('local')->download($a->path, $a->name, ['X-Content-Type-Options' => 'nosniff']);
    }
}
