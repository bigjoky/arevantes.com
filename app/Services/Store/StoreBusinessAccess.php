<?php

namespace App\Services\Store;

use App\Models\Store\StoreBuyer;
use App\Notifications\Store\BusinessAccessGranted;

/**
 * La cuenta de empresa se concede en el panel de Lunar (grupo «Empresas»), que no
 * emite eventos al cambiar los grupos de un cliente. Por eso se revisa aquí quién
 * la tiene ya concedida y aún no ha recibido el aviso, y se le avisa una sola vez.
 */
class StoreBusinessAccess
{
    public function notifyGranted(): int
    {
        $sent = 0;
        StoreBuyer::query()->where('customer_type', 'business')->whereNull('business_notified_at')->whereNotNull('lunar_customer_id')
            ->with('customer.customerGroups')->orderBy('id')->each(function (StoreBuyer $buyer) use (&$sent): void {
                if (! $buyer->isBusiness()) {
                    return;
                }
                $buyer->forceFill(['business_notified_at' => now()])->save();
                $buyer->notify(new BusinessAccessGranted);
                $sent++;
            });

        return $sent;
    }
}
