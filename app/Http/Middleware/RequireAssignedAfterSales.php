<?php

namespace App\Http\Middleware;

use App\Models\MaintenancePlan;
use App\Models\SerialNumber;
use App\Models\ServiceCorrectiveAction;
use App\Models\ServiceCorrectivePlan;
use App\Models\ServiceCorrectiveProposal;
use App\Models\ServiceCycleCommitment;
use App\Models\ServiceCycleDeviation;
use App\Models\ServiceTicket;
use App\Services\Security\AssignedRecordAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Commercials only act on the after-sales of their own projects. With "specialist",
 * whoever does not work in after-sales (purchasing, finance) keeps the decision
 * their own permission grants.
 */
class RequireAssignedAfterSales
{
    /** Route parameter => record and path to the one that holds the installation. */
    private const RECORDS = [
        'ticket' => [ServiceTicket::class, null],
        'plan' => [MaintenancePlan::class, null],
        'serial' => [SerialNumber::class, null],
        'commitment' => [ServiceCycleCommitment::class, 'maintenancePlan'],
        'deviation' => [ServiceCycleDeviation::class, 'commitment.maintenancePlan'],
        'correctivePlan' => [ServiceCorrectivePlan::class, 'maintenancePlan'],
        'correctiveAction' => [ServiceCorrectiveAction::class, 'plan.maintenancePlan'],
        'correctiveProposal' => [ServiceCorrectiveProposal::class, 'plan.maintenancePlan'],
    ];

    public function __construct(private readonly AssignedRecordAccess $access) {}

    public function handle(Request $request, Closure $next, string $scope = 'all'): Response
    {
        $user = $request->user();
        abort_unless($user, 403);
        if (! $user->hasRole('commercial') || ($scope === 'specialist' && ! $user->can('manage-operations'))) {
            return $next($request);
        }

        foreach (self::RECORDS as $parameter => [$model, $path]) {
            $id = $request->route($parameter);
            // Unknown records follow their course to the usual 404.
            $record = is_numeric($id) ? $model::query()->find((int) $id) : null;
            if ($record !== null) {
                $this->authorize($user, data_get($record, $path === null ? 'installation_id' : $path.'.installation_id'));
            }
        }
        if ($request->filled('installation_id')) {
            $this->authorize($user, $request->input('installation_id'));
        }

        return $next($request);
    }

    private function authorize($user, mixed $installation): void
    {
        abort_unless($this->access->ownsInstallation($user, is_numeric($installation) ? (int) $installation : null), 403, 'La postventa de este proyecto la lleva otra persona.');
    }
}
