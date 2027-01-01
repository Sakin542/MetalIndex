<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** STEP 18: what an organization chose for a metal, and its saved groups of metals. The metal itself is never changed by it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_metals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('heavy_metal_id')->constrained('heavy_metals')->restrictOnDelete();
            $table->boolean('is_favourite')->default(false);
            $table->unsignedInteger('position')->nullable()->comment('Empty: after the ordered ones');
            $table->json('display_units')->nullable()->comment('{sample type: {unit, basis}}; only how values are shown');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['organization_id', 'heavy_metal_id']);
        });

        Schema::create('metal_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
            $table->unique(['organization_id', 'id']);
        });

        Schema::create('metal_group_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unsignedBigInteger('metal_group_id');
            $table->foreign(['organization_id', 'metal_group_id'])->references(['organization_id', 'id'])->on('metal_groups')->restrictOnDelete();
            $table->foreignId('heavy_metal_id')->constrained('heavy_metals')->restrictOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['organization_id', 'metal_group_id', 'heavy_metal_id'], 'metal_group_items_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metal_group_items');
        Schema::dropIfExists('metal_groups');
        Schema::dropIfExists('organization_metals');
    }
};
