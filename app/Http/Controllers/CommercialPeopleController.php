<?php

namespace App\Http\Controllers;

use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Commercial\CommissionCalculation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class CommercialPeopleController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->can('manage-customers'), 403);
        $query = User::query()->select(['id', 'name', 'role']);
        if ($actor->hasRole('admin')) {
            $query->where('role', 'commercial');
        } else {
            $query->whereKey($actor->id);
        }
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where('name', 'like', '%'.addcslashes($search, '%_\\').'%');
        }

        return Inertia::render('commercial-people/index', [
            'people' => $query->orderBy('name')->limit(100)->get(),
            'search' => $search,
        ]);
    }

    public function show(Request $request, User $commercial, CommissionCalculation $calculation): Response
    {
        $actor = $request->user();
        abort_unless($actor->can('manage-customers') && ($actor->is($commercial) || ($actor->hasRole('admin') && $commercial->role === 'commercial')), 403);
        $data = $request->validate([
            'base' => ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'percent' => ['nullable', 'regex:/^\d{1,3}(?:\.\d{1,4})?$/', 'numeric', 'between:0,100'],
        ]);
        $preview = isset($data['base'], $data['percent']) ? $calculation->percentage($data['base'], $data['percent']) : null;

        return Inertia::render('commercial-people/show', [
            'commercial' => $commercial->only(['id', 'name']),
            'canAgreements' => Schema::hasTable('commercial_agreement_versions') && $actor->can('view-commercial-sensitive-amounts') && ($actor->is($commercial) ? $actor->can('view-own-commercial-agreements') : $actor->can('view-other-commercial-agreements')),
            'installations' => $actor->can('view-installations') ? Installation::query()->where('commercial_user_id', $commercial->id)->orderBy('id')->limit(100)->get(['id', 'project_reference', 'site_name']) : null,
            'opportunities' => Opportunity::query()->where('owner_user_id', $commercial->id)->orderBy('id')->limit(100)->get(['id', 'code', 'title', 'stage']),
            'preview' => $preview,
            'inputs' => ['base' => $data['base'] ?? '', 'percent' => $data['percent'] ?? ''],
        ]);
    }
}
