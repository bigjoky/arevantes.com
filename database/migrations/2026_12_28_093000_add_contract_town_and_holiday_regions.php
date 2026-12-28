<?php

use App\Services\Holidays\HolidayProposals;
use App\Services\Holidays\OfficialHolidayTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each person has the holidays of the town where they are hired, which may have no warehouse. A regional
 * holiday saved for everyone now says in which regions it counts; without regions, it counts everywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_employment_profiles', fn (Blueprint $table) => $table->string('contract_municipality_code', 5)->nullable());
        Schema::table('hr_calendar_holidays', fn (Blueprint $table) => $table->json('regions')->nullable());

        // Only the days that the BOE gives to the regions of today's centers: a day of the company's own stays everywhere.
        $centers = DB::table('warehouses')->where('is_active', true)->where('is_usable', true)->where('kind', 'warehouse')->whereNotNull('municipality_code')
            ->pluck('municipality_code')->map(fn ($code) => HolidayProposals::region((string) $code))->filter()->unique();
        if ($centers->isEmpty()) {
            return;
        }
        foreach (DB::table('official_holiday_lists')->where('municipality', '')->whereNotNull('days')->pluck('days') as $days) {
            foreach (json_decode($days, true) ?? [] as $day) {
                $regions = $day['regions'] ?? [];
                if (count($regions) < count(OfficialHolidayTable::REGIONS) && $centers->diff($regions)->isEmpty()) {
                    DB::table('hr_calendar_holidays')->whereDate('holiday_date', $day['date'])->where('municipality', '')->update(['regions' => json_encode($regions)]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('hr_calendar_holidays', fn (Blueprint $table) => $table->dropColumn('regions'));
        Schema::table('hr_employment_profiles', fn (Blueprint $table) => $table->dropColumn('contract_municipality_code'));
    }
};
