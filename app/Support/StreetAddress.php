<?php

namespace App\Support;

final class StreetAddress
{
    /** @return array{0: ?string, 1: ?string} Street and number of a one-line address. */
    public static function split(?string $address): array
    {
        if (! $address) {
            return [null, null];
        }

        return preg_match('/^(.*?)[,\s]+(\d+[A-Za-z]?(?:[\s\/-].*)?)$/u', trim($address), $matches)
            ? [trim($matches[1]), trim($matches[2])]
            : [$address, null];
    }
}
