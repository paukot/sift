<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `polling_window` is when a source may be contacted: {timezone, days,
     * start, end} (weekdays are ISO-8601, 1 = Monday). Null means at any
     * time. Existing versions are immutable and keep null; a new version
     * carries the window.
     */
    public function up(): void
    {
        Schema::table('source_policies', function (Blueprint $table) {
            $table->jsonb('polling_window')->nullable()->after('decision_notes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('source_policies', function (Blueprint $table) {
            $table->dropColumn('polling_window');
        });
    }
};
