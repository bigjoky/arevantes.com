<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\CrmActivity;
use App\Models\ExpenseClaim;
use App\Models\HrEmployeeTask;
use App\Models\HrLeaveRequest;
use App\Models\Installation;
use App\Models\MaterialRequest;
use App\Models\OperationalVehicleBlock;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Models\StockCount;
use App\Models\StockLoss;
use App\Models\UnexpectedReceipt;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Mobile\CommercialAccess;
use App\Services\Mobile\MobileInstallationAccess;
use App\Services\Notifications\NotificationText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;

/** Bandeja de notificaciones (canal database) para la app: sin URLs de la web, destino solo si hay acceso. */
class NotificationController extends Controller
{
    public function index(Request $request, MobileInstallationAccess $access): JsonResponse
    {
        $data = $request->validate([
            'cursor' => ['nullable', 'string', 'max:2048'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $user = $request->user();
        $page = NotificationText::visible($user->notifications())->reorder()->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate($data['limit'] ?? 30, ['*'], 'cursor', $data['cursor'] ?? null);

        return response()->json([
            'data' => collect($page->items())->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'message' => isset($notification->data['message']) ? NotificationText::localize((string) $notification->data['message']) : __('New notification'),
                'created_at' => $notification->created_at?->toIso8601String(),
                'read_at' => $notification->read_at?->toIso8601String(),
                'target' => $this->target($user, (array) $notification->data, $access),
            ])->all(),
            'next_cursor' => $page->nextCursor()?->encode(),
            'unread_count' => NotificationText::visible($user->unreadNotifications())->count(),
        ]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $request->user()->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->json(status: 204);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(status: 204);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, id: int}|null
     */
    private function target(User $user, array $data, MobileInstallationAccess $access): ?array
    {
        if (isset($data['work_order_id']) && ($order = WorkOrder::find($data['work_order_id']))) {
            $visible = MobileInstallationAccess::withConfirmedSchedule(WorkOrder::query())->whereKey($order->id)
                ->when($user->hasRole('technician'), fn ($query) => $query->where('assigned_user_id', $user->id))->exists();

            return $visible ? ['type' => 'work_order', 'id' => $order->id] : null;
        }
        if (isset($data['activity_id']) && ($activity = CrmActivity::find($data['activity_id']))) {
            return $activity->assigned_user_id === $user->id ? ['type' => 'activity', 'id' => $activity->id] : null;
        }
        if (isset($data['expense_claim_id'])) {
            $own = ExpenseClaim::whereKey($data['expense_claim_id'])->where('user_id', $user->id)->exists();

            return $own ? ['type' => 'expense_claim', 'id' => (int) $data['expense_claim_id']] : null;
        }
        if (isset($data['stock_loss_id'])) {
            $own = StockLoss::whereKey($data['stock_loss_id'])->where('user_id', $user->id)->exists();

            return $own ? ['type' => 'stock_loss', 'id' => (int) $data['stock_loss_id']] : null;
        }
        if (isset($data['stock_count_id']) && ($count = StockCount::with('warehouse')->find($data['stock_count_id']))) {
            $visible = Gate::forUser($user)->allows('manage-catalog') || in_array($user->id, [$count->assigned_user_id, $count->submitted_by], true) || $count->warehouse->isVanOf($user);

            return $visible ? ['type' => 'stock_count', 'id' => $count->id] : null;
        }
        if (isset($data['material_request_id'])) {
            $visible = MaterialRequest::whereKey($data['material_request_id'])
                ->when(! Gate::forUser($user)->allows('review-material-requests'), fn ($query) => $query->where('user_id', $user->id))->exists();

            return $visible ? ['type' => 'material_request', 'id' => (int) $data['material_request_id']] : null;
        }
        if (isset($data['unexpected_receipt_id'])) {
            $own = UnexpectedReceipt::whereKey($data['unexpected_receipt_id'])->where('user_id', $user->id)->exists();

            return $own ? ['type' => 'unexpected_receipt', 'id' => (int) $data['unexpected_receipt_id']] : null;
        }
        if (isset($data['vehicle_reservation_id'])) {
            $own = OperationalVehicleBlock::whereKey($data['vehicle_reservation_id'])->where('reserved_by', $user->id)->exists();

            return $own ? ['type' => 'vehicle_reservation', 'id' => (int) $data['vehicle_reservation_id']] : null;
        }
        if (isset($data['leave_request_id'])) {
            $own = $user->person_id && HrLeaveRequest::whereKey($data['leave_request_id'])->where('person_id', $user->person_id)->exists();

            return $own ? ['type' => 'hr_leave', 'id' => (int) $data['leave_request_id']] : null;
        }
        if (isset($data['hr_task_id'])) {
            $own = $user->person_id && HrEmployeeTask::whereKey($data['hr_task_id'])->where('person_id', $user->person_id)->where('employee_visible', true)->exists();

            return $own ? ['type' => 'hr_task', 'id' => (int) $data['hr_task_id']] : null;
        }
        if (isset($data['quote_id']) && ($quote = Quote::find($data['quote_id']))) {
            return Gate::forUser($user)->allows('manage-quotes') && app(CommercialAccess::class)->ownsQuote($user, $quote) ? ['type' => 'quote', 'id' => $quote->id] : null;
        }
        if (isset($data['opportunity_id']) && ($opportunity = Opportunity::find($data['opportunity_id']))) {
            // Cada comercial gestiona sus propias oportunidades.
            $owns = $user->hasRole('admin') || $opportunity->owner_user_id === $user->id;

            return $owns && Gate::forUser($user)->allows('manage-customers') ? ['type' => 'opportunity', 'id' => $opportunity->id] : null;
        }
        if (isset($data['person_id']) && ($person = Person::find($data['person_id']))) {
            return Gate::forUser($user)->allows('manage-customers') && app(CommercialAccess::class)->ownsCustomer($user, $person) ? ['type' => 'customer', 'id' => $person->id] : null;
        }
        if (isset($data['installation_id']) && ($installation = Installation::find($data['installation_id']))) {
            return $access->allows($user, $installation) ? ['type' => 'installation', 'id' => $installation->id] : null;
        }

        return null;
    }
}
