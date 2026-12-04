<?php

namespace App\Services\Customers;

use App\Models\CrmActivity;
use App\Models\CustomerPortalEvent;
use App\Models\DocumentDelivery;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\SalesDocumentPayment;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Security\AssignedRecordAccess;
use Illuminate\Support\Collection;

class CustomerProfile
{
    /** @return array<string, mixed> */
    public function build(Person $customer, ?User $user = null): array
    {
        $can = fn (string $ability) => $user === null || $user->can($ability);
        $quotes = Quote::query()->when(! $can('manage-quotes'), fn ($q) => $q->whereRaw('1 = 0'))->when($user, fn ($q) => app(AssignedRecordAccess::class)->quotes($q, $user))
            ->with('installation:id,project_reference,site_name')
            ->where('person_id', $customer->id)
            ->latest('issue_date')
            ->latest('id')
            ->limit(12)
            ->get();
        $documents = SalesDocument::query()->when(! $can('manage-installations'), fn ($q) => $q->whereRaw('1 = 0'))
            ->where('person_id', $customer->id)
            ->latest('issue_date')
            ->latest('id')
            ->limit(12)
            ->get();
        $activities = CrmActivity::query()->when($user?->hasRole('technician'), fn ($q) => $q->where('assigned_user_id', $user->id))->when(! $can('manage-operations'), fn ($q) => $q->whereRaw('1 = 0'))
            ->with('installation:id,project_reference,site_name')
            ->where(fn ($query) => $query
                ->where('person_id', $customer->id)
                ->orWhereHas('installation', fn ($installation) => $installation->where('person_id', $customer->id)))
            ->latest()
            ->limit(12)
            ->get();
        $workOrders = WorkOrder::query()->when($user?->hasRole('technician'), fn ($q) => $q->where('assigned_user_id', $user->id))->when(! $can('manage-operations'), fn ($q) => $q->whereRaw('1 = 0'))
            ->with('installation:id,project_reference,site_name')
            ->whereHas('installation', fn ($query) => $query->where('person_id', $customer->id))
            ->latest()
            ->limit(12)
            ->get();
        $opportunities = Opportunity::query()
            ->where('person_id', $customer->id)
            ->latest()
            ->limit(12)
            ->get();
        $portalEvents = CustomerPortalEvent::query()
            ->where('person_id', $customer->id)
            ->latest('occurred_at')
            ->limit(20)
            ->get();
        $payments = SalesDocumentPayment::query()->when(! $can('manage-installations'), fn ($q) => $q->whereRaw('1 = 0'))
            ->with('document:id,person_id,number')
            ->whereHas('document', fn ($query) => $query->where('person_id', $customer->id))
            ->latest('paid_at')
            ->limit(12)
            ->get();
        $tickets = ServiceTicket::query()->when(! $can('manage-operations'), fn ($q) => $q->whereRaw('1 = 0'))
            ->with('installation:id,person_id,project_reference,site_name')
            ->whereHas('installation', fn ($query) => $query->where('person_id', $customer->id))
            ->latest()
            ->limit(12)
            ->get();
        $communications = DocumentDelivery::query()->when(! $can('manage-quotes') || ! $can('manage-installations'), fn ($q) => $q->whereRaw('1 = 0'))
            ->with(['quote:id,person_id,number', 'salesDocument:id,person_id,number'])
            ->where(fn ($query) => $query
                ->whereHas('quote', fn ($quote) => $quote->where('person_id', $customer->id))
                ->orWhereHas('salesDocument', fn ($document) => $document->where('person_id', $customer->id)))
            ->latest()
            ->limit(12)
            ->get();

        $invoices = SalesDocument::query()->when(! $can('manage-installations'), fn ($q) => $q->whereRaw('1 = 0'))->where('person_id', $customer->id)->where('type', 'invoice');

        return [
            'metrics' => [
                'billed' => round((float) (clone $invoices)->sum('amount'), 2),
                'outstanding' => round((float) (clone $invoices)->whereIn('status', ['issued', 'partial', 'overdue'])->selectRaw('coalesce(sum(amount - paid_amount), 0) as total')->value('total'), 2),
                'open_activities' => CrmActivity::query()->when($user?->hasRole('technician'), fn ($q) => $q->where('assigned_user_id', $user->id))->when(! $can('manage-operations'), fn ($q) => $q->whereRaw('1 = 0'))
                    ->where(fn ($query) => $query
                        ->where('person_id', $customer->id)
                        ->orWhereHas('installation', fn ($installation) => $installation->where('person_id', $customer->id)))
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->count(),
                'active_work_orders' => WorkOrder::query()->when($user?->hasRole('technician'), fn ($q) => $q->where('assigned_user_id', $user->id))->when(! $can('manage-operations'), fn ($q) => $q->whereRaw('1 = 0'))
                    ->whereHas('installation', fn ($query) => $query->where('person_id', $customer->id))
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->count(),
                'open_pipeline' => round((float) Opportunity::query()
                    ->where('person_id', $customer->id)
                    ->whereNotIn('stage', ['won', 'lost'])
                    ->sum('estimated_value'), 2),
                'open_tickets' => ServiceTicket::query()->when(! $can('manage-operations'), fn ($q) => $q->whereRaw('1 = 0'))
                    ->whereHas('installation', fn ($query) => $query->where('person_id', $customer->id))
                    ->whereNotIn('status', ['resolved', 'closed', 'cancelled'])
                    ->count(),
                'collected' => round((float) SalesDocumentPayment::query()->when(! $can('manage-installations'), fn ($q) => $q->whereRaw('1 = 0'))
                    ->whereHas('document', fn ($query) => $query->where('person_id', $customer->id))
                    ->sum('amount'), 2),
            ],
            'quotes' => $quotes->map(fn (Quote $quote) => [
                'id' => $quote->id,
                'number' => $quote->number,
                'status' => $quote->status,
                'amount' => (float) $quote->amount,
                'date' => $quote->issue_date?->toDateString(),
                'installation' => $quote->installation?->project_reference ?: $quote->installation?->site_name,
            ]),
            'documents' => $documents->map(fn (SalesDocument $document) => [
                'id' => $document->id,
                'number' => $document->number,
                'type' => $document->type,
                'status' => $document->status,
                'amount' => (float) $document->amount,
                'outstanding' => max(0, round((float) $document->amount - (float) $document->paid_amount, 2)),
                'date' => $document->issue_date?->toDateString(),
            ]),
            'timeline' => $this->timeline($quotes, $documents, $activities, $workOrders, $opportunities, $payments, $tickets, $communications, $portalEvents),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function timeline(Collection $quotes, Collection $documents, Collection $activities, Collection $workOrders, Collection $opportunities, Collection $payments, Collection $tickets, Collection $communications, Collection $portalEvents): Collection
    {
        $items = collect();

        $quotes->each(fn (Quote $quote) => $items->push([
            'id' => 'quote-'.$quote->id,
            'kind' => 'quote',
            'title' => __('Quote :number', ['number' => $quote->number]),
            'subtitle' => $quote->status.' · '.number_format((float) $quote->amount, 2, ',', '.').' EUR',
            'date' => ($quote->sent_at ?? $quote->created_at)?->toIso8601String(),
            'href' => route('quotes.show', $quote, false),
        ]));
        $documents->each(fn (SalesDocument $document) => $items->push([
            'id' => 'sale-'.$document->id,
            'kind' => 'document',
            'title' => ucfirst(str_replace('_', ' ', $document->type)).' '.$document->number,
            'subtitle' => $document->status.' · '.number_format((float) $document->amount, 2, ',', '.').' EUR',
            'date' => ($document->issued_at ?? $document->created_at)?->toIso8601String(),
            'href' => route('sales-documents.show', $document, false),
        ]));
        $activities->each(fn (CrmActivity $activity) => $items->push([
            'id' => 'activity-'.$activity->id,
            'kind' => 'activity',
            'title' => $activity->title,
            'subtitle' => $activity->type.' · '.$activity->status,
            'date' => ($activity->completed_at ?? $activity->created_at)?->toIso8601String(),
            'href' => route('operations.index', ['focus' => $activity->id], false),
        ]));
        $workOrders->each(fn (WorkOrder $workOrder) => $items->push([
            'id' => 'work-order-'.$workOrder->id,
            'kind' => 'work_order',
            'title' => $workOrder->number.' · '.$workOrder->title,
            'subtitle' => $workOrder->status.' · '.($workOrder->installation?->project_reference ?: $workOrder->installation?->site_name ?: __('Installation')),
            'date' => ($workOrder->completed_at ?? $workOrder->scheduled_start ?? $workOrder->created_at)?->toIso8601String(),
            'href' => route('work-orders.index', ['work_order' => $workOrder->id], false),
        ]));
        $opportunities->each(fn (Opportunity $opportunity) => $items->push([
            'id' => 'opportunity-'.$opportunity->id,
            'kind' => 'opportunity',
            'title' => $opportunity->code.' · '.$opportunity->title,
            'subtitle' => $opportunity->stage.' · '.number_format((float) $opportunity->estimated_value, 2, ',', '.').' EUR · '.$opportunity->probability.'%',
            'date' => $opportunity->updated_at?->toIso8601String(),
            'href' => route('opportunities.show', $opportunity, false),
        ]));
        $portalEvents->each(fn (CustomerPortalEvent $event) => $items->push([
            'id' => 'portal-event-'.$event->id,
            'kind' => 'portal',
            'title' => match ($event->event_type) {
                'portal_accessed' => __('Portal accessed'),
                'portal_invited' => __('Portal invitation sent'),
                'portal_access_revoked' => __('Portal access revoked'),
                'ticket_opened' => __('Ticket :number opened from portal', ['number' => $event->metadata['number'] ?? '']),
                'document_downloaded' => __('Document :number downloaded from portal', ['number' => $event->metadata['number'] ?? '']),
                'certificate_downloaded' => __('Certificate :name downloaded', ['name' => $event->metadata['name'] ?? '']),
                'document_accepted' => __('Document :number accepted in portal', ['number' => $event->metadata['number'] ?? '']),
                'document_accepted_in_person' => __('Quote :number signed in person by :name', ['number' => $event->metadata['number'] ?? '', 'name' => $event->metadata['signed_by_name'] ?? '']),
                'preferences_updated' => __('Portal notification preferences updated'),
                'survey_submitted' => __('Satisfaction survey received (:score/5)', ['score' => $event->metadata['score'] ?? '']),
                default => str($event->event_type)->headline()->toString(),
            },
            'subtitle' => __('Customer portal'),
            'date' => $event->occurred_at?->toIso8601String(),
            'href' => route('people.show', $event->person_id, false),
        ]));
        $payments->each(fn (SalesDocumentPayment $payment) => $items->push([
            'id' => 'payment-'.$payment->id,
            'kind' => 'payment',
            'title' => __('Payment for :number', ['number' => $payment->document?->number]),
            'subtitle' => number_format((float) $payment->amount, 2, ',', '.').' EUR · '.$payment->method,
            'date' => $payment->paid_at?->toIso8601String(),
            'href' => $payment->document ? route('sales-documents.show', $payment->document, false) : route('finance.index', [], false),
        ]));
        $tickets->each(fn (ServiceTicket $ticket) => $items->push([
            'id' => 'ticket-'.$ticket->id,
            'kind' => 'ticket',
            'title' => $ticket->number.' · '.$ticket->title,
            'subtitle' => $ticket->priority.' · '.$ticket->status,
            'date' => ($ticket->resolved_at ?? $ticket->created_at)?->toIso8601String(),
            'href' => route('after-sales.index', [], false),
        ]));
        $communications->each(function (DocumentDelivery $delivery) use ($items): void {
            $document = $delivery->quote ?? $delivery->salesDocument;
            $items->push([
                'id' => 'communication-'.$delivery->id,
                'kind' => 'communication',
                'title' => __('Commercial communication to :email', ['email' => $delivery->recipient_email]),
                'subtitle' => ($document?->number ?? __('Document')).' · '.$delivery->status,
                'date' => ($delivery->responded_at ?? $delivery->sent_at ?? $delivery->created_at)?->toIso8601String(),
                'href' => $delivery->quote
                    ? route('quotes.show', $delivery->quote, false)
                    : ($delivery->salesDocument ? route('sales-documents.show', $delivery->salesDocument, false) : route('people.index', [], false)),
            ]);
        });

        return $items->sortByDesc('date')->take(20)->values();
    }
}
