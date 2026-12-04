<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_agreement_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_version_id')->constrained('commercial_agreement_versions')->restrictOnDelete();
            $table->string('scope_type', 24);
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->unsignedInteger('priority');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->json('conditions');
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('revision')->default(0);
            $table->text('reason');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestamps();
            $table->index(['agreement_version_id', 'status', 'scope_type', 'scope_id', 'priority'], 'commercial_exception_lookup');
        });
        Schema::create('commercial_exception_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exception_id')->constrained('commercial_agreement_exceptions')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 24);
            $table->text('reason');
            $table->json('snapshot');
            $table->timestampTz('created_at');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION protect_commercial_exception() RETURNS trigger AS $$
BEGIN
    IF OLD.status = 'approved' THEN RAISE EXCEPTION 'Approved commercial exceptions are immutable'; END IF;
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END; $$ LANGUAGE plpgsql;
CREATE TRIGGER commercial_exception_immutable BEFORE UPDATE OR DELETE ON commercial_agreement_exceptions FOR EACH ROW EXECUTE FUNCTION protect_commercial_exception();
CREATE TRIGGER commercial_exception_decision_immutable BEFORE UPDATE OR DELETE ON commercial_exception_decisions FOR EACH ROW EXECUTE FUNCTION protect_commercial_decision();
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_exception_decisions');
        Schema::dropIfExists('commercial_agreement_exceptions');
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS protect_commercial_exception()');
        }
    }
};
