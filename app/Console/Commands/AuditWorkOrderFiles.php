<?php

namespace App\Console\Commands;

use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class AuditWorkOrderFiles extends Command
{
    protected $signature = 'work-orders:audit-files {--older-than-hours=24 : Minimum file age in hours}';

    protected $description = 'Report possible unreferenced work-order files without deleting anything';

    public function handle(): int
    {
        $hours = $this->option('older-than-hours');
        if (! is_string($hours) || ! ctype_digit($hours) || (int) $hours < 1) {
            $this->error('The minimum age must be at least one hour.');

            return self::INVALID;
        }

        $disk = Storage::disk(config('filesystems.private'));
        $cutoff = now()->subHours((int) $hours)->getTimestamp();
        $this->warn('Read-only candidates: references may change; do not delete based on this report alone.');
        foreach ($disk->allFiles('work-orders') as $path) {
            if ($disk->lastModified($path) > $cutoff) {
                continue;
            }
            if (WorkOrder::query()->where('signature_path', $path)->exists()
                || WorkOrderAttachment::query()->where('path', $path)->exists()) {
                continue;
            }
            $this->line($path);
        }

        return self::SUCCESS;
    }
}
