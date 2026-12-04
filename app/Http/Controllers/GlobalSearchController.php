<?php

namespace App\Http\Controllers;

use App\Models\EngineeringDossier;
use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Models\WorkOrder;
use App\Services\Security\AssignedRecordAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $term = $data['q'];
        $results = collect();

        // Non-administrators only find their own records (see AssignedRecordAccess).
        if (! $request->user()->hasRole('admin')) {
            $user = $request->user();
            $access = app(AssignedRecordAccess::class);
            if ($user->can('manage-customers')) {
                $access->customers(Person::query(), $user)->where('category', 'customer')
                    ->where(fn ($q) => $q->whereLike('company_name', "%{$term}%")->orWhereLike('first_name', "%{$term}%")->orWhereLike('last_name', "%{$term}%")->orWhereLike('email', "%{$term}%")->orWhereLike('phone', "%{$term}%")->orWhereLike('tax_id', "%{$term}%"))
                    ->limit(5)->get()->each(fn ($person) => $results->push(['group' => 'Customers', 'title' => $person->company_name ?: trim($person->first_name.' '.$person->last_name), 'subtitle' => collect([$person->city, $person->email])->filter()->implode(' · '), 'href' => route('people.show', $person, false)]));
                $access->scope(Opportunity::query(), $user, 'owner_user_id')
                    ->where(fn ($q) => $q->whereLike('code', "%{$term}%")->orWhereLike('title', "%{$term}%")->orWhereLike('source', "%{$term}%")->orWhereLike('notes', "%{$term}%"))
                    ->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Opportunities', 'title' => $item->code.' · '.$item->title, 'subtitle' => $item->stage, 'href' => route('opportunities.show', $item, false)]));
            }
            if ($user->can('view-installations')) {
                Installation::query()->where(fn ($q) => $q->where('commercial_user_id', $user->id)->orWhere('technician_user_id', $user->id))
                    ->where(fn ($q) => $q->whereLike('project_reference', "%{$term}%")->orWhereLike('site_name', "%{$term}%")->orWhereLike('site_address_line_1', "%{$term}%")->orWhereLike('site_city', "%{$term}%")->orWhereLike('site_postal_code', "%{$term}%"))
                    ->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Installations', 'title' => $item->project_reference ?: $item->site_name ?: __('Installation #:id', ['id' => $item->id]), 'subtitle' => $item->status, 'href' => route('installations.show', $item, false)]));
            }
            if ($user->can('manage-operations')) {
                $access->scope(WorkOrder::query(), $user, 'assigned_user_id')
                    ->where(fn ($q) => $q->whereLike('number', "%{$term}%")->orWhereLike('title', "%{$term}%")->orWhereLike('status', "%{$term}%"))
                    ->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Work orders', 'title' => $item->number.' · '.$item->title, 'subtitle' => $item->status, 'href' => route('work-orders.index', ['work_order' => $item->id], false)]));
            }
            if ($user->can('view-purchases')) {
                $access->scope(PurchaseDocument::query(), $user, 'assigned_to')
                    ->where(fn ($q) => $q->whereLike('number', "%{$term}%")->orWhereLike('supplier_number', "%{$term}%")->orWhereLike('status', "%{$term}%"))
                    ->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Purchases', 'title' => $item->number, 'subtitle' => $item->status, 'href' => route('purchases.show', $item, false)]));
            }

            return response()->json(['results' => $results->take(30)->values()]);
        }

        if (Gate::forUser($request->user())->allows('manage-customers')) {
            Person::where('category', 'customer')->where(fn ($q) => $q->whereLike('company_name', "%{$term}%")->orWhereLike('first_name', "%{$term}%")->orWhereLike('last_name', "%{$term}%")->orWhereLike('email', "%{$term}%")->orWhereLike('phone', "%{$term}%")->orWhereLike('tax_id', "%{$term}%"))->limit(5)->get()->each(fn ($person) => $results->push(['group' => 'Customers', 'title' => $person->company_name ?: trim($person->first_name.' '.$person->last_name), 'subtitle' => collect([$person->city, $person->email])->filter()->implode(' · '), 'href' => route('people.show', $person, false)]));
            Opportunity::with('customer:id,first_name,last_name,company_name')->where(fn ($q) => $q->whereLike('code', "%{$term}%")->orWhereLike('title', "%{$term}%")->orWhereLike('source', "%{$term}%")->orWhereLike('notes', "%{$term}%"))->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Opportunities', 'title' => $item->code.' · '.$item->title, 'subtitle' => collect([$item->customer?->company_name ?: trim(($item->customer?->first_name ?? '').' '.($item->customer?->last_name ?? '')), $item->stage, number_format((float) $item->estimated_value, 2, ',', '.').' EUR'])->filter()->implode(' · '), 'href' => route('opportunities.show', $item, false)]));
        }

        if (Gate::forUser($request->user())->allows('view-installations')) {
            Installation::with('customer:id,first_name,last_name,company_name')->where(fn ($q) => $q->whereLike('project_reference', "%{$term}%")->orWhereLike('site_name', "%{$term}%")->orWhere('site_address_line_1', 'like', "%{$term}%")->orWhereLike('site_city', "%{$term}%")->orWhereLike('site_postal_code', "%{$term}%"))->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Installations', 'title' => $item->project_reference ?: $item->site_name ?: __('Installation #:id', ['id' => $item->id]), 'subtitle' => collect([$item->service_type, $item->status, $item->site_city])->filter()->implode(' · '), 'href' => route('installations.show', $item, false)]));
            EngineeringDossier::where(fn ($q) => $q->whereLike('code', "%{$term}%")->orWhereLike('title', "%{$term}%")->orWhereLike('scope', "%{$term}%")->orWhereLike('proposed_solution', "%{$term}%")->orWhereLike('standards', "%{$term}%"))->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Engineering', 'title' => $item->code.' · '.$item->title, 'subtitle' => collect([$item->business_line, $item->kind, $item->status, 'v'.$item->current_version])->implode(' · '), 'href' => route('engineering.index', absolute: false).'#dossier-'.$item->id]));
        }

        if (Gate::forUser($request->user())->allows('manage-operations')) {
            WorkOrder::where(fn ($q) => $q->whereLike('number', "%{$term}%")->orWhereLike('title', "%{$term}%")->orWhereLike('status', "%{$term}%"))->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Work orders', 'title' => $item->number.' · '.$item->title, 'subtitle' => $item->status, 'href' => route('work-orders.index', ['work_order' => $item->id], false)]));
        }

        if (Gate::forUser($request->user())->allows('manage-installations')) {
            SalesDocument::with('customer:id,first_name,last_name,company_name')->where(fn ($q) => $q->whereLike('number', "%{$term}%")->orWhereLike('status', "%{$term}%"))->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Sales', 'title' => $item->number, 'subtitle' => $item->type.' · '.$item->status.' · '.number_format((float) $item->amount, 2, ',', '.').' EUR', 'href' => route('sales-documents.show', $item, false)]));
        }

        if (Gate::forUser($request->user())->allows('view-purchases')) {
            PurchaseDocument::with('supplier:id,legal_name,trade_name')->where(fn ($q) => $q->whereLike('number', "%{$term}%")->orWhereLike('supplier_number', "%{$term}%")->orWhereLike('status', "%{$term}%"))->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Purchases', 'title' => $item->number, 'subtitle' => ($item->supplier?->trade_name ?: $item->supplier?->legal_name ?: __('No supplier')).' · '.$item->status, 'href' => route('purchases.show', $item, false)]));
        }

        if (Gate::forUser($request->user())->allows('manage-catalog')) {
            Supplier::where(fn ($q) => $q->whereLike('legal_name', "%{$term}%")->orWhereLike('trade_name', "%{$term}%")->orWhereLike('tax_id', "%{$term}%")->orWhereLike('email', "%{$term}%"))->limit(5)->get()->each(fn ($item) => $results->push(['group' => 'Suppliers', 'title' => $item->trade_name ?: $item->legal_name, 'subtitle' => collect([$item->tax_id, $item->email])->filter()->implode(' · '), 'href' => route('catalog.index', ['supplier' => $item->id], false)]));
        }

        return response()->json(['results' => $results->take(30)->values()]);
    }
}
