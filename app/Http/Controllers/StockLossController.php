<?php

namespace App\Http\Controllers;

use App\Models\StockLoss;
use App\Models\StockWriteOff;
use App\Models\Warehouse;
use App\Services\Inventory\StockAvailability;
use App\Services\Inventory\StockLosses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Revisión de las mermas comunicadas desde la app (can:manage-catalog, como los movimientos manuales). */
class StockLossController extends Controller
{
    public function index(Request $request, StockAvailability $availability): Response
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(['pending', 'confirmed', 'rejected', 'cancelled'])]])['status'] ?? 'pending';

        return Inertia::render('inventory/losses/index', [
            'losses' => StockLoss::with(['user:id,name', 'reviewer:id,name', 'product:id,sku,name', 'warehouse:id,code,name', 'workOrder:id,number', 'stockWriteOff:id,number,status'])
                ->where('status', $status)->latest()->latest('id')->paginate(30)->withQueryString()
                ->through(fn (StockLoss $loss) => [
                    ...$loss->toArray(),
                    'has_photo' => $loss->photo_path !== null,
                    'available_quantity' => $status === 'pending' ? $availability->available($loss->warehouse_id, $loss->product_id) : null,
                ]),
            'counts' => StockLoss::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'activeStatus' => $status,
            'quarantineWarehouses' => Warehouse::where('is_active', true)->where('is_usable', false)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function photo(StockLoss $loss): StreamedResponse
    {
        $disk = Storage::disk(config('filesystems.private'));
        abort_unless($loss->photo_path && $disk->exists($loss->photo_path), 404);

        return $disk->response($loss->photo_path, $loss->photo_name, [
            'Content-Type' => $loss->photo_mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function confirm(Request $request, StockLoss $loss, StockLosses $losses): RedirectResponse
    {
        $data = $request->validate([
            'quarantine_warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)->where('is_usable', false)],
            'responsible_party' => ['required', Rule::in(StockWriteOff::RESPONSIBLE_PARTIES)],
        ]);
        $writeOff = $losses->confirm($loss, $data['quarantine_warehouse_id'] ?? null, $data['responsible_party'], $request->user());

        return to_route('stock-write-offs.show', $writeOff)->with('toast', ['type' => 'success', 'message' => __('Damaged material registered and kept in quarantine.')]);
    }

    public function reject(Request $request, StockLoss $loss, StockLosses $losses): RedirectResponse
    {
        $losses->reject($loss, $request->validate(['decision_notes' => ['required', 'string', 'min:3', 'max:2000']])['decision_notes'], $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Stock loss rejected.')]);
    }
}
