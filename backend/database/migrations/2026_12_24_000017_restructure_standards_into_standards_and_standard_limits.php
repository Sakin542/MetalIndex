<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // STEP 03 kept one row per metal value in `standards`, with the issuing
        // body and source repeated on every row. Normalise it: one `standards`
        // row per source document, one `standard_limits` row per value.
        Schema::rename('standards', 'legacy_standards');

        Schema::create('standards', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('issuing_authority', 150);
            $table->char('country', 2)->nullable()->comment('ISO 3166-1 alpha-2; NULL for international standards');
            $table->string('standard_type', 30)->comment('App\\Enums\\StandardType');
            $table->text('description')->nullable();
            $table->text('reference_document')->nullable()->comment('Full citation of the source publication');
            $table->unsignedSmallInteger('publication_year')->nullable();
            $table->string('version', 50)->nullable();
            $table->date('effective_date')->nullable();
            $table->string('status', 20)->default('active')->comment('App\\Enums\\StandardStatus');
            $table->timestamps();

            $table->unique(['issuing_authority', 'name', 'version']);
            $table->index(['standard_type', 'status']);
        });

        Schema::create('standard_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('standard_id')->constrained('standards')->restrictOnDelete();
            $table->foreignId('heavy_metal_id')->constrained('heavy_metals')->restrictOnDelete();
            $table->string('sample_type', 30)->nullable()->comment('App\\Enums\\SampleType; NULL = whole medium');
            $table->string('environmental_medium', 20)->comment('App\\Enums\\EnvironmentalMedium');
            $table->decimal('minimum_value', 20, 10)->nullable();
            $table->decimal('maximum_value', 20, 10)->nullable();
            $table->decimal('limit_value', 20, 10)->comment('Limit, guideline or reference concentration as published');
            $table->string('unit', 20);
            $table->string('exposure_basis')->nullable();
            $table->text('notes')->nullable();
            $table->text('source_reference')->nullable();
            $table->timestamps();

            $table->unique(['standard_id', 'heavy_metal_id', 'environmental_medium', 'sample_type'], 'standard_limits_scope_unique');
            $table->index(['heavy_metal_id', 'environmental_medium']);
        });

        $now = now();
        $groups = DB::table('legacy_standards')->orderBy('id')->get()
            ->groupBy(fn ($row) => json_encode([$row->authority, $row->reference_type, $row->medium, $row->source]));

        foreach ($groups as $rows) {
            $first = $rows->first();
            $background = $first->reference_type === 'background';
            $effective = $rows->pluck('effective_date')->filter()->min();

            $standardId = DB::table('standards')->insertGetId([
                'name' => $background
                    ? "{$first->authority} background values"
                    : "{$first->authority} guideline values ({$first->medium})",
                'issuing_authority' => $first->authority,
                'standard_type' => $background ? 'geochemical_background' : ($first->medium === 'water' ? 'water_quality' : 'soil_quality'),
                'reference_document' => $first->source,
                'publication_year' => $effective ? (int) substr($effective, 0, 4) : null,
                'effective_date' => $effective,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('standard_limits')->insert($rows->map(fn ($row) => [
                'standard_id' => $standardId,
                'heavy_metal_id' => $row->metal_id,
                'sample_type' => null,
                'environmental_medium' => $row->medium,
                'limit_value' => $row->value,
                'unit' => $row->unit,
                'exposure_basis' => $background ? 'Geochemical background concentration' : 'Guideline value',
                'source_reference' => $row->source,
                'created_at' => $row->created_at ?? $now,
                'updated_at' => $row->updated_at ?? $now,
            ])->all());
        }

        Schema::drop('legacy_standards');
    }

    public function down(): void
    {
        $limits = DB::table('standard_limits')
            ->join('standards', 'standards.id', '=', 'standard_limits.standard_id')
            ->get(['standard_limits.*', 'standards.issuing_authority', 'standards.standard_type',
                'standards.reference_document', 'standards.effective_date as standard_effective_date']);

        Schema::drop('standard_limits');
        Schema::drop('standards');

        Schema::create('standards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('metal_id')->constrained('heavy_metals')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('medium', 20);
            $table->string('reference_type', 20);
            $table->string('authority', 100);
            $table->decimal('value', 16, 6);
            $table->string('unit', 10);
            $table->string('source', 255)->nullable();
            $table->date('effective_date')->nullable();
            $table->timestamps();

            $table->unique(['metal_id', 'medium', 'authority'], 'standards_metal_medium_authority_unique');
            $table->index(['medium', 'reference_type'], 'standards_medium_reference_type_index');
        });

        foreach ($limits as $limit) {
            DB::table('standards')->insertOrIgnore([
                'metal_id' => $limit->heavy_metal_id,
                'medium' => $limit->environmental_medium === 'water' ? 'water' : 'solid',
                'reference_type' => $limit->standard_type === 'geochemical_background' ? 'background' : 'guideline',
                'authority' => mb_substr($limit->issuing_authority, 0, 100),
                'value' => $limit->limit_value,
                'unit' => $limit->unit,
                'source' => $limit->reference_document ? mb_substr($limit->reference_document, 0, 255) : null,
                'effective_date' => $limit->standard_effective_date,
                'created_at' => $limit->created_at,
                'updated_at' => $limit->updated_at,
            ]);
        }
    }
};
