<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The feed marks what is new or changed since the visit before this one, so
     * both the running visit and the one before it are kept.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('feed_last_visited_at')->nullable();
            $table->timestampTz('feed_previous_visited_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['feed_last_visited_at', 'feed_previous_visited_at']);
        });
    }
};
