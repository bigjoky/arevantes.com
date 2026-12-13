<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Rules\SafeUpload;
use App\Services\Documents\DocumentPdf;
use App\Services\Mobile\CommercialAccess;
use App\Services\Mobile\QuotePresenter;
use App\Services\Quotes\InPersonQuoteAcceptance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Presupuestos del comercial en la app: detalle, PDF y aceptación firmada en persona. */
class QuoteController extends Controller
{
    public function show(Request $request, Quote $quote, CommercialAccess $access, QuotePresenter $presenter): JsonResponse
    {
        abort_unless($access->ownsQuote($request->user(), $quote), 404);

        return response()->json(['data' => $presenter->detail($quote)]);
    }

    public function pdf(Request $request, Quote $quote, CommercialAccess $access, DocumentPdf $pdf): Response
    {
        abort_unless($access->ownsQuote($request->user(), $quote), 404);

        return response($pdf->render($quote->load('lines'), 'quote'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$quote->number.'.pdf"',
        ]);
    }

    public function accept(Request $request, Quote $quote, CommercialAccess $access, InPersonQuoteAcceptance $acceptance, QuotePresenter $presenter): JsonResponse
    {
        abort_unless($access->ownsQuote($request->user(), $quote), 404);
        $data = $request->validate([
            'expected_version' => ['required', 'string', 'max:80'],
            'expected_hash' => ['required', 'string', 'size:64'],
            'signed_by_name' => ['required', 'string', 'max:255'],
            'signed_by_tax_id' => ['nullable', 'string', 'max:40'],
            'accepted_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String(), 'after_or_equal:'.($quote->issue_date?->toDateString() ?? '1900-01-01')],
            'signature' => ['required', 'file', new SafeUpload(['png'], 1024)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $updated = $acceptance->accept($quote, $data, $request->file('signature'), $request->user(), $request);

        return response()->json(['data' => $presenter->detail($updated)]);
    }
}
