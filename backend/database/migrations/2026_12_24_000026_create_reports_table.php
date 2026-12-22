<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Generated research reports.
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('analysis_id')->nullable()->constrained('analyses')->restrictOnDelete();
            $table->string('title');
            $table->string('report_code', 50);
            $table->string('report_type', 40)->comment('App\\Enums\\ReportType');
            $table->text('description')->nullable();
            $table->string('file_path', 2048)->nullable();
            $table->string('file_format', 10)->nullable();
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('draft')->comment('App\\Enums\\ReportStatus');
            $table->dateTime('generated_at')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['project_id', 'report_code']);
            $table->index(['report_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
