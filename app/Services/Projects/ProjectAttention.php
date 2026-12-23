<?php

namespace App\Services\Projects;

use App\Models\Installation;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Security\AssignedRecordAccess;
use App\Support\Time\BusinessTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Projects that need somebody to act today. The same rules feed the summary and the filter of the list. */
class ProjectAttention
{
    public const KEYS = ['blocked', 'overdue', 'no_technician', 'uninvoiced', 'no_reference'];

    private const SHOWN = 5;

    /** Work of the project itself; repairs and maintenance belong to after-sales. */
    private const KINDS = ['survey', 'installation', 'commissioning'];

    /** @return list<string> Lists this profile can consult; the rest are not available, which differs from empty. */
    public function available(User $user): array
    {
        $orders = $user->can('manage-operations');

        return array_values(array_filter(self::KEYS, fn (string $key) => match ($key) {
            'blocked', 'overdue' => $orders,
            'no_technician' => $orders && ! $user->hasRole('technician'),
            'uninvoiced' => $user->can('manage-quotes') && $user->can('view-finance'),
            default => $user->can('manage-installations'),
        }));
    }

    public function apply(Builder $query, string $key, User $user): Builder
    {
        abort_unless(in_array($key, $this->available($user), true), 403);

        return match ($key) {
            'blocked' => $query->where('installations.status', '!=', 'cancelled')->whereHas('workOrders', fn ($orders) => $this->blocked($orders, $user)),
            'overdue' => $query->where('installations.status', '!=', 'cancelled')->whereHas('workOrders', fn ($orders) => $this->overdue($orders, $user)),
            'no_technician' => $query->whereIn('installations.status', ['survey_booked', 'approved', 'scheduled', 'in_progress'])
                ->where(fn (Builder $q) => $q->whereHas('workOrders', fn ($orders) => $this->unassigned($orders, $user))
                    ->orWhere(fn (Builder $none) => $none->whereNull('installations.technician_user_id')
                        ->whereDoesntHave('workOrders', fn ($orders) => $this->open($orders, $user)->whereNotNull('assigned_user_id')))),
            'uninvoiced' => $this->uninvoiced($query, $user),
            'no_reference' => app(AssignedRecordAccess::class)->installations($query, $user)->where(fn (Builder $q) => $q->whereNull('installations.project_reference')->orWhere('installations.project_reference', '')),
        };
    }

    /** @return list<array{key: string, total: int, items: list<array<string, mixed>>}> */
    public function lists(User $user): array
    {
        return array_map(function (string $key) use ($user): array {
            $query = $this->apply(Installation::query(), $key, $user);
            $total = (clone $query)->count();

            return ['key' => $key, 'total' => $total, 'items' => $total ? $this->items($query, $key, $user) : []];
        }, $this->available($user));
    }

    /** @return list<array<string, mixed>> */
    private function items(Builder $query, string $key, User $user): array
    {
        $orders = match ($key) {
            'blocked' => fn ($q) => $this->blocked($q, $user),
            'overdue' => fn ($q) => $this->overdue($q, $user),
            'no_technician' => fn ($q) => $this->unassigned($q, $user),
            default => null,
        };
        $query->with('customer:id,first_name,last_name,company_name');
        if ($orders) {
            $query->with(['workOrders' => fn ($relation) => $orders($relation)->orderByRaw('COALESCE(scheduled_end, scheduled_start)')->orderBy('id')]);
        }

        return $query->orderBy($key === 'uninvoiced' ? 'installations.completed_date' : 'installations.id')->limit(self::SHOWN)->get()
            ->map(function (Installation $project) use ($key, $orders): array {
                $order = $orders ? $project->workOrders->first() : null;

                return [
                    'id' => $project->id,
                    'project_reference' => $project->project_reference,
                    'site_name' => $project->site_name,
                    'customer' => $project->customer?->company_name ?: trim($project->customer?->first_name.' '.$project->customer?->last_name),
                    'order' => $order ? $order->number.' · '.$order->title : null,
                    'date' => match ($key) {
                        'overdue' => ($order?->scheduled_end ?? $order?->scheduled_start)?->toDateString(),
                        'uninvoiced' => $project->completed_date?->toDateString(),
                        'no_reference' => $project->created_at?->toDateString(),
                        default => null,
                    },
                ];
            })->values()->all();
    }

    private function open($orders, User $user)
    {
        return $orders->whereIn('kind', self::KINDS)->whereNotIn('status', ['completed', 'cancelled'])
            ->when($user->hasRole('technician'), fn ($q) => $q->where('assigned_user_id', $user->id));
    }

    private function blocked($orders, User $user)
    {
        return $this->open($orders, $user)->where('status', 'blocked');
    }

    /** Blocked orders already have their own list. */
    private function overdue($orders, User $user)
    {
        return $this->open($orders, $user)->where('status', '!=', 'blocked')
            ->whereRaw('COALESCE(scheduled_end, scheduled_start) < ?', [BusinessTime::now()->format((new WorkOrder)->getDateFormat())]);
    }

    private function unassigned($orders, User $user)
    {
        return $this->open($orders, $user)->whereNull('assigned_user_id');
    }

    /**
     * Finished projects whose issued invoices do not reach the accepted quote. Without a quote, only those
     * finished by a work order and never invoiced: older records without orders give nothing to compare.
     */
    private function uninvoiced(Builder $query, User $user): Builder
    {
        $accepted = "(SELECT amount FROM quotes WHERE quotes.installation_id = installations.id AND quotes.status = 'accepted' ORDER BY quotes.id DESC LIMIT 1)";
        $invoiced = "COALESCE((SELECT SUM(amount) FROM sales_documents WHERE sales_documents.installation_id = installations.id AND type IN ('invoice', 'credit_note') AND status NOT IN ('draft', 'cancelled')), 0)";

        return $query->where('installations.status', 'completed')
            ->when(! $user->hasRole('admin'), fn (Builder $q) => $q->where('installations.commercial_user_id', $user->id))
            ->where(fn (Builder $q) => $q->where(DB::raw("ROUND($invoiced, 2)"), '<', DB::raw("ROUND($accepted, 2)"))
                ->orWhere(fn (Builder $direct) => $direct->whereDoesntHave('quotes', fn ($quotes) => $quotes->where('status', 'accepted'))
                    ->whereHas('workOrders', fn ($orders) => $orders->whereIn('kind', ['installation', 'commissioning'])->where('status', 'completed'))
                    ->whereRaw("$invoiced <= 0")));
    }
}
