<?php

use App\Modules\Listings\Domain\EmployerLegalForm;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['employers', 'employer_blocks'];

    /**
     * Run the migrations.
     *
     * `match_name` is the normalized name without its legal form (ADR-0013). It
     * links the spellings of one company and is deliberately not unique: every
     * spelling keeps its own row.
     */
    public function up(): void
    {
        $legalForm = new EmployerLegalForm;

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('match_name')->nullable();
            });

            DB::table($table)->select(['id', 'normalized_name'])->chunkById(500, function ($rows) use ($table, $legalForm): void {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update(['match_name' => $legalForm->matchName((string) $row->normalized_name)]);
                }
            });

            DB::statement("ALTER TABLE {$table} ALTER COLUMN match_name SET NOT NULL");
        }

        Schema::table('employers', function (Blueprint $table) {
            $table->index('match_name');
        });

        Schema::table('employer_blocks', function (Blueprint $table) {
            $table->index(['user_id', 'match_name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->dropColumn('match_name');
        });

        Schema::table('employer_blocks', function (Blueprint $table) {
            $table->dropColumn('match_name');
        });
    }
};
