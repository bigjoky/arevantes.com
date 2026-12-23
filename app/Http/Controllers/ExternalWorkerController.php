<?php

namespace App\Http\Controllers;

use App\Models\ExternalWorker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** People from outside who can be added to the team of a work order. Only administrators decide teams. */
class ExternalWorkerController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        ExternalWorker::create([...$this->validated($request), 'created_by' => $request->user()->id]);

        return back()->with('toast', ['type' => 'success', 'message' => __('External worker saved.')]);
    }

    public function update(Request $request, ExternalWorker $externalWorker): RedirectResponse
    {
        $externalWorker->update([...$this->validated($request, $externalWorker), ...$request->validate(['is_active' => ['required', 'boolean']])]);

        return back()->with('toast', ['type' => 'success', 'message' => __('External worker saved.')]);
    }

    /** @return array{name:string,company:string|null} */
    private function validated(Request $request, ?ExternalWorker $worker = null): array
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'company' => ['nullable', 'string', 'max:255']]);
        $data = ['name' => (string) str($data['name'])->squish(), 'company' => (string) str($data['company'] ?? '')->squish() ?: null];
        if (ExternalWorker::named($data['name'], $data['company'], $worker?->id)) {
            throw ValidationException::withMessages(['name' => __('This person is already in the list.')]);
        }

        return $data;
    }
}
