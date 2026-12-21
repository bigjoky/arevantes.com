<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Person;
use App\Services\Accounting\ThirdPartyAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

trait ManagesPersonProfiles
{
    /**
     * Ensure a profile belongs to the section being visited.
     */
    protected function ensurePersonCategory(Person $person, string $category): void
    {
        abort_unless($person->category === $category, 404);
    }

    /**
     * Build the shared page props for the customer and staff sections.
     *
     * @return array<string, mixed>
     */
    protected function sectionProps(string $category): array
    {
        if ($category === 'staff') {
            return [
                'staffRoles' => config('staff.roles'),
                'basePath' => '/staff',
                'title' => 'Staff',
                'description' => 'Team members, roles, contact details, and internal notes.',
                'createTitle' => 'Add staff',
                'createDescription' => 'Create a team profile for installers, sales, admin, or technical staff.',
                'editTitle' => 'Edit staff',
                'editDescription' => 'Update staff contact, role, and internal profile details.',
                'showBackLabel' => 'All staff',
                'submitLabel' => 'Save staff',
            ];
        }

        return [
            'basePath' => '/people',
            'title' => 'People',
            'description' => 'Customer profiles for residential, business, community, and public-sector work.',
            'createTitle' => 'Add customer',
            'createDescription' => 'Create a customer profile for solar, EV charging, clima, or electrical work.',
            'editTitle' => 'Edit customer',
            'editDescription' => 'Update customer contact, billing, address, and service details.',
            'showBackLabel' => 'All customers',
            'submitLabel' => 'Save customer',
        ];
    }

    /**
     * Validate and normalize people form input.
     *
     * @return array<string, mixed>
     */
    protected function validatedPersonData(Request $request, string $category): array
    {
        $requiresLegalIdentity = $category === 'customer'
            && in_array($request->input('customer_type'), ['business', 'community', 'public_sector'], true);

        $validated = $request->validate([
            'customer_type' => ['nullable', Rule::in(['residential', 'business', 'community', 'public_sector'])],
            'lifecycle_status' => ['nullable', Rule::in(['lead', 'active', 'inactive', 'former'])],
            'account_number' => $category === 'customer' ? app(ThirdPartyAccounts::class)->rules('customer', $request->route('person') instanceof Person ? $request->route('person') : null) : ['prohibited'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'company_name' => [Rule::requiredIf($requiresLegalIdentity), 'nullable', 'string', 'max:255'],
            'tax_id' => [Rule::requiredIf($requiresLegalIdentity), 'nullable', 'string', 'max:255'],
            'staff_role' => ['nullable', 'string', 'max:255', ...($category === 'staff' ? [Rule::in(array_filter([
                ...config('staff.roles'),
                // Preserve this employee's legacy value, but reject new arbitrary roles.
                $request->route('staff') instanceof Person ? $request->route('staff')->staff_role : null,
            ]))] : [])],
            'document_type' => ['nullable', Rule::in(['passport', 'nif', 'nie', 'other'])],
            'document_number' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:255'],
            'province_state' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date'],
            'preferred_language' => ['nullable', 'string', 'max:255'],
            'preferred_contact_channel' => ['nullable', Rule::in(['email', 'phone', 'whatsapp', 'sms'])],
            'do_not_contact' => ['nullable', 'boolean'],
            'service_interests' => ['nullable', 'string'],
            'lead_source' => ['nullable', 'string', 'max:255'],
            'data_source' => ['nullable', 'string', 'max:255'],
            'billing_email' => ['nullable', 'email', 'max:255'],
            'billing_name' => ['nullable', 'string', 'max:255'],
            'billing_tax_id' => ['nullable', 'string', 'max:255'],
            'billing_address_line_1' => ['nullable', 'string', 'max:255'],
            'billing_address_line_2' => ['nullable', 'string', 'max:255'],
            'billing_city' => ['nullable', 'string', 'max:255'],
            'billing_locality' => ['nullable', 'string', 'max:255'],
            'billing_province_state' => ['nullable', 'string', 'max:255'],
            'billing_postal_code' => ['nullable', 'string', 'max:255'],
            'billing_country' => ['nullable', 'string', 'max:255'],
            'payment_terms_days' => ['nullable', 'integer', 'between:0,365'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'extra_details' => ['nullable', 'string'],
        ]);

        $validated['category'] = $category;
        if (($validated['account_number'] ?? null) === null) {
            // An empty number keeps the current one, or lets a new customer take the next free number.
            unset($validated['account_number']);
        }
        $validated['lifecycle_status'] = $category === 'customer' ? ($validated['lifecycle_status'] ?? 'active') : null;
        $validated['do_not_contact'] = $category === 'customer' && (bool) ($validated['do_not_contact'] ?? false);
        $validated['service_interests'] = $this->parseLines($validated['service_interests'] ?? null);
        $validated['extra_details'] = $this->parseExtraDetails($validated['extra_details'] ?? null);

        if ($category === 'customer') {
            $validated['staff_role'] = null;

            if (($validated['customer_type'] ?? null) === 'residential') {
                $validated['company_name'] = null;
            }
        }

        if ($category === 'staff') {
            $validated['customer_type'] = null;
            $validated['lead_source'] = null;
            $validated['data_source'] = null;
            $validated['billing_email'] = null;
            $validated['billing_name'] = null;
            $validated['billing_tax_id'] = null;
            $validated['billing_address_line_1'] = null;
            $validated['billing_address_line_2'] = null;
            $validated['billing_city'] = null;
            $validated['billing_locality'] = null;
            $validated['billing_province_state'] = null;
            $validated['billing_postal_code'] = null;
            $validated['billing_country'] = null;
            $validated['payment_terms_days'] = null;
            $validated['service_interests'] = null;
            $validated['preferred_contact_channel'] = null;
            $validated['do_not_contact'] = false;
        }

        return $validated;
    }

    /**
     * Convert simple "key: value" lines into structured JSON.
     *
     * @return array<int|string, string>|null
     */
    protected function parseExtraDetails(?string $details): ?array
    {
        if (! $details) {
            return null;
        }

        $lines = collect(preg_split('/\R/', $details))
            ->map(fn (string $line) => trim($line))
            ->filter()
            ->values();

        if ($lines->isEmpty()) {
            return null;
        }

        $parsed = [];

        foreach ($lines as $line) {
            if (str_contains($line, ':')) {
                [$key, $value] = array_map('trim', explode(':', $line, 2));

                if ($key !== '' && $value !== '') {
                    $parsed[$key] = $value;

                    continue;
                }
            }

            $parsed[] = $line;
        }

        return $parsed;
    }

    /**
     * Convert newline or comma separated text into a compact list.
     *
     * @return list<string>|null
     */
    protected function parseLines(?string $details): ?array
    {
        if (! $details) {
            return null;
        }

        $lines = collect(preg_split('/(?:\R|,)+/', $details))
            ->map(fn (string $line) => trim($line))
            ->filter()
            ->values()
            ->all();

        return $lines ?: null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function personSummary(Person $person): array
    {
        if ($person->category === 'staff' && Gate::denies('view-sensitive-hr') && request()->user()?->person_id !== $person->id) {
            $person = clone $person;
            foreach (['document_type', 'document_number', 'phone', 'email', 'city', 'locality', 'country'] as $key) {
                $person->setAttribute($key, null);
            }
        }

        return [
            'id' => $person->id,
            'category' => $person->category,
            'customer_type' => $person->customer_type,
            'lifecycle_status' => $person->lifecycle_status,
            'first_name' => $person->first_name,
            'last_name' => $person->last_name,
            'company_name' => $person->company_name,
            'staff_role' => $person->staff_role,
            'service_interests' => $person->service_interests,
            'document_type' => $person->document_type,
            'document_number' => $person->document_number,
            'phone' => $person->phone,
            'email' => $person->email,
            'city' => $person->city,
            'locality' => $person->locality,
            'country' => $person->country,
            'installations_count' => $person->installations_count ?? null,
            'tags' => $person->relationLoaded('tags') ? $person->tags->map->only(['id', 'name', 'color'])->values() : [],
        ];
    }
}
