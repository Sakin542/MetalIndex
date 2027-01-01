<?php

use App\Support\Custody\CustodyChain;
use App\Support\Custody\CustodyRules;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 17: transfers with many containers, laboratory receipt, storage, analysis use, disposal
 * and a custody history that can be checked. See CUSTODY.md.
 *
 * Nothing is removed. Old transfers keep their row and their sample; old custody events get a
 * number and a fingerprint, their content stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        $owned = function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unique(['organization_id', 'id']);
        };
        $link = function (Blueprint $table, string $column, string $on, ?string $name = null) {
            $table->foreign(['organization_id', $column], $name)->references(['organization_id', 'id'])->on($on)->restrictOnDelete();
        };
        $inProject = function (Blueprint $table) use ($owned, $link) {
            $owned($table);
            $table->unsignedBigInteger('project_id');
            $link($table, 'project_id', 'projects');
        };

        Schema::table('laboratories', function (Blueprint $table) {
            $table->decimal('temperature_min', 5, 2)->nullable()->comment('Accepted on arrival, degrees Celsius; empty: the range of the organization');
            $table->decimal('temperature_max', 5, 2)->nullable();
            $table->string('sample_number_format', 40)->nullable()->comment('Empty: typed by hand');
        });

        Schema::create('laboratory_members', function (Blueprint $table) use ($owned, $link) {
            $owned($table);
            $table->unsignedBigInteger('laboratory_id');
            $link($table, 'laboratory_id', 'laboratories');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'laboratory_id', 'user_id']);
            $table->index(['organization_id', 'user_id']);
        });

        Schema::create('storage_places', function (Blueprint $table) use ($owned, $link) {
            $owned($table);
            $table->unsignedBigInteger('laboratory_id')->nullable()->comment('Empty: a place of the organization');
            $link($table, 'laboratory_id', 'laboratories');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('kind', 12)->comment('App\\Enums\\StorageKind');
            $table->string('code', 40);
            $table->string('name', 100);
            $table->string('path', 500)->comment('Names from the building down; written again when one of them changes');
            $table->foreignId('responsible_id')->constrained('users')->restrictOnDelete()->comment('Answers for what is stored here');
            $table->unsignedInteger('capacity')->nullable()->comment('Containers');
            $table->decimal('temperature_min', 5, 2)->nullable()->comment('Degrees Celsius; empty: no range is set');
            $table->decimal('temperature_max', 5, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'laboratory_id', 'is_active']);
        });
        Schema::table('storage_places', fn (Blueprint $table) => $link($table, 'parent_id', 'storage_places'));

        // A transfer has many containers now. The old columns stay: transferred_by is the sender, received_by who received it.
        Schema::table('sample_transfers', function (Blueprint $table) use ($link) {
            $table->unsignedBigInteger('sample_id')->nullable()->comment('Only of a transfer from before STEP 17')->change();
            $table->dateTime('transfer_date')->nullable()->comment('Only of a transfer from before STEP 17')->change();
            $table->string('to_location')->nullable()->change();
            $table->unsignedBigInteger('project_id')->nullable();
            $link($table, 'project_id', 'projects');
            $table->string('number', 30)->nullable()->comment('Given by the server, never used again; empty: from before STEP 17');
            $table->string('type', 20)->nullable()->comment('App\\Enums\\TransferType');
            $table->string('state', 20)->nullable()->comment('App\\Enums\\TransferState');
            $table->foreignId('to_user_id')->nullable()->constrained('users')->restrictOnDelete()->comment('Who should accept it');
            $table->unsignedBigInteger('to_laboratory_id')->nullable();
            $link($table, 'to_laboratory_id', 'laboratories');
            $table->unsignedBigInteger('from_laboratory_id')->nullable();
            $link($table, 'from_laboratory_id', 'laboratories');
            $table->unsignedBigInteger('to_storage_place_id')->nullable();
            $link($table, 'to_storage_place_id', 'storage_places');
            $table->string('outside_name', 150)->nullable()->comment('Receiver without an account, not verified by login');
            $table->string('outside_organization', 200)->nullable();
            $table->string('outside_proof', 500)->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('stop_reason', 500)->nullable()->comment('Why it was refused or cancelled');
            $table->dateTime('planned_departure_at')->nullable();
            $table->dateTime('planned_arrival_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('picked_up_at')->nullable();
            $table->dateTime('completed_at')->nullable()->comment('Nothing is open any more');
            $table->string('transport_method', 100)->nullable();
            $table->string('carrier_name', 150)->nullable();
            $table->string('carrier_person', 150)->nullable();
            $table->string('carrier_proof', 500)->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->string('cooler', 60)->nullable();
            $table->string('cooling_method', 100)->nullable();
            $table->decimal('departure_temperature', 5, 2)->nullable();
            $table->json('metal_ids')->nullable()->comment('Requested analyses: IDs of heavy_metals');
            $table->text('notes')->nullable();
            $table->string('warning_reason', 500)->nullable()->comment('Why it was sent with warnings');
            $table->json('warnings')->nullable();
            $table->string('request_key', 80)->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('late_told_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'number']);
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'project_id', 'state']);
            $table->index(['organization_id', 'to_laboratory_id', 'state']);
            $table->index(['organization_id', 'from_laboratory_id', 'state']);
            $table->index(['organization_id', 'to_user_id', 'state']);
            $table->index(['state', 'sent_at']);
        });
        DB::table('sample_transfers')->whereNull('project_id')->update(['project_id' => DB::raw('(SELECT project_id FROM samples WHERE samples.id = sample_transfers.sample_id)')]);

        Schema::table('sample_containers', function (Blueprint $table) use ($link) {
            $table->unsignedBigInteger('parent_id')->nullable()->comment('Of a sub-sample');
            $link($table, 'parent_id', 'sample_containers');
            $table->string('sub_kind', 12)->nullable()->comment('aliquot, digest or other');
            // Worked out from custody_events, like holder_id. One holder: a person, a place or somebody outside.
            $table->string('custody_state', 12)->nullable()->comment('App\\Enums\\CustodyState; empty: no custody event yet');
            $table->unsignedBigInteger('storage_place_id')->nullable();
            $link($table, 'storage_place_id', 'storage_places');
            $table->string('outside_holder', 200)->nullable()->comment('Carrier or laboratory without an account');
            $table->unsignedBigInteger('laboratory_id')->nullable()->comment('The laboratory that has it now');
            $link($table, 'laboratory_id', 'laboratories');
            $table->boolean('was_sent')->default(false)->comment('A laboratory had it before');
            $table->unsignedBigInteger('open_transfer_id')->nullable();
            $link($table, 'open_transfer_id', 'sample_transfers');
            $table->decimal('amount_left', 16, 6)->nullable()->comment('In the unit of the container; empty: nothing was used yet');
            $table->boolean('on_hold')->default(false);
            $table->string('hold_reason', 500)->nullable();
            $table->unsignedInteger('custody_sequence')->default(0);
            $table->char('custody_fingerprint', 64)->nullable()->comment('Of its newest custody event');
            $table->index(['organization_id', 'storage_place_id']);
            $table->index(['organization_id', 'custody_state']);
            $table->index(['organization_id', 'open_transfer_id']);
            $table->index(['organization_id', 'laboratory_id']);
        });

        Schema::create('sample_transfer_items', function (Blueprint $table) use ($owned, $link) {
            $owned($table);
            $table->unsignedBigInteger('sample_transfer_id');
            $link($table, 'sample_transfer_id', 'sample_transfers', 'transfer_items_transfer_foreign');
            $table->unsignedBigInteger('sample_container_id');
            $link($table, 'sample_container_id', 'sample_containers', 'transfer_items_container_foreign');
            $table->unsignedBigInteger('open_container_id')->nullable()->comment('The same while the transfer is open: a container is in one');
            $table->string('cooler', 60)->nullable();
            $table->string('result', 12)->nullable()->comment('App\\Enums\\ItemResult; empty: nobody decided yet');
            $table->foreignId('counted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('counted_at')->nullable();
            // What the laboratory looked at.
            $table->string('condition', 20)->nullable();
            $table->string('seal_state', 12)->nullable()->comment('intact, broken, missing, different or none');
            $table->boolean('label_readable')->nullable();
            $table->boolean('amount_enough')->nullable();
            $table->boolean('container_correct')->nullable();
            $table->boolean('preservation_ok')->nullable();
            $table->decimal('ph', 4, 2)->nullable();
            $table->decimal('arrival_temperature', 5, 2)->nullable();
            $table->string('thermometer', 60)->nullable();
            $table->boolean('temperature_ok')->nullable()->comment('Empty: no range was set');
            $table->integer('holding_minutes_left')->nullable()->comment('Empty: no holding time is set');
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('laboratory_id')->nullable();
            $link($table, 'laboratory_id', 'laboratories');
            $table->string('laboratory_number', 60)->nullable()->comment('Of the laboratory; never the MetalIndex sample ID');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'sample_transfer_id', 'sample_container_id'], 'transfer_items_once');
            $table->unique(['organization_id', 'open_container_id'], 'transfer_items_open_once');
            $table->unique(['organization_id', 'laboratory_id', 'laboratory_number'], 'transfer_items_laboratory_number');
            $table->index(['organization_id', 'sample_container_id', 'id'], 'transfer_items_container');
        });

        Schema::table('custody_events', function (Blueprint $table) use ($link) {
            $table->foreignId('to_user_id')->nullable()->constrained('users')->restrictOnDelete()->comment('Who has it afterwards');
            $table->unsignedBigInteger('from_storage_place_id')->nullable();
            $link($table, 'from_storage_place_id', 'storage_places');
            $table->unsignedBigInteger('storage_place_id')->nullable()->comment('Where it is stored afterwards');
            $link($table, 'storage_place_id', 'storage_places');
            $table->string('from_outside', 200)->nullable();
            $table->string('outside_holder', 200)->nullable()->comment('Without an account: not verified by login');
            $table->unsignedBigInteger('laboratory_id')->nullable();
            $link($table, 'laboratory_id', 'laboratories');
            $table->unsignedBigInteger('sample_transfer_id')->nullable();
            $link($table, 'sample_transfer_id', 'sample_transfers');
            $table->string('seal_number', 60)->nullable();
            $table->string('source', 12)->nullable()->comment('collection, existing or status; empty: written down here');
            $table->char('photo_sha256', 64)->nullable();
            $table->unsignedInteger('sequence')->nullable()->comment('Of its container, without a gap');
            $table->char('previous_fingerprint', 64)->nullable();
            $table->char('fingerprint', 64)->nullable()->comment('SHA-256, see CUSTODY.md');
            $table->unique(['organization_id', 'sample_container_id', 'sequence'], 'custody_events_sequence');
            $table->index(['organization_id', 'sample_transfer_id']);
        });

        Schema::create('custody_seals', function (Blueprint $table) use ($owned, $link) {
            $owned($table);
            $table->string('number', 60);
            $table->unsignedBigInteger('sample_container_id')->nullable();
            $link($table, 'sample_container_id', 'sample_containers');
            $table->unsignedBigInteger('sample_transfer_id')->nullable()->comment('On a cooler of this transfer');
            $link($table, 'sample_transfer_id', 'sample_transfers');
            $table->foreignId('applied_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('applied_at');
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'sample_container_id', 'id']);
        });

        Schema::create('temperature_entries', function (Blueprint $table) use ($owned, $link) {
            $owned($table);
            $table->unsignedBigInteger('storage_place_id')->nullable();
            $link($table, 'storage_place_id', 'storage_places');
            $table->unsignedBigInteger('sample_transfer_id')->nullable();
            $link($table, 'sample_transfer_id', 'sample_transfers');
            $table->string('cooler', 60)->nullable();
            $table->decimal('value', 5, 2)->comment('Degrees Celsius, typed by hand');
            $table->string('thermometer', 60);
            $table->dateTime('measured_at');
            $table->decimal('range_min', 5, 2)->nullable()->comment('The range at that moment');
            $table->decimal('range_max', 5, 2)->nullable();
            $table->boolean('is_outside')->nullable()->comment('Empty: no range was set');
            $table->string('note', 500)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('request_key', 80)->nullable();
            $table->dateTime('created_at');
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'storage_place_id', 'measured_at'], 'temperature_entries_place');
            $table->index(['organization_id', 'sample_transfer_id']);
        });

        Schema::create('analysis_uses', function (Blueprint $table) use ($inProject, $link) {
            $inProject($table);
            $table->unsignedBigInteger('sample_container_id');
            $link($table, 'sample_container_id', 'sample_containers');
            $table->unsignedBigInteger('laboratory_id')->nullable();
            $link($table, 'laboratory_id', 'laboratories');
            $table->unsignedBigInteger('open_container_id')->nullable()->comment('The same until it is returned or used up');
            $table->foreignId('taken_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('taken_at');
            $table->json('metal_ids');
            $table->string('reason', 500)->nullable()->comment('Why although the holding time is over or not set');
            $table->decimal('amount_used', 16, 6)->nullable()->comment('In the unit of the container');
            $table->decimal('amount_left', 16, 6)->nullable();
            $table->string('unit', 10)->nullable();
            $table->string('outcome', 10)->nullable()->comment('returned or used_up');
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('ended_at')->nullable();
            $table->string('request_key', 80)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'open_container_id']);
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'sample_container_id', 'id']);
        });

        Schema::create('disposals', function (Blueprint $table) use ($inProject, $link) {
            $inProject($table);
            $table->unsignedBigInteger('sample_container_id');
            $link($table, 'sample_container_id', 'sample_containers');
            $table->unsignedBigInteger('open_container_id')->nullable()->comment('The same until it is refused or done');
            $table->string('state', 10)->comment('requested, approved, refused or done');
            $table->string('reason', 500);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete()->comment('Never who requested it');
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->string('method', 200)->nullable();
            $table->foreignId('disposed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('disposed_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('request_key', 80)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['organization_id', 'open_container_id']);
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'project_id', 'state']);
        });

        Schema::create('custody_problems', function (Blueprint $table) use ($inProject, $link) {
            $inProject($table);
            $table->unsignedBigInteger('sample_id')->nullable();
            $link($table, 'sample_id', 'samples');
            $table->unsignedBigInteger('sample_container_id')->nullable();
            $link($table, 'sample_container_id', 'sample_containers');
            $table->unsignedBigInteger('sample_transfer_id')->nullable();
            $link($table, 'sample_transfer_id', 'sample_transfers');
            $table->string('kind', 24)->comment('App\\Enums\\CustodyProblemKind');
            $table->string('detail', 500);
            $table->string('found_key', 100)->comment('The same problem is written down once');
            $table->string('state', 10)->default('open')->comment('open or explained');
            $table->foreignId('explained_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('explained_at')->nullable();
            $table->string('explanation', 1000)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['organization_id', 'found_key']);
            $table->index(['organization_id', 'project_id', 'state']);
            $table->index(['organization_id', 'sample_id', 'state']);
            $table->index(['organization_id', 'sample_transfer_id']);
        });

        Schema::create('custody_exports', function (Blueprint $table) use ($inProject, $link) {
            $inProject($table);
            $table->unsignedBigInteger('sample_id')->nullable();
            $link($table, 'sample_id', 'samples');
            $table->unsignedBigInteger('sample_transfer_id')->nullable();
            $link($table, 'sample_transfer_id', 'sample_transfers');
            $table->string('status', 10)->default('queued')->comment('queued, running, completed or failed');
            $table->string('file_path')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('request_key', 80)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'request_key']);
        });

        // The same signatures as in the field, now also under a transfer.
        Schema::table('field_signatures', function (Blueprint $table) use ($link) {
            $table->unsignedBigInteger('sampling_visit_id')->nullable()->change();
            $table->unsignedInteger('revision')->nullable()->comment('field_revision of the visit, or version of the transfer')->change();
            $table->unsignedBigInteger('sample_transfer_id')->nullable();
            $link($table, 'sample_transfer_id', 'sample_transfers');
            $table->index(['organization_id', 'sample_transfer_id']);
        });

        // A list for a storage place has no project: a fridge holds samples of several.
        Schema::table('check_lists', function (Blueprint $table) use ($link) {
            $table->unsignedBigInteger('project_id')->nullable()->change();
            $table->unsignedBigInteger('storage_place_id')->nullable();
            $link($table, 'storage_place_id', 'storage_places');
            $table->index(['organization_id', 'storage_place_id', 'status']);
        });

        DB::transaction($this->number(...));
    }

    /** Numbers and fingerprints for the entries that are there, and the state of their containers. */
    private function number(): void
    {
        DB::table('sample_containers')->whereNotNull('last_event_id')->orderBy('id')->each(function (object $container) {
            $previous = null;
            $sequence = 0;
            $events = DB::table('custody_events')->where('sample_container_id', $container->id)->orderBy('id')->get()->map(fn (object $e) => (array) $e)->all();
            foreach ($events as &$event) {
                $event = [...$event, 'sequence' => ++$sequence, 'previous_fingerprint' => $previous];
                $previous = CustodyChain::fingerprint($event);
                DB::table('custody_events')->where('id', $event['id'])->update(['sequence' => $sequence, 'previous_fingerprint' => $event['previous_fingerprint'], 'fingerprint' => $previous]);
            }
            unset($event);
            DB::table('sample_containers')->where('id', $container->id)->update([...CustodyRules::replay($events), 'custody_sequence' => $sequence, 'custody_fingerprint' => $previous]);
        });
    }

    public function down(): void
    {
        Schema::table('check_lists', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'storage_place_id']);
            $table->dropIndex(['organization_id', 'storage_place_id', 'status']);
            $table->dropColumn('storage_place_id');
        });
        Schema::table('field_signatures', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'sample_transfer_id']);
            $table->dropIndex(['organization_id', 'sample_transfer_id']);
            $table->dropColumn('sample_transfer_id');
        });
        foreach (['custody_exports', 'custody_problems', 'disposals', 'analysis_uses', 'temperature_entries', 'custody_seals', 'sample_transfer_items'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('custody_events', function (Blueprint $table) {
            foreach (['from_storage_place_id', 'storage_place_id', 'laboratory_id', 'sample_transfer_id'] as $column) {
                $table->dropForeign(['organization_id', $column]);
            }
            $table->dropForeign(['to_user_id']);
            $table->dropUnique('custody_events_sequence');
            $table->dropIndex(['organization_id', 'sample_transfer_id']);
            $table->dropColumn(['to_user_id', 'from_storage_place_id', 'storage_place_id', 'from_outside', 'outside_holder', 'laboratory_id', 'sample_transfer_id', 'seal_number', 'source', 'photo_sha256', 'sequence', 'previous_fingerprint', 'fingerprint']);
        });
        Schema::table('sample_containers', function (Blueprint $table) {
            foreach (['parent_id', 'storage_place_id', 'laboratory_id', 'open_transfer_id'] as $column) {
                $table->dropForeign(['organization_id', $column]);
            }
            foreach (['storage_place_id', 'custody_state', 'open_transfer_id', 'laboratory_id'] as $column) {
                $table->dropIndex(['organization_id', $column]);
            }
            $table->dropColumn(['parent_id', 'sub_kind', 'custody_state', 'storage_place_id', 'outside_holder', 'laboratory_id', 'was_sent', 'open_transfer_id', 'amount_left', 'on_hold', 'hold_reason', 'custody_sequence', 'custody_fingerprint']);
        });
        Schema::table('sample_transfers', function (Blueprint $table) {
            foreach (['project_id', 'to_laboratory_id', 'from_laboratory_id', 'to_storage_place_id'] as $column) {
                $table->dropForeign(['organization_id', $column]);
            }
            $table->dropForeign(['to_user_id']);
            foreach (['id', 'number', 'request_key'] as $column) {
                $table->dropUnique(['organization_id', $column]);
            }
            foreach (['project_id', 'to_laboratory_id', 'from_laboratory_id', 'to_user_id'] as $column) {
                $table->dropIndex(['organization_id', $column, 'state']);
            }
            $table->dropIndex(['state', 'sent_at']);
            $table->dropColumn([
                'project_id', 'number', 'type', 'state', 'to_user_id', 'to_laboratory_id', 'from_laboratory_id', 'to_storage_place_id', 'outside_name', 'outside_organization', 'outside_proof', 'reason', 'stop_reason',
                'planned_departure_at', 'planned_arrival_at', 'sent_at', 'picked_up_at', 'completed_at', 'transport_method', 'carrier_name', 'carrier_person', 'carrier_proof', 'tracking_number', 'cooler', 'cooling_method',
                'departure_temperature', 'metal_ids', 'notes', 'warning_reason', 'warnings', 'request_key', 'reminded_at', 'late_told_at', 'version',
            ]);
        });
        Schema::dropIfExists('storage_places');
        Schema::dropIfExists('laboratory_members');
        Schema::table('laboratories', fn (Blueprint $table) => $table->dropColumn(['temperature_min', 'temperature_max', 'sample_number_format']));
    }
};
