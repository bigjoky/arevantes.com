<?php

namespace App\Http\Middleware;

use App\Models\CommercialRoutePlan;
use App\Models\CommercialRouteStop;
use App\Models\CrmActivity;
use App\Models\MobileOperation;
use App\Models\TimeEntry;
use App\Models\WorkOrder;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnsureMobileIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && Str::isUuid($key), 422, __('A valid Idempotency-Key UUID header is required.'));

        $operation = MobileOperation::firstOrCreate([
            'user_id' => $request->user()->id,
            'key' => $key,
        ], [
            'method' => $request->method(),
            'path' => $request->path(),
            'response_status' => 102,
            'response_body' => null,
        ]);
        if (! $operation->wasRecentlyCreated) {
            abort_unless($operation->method === $request->method() && $operation->path === $request->path(), 409, __('Idempotency key was already used for another operation.'));
            if ($operation->response_status === 102) {
                return new JsonResponse(['message' => __('This operation is being processed or requires review before retrying.')], 409, [
                    'Idempotency-In-Progress' => 'true',
                    'Retry-After' => '2',
                ]);
            }

            $order = $request->route('workOrder');
            if ($request->routeIs('api.mobile.v1.commercial.routes.store', 'api.mobile.v1.commercial.routes.stops.*')) {
                $plan = $request->route('routePlan');
                $planId = $plan instanceof CommercialRoutePlan ? $plan->getKey() : ($plan ?? data_get($operation->response_body, 'data.id'));
                abort_unless($planId && CommercialRoutePlan::query()->whereKey($planId)->where('user_id', $request->user()->id)->exists(), 403);
                $stop = $request->route('routeStop');
                if ($stop !== null) {
                    $stopId = $stop instanceof CommercialRouteStop ? $stop->getKey() : $stop;
                    abort_unless(CommercialRouteStop::query()->whereKey($stopId)->where('commercial_route_plan_id', $planId)->exists(), 403);
                }
            }
            $activity = $request->route('activity');
            if ($activity !== null) {
                $activityId = $activity instanceof CrmActivity ? $activity->getKey() : $activity;
                abort_unless(CrmActivity::query()->whereKey($activityId)->where('assigned_user_id', $request->user()->id)->exists(), 403);
            }
            $entry = $request->route('timeEntry');
            $clientUuid = $request->route('clientUuid');
            if ($entry !== null || $clientUuid !== null) {
                $entryId = $entry instanceof TimeEntry ? $entry->getKey() : $entry;
                $timeEntry = TimeEntry::query()->where('user_id', $request->user()->id)
                    ->when($entry !== null, fn (Builder $query) => $query->whereKey($entryId))
                    ->when($clientUuid !== null, fn (Builder $query) => $query->where('client_uuid', $clientUuid))
                    ->first();
                abort_unless($timeEntry !== null, 403);
                $order = $timeEntry->work_order_id;
            }
            if ($order !== null) {
                $id = $order instanceof WorkOrder ? $order->getKey() : $order;
                $accessible = WorkOrder::query()
                    ->where(fn (Builder $query) => $query->whereDoesntHave('serviceTicket.serviceCycleCommitment')
                        ->orWhereHas('serviceTicket.serviceCycleCommitment', fn (Builder $query) => $query->where('schedule_status', 'confirmed')))
                    ->when(! $request->user()->hasRole('admin'), fn (Builder $query) => $query->where('assigned_user_id', $request->user()->id));
                abort_unless($accessible->whereKey($id)->exists(), 403);
            }

            return new JsonResponse($operation->response_body, $operation->response_status, ['Idempotency-Replayed' => 'true']);
        }

        try {
            $response = $next($request);
            if ($response instanceof JsonResponse && $response->isSuccessful()) {
                $operation->update([
                    'response_status' => $response->getStatusCode(),
                    'response_body' => $response->getData(true),
                ]);
            } elseif ($response->isClientError()) {
                // A clear rejection did nothing: the app may correct it and retry with the same key.
                $operation->delete();
            }
        } catch (Throwable $exception) {
            // The action may already have committed. Keep the key reserved so a retry
            // cannot execute it twice when storing the response fails.
            throw $exception;
        }

        return $response;
    }
}
