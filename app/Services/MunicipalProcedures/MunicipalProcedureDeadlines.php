<?php

namespace App\Services\MunicipalProcedures;

use App\Models\MunicipalProcedure;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Plazos de los trámites abiertos. Solo se calculan con fechas reales: si la
 * instalación no tiene fecha prevista, el plazo del ICIO no se inventa.
 */
class MunicipalProcedureDeadlines
{
    /** Estados en los que hay algo que hacer por nuestra parte. */
    public const PENDING = ['draft', 'ready', 'requirement'];

    private const REQUIREMENT_CRITICAL_DAYS = 3;

    private const ICIO_WARNING_DAYS = 15;

    private const IBI_WARNING_DAYS = 45;

    public function __construct(private readonly MunicipalProcedureChecklist $checklist) {}

    /** @return array{date: string, days: int, label: string, severity: string}|null */
    public function for(MunicipalProcedure $procedure, ?CarbonImmutable $today = null): ?array
    {
        $today ??= CarbonImmutable::today();

        return match (true) {
            $procedure->status === 'requirement' => $this->requirement($procedure, $today),
            ! in_array($procedure->status, ['draft', 'ready'], true) => null,
            $procedure->type === MunicipalityCatalog::ICIO_BONUS => $this->icio($procedure, $today),
            $procedure->type === MunicipalityCatalog::IBI_BONUS => $this->ibi($procedure, $today),
            default => null,
        };
    }

    /**
     * Trámites con un plazo vencido o próximo, del más urgente al menos.
     *
     * @return Collection<int, array{procedure: MunicipalProcedure, deadline: array{date: string, days: int, label: string, severity: string}}>
     */
    public function attention(?CarbonImmutable $today = null): Collection
    {
        $today ??= CarbonImmutable::today();

        return MunicipalProcedure::query()
            ->with('installation')
            ->whereIn('status', self::PENDING)
            ->get()
            ->map(fn (MunicipalProcedure $procedure) => ['procedure' => $procedure, 'deadline' => $this->for($procedure, $today)])
            ->filter(fn (array $item) => $item['deadline'] !== null && $item['deadline']['severity'] !== 'neutral')
            ->sortBy('deadline.date')
            ->values();
    }

    private function requirement(MunicipalProcedure $procedure, CarbonImmutable $today): ?array
    {
        $due = $procedure->requirement_due_on?->toImmutable();

        return $due ? $this->deadline($due, $today, 'Contestar el requerimiento', self::REQUIREMENT_CRITICAL_DAYS, PHP_INT_MAX) : null;
    }

    /** El ICIO se solicita antes de terminar la obra. */
    private function icio(MunicipalProcedure $procedure, CarbonImmutable $today): ?array
    {
        $installation = $procedure->installation;
        if ($installation->completed_date) {
            return $this->deadline($installation->completed_date->toImmutable(), $today, 'Fuera de plazo: la instalación consta finalizada', PHP_INT_MAX, PHP_INT_MAX);
        }

        return $installation->scheduled_date
            ? $this->deadline($installation->scheduled_date->toImmutable(), $today, 'Solicitar antes de terminar la obra (fecha programada)', 0, self::ICIO_WARNING_DAYS)
            : null;
    }

    /** Hasta el 31 de enero cuenta para ese ejercicio; después se pierde un año. */
    private function ibi(MunicipalProcedure $procedure, CarbonImmutable $today): ?array
    {
        $years = $this->checklist->ibiYears($procedure->value('installation_date'), $today);
        if ($years === null || $years['years'] === []) {
            return null;
        }

        return $this->deadline(CarbonImmutable::create($years['from'], 1, 31), $today, 'Presentar para bonificar el IBI de '.$years['from'], 7, self::IBI_WARNING_DAYS);
    }

    /** @return array{date: string, days: int, label: string, severity: string} */
    private function deadline(CarbonImmutable $date, CarbonImmutable $today, string $label, int $criticalDays, int $warningDays): array
    {
        $days = (int) $today->startOfDay()->diffInDays($date->startOfDay(), false);

        return [
            'date' => $date->toDateString(),
            'days' => $days,
            'label' => $label,
            'severity' => $days <= $criticalDays ? 'critical' : ($days <= $warningDays ? 'warning' : 'neutral'),
        ];
    }
}
