<?php

namespace App\Services\MunicipalProcedures;

use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Models\User;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida de un trámite municipal. La app no presenta nada ante el
 * ayuntamiento: «presentado» registra el número de entrada que obtiene el
 * usuario al presentar en la sede electrónica.
 */
class MunicipalProcedureWorkflow
{
    public const EDITABLE = ['draft', 'requirement'];

    /** Estados que impiden abrir otro trámite del mismo tipo. */
    public const ACTIVE = ['draft', 'ready', 'submitted', 'requirement', 'granted'];

    /** @var array<string, array{from: list<string>, to: string}> */
    public const TRANSITIONS = [
        'prepare' => ['from' => ['draft'], 'to' => 'ready'],
        'reopen' => ['from' => ['ready'], 'to' => 'draft'],
        'submit' => ['from' => ['ready'], 'to' => 'submitted'],
        'requirement' => ['from' => ['submitted'], 'to' => 'requirement'],
        'answer' => ['from' => ['requirement'], 'to' => 'submitted'],
        'grant' => ['from' => ['submitted', 'requirement'], 'to' => 'granted'],
        'deny' => ['from' => ['submitted', 'requirement'], 'to' => 'denied'],
        'archive' => ['from' => ['draft', 'ready', 'submitted', 'requirement', 'granted', 'denied'], 'to' => 'archived'],
    ];

    public function __construct(
        private readonly MunicipalityCatalog $catalog,
        private readonly MunicipalProcedureFields $fields,
        private readonly MunicipalProcedureChecklist $checklist,
        private readonly AdministrativeDeadline $deadline,
    ) {}

    public function create(Installation $installation, string $municipality, string $type, User $user): MunicipalProcedure
    {
        if (! $this->catalog->procedure($municipality, $type)) {
            throw ValidationException::withMessages(['type' => 'Este ayuntamiento no tiene ese trámite en el catálogo.']);
        }

        return DB::transaction(function () use ($installation, $municipality, $type, $user): MunicipalProcedure {
            Installation::whereKey($installation->id)->lockForUpdate()->first();
            $exists = $installation->municipalProcedures()
                ->where('municipality', $municipality)->where('type', $type)
                ->whereIn('status', self::ACTIVE)->exists();
            if ($exists) {
                throw ValidationException::withMessages(['type' => 'Ya hay un trámite de este tipo abierto o concedido para esta instalación.']);
            }
            $procedure = $installation->municipalProcedures()->create([
                'municipality' => $municipality,
                'type' => $type,
                'status' => 'draft',
                'data' => $this->fields->normalise($type, $this->defaults($installation, $type)),
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
            $this->event($procedure, $user, 'created', null, 'draft', null);

            return $procedure;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(MunicipalProcedure $procedure, array $data, User $user): void
    {
        if (! in_array($procedure->status, self::EDITABLE, true)) {
            throw ValidationException::withMessages(['data' => 'Solo se pueden modificar los datos de un trámite en borrador o con requerimiento.']);
        }
        $procedure->update([
            'data' => $this->fields->normalise($procedure->type, $data),
            'updated_by' => $user->id,
        ]);
        $this->event($procedure, $user, 'updated', $procedure->status, $procedure->status, null);
    }

    /**
     * Completa con los datos de legalización de la ficha los trámites todavía
     * editables. Solo rellena lo que está en blanco: nunca cambia un dato escrito.
     */
    public function fillFromInstallation(Installation $installation, User $user): void
    {
        $values = $this->legalisation($installation);
        if ($values === []) {
            return;
        }
        $procedures = $installation->municipalProcedures()
            ->where('type', MunicipalityCatalog::IBI_BONUS)->whereIn('status', self::EDITABLE)->lockForUpdate()->get();
        foreach ($procedures as $procedure) {
            $missing = array_filter($values, fn (string $key) => $procedure->value($key) === null, ARRAY_FILTER_USE_KEY);
            if ($missing === []) {
                continue;
            }
            $procedure->update(['data' => $this->fields->normalise($procedure->type, $missing + array_filter($procedure->data ?? [], fn ($value) => $value !== null)), 'updated_by' => $user->id]);
            $labels = collect($missing)->keys()->map(fn (string $key) => MunicipalProcedureFields::LABELS[$key])->join(', ');
            $this->event($procedure, $user, 'filled', $procedure->status, $procedure->status, $labels);
        }
    }

    /** @param array<string, mixed> $input */
    public function transition(MunicipalProcedure $procedure, string $action, array $input, User $user): void
    {
        $transition = self::TRANSITIONS[$action] ?? null;
        if (! $transition || ! in_array($procedure->status, $transition['from'], true)) {
            throw ValidationException::withMessages(['action' => 'Esta acción no está disponible en el estado actual del trámite.']);
        }
        $note = filled($input['note'] ?? null) ? trim($input['note']) : null;
        $changes = ['status' => $transition['to'], 'updated_by' => $user->id];

        match ($action) {
            'prepare' => $this->assertReady($procedure),
            'submit' => $changes += $this->required($input, ['registry_number', 'submitted_on']),
            'requirement' => $changes += $this->requirement($procedure, $input) + $this->requiredNote($note),
            'grant' => $changes += $this->required($input, ['resolved_on']) + ['resolution_note' => $note],
            'deny' => $changes += $this->required($input, ['resolved_on']) + $this->requiredNote($note, 'resolution_note'),
            'archive', 'answer' => $this->requiredNote($note),
            default => null,
        };
        if ($action === 'answer') {
            $changes += ['requirement_due_on' => null, 'requirement_notified_on' => null, 'requirement_business_days' => null];
        }

        DB::transaction(function () use ($procedure, $changes, $user, $action, $note): void {
            $from = $procedure->status;
            $procedure->update($changes);
            $this->event($procedure, $user, $action, $from, $procedure->status, $note);
        });
    }

    /**
     * Plazo del requerimiento: se calcula en días hábiles desde la notificación
     * (10 por defecto, artículo 68 de la Ley 39/2015), salvo que el propio
     * requerimiento fije otra fecha y se indique expresamente.
     *
     * @return array<string, mixed>
     */
    private function requirement(MunicipalProcedure $procedure, array $input): array
    {
        $values = $this->required($input, ['requirement_notified_on']);
        $days = (int) ($input['requirement_business_days'] ?? AdministrativeDeadline::DEFAULT_BUSINESS_DAYS);
        $due = filled($input['requirement_due_on'] ?? null)
            ? CarbonImmutable::parse($input['requirement_due_on'])->toDateString()
            : $this->deadline->addBusinessDays(CarbonImmutable::parse($values['requirement_notified_on']), $days, $this->catalog->ine($procedure->municipality))['due_on'];
        if ($due < CarbonImmutable::parse($values['requirement_notified_on'])->toDateString()) {
            throw ValidationException::withMessages(['requirement_due_on' => 'El plazo no puede terminar antes de la notificación.']);
        }

        return $values + ['requirement_business_days' => filled($input['requirement_due_on'] ?? null) ? null : $days, 'requirement_due_on' => $due];
    }

    private function assertReady(MunicipalProcedure $procedure): void
    {
        $items = $this->checklist->for($procedure->loadMissing('installation.customer'));
        if (! $this->checklist->isReady($items)) {
            $pending = collect($items)->whereIn('status', ['missing', 'blocked'])->pluck('label')->join(', ');
            throw ValidationException::withMessages(['action' => 'Faltan datos o hay impedimentos: '.$pending.'.']);
        }
    }

    /** @return array<string, mixed> */
    private function required(array $input, array $keys): array
    {
        $values = [];
        foreach ($keys as $key) {
            if (blank($input[$key] ?? null)) {
                throw ValidationException::withMessages([$key => 'Este dato es obligatorio para esta acción.']);
            }
            $values[$key] = $input[$key];
        }

        return $values;
    }

    /** @return array<string, string> */
    private function requiredNote(?string $note, ?string $column = null): array
    {
        if (blank($note)) {
            throw ValidationException::withMessages(['note' => 'Indica el motivo o el contenido para dejar constancia.']);
        }

        return $column ? [$column => $note] : [];
    }

    /**
     * Valores iniciales tomados solo de datos reales: la fecha de finalización
     * de la instalación y el presupuesto aceptado. El resto queda vacío.
     *
     * @return array<string, mixed>
     */
    private function defaults(Installation $installation, string $type): array
    {
        // Base sin IVA del presupuesto aceptado: subtotal menos descuentos.
        $quote = $installation->quotes()->where('status', 'accepted')->latest('accepted_at')->first(['subtotal', 'discount_amount']);
        $amount = $quote ? (float) $quote->subtotal - (float) $quote->discount_amount : null;

        return match ($type) {
            MunicipalityCatalog::WORKS_DECLARATION => ['pem_amount' => $amount],
            MunicipalityCatalog::ICIO_BONUS => ['budget_amount' => $amount],
            MunicipalityCatalog::IBI_BONUS => ['installation_date' => $installation->completed_date?->toDateString(), ...$this->legalisation($installation)],
            default => [],
        };
    }

    /**
     * Datos de legalización que constan en la ficha. El modelo 339 toma como fecha
     * de la instalación la del CIE y, en su defecto, la de puesta en funcionamiento.
     *
     * @return array<string, string>
     */
    private function legalisation(Installation $installation): array
    {
        return array_filter([
            'installation_date' => ($installation->cie_date ?? $installation->commissioning_date)?->toDateString(),
            'commissioning_reference' => $installation->commissioning_reference,
            'cau' => $installation->cau,
            'cups' => $installation->cups,
        ], filled(...));
    }

    private function event(MunicipalProcedure $procedure, User $user, string $type, ?string $from, ?string $to, ?string $note): void
    {
        $procedure->events()->create([
            'actor_id' => $user->id,
            'type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'occurred_at' => now(),
        ]);
    }
}
