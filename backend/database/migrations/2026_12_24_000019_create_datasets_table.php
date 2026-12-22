<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Imported or uploaded datasets.
        Schema::create('datasets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->string('name');
            $table->string('dataset_code', 50);
            $table->text('description')->nullable();
            $table->string('source_type', 20)->comment('App\\Enums\\DatasetSourceType');
            $table->string('file_path', 2048)->nullable()->comment('Current file; every version keeps its own file');
            $table->string('file_format', 10)->nullable()->comment('csv, xlsx, json');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('draft')->comment('App\\Enums\\DatasetStatus');
            $table->unsignedInteger('record_count')->nullable();
            $table->json('metadata')->nullable()->comment('Column mapping, import options, provenance');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['project_id', 'dataset_code']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('datasets');
    }
};
