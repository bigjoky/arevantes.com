<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['material_requests', 'material_request_lines', 'goods_receipt_photos', 'unexpected_receipts'];

    public function up(): void
    {
        Schema::create('material_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Destino: si falta, el material se reserva para la instalación en el almacén de origen.
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('installation_id')->nullable()->constrained()->nullOnDelete();
            $table->date('needed_by')->nullable();
            $table->string('urgency', 10)->default('normal');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
        Schema::create('material_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('free_text')->nullable();
            $table->decimal('quantity', 12, 3);
            $table->string('decision', 10)->nullable();
            $table->decimal('approved_quantity', 12, 3)->nullable();
            $table->decimal('fulfilled_quantity', 12, 3)->default(0);
            // Se enlaza con el documento y no con su línea: editar un pedido vuelve a crear sus líneas.
            $table->foreignId('purchase_document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('goods_receipt_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goods_receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('name');
            $table->string('mime_type', 100);
            $table->timestamps();
        });
        Schema::create('unexpected_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('supplier_name')->nullable();
            $table->string('supplier_delivery_note')->nullable();
            $table->text('notes')->nullable();
            $table->string('photo_path');
            $table->string('photo_name');
            $table->string('photo_mime_type', 100);
            $table->string('status', 20)->default('pending');
            $table->foreignId('purchase_document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
        foreach (self::TABLES as $table) {
            BackendTableSecurity::restrict($table);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
