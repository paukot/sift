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
     * What the feed can be filtered by and a row did not carry yet. Existing
     * rows get empty lists until `feed:rebuild` fills them. seniority_codes
     * and work_modes hold every level and mode a vacancy offers (seniority_code
     * and work_mode keep the primary one, for display and sorting).
     */
    public function up(): void
    {
        Schema::table('cluster_feed_items', function (Blueprint $table) {
            $table->jsonb('cities')->default('[]');
            $table->jsonb('contract_types')->default('[]');
            $table->jsonb('seniority_codes')->default('[]');
            $table->jsonb('work_modes')->default('[]');
        });

        DB::statement('CREATE INDEX cluster_feed_items_cities_idx ON cluster_feed_items USING gin (cities)');
        DB::statement('CREATE INDEX cluster_feed_items_contract_types_idx ON cluster_feed_items USING gin (contract_types)');
        DB::statement('CREATE INDEX cluster_feed_items_technologies_idx ON cluster_feed_items USING gin (technologies)');
        DB::statement('CREATE INDEX cluster_feed_items_seniority_codes_idx ON cluster_feed_items USING gin (seniority_codes)');
        DB::statement('CREATE INDEX cluster_feed_items_work_modes_idx ON cluster_feed_items USING gin (work_modes)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX cluster_feed_items_technologies_idx');

        Schema::table('cluster_feed_items', function (Blueprint $table) {
            $table->dropColumn(['cities', 'contract_types', 'seniority_codes', 'work_modes']);
        });
    }
};
