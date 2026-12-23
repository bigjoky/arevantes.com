<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Services\Mobile\TodayAlerts;
use App\Services\Notifications\NotificationText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TodayController extends Controller
{
    public function show(Request $request, TodayAlerts $alerts): JsonResponse
    {
        return response()->json(['data' => [
            'generated_at' => now()->toIso8601String(),
            'unread_notifications' => NotificationText::visible($request->user()->unreadNotifications())->count(),
            'alerts' => $alerts->for($request->user()),
        ]]);
    }
}
