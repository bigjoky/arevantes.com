<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceiptPhoto;
use App\Models\PurchaseDocument;
use App\Models\UnexpectedReceipt;
use App\Services\Inventory\ExpectedReceipts;
use App\Services\Inventory\PrivatePhotos;
use App\Services\Inventory\UnexpectedReceipts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lo que está por llegar, por fecha, y lo que llegó sin pedido. */
class PurchaseReceiptController extends Controller
{
    public function index(Request $request, ExpectedReceipts $expected): Response
    {
        $filters = $request->validate(['view' => ['nullable', Rule::in(['expected', 'unexpected'])], 'search' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $canManage = Gate::allows('manage-purchases');
        $view = $canManage ? ($filters['view'] ?? 'expected') : 'expected';

        return Inertia::render('purchases/receipts/index', [
            'view' => $view,
            'search' => $filters['search'] ?? '',
            'today' => today()->toDateString(),
            'dates' => ['from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null],
            'orders' => $view === 'expected' ? $expected->query(['q' => $filters['search'] ?? null, 'from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null])->paginate(50)->withQueryString()->through($expected->present(...)) : null,
            'unexpected' => $view === 'unexpected' ? UnexpectedReceipt::with(['user:id,name', 'warehouse:id,code,name', 'reviewer:id,name', 'purchaseDocument:id,number,supplier_number'])
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest()->latest('id')->paginate(20)->withQueryString() : null,
            'pendingUnexpected' => $canManage ? UnexpectedReceipt::where('status', 'pending')->count() : 0,
            'openOrders' => $view === 'unexpected' ? PurchaseDocument::with('supplier:id,legal_name')->where('type', 'purchase_order')->whereNotIn('status', ['cancelled'])->latest('id')->limit(200)->get(['id', 'number', 'supplier_id', 'status']) : [],
            'canManage' => $canManage,
        ]);
    }

    public function photo(PurchaseDocument $purchaseDocument, GoodsReceiptPhoto $photo, PrivatePhotos $photos): StreamedResponse
    {
        abort_unless($photo->purchase_document_id === $purchaseDocument->id, 404);

        return $photos->response($photo->path, $photo->name, $photo->mime_type);
    }

    public function unexpectedPhoto(UnexpectedReceipt $receipt, PrivatePhotos $photos): StreamedResponse
    {
        return $photos->response($receipt->photo_path, $receipt->photo_name, $receipt->photo_mime_type);
    }

    public function resolve(Request $request, UnexpectedReceipt $receipt, UnexpectedReceipts $receipts): RedirectResponse
    {
        $receipts->resolve($receipt, $request->user(), $request->validate([
            'status' => ['required', Rule::in(['registered', 'dismissed'])],
            'purchase_document_id' => ['nullable', 'required_if:status,registered', 'integer', Rule::exists('purchase_documents', 'id')->where('type', 'purchase_order')],
            'decision_notes' => ['nullable', 'required_if:status,dismissed', 'string', 'min:3', 'max:2000'],
        ]));

        return back()->with('toast', ['type' => 'success', 'message' => __('Report closed.')]);
    }
}
