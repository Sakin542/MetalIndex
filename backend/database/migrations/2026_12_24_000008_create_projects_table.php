<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Research projects. Archived with soft deletes, never hard-deleted while data exists.
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('project_manager_id')->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('project_code', 50);
            $table->text('description');
            $table->text('objectives')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('planning')->comment('App\\Enums\\ProjectStatus');
            $table->timestamps();
            $table->softDeletes();

            // Codes are unique within their organization (index also serves organization_id lookups).
            $table->unique(['organization_id', 'project_code']);
            $table->index(['status', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
