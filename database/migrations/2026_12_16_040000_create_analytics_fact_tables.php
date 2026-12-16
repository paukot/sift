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
     * Daily aggregates for the analytics dashboards (docs/05, section 11;
     * docs/08, section 5). They are derived from snapshots and lifecycle events
     * and can be dropped and rebuilt at any time, so they carry no surrogate
     * key and no foreign keys. A day is always replaced as a whole.
     *
     * `source_code` is a source or `all`; `count_basis` says whether a row
     * counts vacancies or source listings. Within one basis and source code the
     * market rows are additive over role, seniority and work mode, because each
     * counted thing is in exactly one of them. Term rows are not additive: one
     * vacancy has many technologies.
     */
    public function up(): void
    {
        Schema::create('analytics_days', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->string('aggregation_version', 16);
            $table->timestampTz('built_at');
        });

        Schema::create('daily_market_facts', function (Blueprint $table) {
            $this->dimensions($table);
            $table->unsignedInteger('active_count');
            $table->unsignedInteger('new_count');
            $table->unsignedInteger('removed_count');
            $table->unsignedInteger('reactivated_count');
            $table->unsignedInteger('salary_known_count');
            $table->unsignedInteger('warning_count');

            $table->primary(['date', 'count_basis', 'source_code', 'role_code', 'seniority_code', 'work_mode']);
        });

        Schema::create('daily_term_facts', function (Blueprint $table) {
            $this->dimensions($table);
            $table->string('dimension', 24);
            $table->string('term', 255);
            $table->unsignedInteger('active_count');

            $table->primary(['date', 'count_basis', 'source_code', 'role_code', 'seniority_code', 'work_mode', 'dimension', 'term']);
            $table->index(['dimension', 'date', 'count_basis', 'source_code']);
        });

        Schema::create('daily_salary_facts', function (Blueprint $table) {
            $this->dimensions($table);
            $table->char('currency', 3);
            $table->string('period', 16);
            $table->string('tax_basis', 16);
            $table->string('contract', 100);
            $table->bigInteger('amount_min_minor')->nullable();
            $table->bigInteger('amount_max_minor')->nullable();
            $table->unsignedInteger('stated_count');

            $table->index(['date', 'count_basis', 'source_code']);
        });

        Schema::create('daily_source_health', function (Blueprint $table) {
            $table->date('date');
            $table->string('source_code', 64);
            $table->string('status', 16);
            $table->unsignedInteger('runs_total');
            $table->unsignedInteger('runs_succeeded');
            $table->unsignedInteger('quarantined_count');
            $table->string('aggregation_version', 16);

            $table->primary(['date', 'source_code']);
        });

        DB::statement("ALTER TABLE daily_source_health ADD CONSTRAINT daily_source_health_status_check CHECK (status IN ('ok', 'partial', 'gap', 'pending'))");

        foreach (['daily_market_facts', 'daily_term_facts', 'daily_salary_facts'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_basis_check CHECK (count_basis IN ('vacancy', 'listing'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_source_health');
        Schema::dropIfExists('daily_salary_facts');
        Schema::dropIfExists('daily_term_facts');
        Schema::dropIfExists('daily_market_facts');
        Schema::dropIfExists('analytics_days');
    }

    private function dimensions(Blueprint $table): void
    {
        $table->date('date');
        $table->string('count_basis', 16);
        $table->string('source_code', 64);
        $table->string('role_code', 100);
        $table->string('seniority_code', 100);
        $table->string('work_mode', 16);
        $table->string('aggregation_version', 16);
    }
};
