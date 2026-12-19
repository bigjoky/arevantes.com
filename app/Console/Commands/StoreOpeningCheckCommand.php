<?php

namespace App\Console\Commands;

use App\Services\Store\StoreOpeningCheck;
use Illuminate\Console\Command;

/** Muestra qué falta para abrir la tienda. Solo lee: no cambia nada. */
class StoreOpeningCheckCommand extends Command
{
    protected $signature = 'store:opening-check';

    protected $description = 'Lista de comprobación de la apertura de la tienda (sale con 1 si falta algo bloqueante)';

    public function handle(StoreOpeningCheck $check): int
    {
        $items = $check->items();
        $labels = ['ok' => 'Listo', 'missing' => 'Falta', 'warning' => 'Revisar', 'info' => 'Info'];
        $this->table(['Apartado', 'Punto', 'Estado', 'Detalle'], array_map(fn (array $item) => [
            $item['group'], $item['title'], $labels[$item['status']].($item['blocking'] && $item['status'] !== 'ok' ? ' (bloquea)' : ''), $item['detail'],
        ], $items));
        $ready = $check->ready($items);
        $ready ? $this->info('Lista para abrir.') : $this->warn('Todavía no se puede abrir.');

        return $ready ? self::SUCCESS : self::FAILURE;
    }
}
