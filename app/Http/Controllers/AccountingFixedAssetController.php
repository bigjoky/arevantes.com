<?php

namespace App\Http\Controllers;

use App\Models\AccountingFixedAsset;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountingFixedAssetController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim($filters['search'] ?? '');
        $assets = AccountingFixedAsset::query()
            ->with(['expense:id,number,document_number,creditor_account_code', 'supplier:id,legal_name', 'account:id,code,name', 'entry:id,number,entry_date', 'creator:id,name'])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereSearch('name', $search)
                ->orWhereHas('expense', fn ($query) => $query->whereSearch('number', $search))
                ->orWhereHas('supplier', fn ($query) => $query->whereSearch('legal_name', $search))))
            ->orderByDesc('id')->cursorPaginate(25)->withQueryString();

        return Inertia::render('accounting/fixed-assets', ['assets' => $assets, 'search' => $search]);
    }
}
