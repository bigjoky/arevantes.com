<?php

namespace App\Services\Holidays;

use App\Models\Locality;
use App\Models\Municipality;

/** INE code of the town of an address. The first two figures of the postal code are its province. */
class TownLookup
{
    /** @var array<string, string|null> */
    private array $known = [];

    /** Null when the address is not enough to be sure. */
    public function code(?string $city, ?string $postalCode): ?string
    {
        $name = self::names((string) $city)[0];
        $province = self::province($postalCode);

        return $name === '' ? null : $this->known["$province|$name"] ??= $this->find($name, $province);
    }

    public static function province(?string $postalCode): ?string
    {
        return preg_match('/^(0[1-9]|[1-4]\d|5[0-2])\d{3}$/', trim((string) $postalCode), $found) ? $found[1] : null;
    }

    /** "Gallardos, Los" and "Areny de Noguera / Arén" are also written in other ways. @return non-empty-list<string> */
    public static function names(string $name): array
    {
        $plain = fn (string $text) => trim((string) preg_replace('/[^a-z0-9]+/', ' ', str($text)->ascii()->lower()->toString()));

        return collect([$name, ...explode('/', $name)])
            ->map(fn (string $text) => $plain((string) preg_replace('/^(.+), (.+)$/u', '$2 $1', trim($text))))
            ->unique()->values()->all();
    }

    private function find(string $name, ?string $province): ?string
    {
        $same = fn ($place) => in_array($name, self::names($place->name), true);
        $towns = Municipality::whereNotNull('code')->when($province, fn ($query) => $query->where('code', 'like', $province.'%'))->get(['code', 'name'])->filter($same)->pluck('code');
        if ($towns->isEmpty() && $province) {
            $towns = Locality::whereHas('municipality', fn ($query) => $query->where('code', 'like', $province.'%'))->with('municipality:id,code')->get(['name', 'municipality_id'])
                ->filter($same)->map(fn (Locality $locality) => $locality->municipality->code);
        }

        return $towns->unique()->count() === 1 ? $towns->first() : null;
    }
}
