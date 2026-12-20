<?php

namespace App\Http\Controllers\Storefront;

use App\Exceptions\IssuedDocumentUnavailable;
use App\Http\Controllers\Controller;
use App\Models\Store\StoreOrderLink;
use App\Services\Documents\DocumentPdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/** Factura emitida de un pedido web, por enlace firmado (correo de confirmación y «Mi cuenta»). */
class OrderInvoiceController extends Controller
{
    public function show(int $order, DocumentPdf $pdf): Response
    {
        $invoice = StoreOrderLink::where('lunar_order_id', $order)->with('invoice.lines')->first()?->invoice;
        abort_unless($invoice && $invoice->locked_at, 404);
        try {
            $content = $pdf->render($invoice, 'invoice');
        } catch (IssuedDocumentUnavailable) {
            abort(404);
        }

        return response($content, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.pdf"']);
    }

    /** Enlace firmado y con caducidad: sirve sin cuenta y no deja adivinar otros pedidos. */
    public static function url(int $orderId, int $days = 60): string
    {
        return URL::temporarySignedRoute('storefront.order.invoice', now()->addDays($days), ['order' => $orderId]);
    }
}
