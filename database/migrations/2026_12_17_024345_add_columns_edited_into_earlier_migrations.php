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
     * Four columns were added by editing the migrations that create their
     * tables, so a database migrated before that never received them. This
     * adds each one that is missing and leaves a database that has it alone,
     * which is every database built from the edited migrations. Existing
     * snapshots offer the one work mode they stored; the feed's two lists stay
     * empty until `feed:rebuild` fills them.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('source_listings', 'list_fingerprint')) {
            Schema::table('source_listings', function (Blueprint $table) {
                $table->char('list_fingerprint', 64)->nullable();
            });
        }

        if (! Schema::hasColumn('listing_snapshots', 'work_modes')) {
            Schema::table('listing_snapshots', function (Blueprint $table) {
                $table->jsonb('work_modes')->default('[]');
            });

            DB::statement('UPDATE listing_snapshots SET work_modes = jsonb_build_array(work_mode) WHERE work_mode IS NOT NULL');
        }

        foreach (['seniority_codes', 'work_modes'] as $column) {
            if (! Schema::hasColumn('cluster_feed_items', $column)) {
                Schema::table('cluster_feed_items', function (Blueprint $table) use ($column) {
                    $table->jsonb($column)->default('[]');
                });
            }

            DB::statement("CREATE INDEX IF NOT EXISTS cluster_feed_items_{$column}_idx ON cluster_feed_items USING gin ({$column})");
        }
    }

    /**
     * Reverse the migrations.
     *
     * Nothing to undo: the columns belong to the migrations that create the tables.
     */
    public function down(): void {}
};
