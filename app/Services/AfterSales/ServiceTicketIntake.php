<?php

namespace App\Services\AfterSales;

use App\Models\ServiceTicket;
use App\Models\User;

/** Apertura de incidencias de postventa con su SLA y su orden de trabajo (web y API móvil). */
class ServiceTicketIntake
{
    public const KINDS = ['incident', 'maintenance', 'warranty', 'inspection'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public function __construct(
        private readonly ServiceTicketFactory $tickets,
        private readonly SlaManager $sla,
        private readonly ServiceWorkGenerator $work,
    ) {}

    /** @param array<string, mixed> $data */
    public function open(array $data, User $user): ServiceTicket
    {
        if ($user->hasRole('technician')) {
            $data['assigned_user_id'] = $user->id;
        }
        $ticket = $this->tickets->create([...$data, 'status' => 'open'], $user->id);
        $this->sla->apply($ticket);
        $this->work->createForTicket($ticket, $user->id);

        return $ticket->refresh();
    }
}
