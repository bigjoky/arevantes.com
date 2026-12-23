<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\OperationalVehicle;
use App\Models\OperationalVehicleBlock;
use App\Services\Work\VehicleAvailability;
use App\Support\Time\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Vehículos libres y reservas propias. La reserva es directa si el vehículo está disponible. */
class VehicleController extends Controller
{
    public function __construct(private VehicleAvailability $availability) {}

    public function index(Request $request): JsonResponse
    {
        [$start, $end] = $this->period($request);

        return response()->json(['data' => OperationalVehicle::orderBy('name')->get()->map(function (OperationalVehicle $vehicle) use ($start, $end): array {
            $decision = $this->availability->decision($vehicle->id, $start, $end);

            return [
                ...$vehicle->only(['id', 'name', 'registration', 'type', 'status']),
                'available' => $decision['status'] === 'available',
                'issues' => $decision['issues'],
            ];
        })->all()]);
    }

    /** Reservas propias que no han terminado, incluidas las canceladas para ver el motivo. */
    public function reservations(Request $request): JsonResponse
    {
        $reservations = OperationalVehicleBlock::with('vehicle:id,name,registration')->where('reserved_by', $request->user()->id)
            ->where('ends_at_utc', '>', now()->utc())->orderBy('starts_at_utc')->limit(100)->get();

        return response()->json(['data' => $reservations->map(fn (OperationalVehicleBlock $reservation) => $this->present($reservation))->all()]);
    }

    public function reserve(Request $request): JsonResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer', 'exists:operational_vehicles,id'],
            'purpose' => ['required', 'string', 'max:1000'],
        ]);
        [$start, $end] = $this->period($request);
        if ($end->isPast()) {
            throw ValidationException::withMessages(['ends_at' => __('The reservation must end in the future.')]);
        }
        $reservation = DB::transaction(function () use ($request, $data, $start, $end): OperationalVehicleBlock {
            $this->availability->lockVehicles([$data['vehicle_id']]);
            $this->availability->assertAvailable((int) $data['vehicle_id'], $start, $end);

            return OperationalVehicleBlock::create([
                'vehicle_id' => $data['vehicle_id'],
                'starts_at_utc' => $start->copy()->utc(),
                'ends_at_utc' => $end->copy()->utc(),
                'reason' => $data['purpose'],
                'created_by' => $request->user()->id,
                'reserved_by' => $request->user()->id,
            ]);
        });

        return response()->json(['data' => $this->present($reservation)], 201);
    }

    public function cancel(Request $request, OperationalVehicleBlock $reservation): JsonResponse
    {
        abort_unless($reservation->reserved_by === $request->user()->id, 404);
        $cancelled = DB::transaction(function () use ($request, $reservation): OperationalVehicleBlock {
            $this->availability->lockVehicles([$reservation->vehicle_id]);
            $locked = OperationalVehicleBlock::lockForUpdate()->findOrFail($reservation->id);
            if (! $locked->cancelled_at_utc) {
                abort_if($locked->ends_at_utc->isPast(), 422, __('This reservation has already ended.'));
                $locked->update(['cancelled_at_utc' => now()->utc(), 'cancelled_by' => $request->user()->id, 'cancellation_reason' => __('Cancelled by its holder.')]);
            }

            return $locked;
        });

        return response()->json(['data' => $this->present($cancelled)]);
    }

    /** @return array{Carbon, Carbon} */
    private function period(Request $request): array
    {
        $data = $request->validate(['starts_at' => ['required', 'string', 'max:40'], 'ends_at' => ['required', 'string', 'max:40']]);
        $start = BusinessTime::parse($data['starts_at'], 'starts_at');
        $end = BusinessTime::parse($data['ends_at'], 'ends_at');
        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['ends_at' => __('The end must be after the start.')]);
        }

        return [$start, $end];
    }

    /** @return array<string, mixed> */
    private function present(OperationalVehicleBlock $reservation): array
    {
        $reservation->loadMissing('vehicle:id,name,registration');

        return [
            'id' => $reservation->id,
            'vehicle' => $reservation->vehicle->only(['id', 'name', 'registration']),
            'starts_at' => $reservation->starts_at_utc->toIso8601String(),
            'ends_at' => $reservation->ends_at_utc->toIso8601String(),
            'purpose' => $reservation->reason,
            'status' => $reservation->cancelled_at_utc ? 'cancelled' : 'active',
            'cancellation_reason' => $reservation->cancellation_reason,
            'can_cancel' => ! $reservation->cancelled_at_utc && $reservation->ends_at_utc->isFuture(),
        ];
    }
}
