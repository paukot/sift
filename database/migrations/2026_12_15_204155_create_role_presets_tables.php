<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Presets are tenant data owned by a user (docs/05, section 8). A version
     * is an immutable snapshot of the validated configuration: a trigger
     * refuses any change to it, so "editing" a preset can only mean inserting
     * the next version, and rollback is activating an older one. Only
     * `activated_at` may be set, once, on a version that never had it. The
     * unique `(preset_id, configuration_hash)` pair stops a second version with
     * identical content.
     */
    public function up(): void
    {
        Schema::create('role_presets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('owner_user_id')->constrained('users');
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('priority')->default(100);
            $table->uuid('active_version_id')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'enabled']);
        });

        Schema::create('role_preset_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('preset_id')->constrained('role_presets');
            $table->unsignedInteger('version');
            $table->jsonb('configuration');
            $table->char('configuration_hash', 64);
            $table->string('matcher_version', 32);
            $table->string('ranking_version', 32);
            $table->foreignUuid('created_by')->constrained('users');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('activated_at')->nullable();

            $table->unique(['preset_id', 'version']);
            $table->unique(['preset_id', 'configuration_hash']);
        });

        Schema::table('role_presets', function (Blueprint $table) {
            $table->foreign('active_version_id')->references('id')->on('role_preset_versions');
        });

        DB::statement('ALTER TABLE role_preset_versions ADD CONSTRAINT role_preset_versions_version_check CHECK (version > 0)');
        DB::statement('ALTER TABLE role_presets ADD CONSTRAINT role_presets_name_check CHECK (length(btrim(name)) > 0)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION role_preset_versions_are_immutable() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'A preset version is immutable and cannot be deleted.';
                END IF;

                IF NEW.id IS DISTINCT FROM OLD.id
                    OR NEW.preset_id IS DISTINCT FROM OLD.preset_id
                    OR NEW.version IS DISTINCT FROM OLD.version
                    OR NEW.configuration IS DISTINCT FROM OLD.configuration
                    OR NEW.configuration_hash IS DISTINCT FROM OLD.configuration_hash
                    OR NEW.matcher_version IS DISTINCT FROM OLD.matcher_version
                    OR NEW.ranking_version IS DISTINCT FROM OLD.ranking_version
                    OR NEW.created_by IS DISTINCT FROM OLD.created_by
                    OR NEW.created_at IS DISTINCT FROM OLD.created_at
                    OR (OLD.activated_at IS NOT NULL AND NEW.activated_at IS DISTINCT FROM OLD.activated_at) THEN
                    RAISE EXCEPTION 'A preset version is immutable: create a new version instead.';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);

        DB::statement('CREATE TRIGGER role_preset_versions_immutable BEFORE UPDATE OR DELETE ON role_preset_versions FOR EACH ROW EXECUTE FUNCTION role_preset_versions_are_immutable()');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('role_presets', function (Blueprint $table) {
            $table->dropForeign(['active_version_id']);
        });

        DB::statement('DROP TRIGGER IF EXISTS role_preset_versions_immutable ON role_preset_versions');
        Schema::dropIfExists('role_preset_versions');
        DB::statement('DROP FUNCTION IF EXISTS role_preset_versions_are_immutable()');
        Schema::dropIfExists('role_presets');
    }
};
