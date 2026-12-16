<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Listings page is ordered by the last or the first sighting across all
     * sources, ties by id, and the existing indexes lead with the source.
     */
    public function up(): void
    {
        Schema::table('source_listings', function (Blueprint $table) {
            $table->index(['last_seen_at', 'id']);
            $table->index(['first_seen_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('source_listings', function (Blueprint $table) {
            $table->dropIndex(['last_seen_at', 'id']);
            $table->dropIndex(['first_seen_at', 'id']);
        });
    }
};
