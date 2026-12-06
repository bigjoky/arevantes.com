<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_write_offs', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('origin_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('quarantine_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('installation_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_cost', 14, 4)->nullable();
            $table->decimal('total_cost', 14, 2)->nullable();
            $table->json('serials')->nullable();
            $table->string('reason', 30);
            $table->string('responsible_party', 30);
            $table->text('description');
            $table->date('occurred_on');
            $table->string('status', 20)->default('quarantined');
            $table->string('claim_party', 20)->nullable();
            $table->string('claim_reference')->nullable();
            $table->string('claim_status', 20)->nullable();
            $table->decimal('claimed_amount', 14, 2)->nullable();
            $table->decimal('recovered_amount', 14, 2)->nullable();
            $table->string('disposal_reference')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->boolean('approval_required')->default(false);
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('quarantine_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->foreignId('resolution_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->foreignId('resolution_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'occurred_on']);
            $table->index('occurred_on');
        });

        Schema::create('stock_write_off_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_write_off_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 30);
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamps();
        });

        Schema::table('purchase_settings', function (Blueprint $table) {
            $table->decimal('write_off_approval_threshold', 14, 2)->default(300)->after('order_approval_threshold');
        });

        $permissionId = DB::table('permissions')->insertGetId([
            'key' => 'approve-stock-write-offs',
            'name' => 'Aprobar bajas de existencias por merma',
            'category' => 'purchasing',
            'is_sensitive' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('permission_profiles')
            ->whereIn('slug', ['administrator', 'purchasing'])
            ->pluck('id')
            ->each(fn ($profileId) => DB::table('permission_profile_permission')->insertOrIgnore([
                'permission_profile_id' => $profileId,
                'permission_id' => $permissionId,
            ]));
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('key', 'approve-stock-write-offs')->value('id');
        if ($permissionId) {
            DB::table('permission_profile_permission')->where('permission_id', $permissionId)->delete();
            DB::table('user_permission_overrides')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        Schema::table('purchase_settings', function (Blueprint $table) {
            $table->dropColumn('write_off_approval_threshold');
        });
        Schema::dropIfExists('stock_write_off_attachments');
        Schema::dropIfExists('stock_write_offs');
    }
};
