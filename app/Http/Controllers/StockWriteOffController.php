<?php

namespace App\Http\Controllers;

use App\Models\Installation;
use App\Models\Product;
use App\Models\PurchaseSetting;
use App\Models\StockWriteOff;
use App\Models\StockWriteOffAttachment;
use App\Models\Warehouse;
use App\Rules\SafeUpload;
use App\Services\Inventory\StockWriteOffWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StockWriteOffController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $query = $this->query($filters);
        $totals = (clone $query)->reorder()->selectRaw('status, count(*) as records, sum(quantity) as units, sum(coalesce(total_cost, 0)) as value, sum(coalesce(recovered_amount, 0)) as recovered')->groupBy('status')->get()->keyBy('status');

        return Inertia::render('inventory/write-offs/index', [
            'filters' => $filters,
            'writeOffs' => $query->with(['product:id,sku,name', 'quarantineWarehouse:id,name', 'reporter:id,name'])->withCount('attachments')->paginate(25)->withQueryString(),
            'summary' => [
                'quarantined' => $this->bucket($totals->get('quarantined')),
                'written_off' => $this->bucket($totals->get('written_off')),
                'released' => $this->bucket($totals->get('released')),
                'recovered' => round((float) $totals->sum('recovered'), 2),
            ],
            'threshold' => PurchaseSetting::current()->write_off_approval_threshold,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $rows = $this->query($filters)->with(['product:id,sku,name', 'originWarehouse:id,name', 'quarantineWarehouse:id,name', 'installation:id,project_reference,site_name', 'reporter:id,name', 'approver:id,name'])->withCount('attachments')->get();
        $name = 'registro-mermas-'.($filters['from'] ?? 'inicio').'-'.($filters['to'] ?? today()->toDateString()).'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Número', 'Fecha', 'Estado', 'SKU', 'Producto', 'Cantidad', 'Coste unitario', 'Valor', 'Motivo', 'Responsable', 'Números de serie', 'Almacén de origen', 'Almacén de cuarentena', 'Instalación', 'Descripción', 'Reclamación a', 'Referencia de reclamación', 'Estado de reclamación', 'Importe reclamado', 'Importe recuperado', 'Gestión de residuo / certificado', 'Evidencias', 'Registrada por', 'Aprobada por', 'Resuelta el'], ';');
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->number, $row->occurred_on?->toDateString(), StockWriteOff::label('status', $row->status), $row->product?->sku, $row->product?->name,
                    $this->decimal($row->quantity), $this->decimal($row->unit_cost), $this->decimal($row->total_cost),
                    StockWriteOff::label('reason', $row->reason), StockWriteOff::label('party', $row->responsible_party), implode(' ', $row->serials ?? []),
                    $row->originWarehouse?->name, $row->quarantineWarehouse?->name, $row->installation?->project_reference ?? $row->installation?->site_name,
                    $row->description, $row->claim_party ? StockWriteOff::label('claim_party', $row->claim_party) : '', $row->claim_reference,
                    $row->claim_status ? StockWriteOff::label('claim_status', $row->claim_status) : '', $this->decimal($row->claimed_amount), $this->decimal($row->recovered_amount),
                    $row->disposal_reference, $row->attachments_count, $row->reporter?->name, $row->approver?->name, $row->resolved_at?->toDateString(),
                ], ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(): Response
    {
        return Inertia::render('inventory/write-offs/create', [
            'products' => Product::where('track_stock', true)->where('is_active', true)->orderBy('name')->get(['id', 'sku', 'name', 'cost_price', 'track_serials']),
            'warehouses' => Warehouse::where('is_active', true)->orderByDesc('is_usable')->orderBy('name')->get(['id', 'code', 'name', 'is_usable']),
            'installations' => Installation::orderBy('project_reference')->get(['id', 'project_reference', 'site_name']),
            'options' => $this->options(),
        ]);
    }

    public function store(Request $request, StockWriteOffWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('track_stock', true)],
            'origin_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'quarantine_warehouse_id' => ['nullable', 'integer', 'different:origin_warehouse_id', Rule::exists('warehouses', 'id')->where('is_active', true)->where('is_usable', false)],
            'installation_id' => ['nullable', 'integer', 'exists:installations,id'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'serials' => ['nullable', 'string', 'max:20000'],
            'reason' => ['required', Rule::in(StockWriteOff::REASONS)],
            'responsible_party' => ['required', Rule::in(StockWriteOff::RESPONSIBLE_PARTIES)],
            'description' => ['required', 'string', 'min:5', 'max:4000'],
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', new SafeUpload(['pdf', 'jpg', 'jpeg', 'png', 'webp'], 15360)],
        ]);
        $stored = $this->storeFiles($request, $data['attachments'] ?? [], 'evidence');
        try {
            $writeOff = DB::transaction(function () use ($workflow, $data, $request, $stored) {
                $writeOff = $workflow->report($data, $request->user());
                $writeOff->attachments()->createMany($stored);

                return $writeOff;
            });
        } catch (Throwable $exception) {
            Storage::disk(config('filesystems.private'))->delete(array_column($stored, 'path'));
            throw $exception;
        }

        return to_route('stock-write-offs.show', $writeOff)->with('toast', ['type' => 'success', 'message' => __('Damaged material registered and kept in quarantine.')]);
    }

    public function show(Request $request, StockWriteOff $stockWriteOff, StockWriteOffWorkflow $workflow): Response
    {
        $stockWriteOff->load([
            'product:id,sku,name,track_serials', 'originWarehouse:id,code,name', 'quarantineWarehouse:id,code,name', 'resolutionWarehouse:id,code,name',
            'installation:id,project_reference,site_name', 'reporter:id,name', 'approver:id,name', 'resolver:id,name',
            'quarantineMovement:id,number', 'resolutionMovement:id,number', 'attachments.uploader:id,name',
        ]);
        $approvalRequired = $workflow->requiresApproval($stockWriteOff);

        return Inertia::render('inventory/write-offs/show', [
            'writeOff' => $stockWriteOff,
            'usableWarehouses' => Warehouse::where('is_active', true)->where('is_usable', true)->orderBy('name')->get(['id', 'code', 'name']),
            'options' => $this->options(),
            'approval' => [
                'required' => $approvalRequired,
                'threshold' => PurchaseSetting::current()->write_off_approval_threshold,
                'canApprove' => ! $approvalRequired || Gate::forUser($request->user())->allows('approve-stock-write-offs'),
            ],
        ]);
    }

    public function writeOff(Request $request, StockWriteOff $stockWriteOff, StockWriteOffWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'disposal_reference' => ['nullable', 'string', 'max:255'],
            'resolution_notes' => ['nullable', 'string', 'max:4000'],
        ]);
        $workflow->writeOff($stockWriteOff, $data, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Material written off.')]);
    }

    public function release(Request $request, StockWriteOff $stockWriteOff, StockWriteOffWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'destination_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)->where('is_usable', true)],
            'resolution_notes' => ['required', 'string', 'min:5', 'max:4000'],
        ]);
        $workflow->release($stockWriteOff, $data, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Material released from quarantine.')]);
    }

    public function updateClaim(Request $request, StockWriteOff $stockWriteOff): RedirectResponse
    {
        $data = $request->validate([
            'claim_party' => ['nullable', Rule::in(StockWriteOff::CLAIM_PARTIES)],
            'claim_reference' => ['nullable', 'required_with:claim_party', 'string', 'max:255'],
            'claim_status' => ['nullable', 'required_with:claim_party', Rule::in(StockWriteOff::CLAIM_STATUSES)],
            'claimed_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'recovered_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);
        if (! ($data['claim_party'] ?? null)) {
            $data = array_fill_keys(['claim_party', 'claim_reference', 'claim_status', 'claimed_amount', 'recovered_amount'], null);
        } elseif (($data['recovered_amount'] ?? null) !== null && $data['claim_status'] !== 'accepted') {
            throw ValidationException::withMessages(['recovered_amount' => __('Record a recovered amount only for accepted claims.')]);
        }
        $stockWriteOff->update($data);

        return back()->with('toast', ['type' => 'success', 'message' => __('Claim updated.')]);
    }

    public function storeAttachments(Request $request, StockWriteOff $stockWriteOff): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(StockWriteOff::ATTACHMENT_KINDS)],
            'attachments' => ['required', 'array', 'min:1', 'max:10'],
            'attachments.*' => ['required', 'file', new SafeUpload(['pdf', 'jpg', 'jpeg', 'png', 'webp'], 15360)],
        ]);
        $stored = $this->storeFiles($request, $data['attachments'], $data['kind']);
        try {
            DB::transaction(fn () => StockWriteOff::lockForUpdate()->findOrFail($stockWriteOff->id)->attachments()->createMany($stored));
        } catch (Throwable $exception) {
            Storage::disk(config('filesystems.private'))->delete(array_column($stored, 'path'));
            throw $exception;
        }

        return back()->with('toast', ['type' => 'success', 'message' => __('Documentation attached.')]);
    }

    public function downloadAttachment(StockWriteOff $stockWriteOff, StockWriteOffAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk(config('filesystems.private'));
        abort_unless($attachment->stock_write_off_id === $stockWriteOff->id && $disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name, ['Content-Type' => $attachment->mime_type]);
    }

    public function destroyAttachment(StockWriteOff $stockWriteOff, StockWriteOffAttachment $attachment): RedirectResponse
    {
        abort_unless($attachment->stock_write_off_id === $stockWriteOff->id, 404);
        abort_unless($stockWriteOff->status === 'quarantined', 422, __('Documentation of a resolved write-off is kept as evidence.'));
        Storage::disk(config('filesystems.private'))->delete($attachment->path);
        $attachment->delete();

        return back()->with('toast', ['type' => 'success', 'message' => __('Attachment deleted.')]);
    }

    /** @return array<string, string|null> */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(StockWriteOff::STATUSES)],
            'reason' => ['nullable', Rule::in(StockWriteOff::REASONS)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return array_filter($data, fn ($value) => $value !== null && $value !== '');
    }

    private function query(array $filters): Builder
    {
        return StockWriteOff::query()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['reason'] ?? null, fn ($q, $reason) => $q->where('reason', $reason))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('occurred_on', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('occurred_on', '<=', $to))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$search}%")
                ->orWhereHas('product', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))))
            ->latest('occurred_on')
            ->latest('id');
    }

    private function bucket(?object $row): array
    {
        return ['records' => (int) ($row->records ?? 0), 'units' => round((float) ($row->units ?? 0), 3), 'value' => round((float) ($row->value ?? 0), 2)];
    }

    /** @return list<array<string, mixed>> */
    private function storeFiles(Request $request, array $files, string $kind): array
    {
        $stored = [];
        try {
            foreach ($files as $file) {
                $path = $file->store('stock-write-offs/'.Str::uuid(), config('filesystems.private'));
                if (! $path) {
                    throw ValidationException::withMessages(['attachments' => __('The document could not be stored. Please try again.')]);
                }
                $stored[] = ['kind' => $kind, 'path' => $path, 'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => $request->user()->id];
            }
        } catch (Throwable $exception) {
            Storage::disk(config('filesystems.private'))->delete(array_column($stored, 'path'));
            throw $exception;
        }

        return $stored;
    }

    private function options(): array
    {
        return [
            'reasons' => StockWriteOff::REASONS,
            'parties' => StockWriteOff::RESPONSIBLE_PARTIES,
            'claimParties' => StockWriteOff::CLAIM_PARTIES,
            'claimStatuses' => StockWriteOff::CLAIM_STATUSES,
        ];
    }

    private function decimal(mixed $value): string
    {
        return $value === null ? '' : str_replace('.', ',', (string) $value);
    }
}
