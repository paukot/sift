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
     * A snapshot is the full normalized content of a listing at one point in
     * time (docs/05, section 5). It is written only when the normalized content
     * hash changes and is never edited afterwards, except that valid_to is set
     * once when the next snapshot replaces it. Money is stored as integer minor
     * units only. Beyond the data model document, a snapshot also keeps
     * published_at/expires_at and canonical_content, the exact normalized
     * payload that was hashed (hash_version says how), so a change event can
     * be derived from two snapshots without reconstructing values from term
     * ids. raw_record_id has no foreign key yet: raw artifacts arrive with the
     * raw record store. work_mode is the primary (most remote) mode and
     * work_modes every mode the listing offers; every seniority level is a
     * snapshot_terms row (seniority_term_id is the lowest). warnings holds
     * {code, field, detail} objects. Shared market data: no tenant_id.
     */
    public function up(): void
    {
        Schema::create('listing_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->unsignedInteger('snapshot_number');
            $table->timestampTz('observed_at');
            $table->timestampTz('valid_from');
            $table->timestampTz('valid_to')->nullable();
            $table->string('adapter_version', 64);
            $table->string('parser_version', 64);
            $table->string('normalizer_version', 64);
            $table->string('dictionary_version', 64);
            $table->string('hash_version', 32);
            $table->string('content_hash', 64);
            $table->string('title', 1024);
            $table->string('normalized_title', 1024);
            $table->text('description')->nullable();
            $table->string('description_hash', 64)->nullable();
            $table->foreignUuid('employer_id')->nullable()->constrained('employers')->restrictOnDelete();
            $table->foreignUuid('role_term_id')->nullable()->constrained('taxonomy_terms')->restrictOnDelete();
            $table->foreignUuid('seniority_term_id')->nullable()->constrained('taxonomy_terms')->restrictOnDelete();
            $table->string('work_mode', 16)->nullable();
            $table->jsonb('work_modes')->default('[]');
            $table->string('office_frequency', 64)->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->jsonb('locations')->default('[]');
            $table->jsonb('languages')->default('[]');
            $table->jsonb('source_attributes')->default('{}');
            $table->jsonb('field_confidence')->default('{}');
            $table->jsonb('warnings')->default('[]');
            $table->jsonb('canonical_content')->default('{}');
            $table->uuid('raw_record_id')->nullable();
            $table->unsignedInteger('policy_version');
            $table->timestampsTz();

            $table->unique(['source_listing_id', 'snapshot_number']);
            $table->index(['source_listing_id', 'valid_from']);
            $table->index('content_hash');
            $table->index('employer_id');
        });

        DB::statement("ALTER TABLE listing_snapshots ADD CONSTRAINT listing_snapshots_work_mode_check CHECK (work_mode IS NULL OR work_mode IN ('remote', 'hybrid', 'onsite'))");
        DB::statement('ALTER TABLE listing_snapshots ADD CONSTRAINT listing_snapshots_number_check CHECK (snapshot_number > 0)');
        DB::statement('ALTER TABLE listing_snapshots ADD CONSTRAINT listing_snapshots_validity_check CHECK (valid_to IS NULL OR valid_to >= valid_from)');
        DB::statement('CREATE UNIQUE INDEX listing_snapshots_one_open_per_listing_idx ON listing_snapshots (source_listing_id) WHERE valid_to IS NULL');

        Schema::table('source_listings', function (Blueprint $table) {
            $table->foreign('current_snapshot_id')->references('id')->on('listing_snapshots')->restrictOnDelete();
        });

        Schema::create('salary_ranges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('snapshot_id')->constrained('listing_snapshots')->restrictOnDelete();
            $table->foreignUuid('contract_term_id')->nullable()->constrained('taxonomy_terms')->restrictOnDelete();
            $table->string('contract_label')->nullable();
            $table->bigInteger('amount_min_minor')->nullable();
            $table->bigInteger('amount_max_minor')->nullable();
            $table->char('currency', 3);
            $table->string('period', 16);
            $table->string('tax_basis', 16);
            $table->boolean('is_explicit')->default(true);
            $table->timestampsTz();

            $table->index('snapshot_id');
        });

        DB::statement("ALTER TABLE salary_ranges ADD CONSTRAINT salary_ranges_period_check CHECK (period IN ('hour', 'day', 'month', 'year', 'unknown'))");
        DB::statement("ALTER TABLE salary_ranges ADD CONSTRAINT salary_ranges_tax_basis_check CHECK (tax_basis IN ('gross', 'net', 'net_plus_vat', 'unspecified'))");
        DB::statement('ALTER TABLE salary_ranges ADD CONSTRAINT salary_ranges_amounts_check CHECK (
            (amount_min_minor IS NOT NULL OR amount_max_minor IS NOT NULL)
            AND (amount_min_minor IS NULL OR amount_min_minor >= 0)
            AND (amount_max_minor IS NULL OR amount_max_minor >= 0)
            AND (amount_min_minor IS NULL OR amount_max_minor IS NULL OR amount_min_minor <= amount_max_minor)
        )');

        Schema::create('snapshot_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('snapshot_id')->constrained('listing_snapshots')->restrictOnDelete();
            $table->foreignUuid('term_id')->constrained('taxonomy_terms')->restrictOnDelete();
            $table->string('relation', 16);
            $table->string('requirement', 16)->default('mentioned');
            $table->unsignedSmallInteger('confidence');
            $table->jsonb('evidence')->default('{}');
            $table->timestampsTz();

            $table->unique(['snapshot_id', 'term_id', 'relation']);
            $table->index(['term_id', 'snapshot_id', 'requirement']);
        });

        DB::statement("ALTER TABLE snapshot_terms ADD CONSTRAINT snapshot_terms_relation_check CHECK (relation IN ('role', 'skill', 'seniority', 'language', 'location', 'contract'))");
        DB::statement("ALTER TABLE snapshot_terms ADD CONSTRAINT snapshot_terms_requirement_check CHECK (requirement IN ('required', 'preferred', 'optional', 'mentioned', 'excluded'))");
        DB::statement('ALTER TABLE snapshot_terms ADD CONSTRAINT snapshot_terms_confidence_check CHECK (confidence BETWEEN 0 AND 100)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('snapshot_terms');
        Schema::dropIfExists('salary_ranges');

        Schema::table('source_listings', function (Blueprint $table) {
            $table->dropForeign(['current_snapshot_id']);
        });

        Schema::dropIfExists('listing_snapshots');
    }
};
