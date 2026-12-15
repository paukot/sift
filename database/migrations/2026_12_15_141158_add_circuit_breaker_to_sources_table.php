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
     * Per-source circuit breaker state and rolling failure counters
     * (docs/09, section 5).
     */
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->string('circuit_state', 16)->default('closed');
            $table->timestampTz('circuit_opened_at')->nullable();
            $table->string('circuit_reason', 120)->nullable();
            $table->unsignedInteger('circuit_cooldown_seconds')->nullable();
            $table->unsignedInteger('consecutive_failed_runs')->default(0);
            $table->unsignedInteger('consecutive_parse_failure_runs')->default(0);
            $table->unsignedInteger('consecutive_empty_runs')->default(0);
            $table->boolean('has_discovered_listings')->default(false);
        });

        DB::statement("ALTER TABLE sources ADD CONSTRAINT sources_circuit_state_check CHECK (circuit_state IN ('closed', 'open', 'half_open'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE sources DROP CONSTRAINT IF EXISTS sources_circuit_state_check');

        Schema::table('sources', function (Blueprint $table) {
            $table->dropColumn([
                'circuit_state',
                'circuit_opened_at',
                'circuit_reason',
                'circuit_cooldown_seconds',
                'consecutive_failed_runs',
                'consecutive_parse_failure_runs',
                'consecutive_empty_runs',
                'has_discovered_listings',
            ]);
        });
    }
};
