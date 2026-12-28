<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** STEP 12: map layers with their versions and shapes, and saved map views. Existing tables stay as they are. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('map_layers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->comment('Empty: a system layer, shared with every organization');
            $table->unsignedBigInteger('project_id')->nullable()->comment('Empty for system layers only');
            $table->string('code', 40)->nullable()->unique()->comment('System layers: the name the import command knows');
            $table->string('name', 150);
            $table->string('category', 20)->comment('App\\Enums\\MapLayerCategory');
            $table->string('kind', 10)->default('vector')->comment('vector or raster');
            $table->string('geometry_type', 10)->nullable()->comment('point, line, polygon or mixed');
            $table->string('source')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->string('license')->nullable();
            $table->string('license_url', 500)->nullable();
            $table->string('attribution', 500)->nullable()->comment('Shown on the map whenever the layer is');
            $table->string('data_date', 30)->nullable()->comment('Of the data, not of the import: a year, month or day');
            $table->string('resolution')->nullable()->comment('Scale or resolution, in words');
            $table->text('limitations')->nullable();
            $table->json('style')->nullable()->comment('{color, classes: [{key, label, color}]}');
            $table->string('name_field', 100)->nullable()->comment('Uploads: the property used as the name of a shape');
            $table->unsignedTinyInteger('min_zoom')->default(0);
            $table->unsignedTinyInteger('max_zoom')->default(22);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 10)->default('draft')->comment('draft, published or archived');
            $table->unsignedBigInteger('current_version_id')->nullable()->comment('No foreign key: the two tables point at each other');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1)->comment('Goes up with every change; an older one is refused');
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->index(['organization_id', 'project_id', 'status']);
        });

        Schema::create('map_layer_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->foreignId('map_layer_id')->constrained('map_layers')->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 10)->comment('waiting, importing, ready, failed or replaced');
            $table->unsignedTinyInteger('progress')->default(0)->comment('Percent');
            $table->string('data_date', 30)->nullable();
            $table->string('file_path')->nullable()->comment('Uploads: the private original');
            $table->string('file_name')->nullable();
            $table->char('file_hash', 64)->nullable();
            $table->unsignedInteger('features_count')->default(0);
            $table->unsignedInteger('points_count')->default(0);
            $table->json('skipped')->nullable()->comment('{reason: number of shapes}');
            $table->json('fields')->nullable()->comment('Uploads: names of the properties');
            $table->json('bounds')->nullable()->comment('[west, south, east, north] of all shapes');
            $table->string('message', 1000)->nullable()->comment('Why it failed');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('imported_at')->nullable();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unique(['map_layer_id', 'number']);
            $table->index(['organization_id', 'status']);
        });

        // Reached only through a layer that the person may see, see App\Services\Map\LayerFeatures.
        Schema::create('map_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('map_layer_version_id')->constrained('map_layer_versions')->cascadeOnDelete();
            $table->string('source_id', 60)->nullable()->comment('ID in the source, e.g. the OpenStreetMap ID');
            $table->string('name')->nullable();
            $table->string('name_bn')->nullable()->comment('Bangla name, only when the source has one');
            $table->string('class', 40)->nullable()->comment('Of the legend');
            $table->string('source_class', 60)->nullable()->comment('As the source calls it');
            $table->string('code', 40)->nullable()->comment('Administrative areas: official code');
            $table->string('parent_code', 40)->nullable();
            $table->unsignedTinyInteger('from_zoom')->default(0)->comment('Too small to see on smaller scales');
            $table->double('size')->default(0)->comment('Diagonal of its box in metres; the largest are sent first');
            foreach (['west', 'south', 'east', 'north'] as $side) {
                $table->double($side)->comment('Of its box');
            }
            $table->json('properties')->nullable();
            // Simplified for display. Calculations always use geom.
            $table->mediumText('low')->nullable()->comment('GeoJSON for zoom 0 to 9');
            $table->mediumText('mid')->nullable()->comment('GeoJSON for zoom 10 to 13');
            if (DB::getDriverName() !== 'mysql') {
                $table->text('geom')->nullable(); // SQLite has no spatial functions; map tests run on MySQL
            }

            // Has all that is needed to find what a map shows, without reading the shapes themselves.
            $table->index(['map_layer_version_id', 'from_zoom', 'size', 'west', 'south', 'east', 'north'], 'map_features_shown_index');
            $table->index(['map_layer_version_id', 'name']);
            $table->index(['map_layer_version_id', 'code']);
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE map_features ADD COLUMN geom GEOMETRY NOT NULL SRID 4326, ADD SPATIAL INDEX map_features_geom_spatial (geom)');
        }

        Schema::create('map_views', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id')->nullable()->comment('Empty: a view of the organization map');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 100);
            $table->json('state')->comment('Position, base map, layers and filters. Never sites or shapes');
            $table->boolean('is_shared')->default(false)->comment('With everybody who sees the project');
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->index(['organization_id', 'project_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['map_views', 'map_features', 'map_layer_versions', 'map_layers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
