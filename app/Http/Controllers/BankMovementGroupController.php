<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Services\Banking\BankMovementGroups;
use Illuminate\Http\JsonResponse;

class BankMovementGroupController extends Controller
{
    public function __invoke(BankAccount $account, BankMovementGroups $groups): JsonResponse
    {
        return response()->json(['groups' => $groups->build($account)]);
    }
}
