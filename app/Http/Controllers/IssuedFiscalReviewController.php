<?php

namespace App\Http\Controllers;

use App\Models\CompanyProfile;
use App\Models\IssuedFiscalReview;
use App\Models\SalesDocument;
use App\Services\Tax\IssuedFiscalReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class IssuedFiscalReviewController extends Controller
{
    public function show(Request $request, SalesDocument $salesDocument, IssuedFiscalReviewService $service)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        abort_if(CompanyProfile::count() > 1, 409);
        $available = Schema::hasTable('issued_fiscal_reviews');
        $reviews = $available ? IssuedFiscalReview::where('sales_document_id', $salesDocument->id)
            ->with('reviewedBy:id,name')->latest('id')->get() : collect();
        $review = $reviews->first();

        return Inertia::render('tax/issued-classification', [
            // Plain date: serialized with its time zone it would show the previous day.
            'document' => [...$salesDocument->only(['id', 'number', 'type']), 'issue_date' => $salesDocument->issue_date?->toDateString()],
            'revision' => $service->fingerprint($salesDocument),
            'review' => $review ? ['operation_class' => $review->operation_class, 'accrued_on' => $review->accrued_on->toDateString(), 'source_reference' => $review->source_reference, 'reason' => $review->reason, 'reviewed_at' => $review->created_at->toIso8601String(), 'reviewed_by' => $review->reviewedBy?->name, 'reviewed_by_id' => $review->reviewed_by, 'current' => $service->current($salesDocument, $review)] : null,
            'history' => $reviews->map(fn (IssuedFiscalReview $item) => [
                'id' => $item->id,
                'version' => data_get($item->evidence_snapshot, 'version'),
                'operation_class' => $item->operation_class,
                'accrued_on' => $item->accrued_on->toDateString(),
                'source_reference' => $item->source_reference,
                'reason' => $item->reason,
                'reviewed_at' => $item->created_at->toIso8601String(),
                'reviewed_by' => $item->reviewedBy?->name,
                'reviewed_by_id' => $item->reviewed_by,
                'confirmation' => data_get($item->evidence_snapshot, 'confirmation', []),
                'fingerprint' => $item->evidence_fingerprint,
                'evidence_snapshot' => $item->evidence_snapshot,
                'current' => $service->current($salesDocument, $item),
            ])->values(),
            'available' => $available,
        ]);
    }

    public function store(Request $request, SalesDocument $salesDocument, IssuedFiscalReviewService $service)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        abort_unless(Schema::hasTable('issued_fiscal_reviews'), 503);
        $data = $request->validate(['revision' => 'required|string|size:64', 'accrued_on' => 'required|date_format:Y-m-d', 'source_reference' => 'required|string|max:255', 'reason' => 'required|string|max:1000', 'confirmed' => 'accepted']);
        $service->save($salesDocument, $data, $request->user()->id);

        return back()->with('toast', ['type' => 'success', 'message' => 'Revisión fiscal registrada.']);
    }
}
