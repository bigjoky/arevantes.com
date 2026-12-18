<?php

namespace App\Jobs\Store;

use App\Services\Store\StoreStockSync;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Recalcula el stock web de un artículo publicado tras un movimiento o una reserva. */
class SyncStoreStock implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 60;

    public function __construct(public int $productId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->productId;
    }

    public function handle(StoreStockSync $stock): void
    {
        $stock->syncProduct($this->productId);
    }
}
