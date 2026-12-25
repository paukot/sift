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
     * `family_key` joins the vacancies one company posts under one title, so the
     * feed can show them as one row; `open_until` is when the last of a
     * vacancy's live listings expires (projection feed-5). Existing rows start
     * as a family of their own without an expiry; `feed:rebuild` fills in both.
     */
    public function up(): void
    {
        Schema::table('cluster_feed_items', function (Blueprint $table) {
            $table->string('family_key', 64)->nullable();
            $table->timestampTz('open_until')->nullable();
        });

        DB::statement("UPDATE cluster_feed_items SET family_key = encode(sha256(convert_to('cluster|' || cluster_id::text, 'UTF8')), 'hex')");
        DB::statement('ALTER TABLE cluster_feed_items ALTER COLUMN family_key SET NOT NULL');

        Schema::table('cluster_feed_items', function (Blueprint $table) {
            $table->index(['user_id', 'family_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cluster_feed_items', function (Blueprint $table) {
            $table->dropColumn(['family_key', 'open_until']);
        });
    }
};
