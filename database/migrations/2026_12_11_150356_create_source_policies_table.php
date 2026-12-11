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
     * Rows are immutable effective-dated versions (docs/05, section 4): only
     * effective_to may change, once, to close a version. The partial unique
     * index allows at most one open version (effective_to IS NULL) per source.
     * Shared market data: no tenant_id.
     */
    public function up(): void
    {
        Schema::create('source_policies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('sources')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 32);
            $table->string('acquisition_method', 64);
            $table->boolean('automated_access_allowed')->default(false);
            $table->boolean('store_raw_body_allowed')->default(false);
            $table->boolean('store_description_allowed')->default(false);
            $table->boolean('display_description_allowed')->default(false);
            $table->boolean('third_party_ai_allowed')->default(false);
            $table->jsonb('metadata_permissions');
            $table->jsonb('allowed_hosts');
            $table->jsonb('allowed_paths');
            $table->jsonb('forbidden_paths');
            $table->jsonb('robots_signals');
            $table->unsignedInteger('requests_per_minute');
            $table->unsignedInteger('max_concurrency');
            $table->unsignedInteger('raw_retention_days');
            $table->unsignedInteger('normalized_retention_days');
            $table->jsonb('attribution');
            $table->timestampTz('robots_reviewed_at')->nullable();
            $table->timestampTz('terms_reviewed_at')->nullable();
            $table->timestampTz('next_review_at')->nullable();
            $table->string('reviewer')->nullable();
            $table->text('decision_notes')->nullable();
            $table->timestampTz('effective_from');
            $table->timestampTz('effective_to')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['source_id', 'version']);
        });

        DB::statement('CREATE UNIQUE INDEX source_policies_one_open_version_idx ON source_policies (source_id) WHERE effective_to IS NULL');
        DB::statement(
            "ALTER TABLE source_policies ADD CONSTRAINT source_policies_status_check CHECK (status IN ('UNREVIEWED', 'REVIEWING', 'APPROVED', 'RESTRICTED', 'SUSPENDED', 'REVOKED'))"
        );
        DB::statement('ALTER TABLE source_policies ADD CONSTRAINT source_policies_version_check CHECK (version > 0)');
        DB::statement('ALTER TABLE source_policies ADD CONSTRAINT source_policies_limits_check CHECK (requests_per_minute > 0 AND max_concurrency > 0)');
        DB::statement('ALTER TABLE source_policies ADD CONSTRAINT source_policies_effective_window_check CHECK (effective_to IS NULL OR effective_to >= effective_from)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('source_policies');
    }
};
