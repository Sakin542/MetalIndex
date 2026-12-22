<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laboratory results. RESTRICT everywhere: measurements are scientific history.
        Schema::create('measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sample_id')->constrained('samples')->restrictOnDelete();
            $table->foreignId('heavy_metal_id')->constrained('heavy_metals')->restrictOnDelete();
            $table->foreignId('laboratory_id')->constrained('laboratories')->restrictOnDelete();
            $table->foreignId('instrument_id')->nullable()->constrained('instruments')->restrictOnDelete();
            $table->foreignId('analytical_method_id')->constrained('analytical_methods')->restrictOnDelete();
            // Exactly as reported by the laboratory, never converted in place.
            // NULL (not zero) when no numeric value was reported, e.g. below the detection limit.
            $table->decimal('measured_value', 20, 10)->nullable();
            $table->string('value_qualifier', 10)->nullable()->comment('e.g. <LOD, <LOQ, >UL');
            $table->string('unit', 20)->comment('Reported unit, e.g. mg/L, ug/L, mg/kg');
            $table->decimal('detection_limit', 20, 10)->nullable();
            $table->decimal('quantification_limit', 20, 10)->nullable();
            $table->decimal('measurement_uncertainty', 20, 10)->nullable()->comment('Same unit as the value');
            $table->date('measurement_date');
            $table->foreignId('analyst_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('replicate_number')->nullable();
            $table->string('measurement_status', 20)->default('completed')->comment('App\\Enums\\MeasurementStatus');
            $table->string('validation_status', 20)->default('pending')->comment('App\\Enums\\ValidationStatus');
            $table->foreignId('validated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('validated_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['sample_id', 'heavy_metal_id']);
            $table->index(['heavy_metal_id', 'measurement_date']);
            $table->index(['laboratory_id', 'measurement_date']);
            $table->index(['validation_status', 'measurement_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('measurements');
    }
};
