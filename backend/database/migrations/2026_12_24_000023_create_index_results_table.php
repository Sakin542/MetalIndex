<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Calculated index values with their provenance. Never overwritten: new runs add rows.
        Schema::create('index_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analysis_id')->constrained('analyses')->restrictOnDelete();
            $table->foreignId('pollution_index_id')->constrained('pollution_indices')->restrictOnDelete();
            $table->foreignId('sampling_site_id')->nullable()->constrained('sampling_sites')->restrictOnDelete();
            $table->foreignId('sample_id')->nullable()->constrained('samples')->restrictOnDelete();
            $table->decimal('result_value', 24, 10)->nullable()->comment('NULL when the calculation failed');
            $table->string('result_unit', 20)->nullable();
            $table->string('classification', 100)->nullable();
            $table->text('interpretation')->nullable();
            $table->string('calculation_status', 20)->default('completed')->comment('App\\Enums\\CalculationStatus');
            $table->string('methodology_version', 20);
            $table->dateTime('calculated_at');
            $table->foreignId('calculated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->json('calculation_metadata')->nullable()->comment('Inputs, reference values and parameters used');
            $table->timestamps();

            $table->index(['analysis_id', 'pollution_index_id']);
            $table->index(['pollution_index_id', 'methodology_version']);
            $table->index(['sampling_site_id', 'calculated_at']);
            $table->index(['sample_id', 'calculated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('index_results');
    }
};
