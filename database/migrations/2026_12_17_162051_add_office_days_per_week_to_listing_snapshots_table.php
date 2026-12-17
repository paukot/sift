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
     * Office days a week as a board publishes them (0-5), null when unknown.
     * Existing snapshots stay null; the next observation of a listing writes a
     * new snapshot under hash version content-3 and fills it where known.
     */
    public function up(): void
    {
        Schema::table('listing_snapshots', function (Blueprint $table) {
            $table->smallInteger('office_days_per_week')->nullable();
        });

        DB::statement('ALTER TABLE listing_snapshots ADD CONSTRAINT listing_snapshots_office_days_per_week_check CHECK (office_days_per_week BETWEEN 0 AND 5)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('listing_snapshots', function (Blueprint $table) {
            $table->dropColumn('office_days_per_week');
        });
    }
};
