<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Analytical procedures, versioned.
        Schema::create('analytical_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('method_code', 50);
            $table->string('technique', 100)->comment('e.g. ICP-MS, ICP-OES, AAS, XRF');
            $table->text('description')->nullable();
            $table->string('reference_standard')->nullable()->comment('e.g. US EPA 200.8, ISO 17294-2');
            $table->string('digestion_method')->nullable();
            $table->string('detection_range', 100)->nullable();
            $table->json('applicable_sample_types')->nullable()->comment('List of App\\Enums\\SampleType values');
            $table->string('version', 20)->default('1.0');
            $table->string('status', 20)->default('active')->comment('App\\Enums\\RecordStatus');
            $table->timestamps();

            $table->unique(['method_code', 'version']);
            $table->index('technique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytical_methods');
    }
};
