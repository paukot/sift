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
     * Creates the notification channels, rules, transactional outbox, and
     * delivery attempt tables (docs/05, section 10; docs/07, sections 6 to 11).
     */
    public function up(): void
    {
        Schema::create('notification_channels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('name', 120);
            $table->string('discord_user_id', 64)->nullable();
            $table->string('discord_dm_channel_id', 64)->nullable();
            $table->text('encrypted_secret')->nullable();
            $table->string('verification_token_hash', 64)->nullable();
            $table->timestampTz('verification_expires_at')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->boolean('enabled')->default(true);
            $table->uuid('fallback_channel_id')->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestampTz('last_failed_at')->nullable();
            $table->jsonb('configuration')->default(DB::raw("'{}'::jsonb"));
            $table->timestampsTz();

            $table->index(['user_id', 'enabled']);
        });

        Schema::table('notification_channels', function (Blueprint $table): void {
            $table->foreign('fallback_channel_id')
                ->references('id')
                ->on('notification_channels')
                ->nullOnDelete();
        });

        DB::statement('ALTER TABLE notification_channels ADD CONSTRAINT notification_channels_name_check CHECK (length(btrim(name)) > 0)');

        Schema::create('notification_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('role_preset_id')->nullable()->constrained('role_presets')->cascadeOnDelete();
            $table->foreignUuid('channel_id')->constrained('notification_channels')->cascadeOnDelete();
            $table->jsonb('event_types');
            $table->smallInteger('min_score')->default(70);
            $table->string('delivery_mode', 32)->default('immediate');
            $table->smallInteger('digest_hour')->default(8);
            $table->boolean('quiet_hours_enabled')->default(true);
            $table->string('quiet_hours_start', 5)->default('22:00');
            $table->string('quiet_hours_end', 5)->default('07:00');
            $table->string('quiet_hours_timezone', 64)->default('Europe/Warsaw');
            $table->smallInteger('max_immediate_per_hour')->default(5);
            $table->smallInteger('max_immediate_per_day')->default(20);
            $table->integer('material_change_cooldown_minutes')->default(360);
            $table->boolean('enabled')->default(true);
            $table->timestampsTz();

            $table->index(['user_id', 'enabled']);
            $table->index(['role_preset_id', 'enabled']);
        });

        DB::statement('ALTER TABLE notification_rules ADD CONSTRAINT notification_rules_min_score_check CHECK (min_score >= 0 AND min_score <= 100)');
        DB::statement('ALTER TABLE notification_rules ADD CONSTRAINT notification_rules_digest_hour_check CHECK (digest_hour >= 0 AND digest_hour <= 23)');
        DB::statement('ALTER TABLE notification_rules ADD CONSTRAINT notification_rules_limits_check CHECK (max_immediate_per_hour >= 1 AND max_immediate_per_day >= 1 AND material_change_cooldown_minutes >= 0)');

        Schema::create('notification_outbox', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('channel_id')->constrained('notification_channels')->cascadeOnDelete();
            $table->foreignUuid('rule_id')->nullable()->constrained('notification_rules')->nullOnDelete();
            $table->foreignUuid('cluster_id')->nullable()->constrained('job_clusters')->nullOnDelete();
            $table->foreignUuid('preset_version_id')->nullable()->constrained('role_preset_versions')->nullOnDelete();
            $table->string('source_code', 64)->nullable();
            $table->string('event_type', 32);
            $table->string('event_version', 64);
            $table->string('idempotency_key', 255)->unique();
            $table->string('status', 32);
            $table->jsonb('payload');
            $table->smallInteger('attempts')->default(0);
            $table->timestampTz('not_before')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->string('provider_message_id', 128)->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'not_before']);
            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'channel_id', 'status', 'sent_at']);
        });

        DB::statement('ALTER TABLE notification_outbox ADD CONSTRAINT notification_outbox_attempts_check CHECK (attempts >= 0)');

        Schema::create('notification_delivery_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('outbox_id')->constrained('notification_outbox')->cascadeOnDelete();
            $table->smallInteger('attempt_number');
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at');
            $table->string('result', 32);
            $table->smallInteger('http_status')->nullable();
            $table->string('provider_message_id', 128)->nullable();
            $table->integer('retry_after_seconds')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->text('sanitized_error')->nullable();
            $table->jsonb('response_metadata')->default(DB::raw("'{}'::jsonb"));
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['outbox_id', 'attempt_number']);
        });

        DB::statement('ALTER TABLE notification_delivery_attempts ADD CONSTRAINT notification_delivery_attempts_number_check CHECK (attempt_number > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_delivery_attempts');
        Schema::dropIfExists('notification_outbox');
        Schema::dropIfExists('notification_rules');
        Schema::table('notification_channels', function (Blueprint $table): void {
            $table->dropForeign(['fallback_channel_id']);
        });
        Schema::dropIfExists('notification_channels');
    }
};
