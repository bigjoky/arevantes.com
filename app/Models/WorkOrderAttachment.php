<?php

namespace App\Models;

use App\Casts\PreciseInstant;
use App\Models\Concerns\HasPreciseInstants;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderAttachment extends Model
{
    use HasPreciseInstants;

    protected $touches = ['workOrder'];

    protected $fillable = ['uploaded_by', 'kind', 'evidence_key', 'document_version', 'customer_visible', 'publication_status', 'published_at', 'reviewed_by', 'reviewed_at', 'published_by', 'supersedes_attachment_id', 'original_name', 'path', 'mime_type', 'size', 'caption'];

    protected function casts(): array
    {
        return ['customer_visible' => 'boolean', 'published_at' => PreciseInstant::class.':latest', 'reviewed_at' => PreciseInstant::class];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function supersededAttachment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_attachment_id');
    }

    /** Evidence is fixed once the order closes; files added afterwards can still be corrected. */
    public function canBeDeletedFrom(WorkOrder $order): bool
    {
        if (in_array($this->publication_status, ['published', 'replaced'], true)) {
            return false;
        }

        return ! in_array($order->status, ['completed', 'cancelled'], true)
            || ($order->completed_at && $this->created_at->gt($order->completed_at));
    }
}
