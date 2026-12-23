<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Work\ScheduleWarningException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Every flow that plans work lets a person go beyond a warning by writing the reason. */
trait ConfirmsScheduleWarnings
{
    private function scheduleWarningReason(Request $request): ?string
    {
        return $request->validate(['schedule_warning_reason' => ['nullable', 'string', 'max:1000']])['schedule_warning_reason'] ?? null;
    }

    /** Tells the form which rejections a person may confirm with a reason. */
    private function explainingWarnings(\Closure $action): mixed
    {
        try {
            return $action();
        } catch (ScheduleWarningException $e) {
            throw ValidationException::withMessages(['schedule_warnings' => collect($e->errors())->flatten()->unique()->join(' ')]);
        }
    }
}
