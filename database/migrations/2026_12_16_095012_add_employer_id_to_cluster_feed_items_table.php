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
     * The feed excludes blocked companies by employer id, so the projection now
     * carries the employer of the representative snapshot (projection feed-2).
     * The column is filled here from the stored snapshots, so existing rows are
     * filtered at once without a rebuild; `feed:rebuild` gives the same values.
     */
    public function up(): void
    {
        Schema::table('cluster_feed_items', function (Blueprint $table) {
            $table->foreignUuid('employer_id')->nullable()->constrained('employers')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            UPDATE cluster_feed_items AS item
            SET employer_id = snapshot.employer_id, projection_version = 'feed-2'
            FROM listing_snapshots AS snapshot
            WHERE snapshot.id = item.representative_snapshot_id
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cluster_feed_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employer_id');
        });
    }
};
