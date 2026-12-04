<?php

return [
    // Phase 0 of the functional redesign: record which screens and actions are used.
    'enabled' => (bool) env('PLATFORM_USAGE_ENABLED', true),
    'retention_days' => (int) env('PLATFORM_USAGE_RETENTION_DAYS', 180),
    // Route-name prefixes that are infrastructure, not screens or actions.
    'excluded_prefixes' => ['storage.', 'sanctum.', 'ignition.', 'livewire.', 'web-vitals.', 'locale.', 'notifications.unread'],
];
