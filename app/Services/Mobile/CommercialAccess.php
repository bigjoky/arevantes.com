<?php

namespace App\Services\Mobile;

use App\Models\Person;
use App\Models\Quote;
use App\Models\User;
use App\Services\Security\AssignedRecordAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * «Cada uno lo suyo» en la API móvil, con la misma regla que la web (AssignedRecordAccess):
 * un comercial ve los clientes y presupuestos que lleva; el administrador, todos.
 */
class CommercialAccess
{
    public function __construct(private AssignedRecordAccess $access) {}

    /** @return Builder<Person> */
    public function customers(User $user): Builder
    {
        return $this->access->customers(Person::query()->where('category', 'customer'), $user);
    }

    /** @return Builder<Quote> */
    public function quotes(User $user): Builder
    {
        return $this->access->quotes(Quote::query(), $user);
    }

    public function ownsCustomer(User $user, Person $person): bool
    {
        return $this->customers($user)->whereKey($person->id)->exists();
    }

    /** Captar un contacto actualiza su ficha: solo vale la propia o la que nadie lleva. */
    public function canCapture(User $user, Person $person): bool
    {
        return $this->ownsCustomer($user, $person) || $this->access->isUnassignedCustomer($person);
    }

    /** El contacto nuevo, o el que nadie llevaba, queda a nombre de quien lo capta. */
    public function claim(User $user, Person $person): void
    {
        if ($person->wasRecentlyCreated || (! $user->hasRole('admin') && $this->access->isUnassignedCustomer($person))) {
            $person->forceFill(['owner_user_id' => $user->id])->save();
        }
    }

    public function ownsQuote(User $user, Quote $quote): bool
    {
        return $this->quotes($user)->whereKey($quote->id)->exists();
    }
}
