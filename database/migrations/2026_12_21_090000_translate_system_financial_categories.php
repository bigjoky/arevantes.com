<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NAMES = [
        'sales_revenue' => ['Sales revenue', 'Ventas'],
        'other_revenue' => ['Other revenue', 'Otros ingresos'],
        'operating_costs' => ['Operating costs', 'Gastos de explotación'],
        'payroll_costs' => ['Payroll costs', 'Gastos de personal'],
        'tax_costs' => ['Taxes and duties', 'Tributos'],
        'customer_collections' => ['Customer collections', 'Cobros de clientes'],
        'financing_inflows' => ['Financing inflows', 'Financiación recibida'],
        'supplier_payments' => ['Supplier payments', 'Pagos a proveedores'],
        'payroll_payments' => ['Payroll payments', 'Pago de nóminas'],
        'tax_payments' => ['Tax payments', 'Pago de impuestos'],
        'debt_service' => ['Debt service', 'Cuotas de préstamos'],
        'other_cash_out' => ['Other cash outflows', 'Otros pagos'],
    ];

    /** Only the seeded wording changes: codes, links and any name edited by hand stay as they are. */
    public function up(): void
    {
        foreach (self::NAMES as $code => [$english, $spanish]) {
            DB::table('financial_categories')->where('code', $code)->where('is_system', true)->where('name', $english)->update(['name' => $spanish, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (self::NAMES as $code => [$english, $spanish]) {
            DB::table('financial_categories')->where('code', $code)->where('is_system', true)->where('name', $spanish)->update(['name' => $english, 'updated_at' => now()]);
        }
    }
};
