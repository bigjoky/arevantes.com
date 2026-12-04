<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Explicit links from an obligation to its declaration or to a manual forecast. A link is only ever released, never deleted.
        Schema::create('fiscal_obligation_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fiscal_obligation_id')->constrained()->restrictOnDelete();
            $table->string('target_type', 16);
            $table->foreignId('tax_return_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('financial_forecast_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 12);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name');
            $table->text('reason');
            $table->timestamp('released_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('release_reason')->nullable();
            $table->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX fiscal_obligation_links_active_type_unique ON fiscal_obligation_links (fiscal_obligation_id, target_type) WHERE status = 'active'");
        DB::statement("CREATE UNIQUE INDEX fiscal_obligation_links_active_return_unique ON fiscal_obligation_links (tax_return_id) WHERE status = 'active' AND tax_return_id IS NOT NULL");
        DB::statement("CREATE UNIQUE INDEX fiscal_obligation_links_active_forecast_unique ON fiscal_obligation_links (financial_forecast_item_id) WHERE status = 'active' AND financial_forecast_item_id IS NOT NULL");
        BackendTableSecurity::restrict('fiscal_obligation_links');
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_obligation_links');
    }
};
