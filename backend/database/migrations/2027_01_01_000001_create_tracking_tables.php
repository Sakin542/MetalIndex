<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 15: a tracking code for each container, label PDFs, custody events and check lists.
 *
 * Nothing that exists is changed. Codes for the containers that are there already are made by
 * "php artisan metalindex:tracking-codes".
 */
return new class extends Migration
{
    public function up(): void
    {
        $inProject = function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unsignedBigInteger('project_id');
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->unique(['organization_id', 'id']);
        };

        Schema::table('sample_containers', function (Blueprint $table) {
            // Worked out from custody_events in the same transaction, so that lists need no second look.
            $table->foreignId('holder_id')->nullable()->constrained('users')->restrictOnDelete()->comment('Who has it now; empty: nobody, e.g. in storage');
            $table->string('last_location')->nullable();
            $table->string('last_condition', 20)->nullable()->comment('App\\Enums\\CustodyCondition');
            $table->unsignedBigInteger('last_event_id')->nullable()->comment('The newest of its custody_events; only goes up');
            $table->dateTime('last_event_at')->nullable();
            $table->softDeletes();

            $table->index(['organization_id', 'holder_id']);
            $table->index(['organization_id', 'last_event_at']);
        });

        Schema::create('label_batches', function (Blueprint $table) use ($inProject) {
            $inProject($table);
            $table->string('kind', 12)->comment('containers or preprinted');
            $table->unsignedBigInteger('reprint_of_id')->nullable()->comment('The first PDF with these labels');
            $table->json('settings')->comment('{size, width, height, symbols, fields, start}');
            $table->string('status', 12)->default('queued')->comment('queued, running, completed or failed');
            $table->unsignedInteger('total');
            $table->unsignedInteger('processed')->default(0);
            $table->string('file_path')->nullable();
            $table->string('request_key', 80)->nullable()->comment('Sending twice makes one PDF');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->foreign(['organization_id', 'reprint_of_id'])->references(['organization_id', 'id'])->on('label_batches')->restrictOnDelete();
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'project_id', 'kind', 'id']);
        });

        Schema::create('tracking_codes', function (Blueprint $table) use ($inProject) {
            $inProject($table);
            $table->string('code', 11)->unique()->comment('10 random characters and a check character; never used again');
            $table->unsignedBigInteger('sample_container_id')->nullable()->comment('Set once; empty while a pre-printed label waits for its bottle');
            $table->unsignedBigInteger('active_container_id')->nullable()->comment('The same while the code is in use: a container has one');
            $table->string('status', 10)->comment('unused, active or replaced');
            $table->unsignedBigInteger('label_batch_id')->nullable()->comment('Of a pre-printed code');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('linked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('linked_at')->nullable();
            $table->foreignId('replaced_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('replaced_at')->nullable();
            $table->string('replace_reason', 500)->nullable();
            $table->unsignedInteger('prints')->default(0);
            $table->timestamps();

            $table->foreign(['organization_id', 'sample_container_id'])->references(['organization_id', 'id'])->on('sample_containers')->restrictOnDelete();
            $table->foreign(['organization_id', 'active_container_id'])->references(['organization_id', 'id'])->on('sample_containers')->restrictOnDelete();
            $table->foreign(['organization_id', 'label_batch_id'])->references(['organization_id', 'id'])->on('label_batches')->restrictOnDelete();
            $table->unique(['organization_id', 'active_container_id']);
            $table->index(['organization_id', 'project_id', 'status']);
        });

        Schema::create('label_batch_codes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unsignedBigInteger('label_batch_id');
            $table->unsignedBigInteger('tracking_code_id');
            $table->foreign(['organization_id', 'label_batch_id'])->references(['organization_id', 'id'])->on('label_batches')->restrictOnDelete();
            $table->foreign(['organization_id', 'tracking_code_id'])->references(['organization_id', 'id'])->on('tracking_codes')->restrictOnDelete();
            $table->unique(['organization_id', 'label_batch_id', 'tracking_code_id'], 'label_batch_codes_once');
        });

        Schema::create('custody_events', function (Blueprint $table) use ($inProject) {
            $inProject($table);
            $table->unsignedBigInteger('sample_id');
            $table->unsignedBigInteger('sample_container_id');
            // STEP 17 adds its own kinds (transfer, acceptance, receipt) and columns.
            $table->string('type', 20)->comment('App\\Enums\\CustodyEventType');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->comment('Who did it, and wrote it down');
            $table->dateTime('occurred_at')->comment('UTC, clock of the server');
            $table->dateTime('device_at')->nullable()->comment('UTC, clock of the device when it was different');
            $table->string('location')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('gps_accuracy', 8, 2)->nullable()->comment('Metres');
            $table->string('condition', 20)->nullable()->comment('App\\Enums\\CustodyCondition');
            $table->decimal('temperature', 5, 2)->nullable()->comment('Degrees Celsius');
            $table->string('note', 1000)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('photo_thumbnail_path')->nullable();
            $table->foreignId('previous_holder_id')->nullable()->constrained('users')->restrictOnDelete()->comment('Somebody else had it according to the record');
            $table->unsignedBigInteger('corrects_id')->nullable()->comment('The wrong entry this one corrects');
            $table->boolean('did_not_happen')->default(false)->comment('Of a correction: the entry does not count at all');
            $table->string('request_key', 100)->nullable()->comment('Sending twice makes one event');
            $table->dateTime('created_at');

            $table->foreign(['organization_id', 'sample_id'])->references(['organization_id', 'id'])->on('samples')->restrictOnDelete();
            $table->foreign(['organization_id', 'sample_container_id'])->references(['organization_id', 'id'])->on('sample_containers')->restrictOnDelete();
            $table->foreign(['organization_id', 'corrects_id'])->references(['organization_id', 'id'])->on('custody_events')->restrictOnDelete();
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'sample_container_id', 'id']);
            $table->index(['organization_id', 'sample_id', 'id']);
            $table->index(['organization_id', 'project_id', 'id']);
        });

        Schema::create('check_lists', function (Blueprint $table) use ($inProject) {
            $inProject($table);
            $table->string('kind', 10)->comment('check: compared with what is expected. batch: only what was scanned');
            $table->string('name', 100);
            $table->string('status', 10)->default('open')->comment('open or closed');
            $table->unsignedInteger('version')->default(1);
            $table->string('request_key', 80)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'project_id', 'kind', 'status']);
        });

        Schema::create('check_list_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unsignedBigInteger('check_list_id');
            $table->unsignedBigInteger('sample_container_id');
            $table->boolean('is_expected');
            $table->foreignId('found_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('found_at')->nullable();

            $table->foreign(['organization_id', 'check_list_id'])->references(['organization_id', 'id'])->on('check_lists')->restrictOnDelete();
            $table->foreign(['organization_id', 'sample_container_id'])->references(['organization_id', 'id'])->on('sample_containers')->restrictOnDelete();
            $table->unique(['organization_id', 'check_list_id', 'sample_container_id'], 'check_list_items_once');
        });
    }

    public function down(): void
    {
        foreach (['check_list_items', 'check_lists', 'custody_events', 'label_batch_codes', 'tracking_codes', 'label_batches'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('sample_containers', function (Blueprint $table) {
            $table->dropForeign(['holder_id']);
            $table->dropIndex(['organization_id', 'holder_id']);
            $table->dropIndex(['organization_id', 'last_event_at']);
            $table->dropColumn(['holder_id', 'last_location', 'last_condition', 'last_event_id', 'last_event_at', 'deleted_at']);
        });
    }
};
