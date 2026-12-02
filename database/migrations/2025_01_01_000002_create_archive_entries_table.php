<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('archive_entries', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('structure_id')->constrained('structure_profiles')->restrictOnDelete();
            $table->date('receipt_date');
            $table->string('protocol', 64)->nullable();
            $table->char('sha256', 64);
            $table->string('verification_status', 32);
            $table->timestampsTz();
            $table->index(['structure_id', 'receipt_date']);
            $table->index(['structure_id', 'protocol']);
            $table->check("verification_status in ('verified', 'corrupt', 'unverified')");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_entries');
    }
};
