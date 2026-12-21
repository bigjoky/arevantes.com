<?php

namespace App\Services\Finance;

use App\Models\CollectionAction;

/**
 * Shapes a customer invoice's collection follow-up (status, promise and recent history)
 * for the screens that show it: Facturación's invoice detail and Finanzas' budget data.
 */
class CollectionFollowUp
{
    public function present(?CollectionAction $action, int $events = 8): ?array
    {
        if (! $action) {
            return null;
        }

        return [
            'status' => $action->status,
            'resolution_reason' => $action->resolution_reason,
            'assigned_to' => $action->assigned_to,
            'assignee' => $action->assignee?->name,
            'contacted_on' => $action->contacted_on?->toDateString(),
            'promised_on' => $action->promised_on?->toDateString(),
            'promised_amount' => $action->promised_amount ? (float) $action->promised_amount : null,
            'next_action_on' => $action->next_action_on?->toDateString(),
            'resolved_at' => $action->resolved_at?->toIso8601String(),
            'notes' => $action->notes,
            'events' => $action->events->take($events)->map(fn ($event) => [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'status_from' => $event->status_from,
                'status_to' => $event->status_to,
                'promised_on' => $event->promised_on?->toDateString(),
                'promised_amount' => $event->promised_amount ? (float) $event->promised_amount : null,
                'next_action_on' => $event->next_action_on?->toDateString(),
                'notes' => $event->notes,
                'occurred_at' => $event->occurred_at->toIso8601String(),
                'creator' => $event->creator?->name,
            ])->values()->all(),
        ];
    }
}
