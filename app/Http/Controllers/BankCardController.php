<?php

namespace App\Http\Controllers;

use App\Models\BankCardImport;
use App\Models\BankCardMovement;
use App\Models\BankFinancialProduct;
use App\Models\SupplierPayment;
use App\Services\Accounting\LedgerAccountResolver;
use App\Services\Banking\CardMovementManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BankCardController extends Controller
{
    public function __construct(private CardMovementManager $manager) {}

    public function preview(Request $request, BankFinancialProduct $card): JsonResponse
    {
        $data = $this->statement($request);
        $preview = $this->manager->preview($card, $data['statement'], $data['purchase_sign'] === 'positive');

        return response()->json([...$preview, 'rows' => array_map(fn (array $row) => collect($row)->except('import_hash')->all(), array_slice($preview['rows'], 0, 10))]);
    }

    public function import(Request $request, BankFinancialProduct $card): RedirectResponse
    {
        $data = $this->statement($request);
        $import = $this->manager->import($card, $data['statement'], $data['purchase_sign'] === 'positive', $request->user());

        return $this->done(__('Movimientos nuevos de la tarjeta: :count.', ['count' => $import->created_movements]));
    }

    public function rollback(Request $request, BankCardImport $import): RedirectResponse
    {
        $this->manager->rollback($import, $this->reason($request), $request->user());

        return $this->done(__('Importación de la tarjeta deshecha.'));
    }

    public function match(Request $request, BankCardMovement $movement): RedirectResponse
    {
        $data = $request->validate(['payment' => ['required', 'integer']]);
        $this->manager->match($movement, SupplierPayment::findOrFail($data['payment']), $request->user());

        return $this->done(__('Movimiento vinculado al pago.'));
    }

    public function post(Request $request, BankCardMovement $movement, LedgerAccountResolver $accounts): RedirectResponse
    {
        $data = $request->validate(['account_code' => ['required', 'string', 'max:12'], 'account_name' => ['nullable', 'string', 'max:255']]);
        DB::transaction(fn () => $this->manager->post($movement, $accounts->resolveOrCreate($data['account_code'], $data['account_name'] ?? null, 'account_code'), $request->user()));

        return $this->done(__('Movimiento de la tarjeta contabilizado.'));
    }

    public function dismiss(Request $request, BankCardMovement $movement): RedirectResponse
    {
        $this->manager->dismiss($movement, $this->reason($request), $request->user());

        return $this->done(__('Movimiento descartado sin crear ningún asiento.'));
    }

    public function undo(Request $request, BankCardMovement $movement): RedirectResponse
    {
        $this->manager->undo($movement, $this->reason($request), $request->user());

        return $this->done(__('El movimiento vuelve a estar por revisar.'));
    }

    private function statement(Request $request): array
    {
        return $request->validate(['statement' => ['required', 'file', 'mimetypes:text/plain,text/csv,application/csv,application/octet-stream', 'max:10240'], 'purchase_sign' => ['required', 'in:negative,positive']]);
    }

    private function reason(Request $request): string
    {
        return trim($request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason']);
    }

    private function done(string $message): RedirectResponse
    {
        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
