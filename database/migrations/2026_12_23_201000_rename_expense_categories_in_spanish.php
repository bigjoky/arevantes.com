<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NAMES = [
        'materials' => ['Materials and supplies', 'Materiales y suministros'],
        'fuel' => ['Fuel and vehicle', 'Combustible y vehículos'],
        'travel' => ['Travel and meals', 'Viajes y dietas'],
        'tools' => ['Tools and equipment', 'Herramientas y equipos'],
        'services' => ['Professional services', 'Servicios profesionales'],
        'utilities' => ['Utilities and communications', 'Suministros y comunicaciones'],
        'other' => ['Other expenses', 'Otros gastos'],
    ];

    /** Only the seeded wording changes: codes, accounts and any name edited by hand stay as they are. */
    public function up(): void
    {
        foreach (self::NAMES as $code => [$english, $spanish]) {
            DB::table('expense_categories')->where(['code' => $code, 'name' => $english])->update(['name' => $spanish, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (self::NAMES as $code => [$english, $spanish]) {
            DB::table('expense_categories')->where(['code' => $code, 'name' => $spanish])->update(['name' => $english, 'updated_at' => now()]);
        }
    }
};
