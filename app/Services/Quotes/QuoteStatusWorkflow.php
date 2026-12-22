<?php

namespace App\Services\Quotes;

use App\Models\Quote;
use App\Models\User;
use App\Services\Crm\OpportunitySalesCycle;
use App\Services\Finance\AcceptancePaymentManager;
use App\Services\Inventory\ProjectMaterialPlanner;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuoteStatusWorkflow
{
    public const STATUSES = ['draft', 'sent', 'accepted', 'rejected', 'expired'];

    public const REVISABLE_STATUSES = ['sent', 'expired', 'rejected'];

    private const TRANSITIONS = [
        'draft' => ['sent', 'accepted', 'rejected', 'expired'],
        'sent' => ['accepted', 'rejected', 'expired'],
        'accepted' => [],
        'rejected' => [],
        'expired' => [],
    ];

    public function __construct(
        private readonly ProjectMaterialPlanner $materials,
        private readonly QuoteOperationalPlanner $operations,
        private readonly OpportunitySalesCycle $salesCycle,
        private readonly AcceptancePaymentManager $acceptancePayments,
    ) {}

    public function assertCanTransition(Quote $quote, string $status, ?Carbon $effectiveAt = null): void
    {
        if (in_array($status, ['sent', 'accepted'], true) && $quote->valid_until?->lt(($effectiveAt ?? today())->copy()->startOfDay())) {
            throw ValidationException::withMessages(['status' => __('This quote has expired. Reopen it for revision with a new validity date before continuing.')]);
        }

        if (in_array($status, ['sent', 'accepted'], true) && ! in_array($quote->approval_status, ['not_required', 'approved'], true)) {
            throw ValidationException::withMessages([
                'status' => $quote->approval_status === 'rejected'
                    ? __('This quote was rejected during commercial approval and must be revised before it can continue.')
                    : __('This quote requires commercial approval before it can be sent or accepted.'),
            ]);
        }

        if ($quote->status === $status) {
            return;
        }

        if ($quote->status === 'accepted' && $quote->acceptanceInvoice()->exists()) {
            throw ValidationException::withMessages([
                'status' => __('An accepted quote with an issued acceptance invoice cannot change status. Correct the invoice first.'),
            ]);
        }

        if (! in_array($status, self::TRANSITIONS[$quote->status] ?? [], true)) {
            throw ValidationException::withMessages([
                'status' => __('The quote cannot move from :from to :to.', ['from' => $quote->status, 'to' => $status]),
            ]);
        }
    }

    /** @return array<int, string> */
    public function availableTransitions(Quote $quote): array
    {
        return collect(self::TRANSITIONS[$quote->status] ?? [])
            ->reject(fn (string $status) => in_array($status, ['sent', 'accepted'], true)
                && ! in_array($quote->approval_status, ['not_required', 'approved'], true))
            ->values()
            ->all();
    }

    public function apply(Quote $quote, string $status, ?User $actor = null, string $channel = 'internal', ?string $reason = null, ?Carbon $effectiveAt = null): void
    {
        DB::transaction(function () use ($quote, $status, $actor, $channel, $reason, $effectiveAt): void {
            $locked = Quote::lockForUpdate()->findOrFail($quote->id);
            $quote->setRawAttributes($locked->getAttributes(), true);
            $quote->unsetRelations();
            $this->assertCanTransition($quote, $status, $effectiveAt);
            if ($quote->status === $status) {
                return;
            }
            $from = $quote->status;
            $quote->update([
                'status' => $status,
                'sent_at' => $status === 'sent' && ! $quote->sent_at ? now() : $quote->sent_at,
                'accepted_at' => $status === 'accepted' ? now() : null,
            ]);
            $quote->statusHistory()->create([
                'changed_by' => $actor?->id,
                'from_status' => $from,
                'to_status' => $status,
                'channel' => $channel,
                'reason' => $reason,
                'changed_at' => now(),
            ]);

            if ($status === 'accepted' && $quote->installation) {
                // An accepted quote never sends work already scheduled, started or finished back to approved.
                $advanced = in_array($quote->installation->status, ['scheduled', 'in_progress', 'completed'], true);
                $quote->installation->update([...($advanced ? [] : ['status' => 'approved']), 'estimated_budget' => $quote->amount]);
                $this->materials->syncFromQuote($quote, $quote->installation);
                $this->operations->sync($quote, $quote->installation, $actor?->id);
            }

            if ($status === 'accepted') {
                $this->acceptancePayments->activate($quote);
            }

            if (! $quote->opportunity) {
                return;
            }

            if ($status === 'accepted') {
                $this->salesCycle->assertCanTransition($quote->opportunity, 'won');
                $quote->opportunity->stageChangeActorId = $actor?->id;
                $quote->opportunity->stageChangeReason = $reason ?: __('Quote :number accepted via :channel.', ['number' => $quote->number, 'channel' => $channel]);
                $quote->opportunity->update(['stage' => 'won', 'probability' => 100, 'lost_reason' => null, 'lost_reason_detail' => null, 'updated_by' => $actor?->id]);
                $this->salesCycle->synchronizeStage($quote->opportunity, $actor);
            } elseif ($status === 'rejected') {
                $this->salesCycle->assertCanTransition($quote->opportunity, 'lost');
                $quote->opportunity->stageChangeActorId = $actor?->id;
                $quote->opportunity->stageChangeReason = $reason ?: __('Quote :number rejected via :channel.', ['number' => $quote->number, 'channel' => $channel]);
                $quote->opportunity->update([
                    'stage' => 'lost',
                    'probability' => 0,
                    'lost_reason' => 'other',
                    'lost_reason_detail' => __('Quote :number rejected.', ['number' => $quote->number]),
                    'updated_by' => $actor?->id,
                ]);
                $this->salesCycle->synchronizeStage($quote->opportunity, $actor);
            }
        });
    }

    /**
     * Reopens a sent, expired or rejected quote as a draft of the same document so
     * the negotiation continues on the same opportunity. Shared links are revoked
     * and a lost opportunity returns to negotiation with a fresh assessment.
     */
    public function reopenForRevision(Quote $quote, User $actor, string $reason): void
    {
        DB::transaction(function () use ($quote, $actor, $reason): void {
            $locked = Quote::lockForUpdate()->findOrFail($quote->id);
            if (! in_array($locked->status, self::REVISABLE_STATUSES, true)) {
                throw ValidationException::withMessages(['status' => __('Only sent, expired or rejected quotes can be reopened for revision.')]);
            }

            $from = $locked->status;
            $locked->update(['status' => 'draft', 'accepted_at' => null]);
            $locked->statusHistory()->create([
                'changed_by' => $actor->id,
                'from_status' => $from,
                'to_status' => 'draft',
                'channel' => 'revision',
                'reason' => $reason,
                'changed_at' => now(),
            ]);
            $locked->deliveries()
                ->whereIn('status', ['pending', 'sent', 'viewed'])
                ->whereNull('revoked_at')
                ->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id]);

            $opportunity = $locked->opportunity;
            if ($opportunity?->stage === 'lost') {
                $opportunity->stageChangeActorId = $actor->id;
                $opportunity->stageChangeReason = __('Reopened to revise quote :number: :reason', ['number' => $locked->number, 'reason' => $reason]);
                // A reopened deal needs a fresh assessment rather than a terminal certainty.
                $opportunity->update(['stage' => 'negotiation', 'probability' => 10, 'lost_reason' => null, 'lost_reason_detail' => null, 'updated_by' => $actor->id]);
                $this->salesCycle->synchronizeStage($opportunity, $actor);
            }

            $quote->setRawAttributes($locked->fresh()->getAttributes(), true);
        });
    }

    public function recordInitial(Quote $quote, ?User $actor = null): void
    {
        $quote->refresh();
        $quote->statusHistory()->firstOrCreate(
            ['from_status' => null, 'to_status' => $quote->status],
            ['changed_by' => $actor?->id, 'channel' => 'internal', 'changed_at' => $quote->created_at ?? now()],
        );
    }
}
