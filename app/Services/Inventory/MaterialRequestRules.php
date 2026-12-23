<?php

namespace App\Services\Inventory;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Reglas comunes a la web y la API móvil. */
class MaterialRequestRules
{
    /** @return array<string, mixed> */
    public static function create(Request $request): array
    {
        return $request->validate([
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('is_usable', true)->where('is_active', true)],
            'work_order_id' => ['nullable', 'integer', 'prohibits:installation_id'],
            'installation_id' => ['nullable', 'integer'],
            'needed_by' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'urgency' => ['nullable', Rule::in(['normal', 'urgent'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*' => ['array:product_id,free_text,quantity'],
            'lines.*.product_id' => ['nullable', 'required_without:lines.*.free_text', 'prohibits:lines.*.free_text', 'integer', Rule::exists('products', 'id')->where('track_stock', true)->where('is_active', true)],
            'lines.*.free_text' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999'],
        ]);
    }

    /** @return array{lines: list<array<string, mixed>>, decision_notes?: ?string} */
    public static function approve(Request $request): array
    {
        return $request->validate([
            'decision_notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.decision' => ['required', Rule::in(['stock', 'purchase', 'reject'])],
            'lines.*.quantity' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.warehouse_id' => ['nullable', 'integer'],
            'lines.*.supplier_id' => ['nullable', 'integer'],
            'lines.*.serials' => ['nullable', 'string', 'max:10000'],
        ]);
    }

    public static function reject(Request $request): string
    {
        return $request->validate(['decision_notes' => ['required', 'string', 'min:3', 'max:2000']])['decision_notes'];
    }
}
