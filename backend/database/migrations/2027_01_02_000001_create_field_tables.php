<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 16: field data collection. Samples, containers, readings, sites and photos stay where
 * they are and only get a few columns; what a visit needs besides them has tables of its own.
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
        // MySQL allows names of 64 characters: the long ones are given here.
        $ofVisit = function (Blueprint $table) use ($inProject) {
            $inProject($table);
            $table->unsignedBigInteger('sampling_visit_id');
            $table->foreign(['organization_id', 'sampling_visit_id'], $table->getTable().'_visit_foreign')->references(['organization_id', 'id'])->on('sampling_visits')->restrictOnDelete();
        };
        $link = fn (Blueprint $table, string $column, string $to) => $table->foreign(['organization_id', $column], "{$table->getTable()}_{$column}_foreign")->references(['organization_id', 'id'])->on($to)->restrictOnDelete();

        Schema::table('sampling_plans', function (Blueprint $table) {
            $table->json('field_requirements')->nullable()->comment('For each visit: {qc: {kind: count}, photos: [category]}');
        });
        Schema::table('sampling_visits', function (Blueprint $table) {
            $table->dateTime('started_at')->nullable();
            $table->dateTime('paused_at')->nullable()->comment('Empty while the work goes on');
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('locked_at')->nullable()->comment('Signed: the field data cannot change until the visit is reopened');
            $table->dateTime('reopened_at')->nullable();
            $table->string('reopen_reason', 500)->nullable();
            $table->unsignedInteger('field_revision')->default(1)->comment('One more each time the visit is reopened');
            $table->json('field_reasons')->nullable()->comment('Warning => why the visit was finished anyway');
            $table->string('record_pdf_status', 12)->nullable()->comment('queued, running, completed or failed');
            $table->string('record_pdf_path')->nullable();
            $table->dateTime('record_pdf_at')->nullable();
        });
        Schema::table('sampling_sites', function (Blueprint $table) {
            $table->uuid('field_uuid')->nullable()->comment('Given by the phone');
            $table->foreignId('proposed_in_visit_id')->nullable()->comment('Proposed in the field during this visit');
            $table->string('proposal_reason', 500)->nullable();
            $table->foreignId('proposal_decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('proposal_decided_at')->nullable();
            $table->string('proposal_decision_reason', 500)->nullable();
            $table->unique(['organization_id', 'field_uuid']);
        });
        Schema::table('samples', function (Blueprint $table) {
            $table->uuid('field_uuid')->nullable()->comment('Given by the phone');
            $table->string('gps_source', 10)->nullable()->comment('gps, manual or map');
            $table->decimal('gps_altitude', 8, 2)->nullable();
            $table->dateTime('gps_captured_at')->nullable();
            $table->string('unplanned_reason', 500)->nullable()->comment('Taken in the visit without being planned');
            $table->json('field_reasons')->nullable()->comment('Warning => why the person went on');
            $table->unique(['organization_id', 'field_uuid']);
        });
        Schema::table('sample_containers', function (Blueprint $table) {
            $table->uuid('field_uuid')->nullable()->comment('Given by the phone');
            $table->unique(['organization_id', 'field_uuid']);
        });
        Schema::table('custody_events', function (Blueprint $table) {
            $table->boolean('is_late')->default(false)->comment('Arrived after a newer entry, so it does not say who has the container');
        });
        Schema::table('attachments', function (Blueprint $table) {
            $table->uuid('field_uuid')->nullable()->comment('Given by the phone');
            $table->unsignedBigInteger('sampling_visit_id')->nullable()->comment('Taken during this visit');
            $table->string('field_category', 20)->nullable()->comment('App\\Enums\\FieldPhotoCategory');
            $table->string('photo_source', 10)->nullable()->comment('camera or gallery');
            $table->dateTime('captured_at')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('gps_accuracy', 8, 2)->nullable();
            $table->char('original_sha256', 64)->nullable()->comment('Of the file as the phone sent it');
            $table->foreign(['organization_id', 'sampling_visit_id'])->references(['organization_id', 'id'])->on('sampling_visits')->restrictOnDelete();
            $table->unique(['organization_id', 'field_uuid']);
        });

        Schema::create('field_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->uuid('uuid')->comment('Made by the browser');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('session_hash', 64)->nullable()->comment('To end its session when it is signed out');
            $table->integer('clock_offset_s')->default(0)->comment('Clock of the server minus that of the phone');
            $table->dateTime('last_sync_at')->nullable();
            $table->dateTime('blocked_at')->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'user_id', 'uuid']);
        });
        Schema::create('field_sessions', function (Blueprint $table) use ($ofVisit, $link) {
            $ofVisit($table);
            $table->unsignedBigInteger('field_device_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('prepared_at');
            $table->dateTime('last_sync_at')->nullable();
            $table->unsignedInteger('waiting')->default(0)->comment('Records on the phone at its last contact');
            $table->unsignedInteger('drafts')->default(0)->comment('Of these, not complete yet');
            $table->timestamps();
            $link($table, 'field_device_id', 'field_devices');
            $table->unique(['organization_id', 'sampling_visit_id', 'field_device_id'], 'field_sessions_visit_device_unique');
        });
        Schema::create('field_visit_sites', function (Blueprint $table) use ($ofVisit, $link) {
            $ofVisit($table);
            $table->unsignedBigInteger('sampling_site_id');
            $table->string('status', 12)->comment('App\\Enums\\FieldSiteStatus');
            $table->string('reason', 500)->nullable()->comment('Why it was skipped');
            $table->dateTime('changed_at')->comment('On the clock of the phone');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $link($table, 'sampling_site_id', 'sampling_sites');
            $table->unique(['organization_id', 'sampling_visit_id', 'sampling_site_id'], 'field_visit_sites_unique');
        });
        Schema::create('field_notes', function (Blueprint $table) use ($ofVisit, $link) {
            $ofVisit($table);
            $table->uuid('uuid');
            $table->string('kind', 12)->default('note')->comment('note, correction (of a signed one) or comment (on a problem)');
            $table->unsignedBigInteger('parent_id')->nullable()->comment('The note that is corrected or commented');
            $table->unsignedBigInteger('sampling_site_id')->nullable();
            $table->unsignedBigInteger('sample_id')->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('body')->nullable();
            $table->json('choices')->nullable()->comment('Quick choices: {weather: [..], smell: [..], ...}');
            $table->string('mark', 10)->nullable()->comment('important or problem');
            $table->dateTime('written_at')->comment('On the clock of the phone; created_at is the server');
            $table->dateTime('closed_at')->nullable()->comment('A problem that is solved');
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $link($table, 'parent_id', 'field_notes');
            $link($table, 'sampling_site_id', 'sampling_sites');
            $link($table, 'sample_id', 'samples');
            $table->unique(['organization_id', 'uuid']);
            $table->index(['organization_id', 'sampling_visit_id', 'mark']);
        });
        Schema::create('field_signatures', function (Blueprint $table) use ($ofVisit) {
            $ofVisit($table);
            $table->uuid('uuid');
            $table->unsignedInteger('revision')->comment('field_revision of the visit');
            $table->string('role', 12)->comment('collector, leader or witness');
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete()->comment('Empty: a witness without an account, not verified by login');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete()->comment('Whose phone it was signed on');
            $table->string('printed_name', 150);
            $table->string('method', 10)->comment('drawn or typed');
            $table->string('image_path')->nullable();
            $table->dateTime('signed_at')->comment('On the clock of the phone; created_at is the server');
            $table->char('fingerprint', 64)->comment('SHA-256 of the record');
            $table->longText('record')->comment('The signed record, see FIELD.md');
            $table->string('status', 12)->default('valid')->comment('valid, or replaced after the visit was reopened');
            $table->timestamps();
            $table->unique(['organization_id', 'uuid']);
            $table->index(['organization_id', 'sampling_visit_id', 'revision'], 'field_signatures_visit_index');
        });
        Schema::create('field_sync_records', function (Blueprint $table) use ($ofVisit, $link) {
            $ofVisit($table);
            $table->unsignedBigInteger('field_device_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('request_key')->comment('Sending it again gives the same answer');
            $table->uuid('uuid')->comment('Of the record, given by the phone');
            $table->string('kind', 12)->comment('App\\Enums\\FieldRecordKind');
            $table->string('status', 10)->comment('uploading, saved, attention, held, accepted or refused');
            $table->string('code', 40)->nullable();
            $table->text('message')->nullable();
            $table->json('payload')->nullable()->comment('Only while it waits for a decision or for the rest of a photo');
            $table->json('result')->nullable();
            $table->string('file_path')->nullable()->comment('What arrived of a photo');
            $table->dateTime('recorded_at')->comment('On the clock of the phone; created_at is the server');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamps();
            $link($table, 'field_device_id', 'field_devices');
            $table->unique(['organization_id', 'user_id', 'request_key']);
            $table->index(['organization_id', 'project_id', 'status']);
            $table->index(['organization_id', 'sampling_visit_id', 'status'], 'field_sync_records_visit_index');
        });
        Schema::create('field_validation_results', function (Blueprint $table) use ($ofVisit, $link) {
            $ofVisit($table);
            $table->unsignedBigInteger('sample_id')->nullable();
            $table->unsignedBigInteger('sampling_site_id')->nullable();
            $table->string('rule', 40);
            $table->string('level', 10)->comment('error, warning or info');
            $table->string('field', 60)->nullable();
            $table->string('message', 500);
            $table->string('reason', 500)->nullable()->comment('Why the person went on');
            $table->timestamps();
            $link($table, 'sample_id', 'samples');
            $link($table, 'sampling_site_id', 'sampling_sites');
            $table->index(['organization_id', 'sampling_visit_id', 'level'], 'field_validation_results_visit_index');
        });
    }

    public function down(): void
    {
        foreach (['field_validation_results', 'field_sync_records', 'field_signatures', 'field_notes', 'field_visit_sites', 'field_sessions', 'field_devices'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'sampling_visit_id']);
            $table->dropUnique(['organization_id', 'field_uuid']);
            $table->dropColumn(['field_uuid', 'sampling_visit_id', 'field_category', 'photo_source', 'captured_at', 'latitude', 'longitude', 'gps_accuracy', 'original_sha256']);
        });
        Schema::table('custody_events', fn (Blueprint $table) => $table->dropColumn('is_late'));
        foreach (['sample_containers' => [], 'samples' => ['gps_source', 'gps_altitude', 'gps_captured_at', 'unplanned_reason', 'field_reasons']] as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                $table->dropUnique(['organization_id', 'field_uuid']);
                $table->dropColumn(['field_uuid', ...$columns]);
            });
        }
        Schema::table('sampling_sites', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'field_uuid']);
            $table->dropConstrainedForeignId('proposal_decided_by');
            $table->dropColumn(['field_uuid', 'proposed_in_visit_id', 'proposal_reason', 'proposal_decided_at', 'proposal_decision_reason']);
        });
        Schema::table('sampling_visits', fn (Blueprint $table) => $table->dropColumn(['started_at', 'paused_at', 'finished_at', 'locked_at', 'reopened_at', 'reopen_reason', 'field_revision', 'field_reasons', 'record_pdf_status', 'record_pdf_path', 'record_pdf_at']));
        Schema::table('sampling_plans', fn (Blueprint $table) => $table->dropColumn('field_requirements'));
    }
};
