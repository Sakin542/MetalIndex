<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // STEP 03 created `metals`. Rename it in place so every existing row,
        // ID and foreign key is kept.
        Schema::rename('metals', 'heavy_metals');

        Schema::table('heavy_metals', function (Blueprint $table) {
            $table->renameIndex('metals_symbol_unique', 'heavy_metals_symbol_unique');
            $table->renameIndex('metals_name_unique', 'heavy_metals_name_unique');
            $table->renameIndex('metals_atomic_number_unique', 'heavy_metals_atomic_number_unique');
            $table->renameColumn('atomic_weight', 'atomic_mass');
        });

        Schema::table('heavy_metals', function (Blueprint $table) {
            $table->unsignedTinyInteger('atomic_number')->nullable()->change();
            $table->string('chemical_group', 50)->nullable()->after('atomic_mass')->comment('e.g. transition metal, metalloid');
            $table->text('description')->nullable()->after('chemical_group');
            $table->boolean('is_active')->default(true)->after('description')->index();
        });
    }

    public function down(): void
    {
        Schema::table('heavy_metals', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
            $table->dropColumn(['chemical_group', 'description', 'is_active']);
        });

        Schema::table('heavy_metals', function (Blueprint $table) {
            $table->renameColumn('atomic_mass', 'atomic_weight');
            $table->renameIndex('heavy_metals_symbol_unique', 'metals_symbol_unique');
            $table->renameIndex('heavy_metals_name_unique', 'metals_name_unique');
            $table->renameIndex('heavy_metals_atomic_number_unique', 'metals_atomic_number_unique');
        });

        Schema::rename('heavy_metals', 'metals');
    }
};
