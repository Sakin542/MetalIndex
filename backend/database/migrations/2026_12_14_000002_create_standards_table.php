<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference values a measured concentration is compared against: regulatory
 * guideline limits for water (e.g. WHO) and geochemical background values for
 * soil and sediment (e.g. average shale). Used by the pollution index engine.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('standards', function (Blueprint $table) {
            $table->id();

            // RESTRICT: a metal cannot be deleted while standards still reference it.
            $table->foreignId('metal_id')
                ->constrained('metals')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->string('medium', 20)->comment('App\Enums\EnvironmentalMedium: water | solid');
            $table->string('reference_type', 20)->comment('App\Enums\ReferenceType: guideline | background');
            $table->string('authority', 100)->comment('Issuing body or author, e.g. WHO');
            $table->decimal('value', 16, 6)->comment('Limit or background concentration');
            $table->string('unit', 10)->comment('App\Enums\ConcentrationUnit, e.g. mg/L');
            $table->string('source', 255)->nullable()->comment('Full citation of the publication');
            $table->date('effective_date')->nullable()->comment('Date the value was published or took effect');
            $table->timestamps();

            // One value per metal, medium and authority.
            $table->unique(['metal_id', 'medium', 'authority'], 'standards_metal_medium_authority_unique');
            $table->index(['medium', 'reference_type'], 'standards_medium_reference_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('standards');
    }
};
