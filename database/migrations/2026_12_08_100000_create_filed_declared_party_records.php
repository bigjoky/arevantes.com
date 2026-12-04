<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Declared-party records (type 2, "registro de declarado") of a 347 already filed with the AEAT, typed from its
        // receipt. Append-only, like the filing they belong to; property records ("registro de inmueble") are not kept.
        Schema::create('filed_declared_party_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('filed_tax_declaration_id')->constrained()->restrictOnDelete();
            $table->string('declared_tax_id', 9);
            $table->string('representative_tax_id', 9)->nullable();
            $table->string('name', 40);
            $table->char('province_code', 2);
            $table->char('country_code', 2)->nullable();
            $table->char('operation_key', 1);
            $table->boolean('lease_premises')->default(false);
            $table->boolean('cash_basis')->default(false);
            $table->boolean('reverse_charge')->default(false);
            $table->boolean('customs_deposit')->default(false);
            $table->decimal('annual_amount', 15, 2);
            // Quarterly amounts have no content in cash-basis records; null keeps "blank" apart from zero.
            $table->decimal('q1_amount', 15, 2)->nullable();
            $table->decimal('q2_amount', 15, 2)->nullable();
            $table->decimal('q3_amount', 15, 2)->nullable();
            $table->decimal('q4_amount', 15, 2)->nullable();
            $table->decimal('cash_amount', 15, 2)->nullable();
            $table->unsignedSmallInteger('cash_year');
            $table->decimal('property_transfer_amount', 15, 2)->nullable();
            $table->decimal('cash_basis_amount', 15, 2)->nullable();
            $table->timestamp('created_at');
            $table->unique(['filed_tax_declaration_id', 'declared_tax_id', 'operation_key', 'lease_premises', 'cash_basis',
                'reverse_charge', 'customs_deposit', 'cash_year'], 'filed_party_records_unique');
            $table->index('declared_tax_id');
        });

        BackendTableSecurity::restrict('filed_declared_party_records');
    }

    public function down(): void
    {
        Schema::dropIfExists('filed_declared_party_records');
    }
};
