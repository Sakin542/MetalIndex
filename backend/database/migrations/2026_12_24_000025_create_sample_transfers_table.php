<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Chain of custody (append-only).
        Schema::create('sample_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sample_id')->constrained('samples')->restrictOnDelete();
            $table->foreignId('transferred_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('from_location')->nullable();
            $table->string('to_location');
            $table->dateTime('transfer_date');
            $table->string('transfer_condition')->nullable()->comment('e.g. cooled at 4 C');
            $table->string('sample_condition')->nullable()->comment('e.g. intact, leaking');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['sample_id', 'transfer_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sample_transfers');
    }
};
