<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\CustomerContact as ContactPerson;
use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Services\Customers\CustomerProfile;
use App\Services\Mobile\CommercialAccess;
use App\Services\Mobile\CustomerContact;
use App\Services\Mobile\QuotePresenter;
use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Clientes del comercial en la app: búsqueda y ficha con historial. */
class CustomerController extends Controller
{
    public function index(Request $request, CommercialAccess $access): JsonResponse
    {
        $data = $request->validate([
            'search' => ['required', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $search = trim($data['search']);
        $digits = preg_replace('/\D+/', '', $search);
        $isPhone = $digits !== '' && strlen($digits) >= 6 && preg_match('/^[\d\s+().-]+$/', $search);
        if (mb_strlen($search) < 2) {
            throw ValidationException::withMessages(['search' => [__('Type at least 2 characters.')]]);
        }
        $like = '%'.mb_strtolower($search).'%';
        $phone = $isPhone ? PhoneNormalizer::normalize($search) : null;

        $customers = $access->customers($request->user())
            ->where(function (Builder $query) use ($like, $phone, $search, $isPhone): void {
                $query->whereRaw('lower(first_name) like ?', [$like])
                    ->orWhereRaw('lower(last_name) like ?', [$like])
                    ->orWhereRaw('lower(company_name) like ?', [$like])
                    ->orWhereRaw('lower(email) like ?', [$like])
                    ->orWhereRaw('lower(tax_id) like ?', [$like]);
                if ($isPhone && $phone) {
                    $query->orWhere('phone_normalized', $phone)
                        ->orWhereHas('contacts', fn (Builder $contacts) => $contacts->where('phone', 'like', '%'.substr(preg_replace('/\D+/', '', $search), -9).'%'));
                }
            })
            ->withCount(['opportunities as open_opportunities' => fn (Builder $query) => $query->whereNotIn('stage', ['won', 'lost'])])
            ->orderBy('company_name')->orderBy('first_name')
            ->limit($data['limit'] ?? 20)
            ->get();

        return response()->json(['data' => $customers->map(fn (Person $person) => [
            ...$this->identity($person),
            'open_opportunities' => (int) $person->open_opportunities,
        ])->values()->all()]);
    }

    public function show(Request $request, Person $person, CommercialAccess $access, CustomerProfile $profile): JsonResponse
    {
        abort_unless($access->ownsCustomer($request->user(), $person), 404);
        $user = $request->user();
        $quotes = $access->quotes($user)->when(! $user->can('manage-quotes'), fn (Builder $none) => $none->whereRaw('1 = 0'))->with('opportunity:id,title')->where('person_id', $person->id)
            ->latest('issue_date')->latest('id')->limit(20)->get();
        $opportunities = Opportunity::query()->where('person_id', $person->id)
            ->when(! $user->hasRole('admin'), fn (Builder $query) => $query->where('owner_user_id', $user->id))
            ->orderByRaw("case when stage in ('won', 'lost') then 1 else 0 end")->latest('updated_at')->limit(20)
            ->get(['id', 'code', 'title', 'stage', 'estimated_value', 'expected_close_on']);
        $installations = Installation::query()->where('person_id', $person->id)->latest('id')->limit(20)
            ->get(['id', 'project_reference', 'site_name', 'site_city', 'status']);
        $visibleQuoteIds = $quotes->pluck('id')->all();
        $visibleOpportunityIds = $opportunities->pluck('id')->all();
        $timeline = collect($profile->build($person, $user)['timeline'] ?? [])
            ->filter(fn (array $item) => $this->timelineVisible($item['id'] ?? '', $visibleQuoteIds, $visibleOpportunityIds))
            ->take(30)
            ->map(fn (array $item) => [
                'type' => $item['kind'] ?? null,
                'title' => $item['title'] ?? '',
                'subtitle' => $item['subtitle'] ?? null,
                'occurred_at' => $item['date'] ?? null,
                'target' => $this->timelineTarget($item['id'] ?? ''),
            ])->values()->all();

        return response()->json(['data' => [
            'customer' => [
                ...$this->identity($person),
                'first_name' => $person->first_name,
                'last_name' => $person->last_name,
                'tax_id' => $person->tax_id,
                'address' => $person->address_line_1,
                'postal_code' => $person->postal_code,
                'lifecycle_status' => $person->lifecycle_status,
                'contacts' => $person->contacts()->get()->map(fn (ContactPerson $contact) => [
                    'name' => trim($contact->first_name.' '.($contact->last_name ?? '')),
                    'role' => $contact->position,
                    'phone' => $person->do_not_contact ? null : $contact->phone,
                    'email' => $person->do_not_contact ? null : $contact->email,
                    'is_primary' => (bool) $contact->is_primary,
                    'is_authorized_signatory' => (bool) $contact->is_authorized_signatory,
                ])->values()->all(),
            ],
            'opportunities' => $opportunities->map(fn (Opportunity $opportunity) => [
                'id' => $opportunity->id,
                'code' => $opportunity->code,
                'title' => $opportunity->title,
                'stage' => $opportunity->stage,
                'estimated_value' => (float) $opportunity->estimated_value,
                'expected_close_on' => $opportunity->expected_close_on?->toDateString(),
            ])->values()->all(),
            'quotes' => $quotes->map(fn (Quote $quote) => QuotePresenter::summary($quote))->values()->all(),
            'installations' => $installations->map(fn (Installation $installation) => [
                'id' => $installation->id,
                'name' => $installation->site_name ?: $installation->project_reference,
                'project_reference' => $installation->project_reference,
                'city' => $installation->site_city,
                'status' => $installation->status,
            ])->values()->all(),
            'timeline' => $timeline,
        ]]);
    }

    /** @return array<string, mixed> */
    private function identity(Person $person): array
    {
        $contact = CustomerContact::for($person);

        return [
            'id' => $person->id,
            'name' => $contact['customer_name'],
            'company_name' => $person->company_name,
            'phone' => $contact['customer_phone'],
            'email' => $person->do_not_contact ? null : $person->email,
            'city' => $person->city,
            'do_not_contact' => (bool) $person->do_not_contact,
            'preferred_contact_channel' => $person->preferred_contact_channel,
        ];
    }

    /** Del historial solo se muestran los presupuestos y oportunidades que el comercial puede abrir. */
    private function timelineVisible(string $id, array $quoteIds, array $opportunityIds): bool
    {
        if (preg_match('/^quote-(\d+)$/', $id, $match)) {
            return in_array((int) $match[1], $quoteIds, true);
        }
        if (preg_match('/^opportunity-(\d+)$/', $id, $match)) {
            return in_array((int) $match[1], $opportunityIds, true);
        }

        return true;
    }

    /** @return array{type: string, id: int}|null */
    private function timelineTarget(string $id): ?array
    {
        // Solo destinos que el comercial puede abrir siempre: sus presupuestos y oportunidades (ya filtrados).
        if (preg_match('/^(quote|opportunity)-(\d+)$/', $id, $match)) {
            return ['type' => $match[1], 'id' => (int) $match[2]];
        }

        return null;
    }
}
