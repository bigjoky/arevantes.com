<?php

namespace App\Http\Middleware;

use App\Models\DocumentDelivery;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Services\Security\AssignedRecordAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Non-administrators may only open and act on their own sales documents, and withdraw what they shared of them. */
class EnsureOwnSalesDocument
{
    public function __construct(private readonly AssignedRecordAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $document = $request->route('salesDocument');
        if ($document !== null) {
            $this->access->authorizeSalesDocument($user, $document instanceof SalesDocument ? $document : SalesDocument::findOrFail($document));
        }
        $delivery = $request->route('delivery');
        if ($delivery !== null) {
            $delivery = $delivery instanceof DocumentDelivery ? $delivery : DocumentDelivery::findOrFail($delivery);
            $shared = $delivery->quote ?: $delivery->salesDocument;
            abort_unless($shared, 404);
            $shared instanceof Quote
                ? abort_unless($this->access->ownsQuote($user, $shared), 403)
                : $this->access->authorizeSalesDocument($user, $shared);
        }

        return $next($request);
    }
}
