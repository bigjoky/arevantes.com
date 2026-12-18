<?php

namespace App\Services\Store;

use App\Models\Store\StoreBuyer;
use App\Notifications\Store\BusinessAccessGranted;
use Illuminate\Validation\ValidationException;
use Lunar\Models\CustomerGroup;

/**
 * Cuenta de empresa de la tienda: grupo «Empresas» del cliente de Lunar. Se
 * concede desde Arevantes («Clientes de la tienda») y el aviso sale en ese momento;
 * si se concede desde el panel de Lunar, que no emite eventos al cambiar los
 * grupos, la tarea `store:notify-business-access` avisa después. Cada concesión se
 * avisa una sola vez y los correos a clientes solo salen con
 * `STORE_CUSTOMER_MAIL_APPROVED`.
 */
class StoreBusinessAccess
{
    public function grant(StoreBuyer $buyer): bool
    {
        $customer = $buyer->customer;
        if (! $customer) {
            throw ValidationException::withMessages(['buyer' => 'Este comprador aún no tiene cliente en la tienda: debe entrar una vez en su cuenta.']);
        }
        $customer->customerGroups()->syncWithoutDetaching([$this->group()->id]);
        $buyer->unsetRelation('customer');

        return $this->notify($buyer->fresh());
    }

    public function revoke(StoreBuyer $buyer): void
    {
        $buyer->customer?->customerGroups()->detach($this->group()->id);
        // Si se vuelve a conceder, se avisa de nuevo.
        $buyer->forceFill(['business_notified_at' => null])->save();
    }

    /** Avisos pendientes de concesiones hechas en el panel de Lunar. */
    public function notifyGranted(): int
    {
        $sent = 0;
        StoreBuyer::query()->where('customer_type', 'business')->whereNull('business_notified_at')->whereNotNull('lunar_customer_id')
            ->with('customer.customerGroups')->orderBy('id')->each(function (StoreBuyer $buyer) use (&$sent): void {
                $sent += $this->notify($buyer) ? 1 : 0;
            });

        return $sent;
    }

    /** Avisa al comprador de su cuenta de empresa, una sola vez y solo si los correos a clientes están aprobados. */
    private function notify(StoreBuyer $buyer): bool
    {
        if (! config('automation.approved.store_customer_mail') || $buyer->business_notified_at || ! $buyer->isBusiness()) {
            return false;
        }
        $buyer->forceFill(['business_notified_at' => now()])->save();
        $buyer->notify(new BusinessAccessGranted);

        return true;
    }

    private function group(): CustomerGroup
    {
        return CustomerGroup::query()->where('handle', 'business')->firstOrFail();
    }
}
