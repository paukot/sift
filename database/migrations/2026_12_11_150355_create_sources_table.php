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
     * Sources are shared market data: the table carries no tenant_id (docs/05).
     * policy_status is a denormalised copy of the open policy version's status.
     */
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->string('base_url', 2048);
            $table->boolean('enabled')->default(false);
            $table->string('health_status', 32)->default('unknown');
            $table->string('policy_status', 32)->default('UNREVIEWED');
            $table->timestamps();
        });

        DB::statement(
            "ALTER TABLE sources ADD CONSTRAINT sources_policy_status_check CHECK (policy_status IN ('UNREVIEWED', 'REVIEWING', 'APPROVED', 'RESTRICTED', 'SUSPENDED', 'REVOKED'))"
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sources');
    }
};
