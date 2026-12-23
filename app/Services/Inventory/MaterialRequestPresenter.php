<?php

namespace App\Services\Inventory;

use App\Models\MaterialRequest;
use App\Models\MaterialRequestLine;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Solicitud tal como la ven la app y la web. Sin precios ni importes. */
class MaterialRequestPresenter
{
    public const RELATIONS = [
        'user:id,name', 'reviewer:id,name', 'warehouse:id,code,name', 'workOrder:id,number', 'installation:id,project_reference,site_name',
        'lines.product:id,sku,name,unit_id,track_serials', 'lines.product.unit:id,symbol',
        'lines.purchaseDocument:id,number,supplier_number,type,status,expected_delivery_date,supplier_confirmed_delivery_date',
        'lines.purchaseDocument.derivedDocuments:id,source_document_id,number,type,status,expected_delivery_date,supplier_confirmed_delivery_date',
    ];

    /** @return array<string, mixed> */
    public static function present(MaterialRequest $request, User $viewer): array
    {
        $request->loadMissing(self::RELATIONS);
        $pending = $request->status === 'pending';

        return [
            'id' => $request->id,
            'status' => $request->status,
            'urgency' => $request->urgency,
            'needed_by' => $request->needed_by?->toDateString(),
            'notes' => $request->notes,
            'requester' => $request->user->only(['id', 'name']),
            'warehouse' => $request->warehouse?->only(['id', 'code', 'name']),
            'work_order' => $request->workOrder?->only(['id', 'number']),
            'installation' => $request->installation ? ['id' => $request->installation->id, 'reference' => $request->installation->project_reference ?: $request->installation->site_name ?: '#'.$request->installation->id] : null,
            'reviewer' => $request->reviewer?->name,
            'decision_notes' => $request->decision_notes,
            'lines' => $request->lines->map(self::line(...))->values()->all(),
            'can_cancel' => $pending && $request->user_id === $viewer->id,
            'can_cancel_lines' => $pending && $request->user_id === $viewer->id,
            'can_review' => $pending && Gate::forUser($viewer)->allows('review-material-requests'),
            'created_at' => $request->created_at->toIso8601String(),
            'reviewed_at' => $request->reviewed_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private static function line(MaterialRequestLine $line): array
    {
        $document = $line->purchaseDocument;
        $document = $document?->derivedDocuments->firstWhere('type', 'purchase_order') ?? $document;

        return [
            'id' => $line->id,
            'product' => $line->product ? [...$line->product->only(['id', 'sku', 'name']), 'unit' => $line->product->unit?->symbol, 'track_serials' => (bool) $line->product->track_serials] : null,
            'free_text' => $line->free_text,
            'quantity' => (float) $line->quantity,
            'decision' => $line->decision,
            'approved_quantity' => $line->approved_quantity === null ? null : (float) $line->approved_quantity,
            'fulfilled_quantity' => (float) $line->fulfilled_quantity,
            'purchase' => $document ? ['id' => $document->id, 'number' => $document->number, 'type' => $document->type, 'status' => $document->status, 'expected_on' => ($document->supplier_confirmed_delivery_date ?? $document->expected_delivery_date)?->toDateString()] : null,
        ];
    }
}
