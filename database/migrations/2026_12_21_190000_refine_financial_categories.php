<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NEW = [
        'material_costs' => ['Materiales y mercancía', 'costs'],
        'subcontract_costs' => ['Subcontratas', 'costs'],
        'vehicle_costs' => ['Vehículos y desplazamientos', 'costs'],
        'premises_costs' => ['Local y suministros', 'costs'],
        'financial_costs' => ['Gastos financieros', 'costs'],
        'other_cash_in' => ['Otras entradas', 'cash_in'],
    ];

    /** code => [name until now, new name] */
    private const RENAMED = [
        'operating_costs' => ['Gastos de explotación', 'Servicios y otros gastos'],
        'tax_costs' => ['Tributos', 'Impuestos y amortizaciones'],
        'payroll_payments' => ['Pago de nóminas', 'Nóminas y Seguridad Social'],
        'debt_service' => ['Cuotas de préstamos', 'Préstamos y tarjetas'],
    ];

    /** Chart prefixes that leave «Gastos de explotación»; the longest one wins. */
    private const ACCOUNTS = [
        'material_costs' => ['60', '61'], 'subcontract_costs' => ['607'], 'vehicle_costs' => ['624', '6281', '6291'],
        'premises_costs' => ['621', '622', '628'], 'financial_costs' => ['66'], 'tax_costs' => ['68', '69'],
    ];

    private const VEHICLE_ACCOUNTS = ['62810000' => ['628', 'Combustible y energía de vehículos'], '62910000' => ['629', 'Viajes y dietas']];

    private const EXPENSE_TYPES = ['materials' => '60200000', 'fuel' => '62810000', 'travel' => '62910000', 'services' => '62300000', 'utilities' => '62800000'];

    /** Posted entries are not touched: only names, links and the account proposed for new expenses. */
    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::NEW as $code => [$name, $group]) {
                DB::table('financial_categories')->insertOrIgnore(['code' => $code, 'name' => $name, 'reporting_group' => $group, 'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach (self::RENAMED as $code => [$before, $after]) {
                DB::table('financial_categories')->where(['code' => $code, 'is_system' => true, 'name' => $before])->update(['name' => $after, 'updated_at' => now()]);
            }
            $ids = DB::table('financial_categories')->pluck('id', 'code');

            foreach (self::VEHICLE_ACCOUNTS as $code => [$parent, $name]) {
                if (DB::table('ledger_accounts')->where('code', $parent)->exists()) {
                    DB::table('ledger_accounts')->insertOrIgnore(['code' => $code, 'name' => $name, 'type' => 'expense', 'parent_code' => $parent, 'level' => 8, 'is_postable' => true, 'is_active' => true, 'source' => 'custom', 'financial_category_id' => $ids['operating_costs'], 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $prefixes = collect(self::ACCOUNTS)->flatMap(fn ($codes, $category) => collect($codes)->mapWithKeys(fn ($prefix) => ['p'.$prefix => $category]))->sortBy(fn ($category, $prefix) => strlen($prefix));
            // From short to long, each one only over what the previous default or a shorter prefix assigned.
            $assigned = [$ids['operating_costs']];
            foreach ($prefixes as $prefix => $category) {
                DB::table('ledger_accounts')->where('type', 'expense')->where('code', 'like', substr($prefix, 1).'%')->whereIn('financial_category_id', $assigned)->update(['financial_category_id' => $ids[$category], 'updated_at' => now()]);
                $assigned[] = $ids[$category];
            }
            foreach (self::EXPENSE_TYPES as $type => $account) {
                if (DB::table('ledger_accounts')->where(['code' => $account, 'is_active' => true, 'is_postable' => true])->exists()) {
                    DB::table('expense_categories')->where('code', $type)->whereIn('expense_account_code', ['629', '62900000'])->update(['expense_account_code' => $account, 'updated_at' => now()]);
                }
            }
        });
    }

    /** The two accounts stay, as they may already have postings; so do new categories already in use. */
    public function down(): void
    {
        DB::transaction(function () {
            $ids = DB::table('financial_categories')->pluck('id', 'code');
            foreach (self::EXPENSE_TYPES as $type => $account) {
                DB::table('expense_categories')->where(['code' => $type, 'expense_account_code' => $account])->update(['expense_account_code' => '62900000', 'updated_at' => now()]);
            }
            $moved = collect(self::NEW)->filter(fn ($data) => $data[1] === 'costs')->keys()->map(fn ($code) => $ids[$code]);
            DB::table('ledger_accounts')->whereIn('financial_category_id', $moved)->update(['financial_category_id' => $ids['operating_costs']]);
            DB::table('ledger_accounts')->where('financial_category_id', $ids['tax_costs'])->where('code', 'not like', '63%')->update(['financial_category_id' => $ids['operating_costs']]);
            foreach (self::RENAMED as $code => [$before, $after]) {
                DB::table('financial_categories')->where(['code' => $code, 'name' => $after])->update(['name' => $before]);
            }
            DB::table('financial_categories')->whereIn('code', array_keys(self::NEW))
                ->whereNotIn('id', DB::table('financial_budgets')->whereNotNull('financial_category_id')->select('financial_category_id'))
                ->whereNotIn('id', DB::table('financial_forecast_items')->whereNotNull('financial_category_id')->select('financial_category_id'))
                ->delete();
        });
    }
};
