<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Physical environmental samples.
        Schema::create('samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->unsignedBigInteger('sampling_site_id');
            $table->string('sample_code', 50);
            $table->string('sample_type', 30)->comment('App\\Enums\\SampleType');
            $table->date('collection_date');
            $table->time('collection_time')->nullable();
            $table->foreignId('collected_by')->constrained('users')->restrictOnDelete();
            $table->text('sample_description')->nullable();
            $table->decimal('sample_depth', 10, 3)->nullable();
            $table->string('depth_unit', 10)->nullable();
            $table->decimal('sample_temperature', 6, 2)->nullable()->comment('Degrees Celsius at collection');
            $table->string('preservation_method')->nullable();
            $table->string('container_type', 100)->nullable();
            $table->decimal('sample_quantity', 14, 4)->nullable();
            $table->string('quantity_unit', 20)->nullable();
            $table->string('status', 20)->default('collected')->comment('App\\Enums\\SampleStatus');
            $table->dateTime('received_at_lab_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['project_id', 'sample_code']);
            // Composite key: the site must belong to the same project as the sample.
            $table->foreign(['project_id', 'sampling_site_id'], 'samples_project_site_foreign')
                ->references(['project_id', 'id'])->on('sampling_sites')->restrictOnDelete();
            $table->index(['sampling_site_id', 'collection_date']);
            $table->index('collection_date');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('samples');
    }
};
