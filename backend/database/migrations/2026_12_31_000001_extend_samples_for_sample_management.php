<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 14: a complete field record for each sample, with containers, readings, preservation
 * rules and a status history that is never changed.
 *
 * Existing samples keep their code, type and values. Old statuses get their new name, and the
 * first line of the history says what the status was. Container, preservation and temperature
 * are copied into the new tables; the old columns stay.
 */
return new class extends Migration
{
    /** old status => new status */
    private const STATUSES = ['in_transit' => 'sent_to_laboratory', 'analyzed' => 'completed', 'archived' => 'completed'];

    /** Statuses the version before did not have => the nearest one it had */
    private const BACK = [
        'sent_to_laboratory' => 'in_transit', 'completed' => 'analyzed', 'planned' => 'collected', 'stored' => 'collected',
        'lost' => 'archived', 'damaged' => 'archived', 'cancelled' => 'archived', 'disposed' => 'archived',
    ];

    private const INDEXES = [
        'samples_org_status_index' => ['organization_id', 'project_id', 'status'], 'samples_org_type_index' => ['organization_id', 'project_id', 'sample_type'],
        'samples_org_collected_index' => ['organization_id', 'project_id', 'collected_at'], 'samples_org_date_index' => ['organization_id', 'collection_date'],
        'samples_org_holding_index' => ['organization_id', 'holding_ends_at'], 'samples_org_field_code_index' => ['organization_id', 'project_id', 'field_code'],
    ];

    public function up(): void
    {
        Schema::table('samples', function (Blueprint $table) {
            $table->string('sample_code', 100)->change();
            $table->date('collection_date')->nullable()->comment('Local day at the place')->change();
            $table->time('collection_time')->nullable()->comment('Local time at the place')->change();
            $table->unsignedBigInteger('collected_by')->nullable()->change();

            $table->string('field_code', 50)->nullable()->comment('The number the team wrote on the bottle');
            $table->unsignedBigInteger('sampling_visit_id')->nullable();
            $table->unsignedBigInteger('sampling_plan_point_id')->nullable();
            $table->string('prepared_key', 60)->nullable()->comment('Visit and point: a planned sample is made only once');
            $table->string('collection_kind', 12)->default('grab')->comment('grab or composite');
            $table->unsignedSmallInteger('composite_count')->nullable();
            $table->json('composite_parts')->nullable()->comment('The sub-samples, in words');
            $table->string('qc_kind', 20)->default('normal')->comment('App\\Enums\\QcKind; only normal ones are environmental samples');
            $table->unsignedBigInteger('original_sample_id')->nullable()->comment('Of a field duplicate');
            $table->string('collection_method')->nullable();
            $table->date('planned_date')->nullable();
            $table->time('planned_time')->nullable();
            $table->dateTime('collected_at')->nullable()->comment('UTC; empty while the time is unknown');
            $table->string('collected_timezone', 64)->nullable()->comment('IANA zone of the place');
            $table->string('time_unknown_reason')->nullable();
            $table->dateTime('entered_at')->nullable()->comment('When the collection was written down here');
            $table->string('weather')->nullable();
            $table->json('team_member_ids')->nullable()->comment('Users who helped the collector');
            $table->json('type_details')->nullable()->comment('Fields of the sample type, see SampleType::fields()');
            $table->boolean('is_filtered')->nullable()->comment('Water: yes = dissolved metal, no = total metal');
            $table->string('filtered_where', 12)->nullable()->comment('field or laboratory');
            $table->decimal('filter_pore_um', 6, 3)->nullable();
            $table->string('depth_reference', 10)->nullable()->comment('App\\Enums\\DepthReference');
            $table->decimal('depth_bottom', 10, 3)->nullable()->comment('Like sample_depth (the top): as typed, in depth_unit');
            $table->decimal('depth_top_m', 10, 4)->nullable();
            $table->decimal('depth_bottom_m', 10, 4)->nullable();
            $table->decimal('latitude', 10, 7)->nullable()->comment('Where it was really taken');
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('gps_accuracy', 8, 2)->nullable()->comment('Metres');
            $table->unsignedInteger('site_distance_m')->nullable();
            $table->dateTime('holding_ends_at')->nullable()->comment('The first holding time to end; worked out from preservation_rules');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('request_key', 64)->nullable()->comment('Saving twice makes one sample');
            $table->string('import_key', 64)->nullable()->comment('Row of a file; imported only once');
            $table->unsignedInteger('version')->default(1)->comment('Goes up with every change; an older one is refused');

            $table->foreign(['organization_id', 'sampling_visit_id'], 'samples_visit_foreign')->references(['organization_id', 'id'])->on('sampling_visits')->restrictOnDelete();
            $table->foreign(['organization_id', 'sampling_plan_point_id'], 'samples_plan_point_foreign')->references(['organization_id', 'id'])->on('sampling_plan_points')->restrictOnDelete();
            $table->foreign(['organization_id', 'original_sample_id'], 'samples_original_foreign')->references(['organization_id', 'id'])->on('samples')->restrictOnDelete();
            $table->unique(['organization_id', 'prepared_key'], 'samples_prepared_unique');
            $table->unique(['organization_id', 'request_key'], 'samples_request_unique');
            $table->unique(['organization_id', 'project_id', 'import_key'], 'samples_import_unique');
            foreach (self::INDEXES as $name => $columns) {
                $table->index($columns, $name);
            }
        });

        $inOrganization = function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
        };
        $ofSample = function (Blueprint $table) use ($inOrganization) {
            $inOrganization($table);
            $table->unsignedBigInteger('sample_id');
            $table->foreign(['organization_id', 'sample_id'])->references(['organization_id', 'id'])->on('samples')->restrictOnDelete();
        };

        Schema::create('sample_counters', function (Blueprint $table) use ($inOrganization) {
            $inOrganization($table);
            $table->string('scope', 120)->comment('The ID with {number} left open, e.g. MI-2026-001-SW-{number}');
            $table->unsignedBigInteger('last_number')->default(0)->comment('Only goes up, so an ID is never given twice');
            $table->timestamps();

            $table->unique(['organization_id', 'scope']);
        });

        Schema::create('sample_status_changes', function (Blueprint $table) use ($ofSample) {
            $ofSample($table);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at');

            $table->index(['organization_id', 'sample_id', 'id']);
        });

        Schema::create('sample_containers', function (Blueprint $table) use ($ofSample) {
            $ofSample($table);
            $table->unsignedSmallInteger('number')->comment('1, 2, 3 … within the sample');
            $table->string('type', 30)->comment('App\\Support\\Samples\\SampleLists::CONTAINERS');
            $table->decimal('amount', 12, 3)->nullable();
            $table->string('unit', 5)->nullable()->comment('mL, L, g or kg');
            $table->string('purpose')->nullable();
            $table->string('condition', 20)->nullable();
            $table->string('storage_place')->nullable();
            $table->string('preservation_method', 20)->nullable();
            $table->string('preservation_chemical', 100)->nullable();
            $table->string('preservation_amount', 50)->nullable()->comment('As it was written, with its unit');
            $table->decimal('preservation_ph', 4, 2)->nullable()->comment('Checked after preservation');
            $table->decimal('storage_temperature', 5, 2)->nullable()->comment('Degrees Celsius');
            $table->dateTime('preserved_at')->nullable();
            $table->foreignId('preserved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('exception_reason', 500)->nullable()->comment('Why it does not follow a preservation rule');
            $table->timestamps();

            // STEP 15 links a QR code to a container with this key.
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'sample_id', 'number']);
        });

        Schema::create('sample_readings', function (Blueprint $table) use ($ofSample) {
            $ofSample($table);
            $table->string('parameter', 20)->comment('App\\Enums\\FieldReading');
            $table->decimal('value', 12, 4);
            $table->string('unit', 10);
            $table->string('instrument', 100)->nullable();
            $table->dateTime('measured_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'sample_id', 'parameter']);
        });

        Schema::create('preservation_rules', function (Blueprint $table) use ($inOrganization) {
            $inOrganization($table);
            $table->uuid('series')->comment('The same for all versions of one rule');
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_active')->default(true)->comment('Only the newest version can be');
            $table->string('sample_type', 30);
            $table->foreignId('heavy_metal_id')->nullable()->constrained('heavy_metals')->restrictOnDelete()->comment('Empty: every metal');
            $table->json('containers')->nullable();
            $table->string('preservation_method', 20)->nullable();
            $table->string('preservation_chemical', 100)->nullable();
            $table->decimal('max_ph', 4, 2)->nullable();
            $table->decimal('max_temperature', 5, 2)->nullable();
            $table->unsignedInteger('holding_hours')->nullable();
            $table->string('source', 500);
            $table->string('source_url', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'series', 'version']);
            $table->index(['organization_id', 'is_active', 'sample_type']);
        });

        Schema::create('sample_imports', function (Blueprint $table) use ($inOrganization) {
            $inOrganization($table);
            $table->unsignedBigInteger('project_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('file_path')->nullable()->comment('Private; removed when the import ends');
            $table->string('original_name');
            $table->json('settings')->comment('{columns, timezone}');
            $table->string('status', 12)->default('queued')->comment('queued, running, completed, cancelled or failed');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('processed')->default(0);
            $table->unsignedInteger('imported')->default(0);
            $table->unsignedInteger('existing')->default(0)->comment('Rows that were imported before');
            $table->unsignedInteger('refused')->default(0);
            $table->json('problems')->nullable()->comment('The first ones: [{row, column, message}]');
            $table->timestamps();

            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->index(['organization_id', 'project_id', 'status']);
        });

        Schema::create('saved_filters', function (Blueprint $table) use ($inOrganization) {
            $inOrganization($table);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('list', 30);
            $table->string('name', 60);
            $table->string('query', 1000)->comment('The part of the address after the question mark');
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'list', 'name']);
        });

        Schema::table('measurements', function (Blueprint $table) {
            $table->dateTime('needs_review_since')->nullable()->comment('The field record of the sample was corrected after this result');
            $table->string('needs_review_reason', 500)->nullable();
        });

        $this->convertSamples();
    }

    private function convertSamples(): void
    {
        DB::table('samples')->orderBy('id')->chunkById(500, function ($samples) {
            foreach ($samples as $s) {
                $same = ['organization_id' => $s->organization_id, 'sample_id' => $s->id];
                $status = self::STATUSES[$s->status] ?? $s->status;
                DB::table('sample_status_changes')->insert([...$same, 'to_status' => $status, 'user_id' => $s->collected_by, 'created_at' => $s->created_at ?? now(),
                    'reason' => $status === $s->status ? null : 'The status was "'.str_replace('_', ' ', $s->status).'" before the sample workflow was extended.']);

                if ($s->container_type !== null || $s->preservation_method !== null || $s->sample_quantity !== null) {
                    DB::table('sample_containers')->insert([...$same, 'number' => 1, 'type' => 'other', 'purpose' => $s->container_type, 'amount' => $s->sample_quantity, 'unit' => $s->quantity_unit,
                        'preservation_method' => $s->preservation_method === null ? null : 'other', 'preservation_chemical' => $s->preservation_method === null ? null : mb_substr($s->preservation_method, 0, 100),
                        'created_at' => $s->created_at, 'updated_at' => $s->created_at]);
                }
                if ($s->sample_temperature !== null) {
                    DB::table('sample_readings')->insert([...$same, 'parameter' => 'temperature', 'value' => $s->sample_temperature, 'unit' => '°C', 'created_at' => $s->created_at, 'updated_at' => $s->created_at]);
                }
                $depth = $s->sample_depth === null ? null : (float) $s->sample_depth / ($s->depth_unit === 'cm' ? 100 : 1);
                DB::table('samples')->where('id', $s->id)->update(['status' => $status, 'depth_top_m' => $depth, 'created_by' => $s->collected_by, 'entered_at' => $s->created_at]);
            }
        });
    }

    public function down(): void
    {
        foreach (self::BACK as $new => $old) {
            DB::table('samples')->where('status', $new)->update(['status' => $old]);
        }
        // The version before needs a day and a person for every sample.
        DB::table('samples')->whereNull('collection_date')->update(['collection_date' => DB::raw('coalesce(planned_date, date(created_at))')]);
        DB::table('samples')->whereNull('collected_by')->update(['collected_by' => DB::raw('created_by')]);

        Schema::table('measurements', fn (Blueprint $table) => $table->dropColumn(['needs_review_since', 'needs_review_reason']));
        foreach (['saved_filters', 'sample_imports', 'preservation_rules', 'sample_readings', 'sample_containers', 'sample_status_changes', 'sample_counters'] as $table) {
            Schema::dropIfExists($table);
        }

        $sqlite = DB::getDriverName() === 'sqlite';
        Schema::table('samples', function (Blueprint $table) use ($sqlite) {
            foreach (['samples_visit_foreign' => 'sampling_visit_id', 'samples_plan_point_foreign' => 'sampling_plan_point_id', 'samples_original_foreign' => 'original_sample_id'] as $name => $column) {
                $table->dropForeign($sqlite ? ['organization_id', $column] : $name);
            }
            $table->dropForeign(['created_by']);
        });
        Schema::table('samples', function (Blueprint $table) {
            foreach (['samples_prepared_unique', 'samples_request_unique', 'samples_import_unique'] as $name) {
                $table->dropUnique($name);
            }
            foreach (array_keys(self::INDEXES) as $name) {
                $table->dropIndex($name);
            }
        });
        Schema::table('samples', function (Blueprint $table) {
            $table->dropColumn([
                'field_code', 'sampling_visit_id', 'sampling_plan_point_id', 'prepared_key', 'collection_kind', 'composite_count', 'composite_parts', 'qc_kind', 'original_sample_id',
                'collection_method', 'planned_date', 'planned_time', 'collected_at', 'collected_timezone', 'time_unknown_reason', 'entered_at', 'weather', 'team_member_ids', 'type_details',
                'is_filtered', 'filtered_where', 'filter_pore_um', 'depth_reference', 'depth_bottom', 'depth_top_m', 'depth_bottom_m', 'latitude', 'longitude', 'gps_accuracy',
                'site_distance_m', 'holding_ends_at', 'created_by', 'request_key', 'import_key', 'version',
            ]);
            $table->date('collection_date')->nullable(false)->change();
            $table->unsignedBigInteger('collected_by')->nullable(false)->change();
        });
    }
};
