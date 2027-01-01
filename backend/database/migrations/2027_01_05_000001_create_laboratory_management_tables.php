<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 19: who works in a laboratory, its instruments, methods, accreditation and reports.
 * See LABORATORY.md.
 *
 * Nothing is removed. Laboratories, their people, instruments and methods keep their rows; old
 * states get their new names.
 */
return new class extends Migration
{
    private const INSTRUMENT_STATES = ['operational' => 'available', 'calibration' => 'maintenance'];

    public function up(): void
    {
        $this->stopOnDoubleSerialNumbers();

        $name = fn (Blueprint $table, string $column, string $kind) => strlen($full = "{$table->getTable()}_{$column}_{$kind}") <= 64 ? $full : substr($full, 0, 55).'_'.substr(md5($full), 0, 8);
        $link = function (Blueprint $table, string $column, string $on) use ($name) {
            $table->foreign(['organization_id', $column], $name($table, $column, 'foreign'))->references(['organization_id', 'id'])->on($on)->restrictOnDelete();
        };
        $owned = function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unique(['organization_id', 'id']);
        };
        $inLaboratory = function (Blueprint $table) use ($owned, $link) {
            $owned($table);
            $table->unsignedBigInteger('laboratory_id');
            $link($table, 'laboratory_id', 'laboratories');
        };
        $person = fn (Blueprint $table, string $column, bool $nullable = false) => $table->foreignId($column)->nullable($nullable)->constrained('users', indexName: $name($table, $column, 'foreign'))->restrictOnDelete();

        // ---- The laboratory ----
        Schema::table('laboratories', function (Blueprint $table) use ($person) {
            $table->string('name_bn')->nullable();
            $table->string('type', 20)->nullable()->comment('App\\Enums\\LaboratoryType');
            $table->string('registration_number', 100)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('website', 500)->nullable();
            $table->string('timezone', 64)->nullable()->comment('Empty: that of the organization');
            $table->string('opening_hours', 500)->nullable();
            $table->string('logo_path')->nullable();
            $table->json('sample_types')->nullable()->comment('Accepted: App\\Enums\\SampleType');
            $table->text('delivery_instructions')->nullable();
            $table->json('contacts')->nullable()->comment('samples, reports, quality: name, email, phone');
            $table->string('state_reason', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $person($table, 'created_by', true);
            $table->string('status', 20)->default('active')->comment('App\\Enums\\LaboratoryState')->change();
        });
        DB::table('laboratories')->where('status', 'inactive')->update(['status' => 'suspended', 'state_reason' => 'It was inactive before STEP 19.']);

        Schema::table('laboratory_members', function (Blueprint $table) use ($person) {
            $table->unsignedBigInteger('user_id')->nullable()->comment('Empty: recorded by name only, no login')->change();
            $table->unsignedBigInteger('open_user_id')->nullable()->comment('The same until the membership ends: a person is in a laboratory once');
            $table->string('name', 150)->nullable()->comment('Of a person without an account');
            $table->string('role', 12)->default('analyst')->comment('App\\Enums\\LaboratoryRole');
            $table->string('job_title', 150)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable()->comment('The last day, in the time zone of the laboratory');
            $table->dateTime('ended_at')->nullable();
            $person($table, 'ended_by', true);
            $table->string('end_reason', 500)->nullable();
            $table->string('email')->nullable()->comment('Only for the person and the managers');
            $table->string('phone', 40)->nullable();
            $table->text('qualifications')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unique(['organization_id', 'laboratory_id', 'open_user_id'], 'laboratory_members_once');
        });
        DB::table('laboratory_members')->update(['open_user_id' => DB::raw('user_id')]);
        // Somebody can come back: then there are two memberships, one of them ended.
        Schema::table('laboratory_members', function (Blueprint $table) {
            $table->index(['organization_id', 'laboratory_id', 'user_id'], 'laboratory_members_person');
            $table->dropUnique(['organization_id', 'laboratory_id', 'user_id']);
        });

        // ---- Instruments ----
        Schema::table('instruments', function (Blueprint $table) use ($person) {
            $table->string('room', 100)->nullable();
            $table->date('installed_on')->nullable();
            $person($table, 'responsible_id', true);
            $table->string('no_serial_reason', 500)->nullable();
            $table->unsignedSmallInteger('calibration_interval_days')->nullable()->comment('Empty: not set');
            $table->unsignedSmallInteger('maintenance_interval_days')->nullable();
            $table->date('maintenance_date')->nullable();
            $table->date('next_maintenance_date')->nullable();
            $table->string('last_calibration_result', 10)->nullable()->comment('passed or failed; empty: none written down here');
            $table->unsignedInteger('version')->default(1);
            $table->string('operational_status', 20)->default('available')->comment('App\\Enums\\InstrumentStatus')->change();
            $table->unique(['organization_id', 'laboratory_id', 'manufacturer', 'serial_number'], 'instruments_serial_once');
        });
        foreach (self::INSTRUMENT_STATES as $old => $new) {
            DB::table('instruments')->where('operational_status', $old)->update(['operational_status' => $new]);
        }

        Schema::create('instrument_calibrations', function (Blueprint $table) use ($inLaboratory, $link, $person) {
            $inLaboratory($table);
            $table->unsignedBigInteger('instrument_id');
            $link($table, 'instrument_id', 'instruments');
            $table->string('kind', 12)->comment('calibration or maintenance');
            $table->date('done_on');
            $table->string('done_by', 150);
            $table->string('result', 10)->comment('passed or failed');
            $table->string('certificate_number', 100)->nullable();
            $table->date('next_due_on')->nullable()->comment('Empty: the interval is not set');
            $table->string('note', 1000)->nullable();
            $person($table, 'user_id');
            $table->string('request_key', 80)->nullable();
            $table->dateTime('created_at');
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'instrument_id', 'kind', 'done_on'], 'instrument_calibrations_by_day');
        });

        Schema::create('instrument_logs', function (Blueprint $table) use ($inLaboratory, $link, $person) {
            $inLaboratory($table);
            $table->unsignedBigInteger('instrument_id');
            $link($table, 'instrument_id', 'instruments');
            $table->string('kind', 12)->comment('App\\Enums\\InstrumentLogKind');
            $table->dateTime('happened_at');
            $table->string('text', 2000)->nullable();
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20)->nullable();
            $table->unsignedBigInteger('corrects_id')->nullable();
            $table->unsignedBigInteger('instrument_calibration_id')->nullable();
            $link($table, 'instrument_calibration_id', 'instrument_calibrations');
            $table->unsignedBigInteger('analysis_use_id')->nullable();
            $person($table, 'user_id', true);
            $table->string('request_key', 80)->nullable();
            $table->dateTime('created_at');
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'instrument_id', 'id']);
        });
        Schema::table('instrument_logs', fn (Blueprint $table) => $link($table, 'corrects_id', 'instrument_logs'));

        // ---- Methods ----
        Schema::table('analytical_methods', function (Blueprint $table) use ($person) {
            $table->string('kind', 12)->default('measurement')->comment('preparation or measurement');
            $table->string('publisher', 150)->nullable();
            $table->string('published', 40)->nullable()->comment('As the document says it, e.g. 1994 or August 2002');
            $table->json('fractions')->nullable()->comment('dissolved, total');
            $table->text('listed_analytes')->nullable()->comment('Everything the document lists, also what is no metal here');
            $table->text('scope_note')->nullable();
            $table->string('source_name', 255)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->date('checked_on')->nullable();
            $person($table, 'checked_by', true);
            $table->string('checked_by_name', 255)->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('analytical_methods')->restrictOnDelete();
            $table->unsignedInteger('row_version')->default(1)->comment('version is the revision of the document');
        });
        Schema::create('method_analytes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete()->comment('Empty: of a shared method');
            $table->foreignId('analytical_method_id')->constrained('analytical_methods')->restrictOnDelete();
            $table->foreignId('heavy_metal_id')->constrained('heavy_metals')->restrictOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->unique(['analytical_method_id', 'heavy_metal_id']);
            $table->index(['organization_id', 'heavy_metal_id']);
        });

        Schema::create('laboratory_methods', function (Blueprint $table) use ($inLaboratory, $person) {
            $inLaboratory($table);
            $table->foreignId('analytical_method_id')->nullable()->constrained('analytical_methods')->restrictOnDelete()->comment('Empty: an in-house method');
            $table->string('kind', 12)->default('measurement')->comment('preparation or measurement');
            $table->string('code', 50);
            $table->string('name');
            $person($table, 'created_by');
            $table->string('request_key', 80)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'laboratory_id', 'code']);
            $table->unique(['organization_id', 'request_key']);
        });
        Schema::create('laboratory_method_versions', function (Blueprint $table) use ($inLaboratory, $link, $person) {
            $inLaboratory($table);
            $table->unsignedBigInteger('laboratory_method_id');
            $link($table, 'laboratory_method_id', 'laboratory_methods');
            $table->unsignedSmallInteger('number');
            $table->string('state', 12)->default('draft')->comment('App\\Enums\\MethodVersionState');
            $table->string('technique', 100)->nullable();
            $table->string('sop_number', 100)->nullable();
            $table->text('changes')->nullable()->comment('From the published method');
            $table->json('metal_ids');
            $table->json('sample_types');
            $table->json('fractions')->nullable();
            $table->string('reason', 500)->nullable()->comment('Why there is a new version');
            $table->string('returned_reason', 500)->nullable();
            $person($table, 'created_by');
            $person($table, 'submitted_by', true);
            $table->dateTime('submitted_at')->nullable();
            $person($table, 'approved_by', true);
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('replaced_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('request_key', 80)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'laboratory_method_id', 'number'], 'method_versions_number');
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'laboratory_id', 'state'], 'laboratory_method_versions_state');
        });
        Schema::create('method_version_instruments', function (Blueprint $table) use ($owned, $link) {
            $owned($table);
            $table->unsignedBigInteger('laboratory_method_version_id');
            $link($table, 'laboratory_method_version_id', 'laboratory_method_versions');
            $table->unsignedBigInteger('instrument_id');
            $link($table, 'instrument_id', 'instruments');
            $table->unique(['organization_id', 'laboratory_method_version_id', 'instrument_id'], 'method_version_instruments_once');
        });
        Schema::create('method_performances', function (Blueprint $table) use ($owned, $link, $person) {
            $owned($table);
            $table->unsignedBigInteger('laboratory_method_version_id');
            $link($table, 'laboratory_method_version_id', 'laboratory_method_versions');
            $table->foreignId('heavy_metal_id')->constrained('heavy_metals')->restrictOnDelete();
            $table->string('sample_type', 20);
            $table->unsignedBigInteger('instrument_id')->nullable();
            $link($table, 'instrument_id', 'instruments');
            $table->string('unit', 10);
            $table->string('basis', 3)->nullable()->comment('dry or wet, of soil and sediment');
            foreach (['detection_limit', 'quantification_limit', 'range_min', 'range_max'] as $column) {
                $table->decimal($column, 20, 10)->nullable();
            }
            foreach (['recovery_percent', 'precision_percent', 'uncertainty_percent'] as $column) {
                $table->decimal($column, 8, 3)->nullable();
            }
            $table->date('determined_on')->nullable();
            $table->string('determined_how', 500)->nullable();
            $table->string('document', 255)->nullable()->comment('Title or number of the validation document');
            $person($table, 'entered_by');
            $table->timestamps();
            $table->index(['organization_id', 'laboratory_method_version_id', 'heavy_metal_id'], 'method_performances_metal');
        });

        // ---- Who may do what ----
        Schema::create('laboratory_authorizations', function (Blueprint $table) use ($inLaboratory, $link, $person) {
            $inLaboratory($table);
            $table->unsignedBigInteger('laboratory_member_id');
            $link($table, 'laboratory_member_id', 'laboratory_members');
            $table->unsignedBigInteger('laboratory_method_id');
            $link($table, 'laboratory_method_id', 'laboratory_methods');
            $table->unsignedBigInteger('instrument_id')->nullable()->comment('Empty: every instrument of the method');
            $link($table, 'instrument_id', 'instruments');
            $table->json('sample_types');
            $table->json('work')->comment('prepare, analyse, review, authorize');
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $person($table, 'approved_by');
            $table->string('evidence', 1000)->nullable();
            $table->dateTime('ended_at')->nullable();
            $person($table, 'ended_by', true);
            $table->string('end_reason', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('request_key', 80)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'laboratory_member_id', 'laboratory_method_id'], 'laboratory_authorizations_who');
        });
        Schema::create('calibration_permits', function (Blueprint $table) use ($inLaboratory, $link, $person) {
            $inLaboratory($table);
            $table->unsignedBigInteger('instrument_id');
            $link($table, 'instrument_id', 'instruments');
            $table->string('reason', 500);
            $table->date('was_due_on')->nullable();
            $person($table, 'granted_by');
            $table->unsignedBigInteger('open_instrument_id')->nullable()->comment('The same until it is used: one at a time');
            $table->dateTime('used_at')->nullable();
            $person($table, 'used_by', true);
            $table->string('request_key', 80)->nullable();
            $table->dateTime('created_at');
            $table->unique(['organization_id', 'open_instrument_id']);
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'instrument_id', 'id']);
        });
        Schema::table('analysis_uses', function (Blueprint $table) use ($link) {
            $table->unsignedBigInteger('instrument_id')->nullable();
            $link($table, 'instrument_id', 'instruments');
            $table->unsignedBigInteger('laboratory_method_version_id')->nullable()->comment('Stays, also when the method gets a new version');
            $link($table, 'laboratory_method_version_id', 'laboratory_method_versions');
            $table->unsignedBigInteger('laboratory_authorization_id')->nullable();
            $link($table, 'laboratory_authorization_id', 'laboratory_authorizations');
            $table->unsignedBigInteger('calibration_permit_id')->nullable()->comment('Used although the calibration was late');
            $link($table, 'calibration_permit_id', 'calibration_permits');
            $table->index(['organization_id', 'instrument_id', 'taken_at']);
        });
        Schema::table('instrument_logs', fn (Blueprint $table) => $link($table, 'analysis_use_id', 'analysis_uses'));

        // ---- Accreditation ----
        Schema::create('accreditation_bodies', function (Blueprint $table) use ($owned, $person) {
            $owned($table);
            $table->string('name');
            $table->string('short_name', 40)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('source_name')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->date('checked_on')->nullable();
            $person($table, 'checked_by', true);
            $person($table, 'created_by');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });
        Schema::create('accreditations', function (Blueprint $table) use ($inLaboratory, $link, $person) {
            $inLaboratory($table);
            $table->unsignedBigInteger('accreditation_body_id');
            $link($table, 'accreditation_body_id', 'accreditation_bodies');
            $table->string('standard', 100)->comment('e.g. ISO/IEC 17025:2017');
            $table->string('certificate_number', 100);
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('public_url', 500)->nullable();
            $table->string('marks', 255)->nullable()->comment('What the certificate shows, e.g. ILAC MRA');
            $table->string('note', 1000)->nullable();
            $person($table, 'created_by');
            $table->unsignedInteger('version')->default(1);
            $table->string('request_key', 80)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'laboratory_id', 'accreditation_body_id', 'certificate_number'], 'accreditations_certificate_once');
            $table->unique(['organization_id', 'request_key']);
        });
        Schema::create('accreditation_scope_lines', function (Blueprint $table) use ($owned, $link, $person) {
            $owned($table);
            $table->unsignedBigInteger('accreditation_id');
            $link($table, 'accreditation_id', 'accreditations');
            $table->foreignId('heavy_metal_id')->constrained('heavy_metals')->restrictOnDelete();
            $table->string('sample_type', 20);
            $table->foreignId('analytical_method_id')->nullable()->constrained('analytical_methods')->restrictOnDelete();
            $table->unsignedBigInteger('laboratory_method_id')->nullable()->comment('Of an in-house method');
            $link($table, 'laboratory_method_id', 'laboratory_methods');
            $table->string('wording', 1000)->nullable()->comment('Exactly as in the scope document');
            $table->string('range', 255)->nullable();
            $table->string('location', 255)->nullable();
            $table->date('from_on')->nullable()->comment('Empty: from the issue date');
            $table->date('until_on')->nullable()->comment('The last day; empty: until the certificate ends');
            $person($table, 'entered_by');
            $table->timestamps();
            $table->index(['organization_id', 'heavy_metal_id', 'sample_type'], 'accreditation_scope_lines_test');
        });
        Schema::create('accreditation_checks', function (Blueprint $table) use ($owned, $link, $person) {
            $owned($table);
            $table->unsignedBigInteger('accreditation_id');
            $link($table, 'accreditation_id', 'accreditations');
            $table->date('checked_on');
            $table->string('result', 12)->comment('valid, suspended, withdrawn or not_found');
            $table->date('effective_on')->comment('From when the body says so');
            $table->string('url', 500);
            $table->string('note', 1000)->nullable();
            $person($table, 'checked_by');
            $table->string('request_key', 80)->nullable();
            $table->dateTime('created_at');
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'accreditation_id', 'effective_on'], 'accreditation_checks_by_day');
        });

        // ---- Reports of the laboratory. The table "reports" is for research reports. ----
        Schema::create('laboratory_reports', function (Blueprint $table) use ($inLaboratory, $link, $person) {
            $inLaboratory($table);
            $table->unsignedBigInteger('project_id')->nullable();
            $link($table, 'project_id', 'projects');
            $table->string('number', 100);
            $table->string('state', 12)->default('draft')->comment('App\\Enums\\LaboratoryReportState');
            $table->string('customer')->nullable();
            $table->date('received_on')->nullable()->comment('When the laboratory got the samples');
            $table->date('analysed_from')->nullable();
            $table->date('analysed_until')->nullable();
            $table->date('issued_on')->nullable();
            $table->string('authorized_by', 150)->nullable()->comment('As printed on the report');
            $table->string('subcontracted', 1000)->nullable();
            $table->string('accreditation_statement', 1000)->nullable()->comment('As printed on the report');
            $table->json('metal_ids')->nullable();
            $table->json('method_version_ids')->nullable();
            $table->json('accreditation')->nullable()->comment('What was true on the day of the analysis; written once, when it is received');
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->string('scan_state', 12)->nullable();
            $person($table, 'uploaded_by', true);
            $table->dateTime('uploaded_at')->nullable();
            $person($table, 'created_by');
            $person($table, 'decided_by', true);
            $table->dateTime('decided_at')->nullable();
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->string('reason', 500)->nullable()->comment('Of the replacement, the question or the withdrawal');
            $table->unsignedInteger('version')->default(1);
            $table->string('request_key', 80)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'laboratory_id', 'number']);
            $table->unique(['organization_id', 'replaces_id']);
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'laboratory_id', 'state']);
            $table->index(['organization_id', 'project_id', 'state']);
        });
        Schema::table('laboratory_reports', fn (Blueprint $table) => $link($table, 'replaces_id', 'laboratory_reports'));
        Schema::create('laboratory_report_items', function (Blueprint $table) use ($owned, $link) {
            $owned($table);
            $table->unsignedBigInteger('laboratory_report_id');
            $link($table, 'laboratory_report_id', 'laboratory_reports');
            $table->unsignedBigInteger('sample_container_id');
            $link($table, 'sample_container_id', 'sample_containers');
            $table->unsignedBigInteger('sample_id');
            $link($table, 'sample_id', 'samples');
            $table->unsignedBigInteger('sample_transfer_id')->nullable()->comment('How it came to the laboratory; empty: it was not sent there');
            $link($table, 'sample_transfer_id', 'sample_transfers');
            $table->timestamps();
            $table->unique(['organization_id', 'laboratory_report_id', 'sample_container_id'], 'laboratory_report_items_once');
        });
        Schema::create('laboratory_report_checks', function (Blueprint $table) use ($owned, $link, $person) {
            $owned($table);
            $table->unsignedBigInteger('laboratory_report_id');
            $link($table, 'laboratory_report_id', 'laboratory_reports');
            $table->string('item', 30);
            $table->string('answer', 16)->comment('present, missing or not_applicable');
            $table->string('note', 500)->nullable();
            $person($table, 'user_id');
            $table->timestamps();
            $table->unique(['organization_id', 'laboratory_report_id', 'item'], 'laboratory_report_checks_once');
        });
        Schema::create('laboratory_report_messages', function (Blueprint $table) use ($owned, $link, $person) {
            $owned($table);
            $table->unsignedBigInteger('laboratory_report_id');
            $link($table, 'laboratory_report_id', 'laboratory_reports');
            $table->string('kind', 10)->comment('question or answer');
            $table->text('text');
            $person($table, 'user_id');
            $table->string('request_key', 80)->nullable();
            $table->dateTime('created_at');
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'laboratory_report_id', 'id'], 'laboratory_report_messages_order');
        });

        // ---- For all of them ----
        Schema::create('laboratory_state_changes', function (Blueprint $table) use ($inLaboratory, $person) {
            $inLaboratory($table);
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20);
            $table->string('reason', 500)->nullable();
            $person($table, 'user_id', true);
            $table->dateTime('created_at');
            $table->index(['organization_id', 'subject_type', 'subject_id', 'id'], 'laboratory_state_changes_subject');
        });
        Schema::create('laboratory_reminders', function (Blueprint $table) use ($inLaboratory) {
            $inLaboratory($table);
            $table->string('reminder_key', 120)->comment('The same reminder is sent once');
            $table->dateTime('created_at');
            $table->unique(['organization_id', 'reminder_key']);
        });

        Schema::table('tracking_codes', function (Blueprint $table) use ($link) {
            $table->unsignedBigInteger('project_id')->nullable()->comment('Empty: the label of an instrument')->change();
            $table->unsignedBigInteger('instrument_id')->nullable();
            $link($table, 'instrument_id', 'instruments');
            $table->unsignedBigInteger('active_instrument_id')->nullable()->comment('The same while the label is valid');
            $table->unique(['organization_id', 'active_instrument_id']);
        });
        Schema::table('attachments', function (Blueprint $table) {
            $table->string('purpose', 20)->nullable()->comment('Of a file of a laboratory: App\\Services\\Laboratory\\LaboratoryFiles');
            $table->string('scan_state', 12)->nullable()->comment('clean or not_scanned');
        });
    }

    private function stopOnDoubleSerialNumbers(): void
    {
        $double = DB::table('instruments')->whereNotNull('serial_number')->whereNotNull('manufacturer')->groupBy('laboratory_id', 'manufacturer', 'serial_number')->havingRaw('count(*) > 1')->get(['laboratory_id', 'manufacturer', 'serial_number']);
        $double->isEmpty() || throw new RuntimeException('These serial numbers are used twice in one laboratory. Nothing was changed. Correct them first: '.$double->map(fn ($r) => "{$r->manufacturer} {$r->serial_number} (laboratory {$r->laboratory_id})")->implode(', '));
    }

    public function down(): void
    {
        $unlink = function (string $table, array $columns) {
            Schema::table($table, function (Blueprint $t) use ($table, $columns) {
                foreach ($columns as $column) {
                    $full = "{$table}_{$column}_foreign";
                    DB::getDriverName() === 'sqlite' ? $t->dropForeign(['organization_id', $column]) : $t->dropForeign(strlen($full) <= 64 ? $full : substr($full, 0, 55).'_'.substr(md5($full), 0, 8));
                }
            });
        };
        Schema::table('attachments', fn (Blueprint $table) => $table->dropColumn(['purpose', 'scan_state']));
        DB::table('tracking_codes')->whereNotNull('instrument_id')->delete();
        $unlink('tracking_codes', ['instrument_id']);
        Schema::table('tracking_codes', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'active_instrument_id']);
            $table->dropColumn(['instrument_id', 'active_instrument_id']);
        });
        foreach (['laboratory_reminders', 'laboratory_state_changes', 'laboratory_report_messages', 'laboratory_report_checks', 'laboratory_report_items', 'laboratory_reports', 'accreditation_checks', 'accreditation_scope_lines', 'accreditations', 'accreditation_bodies', 'instrument_logs'] as $table) {
            Schema::dropIfExists($table);
        }
        $unlink('analysis_uses', ['instrument_id', 'laboratory_method_version_id', 'laboratory_authorization_id', 'calibration_permit_id']);
        Schema::table('analysis_uses', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'instrument_id', 'taken_at']);
            $table->dropColumn(['instrument_id', 'laboratory_method_version_id', 'laboratory_authorization_id', 'calibration_permit_id']);
        });
        foreach (['calibration_permits', 'laboratory_authorizations', 'method_performances', 'method_version_instruments', 'laboratory_method_versions', 'laboratory_methods', 'method_analytes', 'instrument_calibrations'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('analytical_methods', function (Blueprint $table) {
            $table->dropForeign(['checked_by']);
            $table->dropForeign(['replaced_by_id']);
            $table->dropColumn(['kind', 'publisher', 'published', 'fractions', 'listed_analytes', 'scope_note', 'source_name', 'source_url', 'checked_on', 'checked_by', 'checked_by_name', 'replaced_by_id', 'row_version']);
        });
        DB::table('instruments')->where('operational_status', 'in_use')->orWhere('operational_status', 'available')->update(['operational_status' => 'operational']);
        Schema::table('instruments', function (Blueprint $table) {
            $table->dropUnique('instruments_serial_once');
            $table->dropForeign(['responsible_id']);
            $table->dropColumn(['room', 'installed_on', 'responsible_id', 'no_serial_reason', 'calibration_interval_days', 'maintenance_interval_days', 'maintenance_date', 'next_maintenance_date', 'last_calibration_result', 'version']);
        });
        // Only open memberships of people with an account fit the old table.
        DB::table('laboratory_members')->whereNull('open_user_id')->delete();
        Schema::table('laboratory_members', function (Blueprint $table) {
            $table->unique(['organization_id', 'laboratory_id', 'user_id']);
            $table->dropIndex('laboratory_members_person');
            $table->dropUnique('laboratory_members_once');
            $table->dropForeign(['ended_by']);
            $table->dropColumn(['open_user_id', 'name', 'role', 'job_title', 'starts_on', 'ends_on', 'ended_at', 'ended_by', 'end_reason', 'email', 'phone', 'qualifications', 'version']);
        });
        DB::table('laboratories')->whereIn('status', ['suspended', 'draft'])->update(['status' => 'inactive']);
        Schema::table('laboratories', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropColumn(['name_bn', 'type', 'registration_number', 'latitude', 'longitude', 'website', 'timezone', 'opening_hours', 'logo_path', 'sample_types', 'delivery_instructions', 'contacts', 'state_reason', 'version', 'created_by']);
        });
    }
};
