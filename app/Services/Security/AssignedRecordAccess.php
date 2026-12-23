<?php

namespace App\Services\Security;

use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\ValidationException;

/**
 * Record ownership for non-administrators: each commercial works on their own
 * opportunities, the quotes of those opportunities and the customers linked to them.
 */
class AssignedRecordAccess
{
    public function scope(Builder $query, User $user, string $assignmentColumn): Builder
    {
        return $query->when(! $user->hasRole('admin'), fn (Builder $query) => $query->where($assignmentColumn, $user->getKey()));
    }

    public function authorize(User $user, Model $record, string $assignmentColumn): void
    {
        abort_unless($user->hasRole('admin') || ($record->getAttribute($assignmentColumn) !== null && (string) $record->getAttribute($assignmentColumn) === (string) $user->getKey()), 403);
    }

    /** Customers the user registered or works on through opportunities, installations, work orders or quotes. */
    public function customers(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }
        $id = $user->getKey();
        $table = $query->getModel()->getTable();

        return $query->where(fn (Builder $q) => $q->where("$table.owner_user_id", $id)
            ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('opportunities')->whereColumn('opportunities.person_id', "$table.id")->where('opportunities.owner_user_id', $id))
            ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('installations')->whereColumn('installations.person_id', "$table.id")
                ->where(fn (QueryBuilder $mine) => $mine->where('installations.commercial_user_id', $id)->orWhere('installations.technician_user_id', $id)))
            ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('work_orders')->join('installations', 'installations.id', '=', 'work_orders.installation_id')
                ->whereColumn('installations.person_id', "$table.id")
                ->where(fn (QueryBuilder $mine) => $this->involves($mine, 'work_orders', $id)))
            ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('installation_person')->join('installations', 'installations.id', '=', 'installation_person.installation_id')
                ->whereColumn('installation_person.person_id', "$table.id")->where('installations.commercial_user_id', $id))
            ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('quotes')->whereColumn('quotes.person_id', "$table.id")->where('quotes.created_by', $id)));
    }

    /** Quotes of the user's opportunities or installations, or created by them or for their customers outside another commercial's opportunity. */
    public function quotes(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }
        $id = $user->getKey();

        return $query->where(fn (Builder $q) => $q
            ->whereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('opportunities')->whereColumn('opportunities.id', 'quotes.opportunity_id')->where('opportunities.owner_user_id', $id))
            ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('installations')->whereColumn('installations.id', 'quotes.installation_id')->where('installations.commercial_user_id', $id))
            ->orWhere(fn (Builder $own) => $own->where(fn (Builder $mine) => $mine->where('quotes.created_by', $id)
                ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('people')->whereColumn('people.id', 'quotes.person_id')->where('people.owner_user_id', $id)))->where(fn (Builder $free) => $free->whereNull('quotes.opportunity_id')
                ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('opportunities')->whereColumn('opportunities.id', 'quotes.opportunity_id')->whereNull('opportunities.owner_user_id')))));
    }

    public function ownsCustomer(User $user, Person|int|string $person): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }
        $id = $person instanceof Person ? $person->getKey() : $person;

        return is_numeric($id) && $this->customers(Person::withTrashed()->whereKey((int) $id), $user)->exists();
    }

    /**
     * Customers and installations a quote or sales document form may offer. A document
     * being edited keeps the ones it already has.
     *
     * @return array{customers: Collection<int, Person>, installations: Collection<int, Installation>}
     */
    public function documentParties(User $user, Quote|SalesDocument|null $current = null): array
    {
        return [
            'customers' => Person::query()->where('category', 'customer')
                ->where(fn (Builder $q) => $this->customers($q, $user)->when($current?->person_id, fn (Builder $q, $id) => $q->orWhere('people.id', $id)))
                ->orderBy('company_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'company_name', 'payment_terms_days']),
            'installations' => Installation::query()
                ->where(fn (Builder $q) => $this->installations($q, $user)->when($current?->installation_id, fn (Builder $q, $id) => $q->orWhere('installations.id', $id)))
                ->orderBy('project_reference')->get(['id', 'person_id', 'project_reference', 'site_name']),
        ];
    }

    /** @param array<string, mixed> $data */
    public function authorizeDocumentParties(User $user, array $data, Quote|SalesDocument|null $current = null): void
    {
        foreach (['person_id' => $this->ownsCustomer(...), 'installation_id' => $this->ownsInstallation(...)] as $field => $owns) {
            $id = $data[$field] ?? null;
            abort_unless($id === null || (int) $id === (int) $current?->getAttribute($field) || $owns($user, $id), 403);
        }
    }

    /**
     * Sales documents created by the user, or of their customers or installations.
     * Accepts plain queries through $table, the alias in use.
     *
     * @template TQuery of Builder|QueryBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function salesDocuments(Builder|QueryBuilder $query, User $user, string $table = 'sales_documents'): Builder|QueryBuilder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }
        $id = $user->getKey();

        return $query->where(fn (Builder|QueryBuilder $q) => $q->where("$table.created_by", $id)
            ->orWhereIn("$table.person_id", $this->customers(Person::withTrashed(), $user)->select('people.id'))
            ->orWhereIn("$table.installation_id", $this->installations(Installation::query(), $user)->select('installations.id')));
    }

    public function authorizeSalesDocument(User $user, SalesDocument $document): void
    {
        abort_unless($this->salesDocuments(SalesDocument::query()->whereKey($document->getKey()), $user)->exists(), 403);
    }

    public function ownsQuote(User $user, Quote|int|string $quote): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }
        $id = $quote instanceof Quote ? $quote->getKey() : $quote;

        return is_numeric($id) && $this->quotes(Quote::query()->whereKey((int) $id), $user)->exists();
    }

    public function ownsOpportunity(User $user, Opportunity|int|string $opportunity): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }
        $id = $opportunity instanceof Opportunity ? $opportunity->getKey() : $opportunity;

        return is_numeric($id) && Opportunity::withTrashed()->whereKey((int) $id)->where('owner_user_id', $user->getKey())->exists();
    }

    /** The same rule as ownsInstallation(), for lists and selectors. */
    public function installations(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }
        $id = $user->getKey();

        return $query->where(fn (Builder $q) => $q->where('installations.commercial_user_id', $id)
            ->orWhere('installations.technician_user_id', $id)
            ->orWhereIn('installations.person_id', $this->customers(Person::withTrashed(), $user)->select('people.id')));
    }

    /** Installations the user sells or executes, or that belong to one of their customers. */
    public function ownsInstallation(User $user, Installation|int|string|null $installation): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }
        if (! $installation instanceof Installation) {
            $installation = is_numeric($installation) ? Installation::query()->whereKey((int) $installation)->first(['id', 'person_id', 'commercial_user_id', 'technician_user_id']) : null;
        }

        return $installation !== null && ((string) $installation->commercial_user_id === (string) $user->getKey()
            || (string) $installation->technician_user_id === (string) $user->getKey()
            || ($installation->person_id !== null && $this->ownsCustomer($user, $installation->person_id)));
    }

    /** A commercial who registers a project nobody else leads becomes its commercial, so it stays theirs to complete. */
    public function keepWithCreator(Installation $installation, User $user): void
    {
        if ($user->hasRole('commercial') && $installation->commercial_user_id === null && ! $this->ownsInstallation($user, $installation)) {
            $installation->update(['commercial_user_id' => $user->getKey()]);
        }
    }

    /** A customer nobody works on yet: no owner and no commercial, technical or authored record linked to it. */
    public function isUnassignedCustomer(Person $person): bool
    {
        if ($person->owner_user_id !== null) {
            return false;
        }
        $id = $person->getKey();

        return ! Opportunity::withTrashed()->where('person_id', $id)->whereNotNull('owner_user_id')->exists()
            && ! Installation::query()->where('person_id', $id)->where(fn (Builder $q) => $q->whereNotNull('commercial_user_id')->orWhereNotNull('technician_user_id'))->exists()
            && ! Quote::query()->where('person_id', $id)->whereNotNull('created_by')->exists();
    }

    /** Technicians act only on the orders they go to; everyone else, only on the orders they can open. */
    public function authorizeWorkOrder(User $user, WorkOrder $order): void
    {
        abort_unless($user->hasRole('technician')
            ? WorkOrder::query()->whereKey($order->getKey())->involving($user->getKey())->exists()
            : $this->workOrders(WorkOrder::query(), $user)->whereKey($order->getKey())->exists(), 403);
    }

    /** The rest of the team works on the order, but only the person in charge changes its data or its state and closes it. */
    public function leadsWorkOrder(User $user, WorkOrder $order): bool
    {
        return ! $user->hasRole('technician') || $order->assigned_user_id === $user->getKey();
    }

    public function authorizeLeading(User $user, WorkOrder $order): void
    {
        $this->authorizeWorkOrder($user, $order);
        abort_unless($this->leadsWorkOrder($user, $order), 403, __('Only the person in charge of this work order can do this.'));
    }

    /**
     * Whoever can act on an order may move it in time. Changing its technician or vehicle
     * stays with administrators and with the person already assigned to it.
     *
     * @param  array<string, mixed>  $changes
     */
    public function authorizeReschedule(User $user, WorkOrder $order, array $changes): void
    {
        $this->authorizeWorkOrder($user, $order);
        if ($user->hasRole('admin') || (string) $order->assigned_user_id === (string) $user->getKey()) {
            return;
        }
        foreach (['assigned_user_id', 'vehicle_id', 'vehicle_required', 'installation_id'] as $field) {
            if (array_key_exists($field, $changes) && (int) $changes[$field] !== (int) $order->getAttribute($field)) {
                throw ValidationException::withMessages([$field => __('Only an administrator can change the technician, the vehicle or the installation.')]);
            }
        }
    }

    /** Work orders the user goes to, created by them or belonging to an installation they sell or execute. */
    public function workOrders(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }
        $id = $user->getKey();
        $table = $query->getModel()->getTable();

        return $query->where(fn (Builder $q) => $q->where(fn (Builder $mine) => $this->involves($mine, $table, $id))->orWhere("$table.created_by", $id)
            ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('installations')->whereColumn('installations.id', "$table.installation_id")
                ->where(fn (QueryBuilder $mine) => $mine->where('installations.commercial_user_id', $id)->orWhere('installations.technician_user_id', $id))));
    }

    /** The user goes to the order, in charge or as part of the team. Accepts plain and model queries. */
    private function involves(Builder|QueryBuilder $query, string $table, int $userId): Builder|QueryBuilder
    {
        return $query->where("$table.assigned_user_id", $userId)
            ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('work_order_crew')->whereColumn('work_order_crew.work_order_id', "$table.id")->where('work_order_crew.user_id', $userId));
    }
}
