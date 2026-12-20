<?php

namespace App\Http\Controllers\Storefront;

use App\Exceptions\IssuedDocumentUnavailable;
use App\Http\Controllers\Controller;
use App\Models\SalesDocument;
use App\Models\Store\StoreOrderLink;
use App\Services\Documents\DocumentPdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/** Factura emitida de un pedido web, por enlace firmado (correo de confirmación y «Mi cuenta»). */
class OrderInvoiceController extends Controller
{
    public function show(int $order, DocumentPdf $pdf): Response
    {
        return $this->download($order, 'invoice', $pdf);
    }

    public function creditNote(int $order, DocumentPdf $pdf): Response
    {
        return $this->download($order, 'credit_note', $pdf);
    }

    private function download(int $order, string $type, DocumentPdf $pdf): Response
    {
        $invoice = StoreOrderLink::where('lunar_order_id', $order)->with('invoice.lines')->first()?->invoice;
        if ($invoice && $type === 'credit_note') {
            $invoice = SalesDocument::with('lines')->where('type', 'credit_note')->where('source_document_id', $invoice->id)->whereNotNull('locked_at')->latest('id')->first();
        }
        abort_unless($invoice && $invoice->locked_at, 404);
        try {
            $content = $pdf->render($invoice, $type);
        } catch (IssuedDocumentUnavailable) {
            abort(404);
        }

        return response($content, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.pdf"']);
    }

    /** Enlace firmado y con caducidad: sirve sin cuenta y no deja adivinar otros pedidos. */
    public static function url(int $orderId, int $days = 60, string $type = 'invoice'): string
    {
        return URL::temporarySignedRoute($type === 'credit_note' ? 'storefront.order.credit-note' : 'storefront.order.invoice', now()->addDays($days), ['order' => $orderId]);
    }
}
