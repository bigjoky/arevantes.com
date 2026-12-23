<?php

namespace App\Services\Work;

use Illuminate\Validation\ValidationException;

/** Every problem found is a planning warning that a person can confirm with a reason. */
class ScheduleWarningException extends ValidationException {}
