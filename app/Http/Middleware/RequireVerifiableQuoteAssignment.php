<?php

namespace App\Http\Middleware;

use App\Models\QuoteTemplate;
use App\Services\Security\AssignedRecordAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Non-administrators may only act on their own quotes: those of their
 * opportunities or installations, or created by them without an opportunity.
 * Templates are shared for reading; only their author or an administrator
 * may change or delete them.
 */
class RequireVerifiableQuoteAssignment
{
    public function __construct(private readonly AssignedRecordAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 403);
        if ($user->hasRole('admin')) {
            return $next($request);
        }
        $quote = $request->route('quote');
        if ($quote !== null) {
            abort_unless($this->access->ownsQuote($user, $quote), 403);
        }
        $template = $request->route('quoteTemplate');
        if ($template !== null) {
            $template = $template instanceof QuoteTemplate ? $template : QuoteTemplate::find($template);
            abort_unless($template && (int) $template->created_by === (int) $user->getKey(), 403);
        }
        foreach (['opportunity_id' => 'ownsOpportunity', 'person_id' => 'ownsCustomer'] as $field => $check) {
            if (! $request->isMethodSafe() && $request->filled($field)) {
                abort_unless($this->access->{$check}($user, $request->input($field)), 403);
            }
        }

        return $next($request);
    }
}
