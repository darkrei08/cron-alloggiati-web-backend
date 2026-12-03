<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('receipt_jobs', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('structure_id')->constrained('structure_profiles')->restrictOnDelete();
            $table->string('state', 32)->default('pending');
            $table->date('from');
            $table->date('to');
            $table->string('idempotency_key', 200);
            $table->string('resume_cursor', 200)->nullable();
            $table->string('last_error_code', 80)->nullable();
            $table->timestampsTz();
            $table->unique(['structure_id', 'idempotency_key']);
        });
        DB::statement("ALTER TABLE receipt_jobs ADD CONSTRAINT receipt_jobs_state_check CHECK (state in ('pending', 'running', 'succeeded', 'skipped', 'permanent_failure'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_jobs');
    }
};
