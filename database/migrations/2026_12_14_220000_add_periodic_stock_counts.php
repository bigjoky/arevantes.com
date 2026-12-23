<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_count_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('every_days');
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('max_products')->default(25);
            $table->unsignedSmallInteger('days_to_complete')->default(5);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        BackendTableSecurity::restrict('stock_count_plans');
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('count_every_days')->nullable();
        });
        Schema::table('stock_counts', function (Blueprint $table) {
            // Null en los recuentos completos de la web.
            $table->string('origin', 20)->nullable();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->unsignedSmallInteger('submissions')->default(0);
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
        });
        Schema::table('stock_count_lines', function (Blueprint $table) {
            $table->timestamp('counted_at')->nullable();
            $table->boolean('needs_count')->default(false);
            // Lo esperado se calcula al enviar, a la hora en que se contó.
            $table->decimal('system_quantity', 12, 3)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('stock_count_lines', fn (Blueprint $table) => $table->dropColumn(['counted_at', 'needs_count']));
        Schema::table('stock_counts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_user_id');
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['origin', 'due_on', 'submissions', 'submitted_at', 'reviewed_at', 'review_notes']);
        });
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('count_every_days'));
        Schema::dropIfExists('stock_count_plans');
    }
};
