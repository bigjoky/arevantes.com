<?php

namespace App\Jobs\Store;

use App\Models\Store\StoreOrderLink;
use App\Services\Store\StoreInvoicing;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Lleva a Arevantes la devolución de un pedido web hecha desde el panel de Lunar. */
class CreateStoreCreditNote implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $orderId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'refund-'.$this->orderId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(StoreInvoicing $invoicing): void
    {
        try {
            $invoicing->refund($this->orderId);
        } catch (Throwable $exception) {
            StoreOrderLink::where('lunar_order_id', $this->orderId)->update(['last_error' => mb_substr($exception->getMessage(), 0, 1000)]);
            throw $exception;
        }
    }
}
