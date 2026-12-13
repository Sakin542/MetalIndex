<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference list of metals (and metalloids such as arsenic) that MetalIndex
 * analyses. Measurements, standards and index calculations all point here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metals', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 3)->unique()->comment('Chemical symbol, e.g. Pb');
            $table->string('name', 50)->unique()->comment('English name, e.g. Lead');
            $table->unsignedTinyInteger('atomic_number')->unique();
            $table->decimal('atomic_weight', 10, 4)->nullable()->comment('Standard atomic weight (u)');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metals');
    }
};
