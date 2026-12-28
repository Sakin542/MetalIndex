<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** STEP 11: sampling plans with their zones, runs and points, and the visits to the field. Existing tables stay as they are. */
return new class extends Migration
{
    public function up(): void
    {
        $inPlan = function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('sampling_plan_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(['organization_id', 'sampling_plan_id'])->references(['organization_id', 'id'])->on('sampling_plans')->restrictOnDelete();
        };

        Schema::create('sampling_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('root_plan_id')->nullable()->comment('The first version of this plan; empty for the first version itself');
            $table->unsignedInteger('version_number')->default(1)->comment('What people call the version of the plan');
            $table->string('version_note', 500)->nullable()->comment('Why this version was made');
            $table->string('name');
            $table->text('objective')->nullable();
            $table->string('sample_environment', 20)->comment('App\\Enums\\EnvironmentalMedium');
            $table->string('method', 20)->comment('App\\Enums\\SamplingMethod');
            $table->string('area_source', 20)->nullable()->comment('study_area, drawn or uploaded');
            $table->json('area')->nullable()->comment('GeoJSON Polygon or MultiPolygon, a copy: a later change of the study area does not change the plan');
            $table->json('line')->nullable()->comment('GeoJSON LineString or MultiLineString');
            $table->json('settings')->comment('Of the method, see App\\Support\\Sampling\\PlanSettings');
            $table->json('seasons')->nullable()->comment('[{name, from, to}], month and day');
            $table->unsignedInteger('target_points')->nullable();
            $table->decimal('target_density', 12, 4)->nullable()->comment('Points per km2, or per km for line sampling');
            $table->string('target_density_source', 500)->nullable();
            $table->text('assumptions')->nullable();
            $table->string('status', 20)->default('draft')->comment('App\\Enums\\SamplingPlanStatus');
            $table->string('status_before_archive', 20)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->unsignedInteger('version')->default(1)->comment('Goes up with every change; an older one is refused');
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'root_plan_id', 'version_number'], 'sampling_plans_version_unique');
            $table->index(['organization_id', 'project_id', 'status']);
            $table->index(['organization_id', 'status']);
        });
        Schema::table('sampling_plans', fn (Blueprint $table) => $table->foreign(['organization_id', 'root_plan_id'])->references(['organization_id', 'id'])->on('sampling_plans')->restrictOnDelete());

        Schema::create('sampling_plan_zones', function (Blueprint $table) use ($inPlan) {
            $inPlan($table);
            $table->string('kind', 10)->comment('stratum or exclusion');
            $table->string('name', 100);
            $table->string('reason', 20)->nullable()->comment('Exclusion: App\\Enums\\ExclusionReason');
            $table->decimal('weight', 12, 4)->nullable()->comment('Stratum: for custom sharing');
            $table->unsignedInteger('position')->default(0)->comment('A place with two strata belongs to the first one');
            $table->json('geometry')->comment('GeoJSON Polygon or MultiPolygon');
            $table->timestamps();

            $table->unique(['organization_id', 'sampling_plan_id', 'kind', 'position'], 'sampling_plan_zones_position_unique');
        });

        Schema::create('sampling_plan_runs', function (Blueprint $table) use ($inPlan) {
            $inPlan($table);
            $table->string('status', 10)->comment('queued, running, done, failed or cancelled');
            $table->unsignedTinyInteger('progress')->default(0)->comment('Percent');
            $table->string('algorithm_version', 10);
            $table->json('input')->comment('Everything needed to make the same points again: method, settings with the seed, area, line, exclusions, strata');
            $table->char('input_hash', 64);
            $table->json('summary')->nullable()->comment('Projection, spacing, sharing between strata, notes');
            $table->unsignedInteger('points_count')->nullable();
            $table->string('message', 1000)->nullable()->comment('Why it failed');
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'sampling_plan_id', 'status']);
        });

        Schema::create('sampling_plan_points', function (Blueprint $table) use ($inPlan) {
            $inPlan($table);
            $table->string('label', 20);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 11, 7);
            $table->decimal('original_latitude', 10, 7)->comment('Where the point was suggested');
            $table->decimal('original_longitude', 11, 7);
            $table->string('stratum', 100)->nullable();
            $table->string('origin', 20)->comment('App\\Enums\\PointOrigin');
            $table->string('reason', 500)->comment('Why the point is here');
            $table->string('status', 20)->default('suggested')->comment('App\\Enums\\PlanPointStatus');
            $table->string('decision_reason', 500)->nullable()->comment('Why it was moved, rejected or replaced');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->boolean('is_background')->default(false)->comment('Chosen by the researcher as a background or control location');
            $table->unsignedBigInteger('replaces_point_id')->nullable();
            $table->unsignedBigInteger('sampling_site_id')->nullable()->comment('The site made from this point, or an existing one that is used instead');
            $table->timestamps();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'sampling_plan_id', 'label'], 'sampling_plan_points_label_unique');
            $table->index(['organization_id', 'sampling_plan_id', 'status'], 'sampling_plan_points_status_index');
            $table->foreign(['organization_id', 'sampling_site_id'])->references(['organization_id', 'id'])->on('sampling_sites')->restrictOnDelete();
        });
        Schema::table('sampling_plan_points', fn (Blueprint $table) => $table->foreign(['organization_id', 'replaces_point_id'])->references(['organization_id', 'id'])->on('sampling_plan_points')->restrictOnDelete());

        Schema::create('sampling_visits', function (Blueprint $table) use ($inPlan) {
            $inPlan($table);
            $table->uuid('series')->nullable()->comment('The same for all visits of one repeated visit');
            $table->unsignedInteger('series_position')->default(0);
            $table->string('every', 10)->default('once')->comment('once, weekly, monthly, quarterly or seasonal');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('planned')->comment('App\\Enums\\VisitStatus. Overdue is worked out, not stored');
            $table->string('status_reason', 500)->nullable();
            $table->json('point_ids')->nullable()->comment('Empty: all points of the plan');
            $table->json('equipment')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'start_date', 'end_date']);
            $table->index(['organization_id', 'sampling_plan_id', 'start_date'], 'sampling_visits_plan_start_index');
            $table->index(['organization_id', 'series', 'series_position']);
        });

        Schema::create('sampling_visit_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('sampling_visit_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('is_leader')->default(false);
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(['organization_id', 'sampling_visit_id'])->references(['organization_id', 'id'])->on('sampling_visits')->restrictOnDelete();
            $table->unique(['organization_id', 'sampling_visit_id', 'user_id'], 'sampling_visit_members_unique');
            $table->index(['organization_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['sampling_visit_members', 'sampling_visits', 'sampling_plan_points', 'sampling_plan_runs', 'sampling_plan_zones', 'sampling_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
