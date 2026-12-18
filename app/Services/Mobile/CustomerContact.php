<?php

namespace App\Services\Mobile;

use App\Models\Installation;
use App\Models\Person;

/** Nombre y teléfono del cliente para el botón «Llamar»; sin teléfono si el cliente pidió no ser contactado. */
class CustomerContact
{
    public const COLUMNS = 'customer:id,first_name,last_name,company_name,phone,do_not_contact';

    /** @return array{customer_name: ?string, customer_phone: ?string} */
    public static function forInstallation(?Installation $installation): array
    {
        return self::for($installation?->customer);
    }

    /** @return array{customer_name: ?string, customer_phone: ?string} */
    public static function for(?Person $person): array
    {
        if (! $person) {
            return ['customer_name' => null, 'customer_phone' => null];
        }
        $name = filled($person->company_name) ? $person->company_name : (trim(($person->first_name ?? '').' '.($person->last_name ?? '')) ?: null);

        return ['customer_name' => $name, 'customer_phone' => $person->do_not_contact ? null : ($person->phone ?: null)];
    }
}
