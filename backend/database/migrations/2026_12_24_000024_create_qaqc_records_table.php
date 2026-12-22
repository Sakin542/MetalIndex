<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quality-control evidence for samples and measurements.
        Schema::create('qaqc_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sample_id')->nullable()->constrained('samples')->restrictOnDelete();
            $table->foreignId('measurement_id')->nullable()->constrained('measurements')->restrictOnDelete();
            $table->foreignId('laboratory_id')->constrained('laboratories')->restrictOnDelete();
            $table->foreignId('analyst_id')->constrained('users')->restrictOnDelete();
            $table->string('record_type', 40)->comment('App\\Enums\\QaqcRecordType');
            $table->string('parameter', 100)->comment('What was checked, e.g. Pb recovery');
            $table->decimal('expected_value', 20, 10)->nullable();
            $table->decimal('observed_value', 20, 10)->nullable();
            $table->string('acceptance_criteria')->nullable()->comment('As defined by the laboratory, e.g. 85-115 %');
            $table->string('result_status', 20)->default('pending')->comment('App\\Enums\\QaqcResultStatus');
            $table->text('corrective_action')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['laboratory_id', 'record_type']);
            $table->index('result_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qaqc_records');
    }
};
