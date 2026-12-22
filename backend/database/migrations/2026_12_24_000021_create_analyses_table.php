<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Statistical, spatial and index analyses.
        Schema::create('analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('dataset_id')->nullable()->constrained('datasets')->restrictOnDelete();
            $table->string('name');
            $table->string('analysis_code', 50);
            $table->string('analysis_type', 40)->comment('App\\Enums\\AnalysisType');
            $table->text('description')->nullable();
            $table->json('analysis_parameters')->nullable();
            $table->text('methodology_description')->nullable();
            $table->string('status', 20)->default('draft')->comment('App\\Enums\\AnalysisStatus');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'analysis_code']);
            $table->index(['analysis_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analyses');
    }
};
