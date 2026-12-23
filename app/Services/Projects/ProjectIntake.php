<?php

namespace App\Services\Projects;

use App\Models\Person;
use App\Models\Quote;
use App\Models\User;
use App\Services\Security\AssignedRecordAccess;
use App\Support\StreetAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Everything the single «Nuevo proyecto» form needs, with or without an accepted quote. */
class ProjectIntake
{
    private const QUOTE_LIMIT = 200;

    public function __construct(private AssignedRecordAccess $access) {}

    /** @return array<string, mixed> */
    public function form(Request $request, ?Quote $quote = null): array
    {
        $user = $request->user();
        $customers = $this->access->customers(Person::query(), $user)->where('category', 'customer')->orderBy('first_name')->orderBy('last_name')->get();
        $customerId = $request->filled('customer') ? $customers->findOrFail($request->integer('customer'))->id : null;

        return [
            // null: the profile cannot consult quotes, which is not the same as having none pending.
            'quotes' => Gate::allows('manage-quotes') ? $this->quotes($user, $quote) : null,
            'selectedQuoteId' => $quote?->id,
            'selectedCustomerId' => $quote ? null : $customerId,
            'customers' => $customers->map(fn (Person $person) => ['id' => $person->id, 'name' => $this->name($person), 'site' => $this->site($person)])->all(),
            'assignees' => User::whereIn('role', ['commercial', 'technician', 'admin'])->orderBy('name')->get(['id', 'name', 'role']),
            'canWaiveTechnical' => Gate::allows('manage-admin'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function quotes(User $user, ?Quote $selected): array
    {
        return $this->access->quotes(Quote::query(), $user)->with('customer')
            ->where('status', 'accepted')->whereNull('installation_id')
            ->when($selected, fn ($query) => $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$selected->id]))
            ->latest('id')->limit(self::QUOTE_LIMIT)->get()
            ->map(fn (Quote $quote) => [
                'id' => $quote->id, 'number' => $quote->number, 'service_type' => $quote->service_type,
                'customer' => $quote->customer ? $this->name($quote->customer) : null,
                'site' => $this->site($quote->customer),
            ])->values()->all();
    }

    private function name(Person $person): string
    {
        return $person->company_name ?: trim($person->first_name.' '.$person->last_name);
    }

    /** @return array<string, string|null> */
    private function site(?Person $person): array
    {
        [$street, $number] = StreetAddress::split($person?->address_line_1);

        return [
            'site_name' => $person ? $this->name($person) : null,
            'site_address_line_1' => $street,
            'site_street_number' => $number,
            'site_address_line_2' => $person?->address_line_2,
            'site_city' => $person?->city,
            'site_locality' => $person?->locality,
            'site_province_state' => $person?->province_state,
            'site_postal_code' => $person?->postal_code,
            'site_country' => $person?->country ?: 'Spain',
        ];
    }
}
