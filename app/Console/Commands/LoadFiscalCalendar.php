<?php

namespace App\Console\Commands;

use App\Services\Tax\Calendar\FiscalCalendarLoader;
use Illuminate\Console\Command;

class LoadFiscalCalendar extends Command
{
    protected $signature = 'fiscal:calendar-load {year : Calendar year published by the AEAT}';

    protected $description = 'Load the reviewed AEAT taxpayer calendar catalog for a year (idempotent; corrections supersede).';

    public function handle(FiscalCalendarLoader $loader): int
    {
        $year = (int) $this->argument('year');
        if (! $loader->isPublished($year)) {
            $this->error("No reviewed AEAT calendar is available for {$year}; nothing was loaded.");

            return self::FAILURE;
        }
        $counts = $loader->load($year);
        $this->info("Calendar {$year}: {$counts['created']} created, {$counts['superseded']} superseded, {$counts['unchanged']} unchanged.");

        return self::SUCCESS;
    }
}
