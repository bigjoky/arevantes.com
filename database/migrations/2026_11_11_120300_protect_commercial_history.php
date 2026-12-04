<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION protect_commercial_approved_version() RETURNS trigger AS $$
BEGIN
    IF OLD.status = 'approved' THEN
        RAISE EXCEPTION 'Approved commercial agreement versions are immutable';
    END IF;
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER commercial_approved_version_immutable BEFORE UPDATE OR DELETE ON commercial_agreement_versions
FOR EACH ROW EXECUTE FUNCTION protect_commercial_approved_version();

CREATE OR REPLACE FUNCTION protect_commercial_decision() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'Commercial agreement decisions are immutable';
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER commercial_decision_immutable BEFORE UPDATE OR DELETE ON commercial_agreement_decisions
FOR EACH ROW EXECUTE FUNCTION protect_commercial_decision();

CREATE OR REPLACE FUNCTION protect_commercial_assignment_version() RETURNS trigger AS $$
BEGIN
    IF OLD.status = 'confirmed' THEN
        RAISE EXCEPTION 'Confirmed commercial assignments are immutable';
    END IF;
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER commercial_assignment_version_immutable BEFORE UPDATE OR DELETE ON commercial_assignment_versions
FOR EACH ROW EXECUTE FUNCTION protect_commercial_assignment_version();

CREATE OR REPLACE FUNCTION protect_commercial_assignment_member() RETURNS trigger AS $$
DECLARE assignment_id bigint; assignment_status text;
BEGIN
    IF TG_OP = 'INSERT' THEN assignment_id := NEW.assignment_version_id;
    ELSE assignment_id := OLD.assignment_version_id; END IF;
    SELECT status INTO assignment_status FROM commercial_assignment_versions WHERE id = assignment_id FOR UPDATE;
    IF assignment_status = 'confirmed' THEN
        RAISE EXCEPTION 'Confirmed commercial assignment members are immutable';
    END IF;
    IF TG_OP = 'UPDATE' AND NEW.assignment_version_id <> OLD.assignment_version_id THEN
        RAISE EXCEPTION 'Commercial assignment members cannot be moved';
    END IF;
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER commercial_assignment_member_immutable BEFORE INSERT OR UPDATE OR DELETE ON commercial_assignment_members
FOR EACH ROW EXECUTE FUNCTION protect_commercial_assignment_member();
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS commercial_assignment_member_immutable ON commercial_assignment_members;
DROP FUNCTION IF EXISTS protect_commercial_assignment_member();
DROP TRIGGER IF EXISTS commercial_assignment_version_immutable ON commercial_assignment_versions;
DROP FUNCTION IF EXISTS protect_commercial_assignment_version();
DROP TRIGGER IF EXISTS commercial_decision_immutable ON commercial_agreement_decisions;
DROP FUNCTION IF EXISTS protect_commercial_decision();
DROP TRIGGER IF EXISTS commercial_approved_version_immutable ON commercial_agreement_versions;
DROP FUNCTION IF EXISTS protect_commercial_approved_version();
SQL);
    }
};
