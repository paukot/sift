<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many days after applying a follow-up is set on its own. Null is off.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedSmallInteger('follow_up_days')->nullable()->default(7);
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_follow_up_days_check CHECK (follow_up_days BETWEEN 1 AND 60)');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('follow_up_days');
        });
    }
};
