<?php

namespace App\Services\Mobile;

use App\Models\Quote;
use App\Models\QuoteLine;
use App\Models\Unit;
use App\Services\Documents\DocumentFingerprint;

/** Presupuesto para la app: resumen, detalle con líneas y totales, y si se puede aceptar en persona. */
class QuotePresenter
{
    public function __construct(private DocumentFingerprint $fingerprints) {}

    public static function effectiveStatus(Quote $quote): string
    {
        return $quote->status === 'sent' && $quote->valid_until?->lt(today()) ? 'expired' : $quote->status;
    }

    /** Motivo por el que no se puede aceptar ahora; null si se puede. Mismas reglas que el portal. */
    public static function acceptanceBlocker(Quote $quote): ?string
    {
        return match (true) {
            $quote->status === 'accepted' => __('The quote is already accepted.'),
            $quote->status !== 'sent' => __('Only a sent quote can be accepted.'),
            ! in_array($quote->approval_status, ['not_required', 'approved'], true) => __('This quote requires commercial approval before it can be sent or accepted.'),
            (bool) $quote->valid_until?->lt(today()) => __('This quote has expired.'),
            default => null,
        };
    }

    /** @return array<string, mixed> */
    public static function summary(Quote $quote): array
    {
        return [
            'id' => $quote->id,
            'number' => $quote->number,
            'title' => self::title($quote),
            'status' => self::effectiveStatus($quote),
            'approval_status' => $quote->approval_status,
            'total' => (float) $quote->amount,
            'currency' => 'EUR',
            'issue_date' => $quote->issue_date?->toDateString(),
            'valid_until' => $quote->valid_until?->toDateString(),
            'opportunity_id' => $quote->opportunity_id,
            'can_accept' => self::acceptanceBlocker($quote) === null,
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Quote $quote): array
    {
        $quote->loadMissing(['customer', 'opportunity:id,code,title', 'lines.components', 'statusHistory']);
        $fingerprint = $this->fingerprints->for($quote);
        $units = Unit::whereIn('id', $quote->lines->pluck('unit_id')->filter()->unique())->pluck('symbol', 'id');
        $selected = $quote->lines->filter(fn (QuoteLine $line) => $line->is_selected !== false);
        $accepted = $quote->status === 'accepted'
            ? $quote->statusHistory->where('to_status', 'accepted')->sortByDesc('id')->first()
            : null;
        $blocker = self::acceptanceBlocker($quote);

        return [
            ...self::summary($quote),
            'version' => $quote->version,
            'notes' => $quote->notes,
            'customer' => $quote->customer ? ['id' => $quote->customer->id, ...CustomerContact::for($quote->customer)] : null,
            'opportunity' => $quote->opportunity?->only(['id', 'code', 'title']),
            'lines' => $quote->lines->sortBy('position')->map(fn (QuoteLine $line) => [
                'id' => $line->id,
                'parent_id' => $line->parent_line_id,
                'depth' => (int) $line->depth,
                'position' => (int) $line->position,
                'description' => $line->description,
                'quantity' => (float) $line->quantity,
                'unit' => $line->unit_id ? ($units[$line->unit_id] ?? null) : null,
                'unit_price' => (float) $line->unit_price,
                'discount_percent' => (float) $line->discount_percent,
                'tax_percent' => (float) $line->tax_percent,
                'subtotal' => (float) $line->subtotal,
                'tax_amount' => (float) $line->tax_amount,
                'total' => (float) $line->total,
                'selection_mode' => $line->selection_mode ?: 'included',
                'option_group' => $line->option_group,
                'is_selected' => $line->is_selected !== false,
            ])->values()->all(),
            'totals' => [
                'subtotal' => (float) $quote->subtotal,
                'discount' => (float) $quote->discount_amount,
                'taxes' => $selected->groupBy(fn (QuoteLine $line) => (string) (float) $line->tax_percent)
                    ->map(fn ($lines, $rate) => [
                        'rate' => (float) $rate,
                        'base' => round($lines->sum(fn (QuoteLine $line) => (float) $line->subtotal - (float) $line->discount_amount), 2),
                        'amount' => round($lines->sum(fn (QuoteLine $line) => (float) $line->tax_amount), 2),
                    ])->sortBy('rate')->values()->all(),
                'tax' => (float) $quote->tax_amount,
                'total' => (float) $quote->amount,
            ],
            'acceptance' => [
                'can_accept' => $blocker === null,
                'reason_if_not' => $blocker,
                'expected_version' => $fingerprint['version'],
                'expected_hash' => $fingerprint['hash'],
            ],
            'accepted' => $accepted ? [
                'accepted_at' => ($quote->accepted_at ?? $accepted->changed_at)?->toIso8601String(),
                'channel' => $accepted->channel,
                'signed_by_name' => $accepted->signed_by_name,
            ] : null,
        ];
    }

    private static function title(Quote $quote): string
    {
        return $quote->opportunity?->title
            ?: trim(__('Quote :number', ['number' => $quote->number]));
    }
}
