<?php

use App\Services\Holidays\TownLookup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A local holiday only counts in its town: that of the work center of each person or of the town hall.
 * The town of a center comes from the address of its warehouse; an empty one means "everywhere".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', fn (Blueprint $table) => $table->string('municipality_code', 5)->nullable());
        Schema::table('hr_employment_profiles', fn (Blueprint $table) => $table->foreignId('work_center_id')->nullable()->constrained('warehouses')->nullOnDelete());
        Schema::table('hr_calendar_holidays', function (Blueprint $table) {
            $table->string('municipality', 5)->default('');
            $table->dropUnique(['holiday_date']);
            $table->unique(['holiday_date', 'municipality']);
        });
        // The town of the company's only calendar, replaced by those of its warehouses.
        Schema::table('company_profiles', fn (Blueprint $table) => $table->dropColumn('holiday_municipality'));

        $towns = new TownLookup;
        foreach (DB::table('warehouses')->get(['id', 'city', 'postal_code']) as $warehouse) {
            DB::table('warehouses')->where('id', $warehouse->id)->update(['municipality_code' => $towns->code($warehouse->city, $warehouse->postal_code)]);
        }

        // Whoever already had a center written by hand keeps it, when it names one warehouse.
        $centers = DB::table('warehouses')->where('is_active', true)->where('is_usable', true)->where('kind', 'warehouse')->get(['id', 'name', 'city']);
        $plain = fn (?string $text) => TownLookup::names((string) $text)[0];
        foreach (DB::table('hr_employment_profiles')->whereNotNull('work_location')->get(['id', 'work_location']) as $profile) {
            $place = $plain($profile->work_location);
            $found = $place === '' ? collect() : $centers->filter(fn ($center) => in_array($place, [$plain($center->name), $plain($center->city)], true));
            if ($found->count() === 1) {
                DB::table('hr_employment_profiles')->where('id', $profile->id)->update(['work_center_id' => $found->first()->id]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('company_profiles', fn (Blueprint $table) => $table->string('holiday_municipality', 5)->nullable());
        DB::table('hr_calendar_holidays')->where('municipality', '!=', '')->delete();
        Schema::table('hr_calendar_holidays', function (Blueprint $table) {
            $table->dropUnique(['holiday_date', 'municipality']);
            $table->unique('holiday_date');
            $table->dropColumn('municipality');
        });
        Schema::table('hr_employment_profiles', fn (Blueprint $table) => $table->dropConstrainedForeignId('work_center_id'));
        Schema::table('warehouses', fn (Blueprint $table) => $table->dropColumn('municipality_code'));
    }
};
