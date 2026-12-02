<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('structure_profiles', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('display_name', 160);
            $table->jsonb('apartment_ids');
            // A vault reference is safe metadata; credential material is never stored here.
            $table->string('vault_reference', 200);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('structure_profiles');
    }
};
