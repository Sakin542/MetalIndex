<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Geo-referenced monitoring locations.
        Schema::create('sampling_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->string('site_code', 50);
            $table->string('site_name');
            $table->text('description')->nullable();
            $table->string('site_type', 30)->comment('App\\Enums\\SiteType');
            // WGS 84 decimal degrees: 7 decimals = about 1 cm.
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('elevation', 9, 2)->nullable()->comment('Metres above sea level');
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->char('country', 2)->comment('ISO 3166-1 alpha-2');
            $table->string('sampling_environment', 20)->comment('App\\Enums\\EnvironmentalMedium');
            $table->string('site_status', 20)->default('active')->comment('App\\Enums\\SiteStatus');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['project_id', 'site_code']);
            // Target of the composite foreign key from samples (sample and site share a project).
            $table->unique(['project_id', 'id']);
            $table->index(['latitude', 'longitude']);
            $table->index(['sampling_environment', 'site_status']);
        });

        if (DB::getDriverName() === 'mysql') {
            // Spatial point derived from latitude/longitude (never written directly,
            // so it cannot drift), with a SPATIAL index for map and radius queries.
            // MySQL stores geographic points as (longitude, latitude) internally.
            DB::statement("ALTER TABLE sampling_sites
                ADD COLUMN location POINT
                    GENERATED ALWAYS AS (ST_SRID(POINT(longitude, latitude), 4326)) STORED SRID 4326 NOT NULL AFTER elevation,
                ADD SPATIAL INDEX sampling_sites_location_spatial (location),
                ADD CONSTRAINT sampling_sites_latitude_range CHECK (latitude BETWEEN -90 AND 90),
                ADD CONSTRAINT sampling_sites_longitude_range CHECK (longitude BETWEEN -180 AND 180)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sampling_sites');
    }
};
