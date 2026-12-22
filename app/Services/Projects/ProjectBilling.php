<?php

namespace App\Services\Projects;

use App\Models\Installation;
use App\Models\SalesDocument;
use Illuminate\Database\Eloquent\Collection;

/**
 * Único cálculo de lo facturado y cobrado (con impuestos) de un proyecto.
 * Los abonos restan y los documentos anulados no cuentan, igual que en ProjectMarginPortfolio.
 */
class ProjectBilling
{
    /** @return array{invoiced: float, collected: float, drafts: Collection<int, SalesDocument>} */
    public function for(Installation $installation, bool $lock = false): array
    {
        $documents = SalesDocument::where('installation_id', $installation->id)
            ->whereIn('type', ['invoice', 'credit_note'])->where('status', '!=', 'cancelled')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $invoices = $documents->where('type', 'invoice');
        $invoices->loadSum('payments as collected', 'amount');

        return [
            'invoiced' => round((float) $documents->where('status', '!=', 'draft')->sum('amount'), 2),
            'collected' => round((float) $invoices->sum('collected'), 2),
            'drafts' => $invoices->where('status', 'draft')->values(),
        ];
    }
}
