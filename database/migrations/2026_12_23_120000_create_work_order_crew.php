<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Personas que van a un trabajo además de la responsable, y la función de cada una. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_order_crew', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->json('roles')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['work_order_id', 'user_id']);
        });
        BackendTableSecurity::restrict('work_order_crew');
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_crew');
    }
};
