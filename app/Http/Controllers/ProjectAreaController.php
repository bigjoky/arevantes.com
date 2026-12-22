<?php

namespace App\Http\Controllers;

use App\Models\Installation;
use App\Models\Quote;
use App\Services\Projects\ProjectIntake;
use App\Services\Projects\ProjectState;
use App\Services\Projects\ProjectWorkspace;
use App\Services\Security\AssignedRecordAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectAreaController extends Controller
{
    public function dashboard(Request $request, ProjectWorkspace $workspace): Response
    {
        return Inertia::render('execution/dashboard', $workspace->dashboard($request));
    }

    public function index(Request $request, ProjectWorkspace $workspace): Response
    {
        return Inertia::render('execution/index', $workspace->listing($request));
    }

    public function show(Request $request, Installation $installation, ProjectWorkspace $workspace): Response
    {
        return Inertia::render('execution/show', $workspace->detail($request, $installation));
    }

    /** The only form to register a project: from an accepted quote or without one. */
    public function create(Request $request, ProjectIntake $intake, AssignedRecordAccess $access): Response|RedirectResponse
    {
        $quote = null;
        if ($request->filled('quote')) {
            $quote = Quote::findOrFail($request->integer('quote'));
            abort_unless($request->user()->can('manage-quotes') && $access->ownsQuote($request->user(), $quote), 403);
            if ($quote->installation_id) {
                return to_route('execution.projects.show', $quote->installation_id);
            }
            abort_unless($quote->status === 'accepted', 422, __('Only accepted quotes can start a project.'));
        }

        return Inertia::render('execution/create', $intake->form($request, $quote));
    }

    public function state(Request $request, Installation $installation, ProjectState $state): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['cancel', 'reopen'])], 'reason' => ['required', 'string', 'min:5', 'max:2000']]);
        $state->record($installation, $request->user(), $data['action'], $data['reason']);

        return back()->with('toast', ['type' => 'success', 'message' => $data['action'] === 'cancel' ? 'Proyecto cancelado.' : 'Proyecto reabierto.']);
    }
}
