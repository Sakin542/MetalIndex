<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalogue of pollution indices and their methodology versions.
        Schema::create('pollution_indices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 30)->comment('e.g. HPI, HEI, CF, PLI, EF, IGEO');
            $table->string('category', 30)->comment('App\\Enums\\PollutionIndexCategory');
            $table->text('description');
            $table->text('formula_description')->comment('Human-readable formula; calculation code lives in the analysis services');
            $table->text('methodology_reference')->nullable();
            $table->string('applicable_medium', 20)->comment('App\\Enums\\EnvironmentalMedium');
            $table->string('version', 20)->default('1.0');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // A new methodology version is a new row; old results keep pointing at theirs.
            $table->unique(['code', 'version']);
            $table->index(['category', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pollution_indices');
    }
};
