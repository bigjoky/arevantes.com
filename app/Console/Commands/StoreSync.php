<?php

namespace App\Console\Commands;

use App\Services\Store\StoreSetup;
use App\Services\Store\StoreStockSync;
use Illuminate\Console\Command;

class StoreSync extends Command
{
    protected $signature = 'store:sync';

    protected $description = 'Prepara los datos base de la tienda, deriva el IVA de Arevantes y concilia el stock web de los artículos publicados';

    public function handle(StoreSetup $setup, StoreStockSync $stock): int
    {
        $setup->ensure();
        $count = $stock->syncAll();
        $this->components->info("Tienda sincronizada: {$count} artículos enlazados.");

        return self::SUCCESS;
    }
}
