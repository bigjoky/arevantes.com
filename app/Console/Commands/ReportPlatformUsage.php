<?php

namespace App\Console\Commands;

use App\Services\Platform\PlatformCensus;
use App\Services\Platform\PlatformUsageReport;
use Illuminate\Console\Command;

class ReportPlatformUsage extends Command
{
    protected $signature = 'platform:usage-report {--days=30 : Days of recorded usage to include} {--census : Also print the data census}';

    protected $description = 'Phase 0 of the functional redesign: screens and actions used, unused routes and data census';

    public function handle(PlatformUsageReport $report, PlatformCensus $census): int
    {
        $data = $report->build(max(1, (int) $this->option('days')));
        $this->info('Uso registrado desde '.($data['since'] ?? 'sin datos todavía').' · últimos '.$data['days'].' días');
        $this->table(['Módulo', 'Usos', 'Pantallas usadas', 'Acciones usadas', 'Sin uso'], array_map(fn ($m) => array_values($m), $data['modules']));
        $this->table(['Ruta', 'Método', 'Usos', 'Usuarios', 'Días', 'Último día'], array_map(fn ($r) => [$r['route'], $r['method'], $r['hits'], $r['users'], $r['activeDays'], $r['lastDay']], array_slice($data['routes'], 0, 50)));
        $this->line(count($data['unused']).' pantallas y acciones sin ningún uso en el periodo.');
        if ($this->option('census')) {
            foreach ($census->build() as $group) {
                $this->info($group['group']);
                $this->table(['Dato', 'Valor'], array_map(fn ($item) => [$item['label'], $item['value'] ?? 'No disponible'], $group['items']));
            }
        }

        return self::SUCCESS;
    }
}
