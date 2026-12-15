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
     * `template_code` marks a preset that was installed from a shipped template
     * (docs/10, section 6). The partial unique index makes the installation
     * idempotent: a tenant has at most one preset per template, however often
     * the installer runs, and a preset the user created by hand carries none.
     */
    public function up(): void
    {
        Schema::table('role_presets', function (Blueprint $table) {
            $table->string('template_code', 64)->nullable()->after('description');
        });

        DB::statement('CREATE UNIQUE INDEX role_presets_template_idx ON role_presets (tenant_id, template_code) WHERE template_code IS NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS role_presets_template_idx');

        Schema::table('role_presets', function (Blueprint $table) {
            $table->dropColumn('template_code');
        });
    }
};
