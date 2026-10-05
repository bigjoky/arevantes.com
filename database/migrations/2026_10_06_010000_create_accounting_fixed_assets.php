<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', fn (Blueprint $table) => $table->string('fixed_asset_payable_account_code', 20)->nullable()->index());
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('suppliers', fn (Blueprint $table) => $table->foreign('fixed_asset_payable_account_code')->references('code')->on('ledger_accounts')->restrictOnDelete());
        }
        Schema::create('accounting_fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('ledger_account_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('journal_entry_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->index()->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->date('acquired_on');
            $table->decimal('acquisition_cost', 14, 2);
            $table->string('status', 30)->default('depreciation_policy_pending')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('accounting_fixed_assets')->exists() || DB::table('suppliers')->whereNotNull('fixed_asset_payable_account_code')->exists()) {
            throw new RuntimeException('Cannot remove persisted fixed asset accounting records.');
        }
        Schema::dropIfExists('accounting_fixed_assets');
        Schema::table('suppliers', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['fixed_asset_payable_account_code']);
            }
            $table->dropColumn('fixed_asset_payable_account_code');
        });
    }
};
