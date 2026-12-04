<?php

namespace App\Services\Tax\Calendar;

use App\Models\FiscalCalendarDeadline;
use Illuminate\Support\Facades\DB;

/** Loads reviewed official catalogs. A changed entry supersedes the published one; nothing is overwritten or deleted. */
final class FiscalCalendarLoader
{
    /** Calendars published by the AEAT and transcribed in the repository. */
    public const CATALOGS = [AeatCalendar2026::CALENDAR_YEAR => AeatCalendar2026::class];

    public function isPublished(int $calendarYear): bool
    {
        return isset(self::CATALOGS[$calendarYear]);
    }

    /** @return array{created: int, superseded: int, unchanged: int} */
    public function load(int $calendarYear): array
    {
        if (! $this->isPublished($calendarYear)) {
            throw new \DomainException("The AEAT has not published a reviewed calendar for {$calendarYear}.");
        }
        $catalog = self::CATALOGS[$calendarYear];

        return DB::transaction(function () use ($catalog) {
            $counts = ['created' => 0, 'superseded' => 0, 'unchanged' => 0];
            $now = now();
            foreach ($catalog::entries() as $entry) {
                $current = FiscalCalendarDeadline::where('status', 'published')
                    ->where(collect($entry)->only(['model', 'fiscal_year', 'period', 'periodicity', 'deadline_kind'])->all())
                    ->lockForUpdate()->first();
                if ($current && hash_equals($current->source_hash, $entry['source_hash'])) {
                    $counts['unchanged']++;

                    continue;
                }
                $current?->update(['status' => 'superseded', 'valid_to' => $now]);
                $created = FiscalCalendarDeadline::create($entry + ['source_consulted_on' => $catalog::CONSULTED_ON,
                    'catalog_version' => $catalog::VERSION, 'status' => 'published', 'valid_from' => $now]);
                if ($current) {
                    $current->update(['superseded_by_id' => $created->id]);
                    $counts['superseded']++;
                }
                $counts['created']++;
            }

            return $counts;
        });
    }
}
