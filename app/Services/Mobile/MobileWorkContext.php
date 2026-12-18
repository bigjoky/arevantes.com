<?php

namespace App\Services\Mobile;

use App\Models\Installation;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Validation\ValidationException;

/** Comprueba que el usuario puede usar la orden o instalación indicada y deduce la instalación de la orden. */
class MobileWorkContext
{
    public function __construct(private MobileInstallationAccess $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function resolve(User $user, array $data): array
    {
        if ($data['work_order_id'] ?? null) {
            $order = MobileInstallationAccess::withConfirmedSchedule(WorkOrder::query())->whereKey($data['work_order_id'])
                ->when($user->hasRole('technician'), fn ($query) => $query->where('assigned_user_id', $user->id))->first();
            if (! $order) {
                throw ValidationException::withMessages(['work_order_id' => __('You cannot use this work order.')]);
            }
            if (($data['installation_id'] ?? null) && (int) $data['installation_id'] !== $order->installation_id) {
                throw ValidationException::withMessages(['installation_id' => __('The work order belongs to another installation.')]);
            }
            $data['installation_id'] = $order->installation_id;
        } elseif ($data['installation_id'] ?? null) {
            $installation = Installation::find($data['installation_id']);
            if (! $installation || ! $this->access->allows($user, $installation)) {
                throw ValidationException::withMessages(['installation_id' => __('You cannot use this installation.')]);
            }
        }

        return $data;
    }
}
