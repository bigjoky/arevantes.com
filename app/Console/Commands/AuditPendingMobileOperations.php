<?php

namespace App\Console\Commands;

use App\Models\MobileOperation;
use Illuminate\Console\Command;

class AuditPendingMobileOperations extends Command
{
    protected $signature = 'mobile-operations:audit-pending {--older-than-minutes=60 : Minimum age in minutes}';

    protected $description = 'Report mobile operations with an uncertain outcome without changing them';

    public function handle(): int
    {
        $minutes = $this->option('older-than-minutes');
        if (! is_string($minutes) || ! ctype_digit($minutes) || (int) $minutes < 1) {
            $this->error('The minimum age must be at least one minute.');

            return self::INVALID;
        }

        $this->warn('Pending operations require investigation; this report does not release keys or establish their outcome.');
        MobileOperation::query()->where('response_status', 102)
            ->where('created_at', '<', now()->subMinutes((int) $minutes))
            ->orderBy('id')->each(function (MobileOperation $operation): void {
                $this->line("{$operation->id}\t{$operation->user_id}\t{$operation->method}\t{$operation->path}\t{$operation->created_at->toISOString()}");
            });

        return self::SUCCESS;
    }
}
