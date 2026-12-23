<?php

namespace App\Services\Mobile;

use App\Models\Person;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * «Cada uno lo suyo» en la API móvil: un comercial ve los clientes y presupuestos que lleva;
 * el administrador, todos. Un cliente es suyo si es dueño de alguna de sus oportunidades,
 * es el comercial de alguna de sus instalaciones o ha creado alguno de sus presupuestos.
 */
class CommercialAccess
{
    /** @return Builder<Person> */
    public function customers(User $user): Builder
    {
        $query = Person::query()->where('category', 'customer');
        if ($user->hasRole('admin')) {
            return $query;
        }

        return $query->where(fn (Builder $owned) => $owned
            ->whereHas('opportunities', fn (Builder $opportunities) => $opportunities->where('owner_user_id', $user->id))
            ->orWhereHas('installations', fn (Builder $installations) => $installations->where('commercial_user_id', $user->id))
            ->orWhereHas('quotes', fn (Builder $quotes) => $quotes->where('created_by', $user->id)));
    }

    /** @return Builder<Quote> */
    public function quotes(User $user): Builder
    {
        $query = Quote::query();
        if ($user->hasRole('admin')) {
            return $query;
        }

        return $query->where(fn (Builder $owned) => $owned
            ->where('created_by', $user->id)
            ->orWhereHas('opportunity', fn (Builder $opportunity) => $opportunity->where('owner_user_id', $user->id)));
    }

    public function ownsCustomer(User $user, Person $person): bool
    {
        return $this->customers($user)->whereKey($person->id)->exists();
    }

    /** Nadie lo lleva todavía: ni oportunidad, ni instalación, ni presupuesto con responsable. */
    public function isUnassignedCustomer(Person $person): bool
    {
        return ! $person->opportunities()->whereNotNull('owner_user_id')->exists()
            && ! $person->installations()->whereNotNull('commercial_user_id')->exists()
            && ! $person->quotes()->whereNotNull('created_by')->exists();
    }

    /** Captar un contacto actualiza su ficha: solo vale la propia o la que nadie lleva. */
    public function canCapture(User $user, Person $person): bool
    {
        return $this->ownsCustomer($user, $person) || $this->isUnassignedCustomer($person);
    }

    public function ownsQuote(User $user, Quote $quote): bool
    {
        return $this->quotes($user)->whereKey($quote->id)->exists();
    }
}
