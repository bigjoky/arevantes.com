<?php

namespace App\Services\Holidays;

use App\Models\OfficialHolidayList;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** National and regional holidays, from the open data service of the BOE. */
class BoeHolidays
{
    /** Resolutions already known; the later ones are looked for in the daily summaries. */
    private const KNOWN = [2024 => 'BOE-A-2023-22014', 2025 => 'BOE-A-2024-21316', 2026 => 'BOE-A-2025-21667', 2027 => 'BOE-A-2026-21254'];

    private const SUMMARIES_PER_RUN = 45;

    public function __construct(private OfficialHolidayTable $table) {}

    /** The list of a year, or null while the BOE has not published it. */
    public function refresh(int $year): ?OfficialHolidayList
    {
        $list = OfficialHolidayList::firstOrNew(['year' => $year, 'municipality' => OfficialHolidayList::NATIONAL]);
        if ($list->days) {
            return $list;
        }
        $reference = $list->reference ?? self::KNOWN[$year] ?? $this->find($year);
        if (! $reference) {
            return null;
        }
        $xml = $this->http()->get('https://www.boe.es/diario_boe/xml.php', ['id' => $reference])->throw()->body();
        try {
            $days = $this->table->read($xml, $year);
        } catch (RuntimeException $e) {
            report($e);
            $days = null;
        }
        $list->fill(['reference' => $reference, 'days' => $days])->save();

        return $list;
    }

    /** The resolution comes out in the autumn before, so its daily summaries are read once each. */
    private function find(int $year): ?string
    {
        $today = CarbonImmutable::today();
        $last = CarbonImmutable::create($year - 1, 12, 31)->min($today);
        $key = "holidays:boe-read-until:$year";
        $day = ($read = Cache::get($key)) ? CarbonImmutable::parse($read)->addDay() : CarbonImmutable::create($year - 1, 9, 15);
        for ($count = 0; $day <= $last && $count < self::SUMMARIES_PER_RUN; $day = $day->addDay(), $count++) {
            $response = $this->http()->acceptJson()->get('https://www.boe.es/datosabiertos/api/boe/sumario/'.$day->format('Ymd'));
            // There is no bulletin on Sundays, nor today's until it is published.
            if ($response->status() !== 404) {
                $reference = $this->reference((array) $response->throw()->json(), $year);
                if ($reference) {
                    return $reference;
                }
            }
            if ($day < $today) {
                Cache::forever($key, $day->toDateString());
            }
        }

        return null;
    }

    /** @param array<mixed> $node */
    private function reference(array $node, int $year): ?string
    {
        if (is_string($node['titulo'] ?? null) && OfficialHolidayTable::titleYear($node['titulo']) === $year && preg_match('/^BOE-A-\d{4}-\d+$/', (string) ($node['identificador'] ?? ''))) {
            return $node['identificador'];
        }
        foreach ($node as $child) {
            if (is_array($child) && $found = $this->reference($child, $year)) {
                return $found;
            }
        }

        return null;
    }

    private function http(): PendingRequest
    {
        return Http::timeout(15)->connectTimeout(5)->withoutRedirecting();
    }
}
