<?php

namespace App\Http\Controllers;

use App\Services\Platform\PlatformCensus;
use App\Services\Platform\PlatformUsageReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlatformUsageController extends Controller
{
    public function index(Request $request, PlatformUsageReport $report, PlatformCensus $census): Response
    {
        $validated = $request->validate(['days' => ['nullable', 'integer', 'in:7,30,90,180']]);
        $days = (int) ($validated['days'] ?? 30);

        return Inertia::render('admin/usage', [
            'report' => $report->build($days),
            'census' => $census->build(),
            'recording' => (bool) config('usage.enabled'),
            'retentionDays' => (int) config('usage.retention_days'),
        ]);
    }
}
