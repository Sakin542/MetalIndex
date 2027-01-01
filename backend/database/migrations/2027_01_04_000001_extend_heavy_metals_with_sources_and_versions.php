<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 18: one list of metals for everybody, metals of one organization beside it, and for
 * every scientific value its source and its history. See METALS.md.
 *
 * Nothing is removed and no ID changes. What a metal says today becomes its version 1, and
 * every result that exists already keeps that version.
 */
return new class extends Migration
{
    private const UNIQUE = ['symbol', 'name', 'atomic_number', 'cas_number'];

    public function up(): void
    {
        Schema::table('heavy_metals', function (Blueprint $table) {
            $table->unsignedBigInteger('organization_id')->nullable()->comment('Empty: a standard metal, shared with everybody');
            $table->unsignedBigInteger('parent_id')->nullable()->comment('Set for a form of a metal, e.g. chromium VI');
            $table->string('name_bn', 100)->nullable()->comment('Bangla name');
            $table->string('cas_number', 12)->nullable();
            $table->string('type', 12)->default('metal')->comment('App\\Enums\\MetalType');
            $table->string('state', 12)->default('active')->comment('App\\Enums\\MetalState');
            $table->json('default_units')->nullable()->comment('{sample type: {unit, basis}}');
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable()->comment('Who changed it last; somebody else has to verify it');
            $table->unsignedInteger('version')->default(1);
            $table->softDeletes();
        });
        Schema::table('heavy_metals', function (Blueprint $table) {
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('parent_id')->references('id')->on('heavy_metals')->restrictOnDelete();
            foreach (['verified_by', 'created_by', 'updated_by'] as $person) {
                $table->foreign($person)->references('id')->on('users')->restrictOnDelete();
            }
            $table->index(['organization_id', 'state']);
        });
        // MySQL allows any number of NULLs in a unique index, so the standard metals count as organization 0.
        // An archived or deleted metal of an organization gives its symbol free: NULL.
        Schema::table('heavy_metals', fn (Blueprint $table) => $table->unsignedBigInteger('organization_scope')->nullable()
            ->virtualAs("case when deleted_at is not null or (organization_id is not null and state = 'archived') then null else coalesce(organization_id, 0) end"));
        foreach (self::UNIQUE as $column) {
            Schema::table('heavy_metals', fn (Blueprint $table) => $table->unique(['organization_scope', $column], "heavy_metals_scope_{$column}_unique"));
        }
        foreach (['symbol', 'name', 'atomic_number'] as $column) {
            Schema::table('heavy_metals', fn (Blueprint $table) => $table->dropUnique("heavy_metals_{$column}_unique"));
        }

        Schema::create('metal_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->foreignId('heavy_metal_id')->constrained('heavy_metals')->restrictOnDelete();
            $table->string('field', 20)->comment('App\\Enums\\MetalField');
            $table->string('subject', 120)->default('')->comment('The exact form an IARC group is about; otherwise empty');
            $table->string('value', 1000);
            $table->string('unit', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('source_name', 200)->nullable()->comment('Empty only for a metal of an organization: shown as not verified');
            $table->string('source_url', 500)->nullable();
            $table->string('source_version', 100)->nullable()->comment('Version or year');
            $table->date('checked_on')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('checked_by_name', 255)->nullable();
            $table->timestamps();
            $table->unique(['heavy_metal_id', 'field', 'subject']);
            $table->index(['organization_id', 'heavy_metal_id']);
        });

        Schema::create('metal_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->foreignId('heavy_metal_id')->constrained('heavy_metals')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('action', 20)->comment('created, updated, verified, archived, restored, deleted');
            $table->json('changes')->comment('{field: {old, new}}, each with its source');
            $table->json('snapshot')->comment('The whole metal as it was in this version');
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['heavy_metal_id', 'version']);
            $table->index(['organization_id', 'heavy_metal_id']);
        });

        Schema::table('measurements', fn (Blueprint $table) => $table->unsignedInteger('metal_version')->default(1)->comment('metal_versions.version; stays after the approval'));

        $now = now();
        foreach (DB::table('heavy_metals')->orderBy('id')->get() as $metal) {
            $type = $metal->chemical_group === 'Metalloid' ? 'metalloid' : 'metal';
            DB::table('heavy_metals')->where('id', $metal->id)->update(['type' => $type, 'state' => $metal->is_active ? 'active' : 'archived']);
            DB::table('metal_versions')->insert([
                'heavy_metal_id' => $metal->id, 'version' => 1, 'action' => 'created', 'changes' => '{}', 'reason' => 'As it was before sources were kept', 'created_at' => $now,
                'snapshot' => json_encode(['symbol' => $metal->symbol, 'name' => $metal->name, 'atomic_number' => $metal->atomic_number, 'type' => $type,
                    'values' => $metal->atomic_mass === null ? [] : [['field' => 'atomic_weight', 'subject' => '', 'value' => (string) $metal->atomic_mass, 'source_name' => null]]]),
            ]);
        }
        // Chromium VI is a form of the chromium that is already there.
        $chromium = DB::table('heavy_metals')->where('symbol', 'Cr')->value('id');
        $chromium === null || DB::table('heavy_metals')->where('symbol', 'CrVI')->update(['parent_id' => $chromium]);
    }

    public function down(): void
    {
        Schema::table('measurements', fn (Blueprint $table) => $table->dropColumn('metal_version'));
        Schema::dropIfExists('metal_versions');
        Schema::dropIfExists('metal_values');
        foreach (['symbol', 'name', 'atomic_number'] as $column) {
            Schema::table('heavy_metals', fn (Blueprint $table) => $table->unique($column));
        }
        foreach (self::UNIQUE as $column) {
            Schema::table('heavy_metals', fn (Blueprint $table) => $table->dropUnique("heavy_metals_scope_{$column}_unique"));
        }
        Schema::table('heavy_metals', fn (Blueprint $table) => $table->dropColumn('organization_scope'));
        Schema::table('heavy_metals', function (Blueprint $table) {
            foreach (['organization_id', 'parent_id', 'verified_by', 'created_by', 'updated_by'] as $key) {
                $table->dropForeign([$key]);
            }
        });
        Schema::table('heavy_metals', fn (Blueprint $table) => $table->dropIndex(['organization_id', 'state']));
        Schema::table('heavy_metals', fn (Blueprint $table) => $table->dropColumn([
            'organization_id', 'parent_id', 'name_bn', 'cas_number', 'type', 'state', 'default_units', 'verified_by', 'verified_at', 'created_by', 'updated_by', 'version', 'deleted_at',
        ]));
    }
};
