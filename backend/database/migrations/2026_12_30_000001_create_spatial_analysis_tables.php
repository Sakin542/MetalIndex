<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** STEP 13: spatial analyses and the versions of their results. Existing tables stay as they are. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spatial_analyses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->string('name', 150);
            $table->string('kind', 20)->comment('App\\Enums\\SpatialKind');
            $table->string('mode', 10)->default('live')->comment('live: follows the data; snapshot: never changes');
            $table->string('environment', 30)->comment('App\\Enums\\SampleType, never mixed');
            $table->foreignId('heavy_metal_id')->nullable()->constrained('heavy_metals')->restrictOnDelete();
            $table->foreignId('pollution_index_id')->nullable()->constrained('pollution_indices')->restrictOnDelete();
            $table->boolean('is_preliminary')->default(false)->comment('Uses results that nobody approved yet');
            $table->json('filters');
            $table->json('settings');
            $table->json('depends_on')->comment('What else the result is made from: area, system:roads, layer:5, limit:12');
            $table->unsignedInteger('seed')->comment('For the random numbers');
            $table->boolean('is_shared')->default(false)->comment('Viewers see it');
            $table->string('status', 10)->default('queued')->comment('queued, running, ready, failed or cancelled');
            $table->boolean('is_outdated')->default(true)->comment('The data changed after the shown result');
            $table->unsignedInteger('revision')->default(1)->comment('Goes up with every change of the data or settings');
            $table->char('run_token', 36)->nullable()->comment('Of the running calculation; another one may not save');
            $table->unsignedTinyInteger('progress')->default(0)->comment('Percent');
            $table->string('message', 1000)->nullable()->comment('Why it failed');
            $table->string('reasons', 500)->nullable()->comment('Why the next calculation is needed');
            $table->unsignedBigInteger('current_version_id')->nullable()->comment('No foreign key: the two tables point at each other');
            $table->unsignedBigInteger('source_id')->nullable()->comment('Snapshots: the live analysis it was taken from');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('calculated_at')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1)->comment('Of the settings: goes up with every edit; an older one is refused');
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->unique(['organization_id', 'id']);
            $table->foreign(['organization_id', 'source_id'])->references(['organization_id', 'id'])->on('spatial_analyses')->restrictOnDelete();
            $table->index(['organization_id', 'project_id', 'archived_at']);
            $table->index(['organization_id', 'status']);
            $table->index(['status', 'started_at']);
        });

        Schema::create('spatial_analysis_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('spatial_analysis_id');
            $table->unsignedInteger('number');
            $table->string('reason', 500)->comment('Why it was calculated');
            $table->json('filters');
            $table->json('settings');
            $table->unsignedInteger('seed');
            $table->json('software')->comment('Versions of the method, the application and the libraries');
            $table->unsignedInteger('sites_count');
            $table->unsignedInteger('results_count');
            $table->json('data')->comment('Unit, limits, counts, warnings, layers with their sources');
            $table->longText('inputs')->comment('JSON: every site with the IDs and values of its results');
            $table->longText('result')->comment('JSON: what the calculation gave');
            $table->unsignedInteger('duration_ms');
            $table->boolean('is_kept')->default(false)->comment('Exported or a snapshot: never deleted');
            $table->foreignId('created_by')->nullable()->comment('Empty: calculated automatically')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(['organization_id', 'spatial_analysis_id'], 'spatial_versions_analysis_foreign')->references(['organization_id', 'id'])->on('spatial_analyses')->restrictOnDelete();
            $table->unique(['organization_id', 'spatial_analysis_id', 'number'], 'spatial_versions_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spatial_analysis_versions');
        Schema::dropIfExists('spatial_analyses');
    }
};
