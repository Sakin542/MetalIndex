<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // NULL = use the setting of the organization. For display only.
        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('timezone', 64)->nullable();
            $table->string('language', 10)->nullable();
            $table->string('date_format', 20)->nullable();
            $table->string('number_format', 20)->nullable();
            $table->string('water_unit', 20)->nullable();
            $table->string('soil_sediment_unit', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_preferences');
    }
};
