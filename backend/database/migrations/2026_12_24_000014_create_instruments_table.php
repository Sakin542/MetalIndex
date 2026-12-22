<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laboratory instruments.
        Schema::create('instruments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laboratory_id')->constrained('laboratories')->restrictOnDelete();
            $table->string('name');
            $table->string('instrument_code', 50);
            $table->string('instrument_type', 50)->comment('e.g. ICP-MS, ICP-OES, AAS, XRF, UV-Vis');
            $table->string('manufacturer', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->date('calibration_date')->nullable();
            $table->date('next_calibration_date')->nullable();
            $table->string('operational_status', 20)->default('operational')->comment('App\\Enums\\InstrumentStatus');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['laboratory_id', 'instrument_code']);
            $table->index('instrument_type');
            $table->index('next_calibration_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instruments');
    }
};
