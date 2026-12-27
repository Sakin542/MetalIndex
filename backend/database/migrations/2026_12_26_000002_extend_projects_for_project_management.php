<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * STEP 09: more details, drafts that need only a title, and archiving as a status.
 *
 * Existing data: "planning" becomes "draft", the text with the objectives becomes the first
 * objective, and projects archived so far (soft deleted) get the status "archived".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('summary', 500)->nullable();
            $table->string('research_type', 30)->nullable()->comment('App\\Enums\\ResearchType');
            $table->json('environments')->nullable()->comment('surface_water, groundwater, soil, sediment');
            $table->json('target_metals')->nullable()->comment('IDs of heavy_metals');
            $table->string('funding_source')->nullable();
            $table->string('grant_number', 100)->nullable();
            $table->json('keywords')->nullable();
            $table->string('status_before_archive', 20)->nullable();
            $table->unsignedInteger('version')->default(1)->comment('Goes up with every change; an older one is refused');
            $table->string('import_key', 64)->nullable()->comment('Project saved in a browser; imported only once');

            $table->text('description')->nullable()->change();
            $table->date('start_date')->nullable()->change();
            $table->string('status', 20)->default('draft')->comment('App\\Enums\\ProjectStatus')->change();

            $table->unique(['organization_id', 'import_key']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'start_date', 'end_date']);
        });
        Schema::table('project_user', fn (Blueprint $table) => $table->string('responsibility', 500)->nullable());

        DB::table('projects')->where('status', 'planning')->update(['status' => 'draft']);

        DB::table('projects')->whereNotNull('objectives')->where('objectives', '!=', '')->orderBy('id')->each(function (object $project) {
            $text = trim($project->objectives);
            $title = Str::limit(Str::before($text, "\n"), 250);
            DB::table('project_objectives')->insert([
                'organization_id' => $project->organization_id, 'project_id' => $project->id, 'title' => $title, 'description' => $title === $text ? null : $text,
                'position' => 1, 'created_at' => $project->created_at, 'updated_at' => $project->updated_at,
            ]);
        });
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('objectives'));

        DB::table('projects')->whereNotNull('deleted_at')->where('status', '!=', 'archived')->update(['status_before_archive' => DB::raw('status')]);
        DB::table('projects')->where('status', 'archived')->whereNull('status_before_archive')->update(['status_before_archive' => 'draft']);
        DB::table('projects')->whereNotNull('deleted_at')->update(['status' => 'archived', 'deleted_at' => null]);
        // An active project is put on hold before it is archived, so it comes back that way.
        DB::table('projects')->where('status_before_archive', 'active')->update(['status_before_archive' => 'on_hold']);
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->text('objectives')->nullable());

        DB::table('project_objectives')->orderBy('project_id')->orderBy('position')->get()->groupBy('project_id')->each(
            fn ($rows, int $id) => DB::table('projects')->where('id', $id)->update(['objectives' => $rows->map(fn (object $o) => $o->description ?? $o->title)->implode("\n")]),
        );
        DB::table('projects')->where('status', 'draft')->update(['status' => 'planning']);
        DB::table('projects')->whereNull('description')->update(['description' => '']);
        DB::table('projects')->whereNull('start_date')->update(['start_date' => DB::raw('date(created_at)')]);

        Schema::table('project_user', fn (Blueprint $table) => $table->dropColumn('responsibility'));
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'import_key']);
            $table->dropIndex(['organization_id', 'status']);
            $table->dropIndex(['organization_id', 'start_date', 'end_date']);
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['summary', 'research_type', 'environments', 'target_metals', 'funding_source', 'grant_number', 'keywords', 'status_before_archive', 'version', 'import_key']);
            $table->text('description')->nullable(false)->change();
            $table->date('start_date')->nullable(false)->change();
            $table->string('status', 20)->default('planning')->comment('App\\Enums\\ProjectStatus')->change();
        });
    }
};
