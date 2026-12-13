<?php

namespace App\Services\MunicipalProcedures;

use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Models\User;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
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
            'requirement' => $changes += $this->required($input, ['requirement_due_on']) + $this->requiredNote($note),
            'grant' => $changes += $this->required($input, ['resolved_on']) + ['resolution_note' => $note],
            'deny' => $changes += $this->required($input, ['resolved_on']) + $this->requiredNote($note, 'resolution_note'),
            'archive', 'answer' => $this->requiredNote($note),
            default => null,
        };
        if ($action === 'answer') {
            $changes['requirement_due_on'] = null;
        }

        DB::transaction(function () use ($procedure, $changes, $user, $action, $note): void {
            $from = $procedure->status;
            $procedure->update($changes);
            $this->event($procedure, $user, $action, $from, $procedure->status, $note);
        });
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
            MunicipalityCatalog::IBI_BONUS => ['installation_date' => $installation->completed_date?->toDateString()],
            default => [],
        };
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
