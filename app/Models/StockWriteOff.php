<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A damaged, defective or lost unit kept in quarantine until it is written off or released. */
class StockWriteOff extends Model
{
    public const REASONS = ['breakage', 'defect', 'loss', 'theft', 'obsolescence', 'other'];

    public const RESPONSIBLE_PARTIES = ['internal', 'carrier', 'supplier', 'customer', 'third_party', 'unknown'];

    public const STATUSES = ['quarantined', 'written_off', 'released'];

    public const CLAIM_PARTIES = ['supplier', 'carrier', 'insurer', 'other'];

    public const CLAIM_STATUSES = ['open', 'accepted', 'rejected'];

    public const ATTACHMENT_KINDS = ['evidence', 'disposal_certificate', 'claim'];

    /** Spanish labels for the fiscal register export. */
    private const LABELS = [
        'status' => ['quarantined' => 'En cuarentena', 'written_off' => 'Dada de baja', 'released' => 'Recuperada'],
        'reason' => ['breakage' => 'Rotura', 'defect' => 'Defecto', 'loss' => 'Pérdida', 'theft' => 'Robo', 'obsolescence' => 'Obsolescencia', 'other' => 'Otro'],
        'party' => ['internal' => 'Interno', 'carrier' => 'Transportista', 'supplier' => 'Proveedor', 'customer' => 'Cliente', 'third_party' => 'Tercero', 'unknown' => 'Desconocido'],
        'claim_party' => ['supplier' => 'Proveedor', 'carrier' => 'Transportista', 'insurer' => 'Aseguradora', 'other' => 'Otro'],
        'claim_status' => ['open' => 'Abierta', 'accepted' => 'Aceptada', 'rejected' => 'Rechazada'],
    ];

    public static function label(string $group, ?string $value): string
    {
        return $value === null ? '' : (self::LABELS[$group][$value] ?? $value);
    }

    protected $fillable = [
        'number', 'product_id', 'origin_warehouse_id', 'quarantine_warehouse_id', 'installation_id',
        'quantity', 'unit_cost', 'total_cost', 'serials', 'reason', 'responsible_party', 'description', 'occurred_on',
        'status', 'claim_party', 'claim_reference', 'claim_status', 'claimed_amount', 'recovered_amount',
        'disposal_reference', 'resolution_notes', 'approval_required', 'reported_by', 'approved_by', 'resolved_by',
        'quarantine_movement_id', 'resolution_movement_id', 'resolution_warehouse_id', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'total_cost' => 'decimal:2',
            'claimed_amount' => 'decimal:2',
            'recovered_amount' => 'decimal:2',
            'serials' => 'array',
            'occurred_on' => 'date:Y-m-d',
            'approval_required' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function originWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'origin_warehouse_id');
    }

    public function quarantineWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'quarantine_warehouse_id');
    }

    public function resolutionWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'resolution_warehouse_id');
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function quarantineMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'quarantine_movement_id');
    }

    public function resolutionMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'resolution_movement_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(StockWriteOffAttachment::class);
    }
}
