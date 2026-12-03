<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('structure_profiles', static function (Blueprint $table): void {
            $table->boolean('vector_search_enabled')->default(false);
        });
        Schema::create('vector_search_audits', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('structure_id')->constrained('structure_profiles')->restrictOnDelete();
            $table->unsignedInteger('result_count');
            $table->unsignedInteger('duration_ms');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['structure_id', 'created_at']);
        });
        // The query text is deliberately absent: the audit records volume, not what was searched.
        DB::statement('ALTER TABLE vector_search_audits ADD CONSTRAINT vector_search_audits_result_count_check CHECK (result_count <= 50)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vector_search_audits');
        Schema::table('structure_profiles', static function (Blueprint $table): void {
            $table->dropColumn('vector_search_enabled');
        });
    }
};
