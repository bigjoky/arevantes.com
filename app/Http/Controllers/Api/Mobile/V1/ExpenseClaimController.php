<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\ExpenseClaim;
use App\Models\Installation;
use App\Models\WorkOrder;
use App\Rules\SafeUpload;
use App\Services\Finance\ExpenseClaims;
use App\Services\Mobile\MobileInstallationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Gastos comunicados por el usuario desde la app, con la foto del ticket. */
class ExpenseClaimController extends Controller
{
    public function __construct(private ExpenseClaims $claims) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cursor' => ['nullable', 'string', 'max:2048'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = ExpenseClaim::with('workOrder:id,number')->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate($data['limit'] ?? 30, ['*'], 'cursor', $data['cursor'] ?? null);

        return response()->json([
            'data' => collect($page->items())->map(fn (ExpenseClaim $claim) => $this->present($claim))->all(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function show(Request $request, ExpenseClaim $claim): JsonResponse
    {
        abort_unless($claim->user_id === $request->user()->id, 404);

        return response()->json(['data' => $this->present($claim)]);
    }

    public function store(Request $request, MobileInstallationAccess $access): JsonResponse
    {
        $data = $request->validate([
            'receipt' => ['required', 'file', new SafeUpload(['jpg', 'jpeg', 'png', 'pdf'], 10240)],
            'expense_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999.99'],
            'concept' => ['required', Rule::in(ExpenseClaim::CONCEPTS)],
            'merchant_name' => ['nullable', 'string', 'max:255'],
            'merchant_tax_id' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'paid_with' => ['required', Rule::in(ExpenseClaim::PAYMENT_METHODS)],
            'work_order_id' => ['nullable', 'integer', 'prohibits:installation_id'],
            'installation_id' => ['nullable', 'integer'],
        ]);
        unset($data['receipt']);
        $user = $request->user();
        if ($data['work_order_id'] ?? null) {
            $order = MobileInstallationAccess::withConfirmedSchedule(WorkOrder::query())->whereKey($data['work_order_id'])
                ->when($user->hasRole('technician'), fn ($query) => $query->where('assigned_user_id', $user->id))->first();
            if (! $order) {
                throw ValidationException::withMessages(['work_order_id' => __('You cannot use this work order.')]);
            }
            $data['installation_id'] = $order->installation_id;
        } elseif ($data['installation_id'] ?? null) {
            $installation = Installation::find($data['installation_id']);
            if (! $installation || ! $access->allows($user, $installation)) {
                throw ValidationException::withMessages(['installation_id' => __('You cannot use this installation.')]);
            }
        }

        return response()->json(['data' => $this->present($this->claims->submit($user, $data, $request->file('receipt')))], 201);
    }

    public function cancel(Request $request, ExpenseClaim $claim): JsonResponse
    {
        abort_unless($claim->user_id === $request->user()->id, 404);

        return response()->json(['data' => $this->present($this->claims->cancel($claim))]);
    }

    /** @return array<string, mixed> */
    private function present(ExpenseClaim $claim): array
    {
        $claim->loadMissing('workOrder:id,number');

        return [
            'id' => $claim->id,
            'expense_date' => $claim->expense_date->toDateString(),
            'amount' => (float) $claim->amount,
            'currency' => $claim->currency,
            'concept' => $claim->concept,
            'merchant_name' => $claim->merchant_name,
            'merchant_tax_id' => $claim->merchant_tax_id,
            'notes' => $claim->notes,
            'paid_with' => $claim->paid_with,
            'status' => $claim->status,
            'decision_notes' => $claim->decision_notes,
            'reimbursed_at' => $claim->reimbursed_at?->toIso8601String(),
            'work_order' => $claim->workOrder?->only(['id', 'number']),
            'installation_id' => $claim->installation_id,
            'can_cancel' => $claim->status === 'pending',
            'created_at' => $claim->created_at->toIso8601String(),
        ];
    }
}
