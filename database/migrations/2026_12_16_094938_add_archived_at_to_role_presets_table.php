<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Archiving is how a preset is removed: it leaves matching and the feed but
     * its row stays, because feed rows and immutable versions point at it and
     * a hard delete would fail on their foreign keys.
     */
    public function up(): void
    {
        Schema::table('role_presets', function (Blueprint $table) {
            $table->timestampTz('archived_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('role_presets', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
