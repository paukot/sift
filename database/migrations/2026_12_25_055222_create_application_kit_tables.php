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
     * What a user applies with, all of it private to them and gone with them:
     * CV versions (the PDF in a table of its own, so a list never loads it, and
     * in the database, so the encrypted backup carries it), saved answers, and
     * their own copy of each ad they applied to. The copy belongs to the user,
     * so retention and the revocation of a source leave it alone (ADR-0014).
     *
     * An application names the CV it was sent with. had_interview remembers
     * that a hand-entered application got that far, because it has no timeline.
     */
    public function up(): void
    {
        Schema::create('user_cvs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('note', 500)->nullable();
            $table->string('file_name', 200)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('retired_at')->nullable();
            $table->timestampsTz();

            $table->index('user_id');
        });

        Schema::create('user_cv_files', function (Blueprint $table) {
            $table->foreignUuid('cv_id')->primary()->constrained('user_cvs')->cascadeOnDelete();
            $table->binary('content');
        });

        Schema::create('user_saved_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('label', 100);
            $table->text('body');
            $table->timestampsTz();

            $table->index('user_id');
        });

        Schema::create('user_kept_ads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('cluster_id')->constrained('job_clusters')->restrictOnDelete();
            $table->string('source_name', 120);
            $table->string('url', 2048)->nullable();
            $table->string('title', 1024);
            $table->string('company', 500)->nullable();
            $table->string('work_mode', 24)->nullable();
            $table->jsonb('locations');
            $table->jsonb('salaries');
            $table->jsonb('skills');
            $table->text('description')->nullable();
            $table->timestampTz('kept_at');

            $table->unique(['user_id', 'cluster_id']);
            $table->index('cluster_id');
        });

        Schema::table('user_job_states', function (Blueprint $table) {
            $table->foreignUuid('cv_id')->nullable()->constrained('user_cvs')->nullOnDelete();
            $table->index('cv_id');
        });

        Schema::table('user_external_applications', function (Blueprint $table) {
            $table->foreignUuid('cv_id')->nullable()->constrained('user_cvs')->nullOnDelete();
            $table->boolean('had_interview')->default(false);
            $table->index('cv_id');
        });

        DB::table('user_external_applications')->whereIn('status', ['interviewing', 'offer'])->update(['had_interview' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_external_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cv_id');
            $table->dropColumn('had_interview');
        });
        Schema::table('user_job_states', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cv_id');
        });
        Schema::dropIfExists('user_kept_ads');
        Schema::dropIfExists('user_saved_answers');
        Schema::dropIfExists('user_cv_files');
        Schema::dropIfExists('user_cvs');
    }
};
