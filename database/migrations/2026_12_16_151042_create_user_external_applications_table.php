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
     * Applications to vacancies Sift never listed, entered by hand. They are
     * private workflow data: owned by a user, gone with the user.
     */
    public function up(): void
    {
        Schema::create('user_external_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('company', 200);
            $table->string('title', 200);
            $table->string('url', 2048)->nullable();
            $table->date('applied_on');
            $table->string('status', 24);
            $table->string('channel', 60)->nullable();
            $table->date('follow_up_on')->nullable();
            $table->string('next_action', 200)->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'applied_on']);
        });

        DB::statement("ALTER TABLE user_external_applications ADD CONSTRAINT user_external_applications_status_check CHECK (status IN ('applied', 'interviewing', 'offer', 'rejected', 'withdrawn'))");
        DB::statement('CREATE INDEX user_external_applications_follow_up_idx ON user_external_applications (user_id, follow_up_on) WHERE follow_up_on IS NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_external_applications');
    }
};
