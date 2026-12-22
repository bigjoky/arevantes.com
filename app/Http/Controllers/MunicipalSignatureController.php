<?php

namespace App\Http\Controllers;

use App\Models\CompanyProfile;
use App\Rules\SafeUpload;
use App\Services\MunicipalProcedures\MunicipalOfficialForm;
use App\Services\MunicipalProcedures\MunicipalSignatureRequests;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Página pública del enlace de firma: el titular descarga los impresos rellenos
 * y sube la versión firmada. No requiere cuenta; el enlace caduca.
 */
class MunicipalSignatureController extends Controller
{
    private const MAX_KILOBYTES = 10240;

    public function show(Request $httpRequest, string $token, MunicipalSignatureRequests $requests, MunicipalityCatalog $catalog): HttpResponse
    {
        try {
            $request = $requests->resolve($token);
        } catch (HttpException $exception) {
            // Enlace caducado o anulado: el titular ve la explicación en la misma página, no un error genérico.
            abort_unless($exception->getStatusCode() === HttpResponse::HTTP_GONE, $exception->getStatusCode());

            return Inertia::render('shared/municipal-signature', [
                'company' => CompanyProfile::first()?->only(['legal_name', 'trade_name', 'email', 'phone']),
                'unavailable' => $exception->getMessage(),
            ])->toResponse($httpRequest)->setStatusCode(HttpResponse::HTTP_GONE);
        }
        $requests->markViewed($request);
        $procedure = $request->procedure;
        $pending = $requests->pending($request);
        $labels = [
            'official_form' => $catalog->procedure($procedure->municipality, $procedure->type)['official_form'] ?? 'Impreso oficial',
            'representation' => 'Modelo de representación (lo firman el titular y la empresa)',
        ];

        return Inertia::render('shared/municipal-signature', [
            'company' => CompanyProfile::first()?->only(['legal_name', 'trade_name', 'email', 'phone']),
            'token' => $token,
            'procedure' => [
                'label' => $catalog->procedure($procedure->municipality, $procedure->type)['label'] ?? $procedure->type,
                'municipality' => $catalog->municipality($procedure->municipality)['name'] ?? $procedure->municipality,
                'site' => $procedure->installation->siteSnapshot()['address'],
            ],
            'documents' => collect($request->documents)->map(fn (string $kind) => [
                'kind' => $kind,
                'label' => $labels[$kind] ?? $kind,
                'received' => ! in_array($kind, $pending, true),
            ])->values(),
            'completed' => $request->status === 'completed',
            'expiresAt' => $request->expires_at->toIso8601String(),
            'maxKilobytes' => self::MAX_KILOBYTES,
        ])->toResponse($httpRequest);
    }

    public function download(string $token, string $kind, MunicipalSignatureRequests $requests, MunicipalOfficialForm $forms): HttpResponse
    {
        $request = $requests->resolve($token);
        abort_unless($request->isOpen() && in_array($kind, $request->documents, true), 404);
        $procedure = $request->procedure;
        [$content, $filename] = match ($kind) {
            'official_form' => [$forms->render($procedure), $forms->filename($procedure)],
            'representation' => [$forms->renderRepresentation($procedure), $forms->representationFilename($procedure)],
            default => abort(404),
        };

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function upload(Request $httpRequest, string $token, string $kind, MunicipalSignatureRequests $requests): RedirectResponse
    {
        $request = $requests->resolve($token);
        abort_unless(in_array($kind, $request->documents, true), 404);
        $data = $httpRequest->validate(['file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES, new SafeUpload(['pdf'], self::MAX_KILOBYTES)]]);
        $requests->upload($request, $kind, $data['file']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Documento recibido. Gracias.']);

        return to_route('municipal-signatures.show', $token);
    }
}
