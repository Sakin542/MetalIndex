<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Immutable analysis history (append-only) for reproducibility.
        Schema::create('analysis_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analysis_id')->constrained('analyses')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('parameters')->nullable();
            $table->string('methodology_version', 50)->nullable();
            $table->json('input_snapshot')->nullable();
            $table->json('output_snapshot')->nullable();
            $table->text('change_summary')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at')->useCurrent();

            $table->unique(['analysis_id', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analysis_versions');
    }
};
