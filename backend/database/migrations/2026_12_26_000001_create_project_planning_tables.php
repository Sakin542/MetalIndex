<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** STEP 09: objectives, study area and milestones of a project. */
return new class extends Migration
{
    public function up(): void
    {
        $inProject = function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
        };

        Schema::create('project_objectives', function (Blueprint $table) use ($inProject) {
            $inProject($table);
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('not_started')->comment('App\\Enums\\ObjectiveStatus');
            $table->date('target_date')->nullable();
            $table->string('success_measure', 500)->nullable();
            $table->unsignedInteger('version')->default(1)->comment('Goes up with every change; an older one is refused');
            $table->timestamps();

            $table->index(['organization_id', 'project_id', 'position']);
            $table->index(['organization_id', 'owner_id', 'status']);
        });

        Schema::create('project_study_areas', function (Blueprint $table) use ($inProject) {
            $inProject($table);
            $table->string('name');
            $table->text('description')->nullable();
            $table->char('country', 2)->nullable()->comment('ISO 3166-1 alpha-2');
            $table->string('division', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('subdistrict', 100)->nullable();
            $table->string('land_use', 100)->nullable();
            $table->text('pollution_sources')->nullable();
            $table->json('boundary')->nullable()->comment('GeoJSON Polygon or MultiPolygon, longitude first');
            $table->decimal('area_km2', 14, 4)->nullable()->comment('On the surface of the Earth, from the boundary');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['organization_id', 'project_id']);
        });

        Schema::create('project_milestones', function (Blueprint $table) use ($inProject) {
            $inProject($table);
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category', 20)->comment('App\\Enums\\MilestoneCategory');
            $table->date('start_date');
            $table->date('due_date');
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('planned')->comment('App\\Enums\\MilestoneStatus');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['organization_id', 'project_id', 'due_date']);
            $table->index(['organization_id', 'status', 'due_date']);
            $table->index(['organization_id', 'owner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_milestones');
        Schema::dropIfExists('project_study_areas');
        Schema::dropIfExists('project_objectives');
    }
};
