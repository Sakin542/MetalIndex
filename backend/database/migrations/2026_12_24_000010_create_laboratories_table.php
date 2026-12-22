<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Analytical laboratories.
        Schema::create('laboratories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name');
            $table->string('laboratory_code', 50);
            $table->string('accreditation_number', 100)->nullable();
            $table->string('accreditation_body', 150)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->char('country', 2)->comment('ISO 3166-1 alpha-2');
            $table->string('status', 20)->default('active')->comment('App\\Enums\\RecordStatus');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'laboratory_code']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laboratories');
    }
};
