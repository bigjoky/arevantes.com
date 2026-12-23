<?php

namespace App\Http\Controllers;

use App\Models\ExternalWorker;
use App\Models\FieldServiceProfile;
use App\Models\User;
use App\Models\WorkOrderTemplate;
use App\Support\BusinessLineCatalog;
use App\Support\TechnicianSkills;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FieldServiceSettingsController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('operations/field-service', [
            'users' => User::with('fieldServiceProfile')->where(fn ($q) => $q->whereIn('role', ['technician', 'admin'])->orWhereHas('staffProfile', fn ($q) => $q->where('category', 'staff')))->orderBy('name')->get(['id', 'name', 'role']),
            'skillOptions' => TechnicianSkills::options(),
            'externalWorkers' => $request->user()->hasRole('admin') ? ExternalWorker::orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'company', 'is_active']) : null,
        ]);
    }

    public function templates(): Response
    {
        return Inertia::render('operations/templates', [
            'skillOptions' => TechnicianSkills::options(),
            'templates' => WorkOrderTemplate::withCount(['maintenancePlans as active_plans_count' => fn ($q) => $q->where('is_active', true)])->orderBy('name')->get(),
        ]);
    }

    public function updateProfile(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->hasRole('technician', 'admin') || $user->staffProfile?->category === 'staff', 422);
        if (is_array($request->input('weekly_schedule'))) {
            $request->merge(['weekly_schedule' => collect($request->input('weekly_schedule'))->map(fn ($slots) => is_array($slots) ? array_values(array_filter($slots, fn ($slot) => ! is_array($slot) || filled($slot['start'] ?? null) || filled($slot['end'] ?? null))) : $slots)->all()]);
        }
        $data = $request->validate([
            'weekly_schedule' => ['sometimes', 'nullable', 'array:1,2,3,4,5,6,7'],
            'weekly_schedule.*' => ['array', 'max:4'],
            'weekly_schedule.*.*.start' => ['required', 'date_format:H:i'],
            'weekly_schedule.*.*.end' => ['required', 'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$|^24:00$/'],
            'daily_capacity_minutes' => ['required', 'integer', 'between:60,1440'],
            'max_travel_km' => ['required', 'integer', 'between:1,1000'],
            'home_postal_code' => ['nullable', 'string', 'max:20'],
            'service_zones' => ['nullable', 'array', 'max:50'],
            'service_zones.*' => ['string', 'max:100'],
            'skills' => ['nullable', 'array', 'max:50'],
            'skills.*' => ['string', 'max:100'],
            'is_available' => ['required', 'boolean'],
        ]);
        $data['skills'] = array_values(array_unique($data['skills'] ?? []));
        foreach ($data['weekly_schedule'] ?? [] as $slots) {
            $lastEnd = null;
            foreach ($slots as $slot) {
                if ($slot['start'] >= $slot['end'] || ($lastEnd !== null && $slot['start'] < $lastEnd)) {
                    throw ValidationException::withMessages(['weekly_schedule' => __('Working periods must be ordered, non-overlapping and end after their start.')]);
                }
                $lastEnd = $slot['end'];
            }
        }
        DB::transaction(function () use ($user, $data) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            FieldServiceProfile::updateOrCreate(['user_id' => $user->id], $data);
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Field-service profile updated.')]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $data = $this->validateTemplate($request);
        WorkOrderTemplate::create([...$data, 'required_skills' => $data['required_skills'] ?? [], 'is_active' => true]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Work-order template created.')]);
    }

    public function updateTemplate(Request $request, WorkOrderTemplate $template): RedirectResponse
    {
        $data = $this->validateTemplate($request, true);
        $template->fill($data);
        // Generating the work of a plan requires its template to be active and to match line and type.
        if (($template->isDirty(['service_type', 'kind']) || ($template->isDirty('is_active') && ! $template->is_active))
            && $template->maintenancePlans()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['is_active' => __('Active maintenance plans use this template. Change the template of those plans before deactivating it or changing its business line or work type.')]);
        }
        $template->save();

        return back()->with('toast', ['type' => 'success', 'message' => __('Work-order template updated.')]);
    }

    /** @return array<string, mixed> */
    private function validateTemplate(Request $request, bool $updating = false): array
    {
        return $request->validate([
            'name' => [$updating ? 'sometimes' : 'required', 'string', 'max:255', Rule::unique('work_order_templates')->ignore($request->route('template'))],
            'service_type' => ['nullable', Rule::in(BusinessLineCatalog::INSTALLATION_TYPES)],
            'kind' => [$updating ? 'sometimes' : 'required', Rule::in(['survey', 'installation', 'commissioning', 'maintenance', 'repair'])],
            'title' => [$updating ? 'sometimes' : 'required', 'string', 'max:255'],
            'estimated_duration_minutes' => [$updating ? 'sometimes' : 'required', 'integer', 'between:1,1440'],
            'required_skills' => ['nullable', 'array', 'max:20'],
            'required_skills.*' => ['string', 'max:100'],
            'checklist' => [$updating ? 'sometimes' : 'required', 'array', 'min:1', 'max:100'],
            'checklist.*.label' => ['required', 'string', 'max:255'],
            'checklist.*.is_required' => ['required', 'boolean'],
            'required_evidence' => ['nullable', 'array', 'max:30'],
            'required_evidence.*.key' => ['required', 'distinct', 'alpha_dash', 'max:100'],
            'required_evidence.*.label' => ['required', 'string', 'max:255'],
            'required_evidence.*.kind' => ['required', Rule::in(['photo', 'document'])],
            'required_evidence.*.min_count' => ['required', 'integer', 'between:1,20'],
            'handover_documents' => ['nullable', 'array', 'max:30'],
            'handover_documents.*.key' => ['required', 'distinct', 'alpha_dash', 'max:100'],
            'handover_documents.*.label' => ['required', 'string', 'max:255'],
            'allowed_transitions' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
