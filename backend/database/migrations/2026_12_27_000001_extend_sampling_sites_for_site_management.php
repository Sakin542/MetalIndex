<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 10: well described sites with planned depths, photos and notes, and archiving as a status.
 *
 * Existing data: a type that no longer exists, or that did not fit its environment, becomes
 * "other" with the old type in words. "decommissioned" becomes "inactive" with a note that
 * says so, and sites archived so far (soft deleted) get the status "archived".
 */
return new class extends Migration
{
    /** Types that are gone => their name in words */
    private const OLD_TYPES = ['reservoir' => 'Reservoir', 'groundwater' => 'Groundwater', 'well' => 'Well', 'mining_area' => 'Mining area'];

    /** Types that stay => [name in words, environment they mean from now on] */
    private const KEPT_TYPES = [
        'river' => ['River', 'water'], 'lake' => ['Lake', 'water'], 'pond' => ['Pond', 'water'], 'wetland' => ['Wetland', 'water'], 'coastal' => ['Coastal', 'water'],
        'agricultural_field' => ['Agricultural field', 'soil'], 'industrial_area' => ['Industrial area', 'soil'], 'urban_area' => ['Urban area', 'soil'],
    ];

    private const DECOMMISSIONED = 'This site was marked as decommissioned.';

    public function up(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->unsignedInteger('last_site_number')->default(0)->comment('Only goes up, so the ID of a deleted site is never given again'));

        Schema::table('sampling_sites', function (Blueprint $table) {
            $table->string('field_code', 50)->nullable()->comment('The label the team uses itself');
            $table->string('purpose', 20)->nullable()->comment('App\\Enums\\SitePurpose');
            $table->string('type_description')->nullable()->comment('Only for site_type other');
            $table->json('details')->nullable()->comment('Fields of the site type, see SiteType::fields()');
            $table->text('access_directions')->nullable();
            $table->text('pollution_sources')->nullable();
            $table->string('land_use', 100)->nullable();
            $table->string('coordinate_source', 20)->nullable()->comment('App\\Enums\\CoordinateSource');
            $table->decimal('coordinate_accuracy', 8, 2)->nullable()->comment('Metres');
            $table->dateTime('coordinates_captured_at')->nullable();
            $table->string('division', 100)->nullable();
            $table->string('subdistrict', 100)->nullable();
            $table->string('union_ward', 100)->nullable();
            $table->string('village', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('status_before_archive', 20)->nullable();
            $table->string('import_key', 64)->nullable()->comment('Row of a file or of a browser; imported only once');
            $table->unsignedInteger('version')->default(1)->comment('Goes up with every change; an older one is refused');

            $table->string('site_code', 70)->change(); // project code (50) and -S001
            $table->char('country', 2)->nullable()->comment('ISO 3166-1 alpha-2')->change();

            $table->unique(['organization_id', 'project_id', 'import_key'], 'sampling_sites_import_unique');
            $table->index(['organization_id', 'project_id', 'site_status'], 'sampling_sites_org_project_status');
            $table->index(['organization_id', 'project_id', 'site_type'], 'sampling_sites_org_project_type');
        });

        $ofSite = function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('sampling_site_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(['organization_id', 'sampling_site_id'])->references(['organization_id', 'id'])->on('sampling_sites')->restrictOnDelete();
        };

        Schema::create('site_depths', function (Blueprint $table) use ($ofSite) {
            $ofSite($table);
            $table->string('measured_from', 10)->comment('App\\Enums\\DepthReference');
            $table->decimal('min_depth', 9, 2)->comment('As it was typed, in unit');
            $table->decimal('max_depth', 9, 2);
            $table->string('unit', 2)->comment('cm or m');
            $table->decimal('min_depth_m', 9, 4)->comment('Metres');
            $table->decimal('max_depth_m', 9, 4);
            $table->timestamps();

            $table->index(['organization_id', 'sampling_site_id', 'min_depth_m']);
        });

        Schema::create('site_notes', function (Blueprint $table) use ($ofSite) {
            $ofSite($table);
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 20)->comment('App\\Enums\\SiteNoteCategory');
            $table->text('body');
            $table->boolean('is_pinned')->default(false);
            $table->dateTime('edited_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'sampling_site_id', 'is_pinned']);
        });

        // Photos of a site are attachments with a thumbnail.
        Schema::table('attachments', function (Blueprint $table) {
            $table->string('thumbnail_path')->nullable()->comment('Only photos of sampling sites');
            $table->string('direction', 10)->nullable()->comment('App\\Enums\\PhotoDirection');
            $table->date('taken_on')->nullable();
            $table->boolean('is_cover')->default(false);
            $table->unsignedInteger('distance_m')->nullable()->comment('Between the place in the photo and the site, when it was uploaded');
        });

        $this->convertSites();
    }

    private function convertSites(): void
    {
        foreach (self::OLD_TYPES as $type => $name) {
            DB::table('sampling_sites')->where('site_type', $type)->update(['site_type' => 'other', 'type_description' => $name]);
        }
        foreach (['river' => 'riverbed', 'lake' => 'lakebed'] as $type => $bed) {
            DB::table('sampling_sites')->where('site_type', $type)->where('sampling_environment', 'sediment')->update(['site_type' => $bed]);
        }
        foreach (self::KEPT_TYPES as $type => [$name, $medium]) {
            DB::table('sampling_sites')->where('site_type', $type)->where('sampling_environment', '!=', $medium)->update(['site_type' => 'other', 'type_description' => $name]);
        }

        DB::table('sampling_sites')->where('site_status', 'decommissioned')->orderBy('id')->get(['id', 'organization_id', 'created_by', 'updated_at'])->each(fn (object $site) => DB::table('site_notes')->insert([
            'organization_id' => $site->organization_id, 'sampling_site_id' => $site->id, 'author_id' => $site->created_by, 'category' => 'general', 'body' => self::DECOMMISSIONED, 'created_at' => $site->updated_at, 'updated_at' => $site->updated_at,
        ]));
        DB::table('sampling_sites')->where('site_status', 'decommissioned')->update(['site_status' => 'inactive']);
        DB::table('sampling_sites')->whereNotNull('deleted_at')->update(['status_before_archive' => DB::raw('site_status')]);
        DB::table('sampling_sites')->whereNotNull('deleted_at')->update(['site_status' => 'archived', 'deleted_at' => null]);
        DB::table('sampling_sites')->whereNull('village')->whereNotNull('city')->update(['village' => DB::raw('city')]);
    }

    public function down(): void
    {
        $decommissioned = DB::table('site_notes')->where('body', self::DECOMMISSIONED)->pluck('sampling_site_id');
        DB::table('sampling_sites')->whereIn('id', $decommissioned)->where('site_status', 'inactive')->update(['site_status' => 'decommissioned']);
        DB::table('sampling_sites')->where('site_status', 'archived')->update(['deleted_at' => now(), 'site_status' => DB::raw("coalesce(status_before_archive, 'inactive')")]);
        DB::table('sampling_sites')->where('site_status', 'planned')->update(['site_status' => 'inactive']);
        foreach ([...self::OLD_TYPES, ...array_map(fn (array $type) => $type[0], self::KEPT_TYPES)] as $type => $name) {
            DB::table('sampling_sites')->where('site_type', 'other')->where('type_description', $name)->update(['site_type' => $type]);
        }
        foreach (['riverbed' => 'river', 'lakebed' => 'lake', 'canal' => 'river', 'tube_well' => 'well', 'dug_well' => 'well', 'roadside' => 'urban_area', 'landfill' => 'industrial_area'] as $new => $type) {
            DB::table('sampling_sites')->where('site_type', $new)->update(['site_type' => $type]);
        }

        Schema::table('attachments', fn (Blueprint $table) => $table->dropColumn(['thumbnail_path', 'direction', 'taken_on', 'is_cover', 'distance_m']));
        Schema::dropIfExists('site_notes');
        Schema::dropIfExists('site_depths');
        Schema::table('sampling_sites', function (Blueprint $table) {
            $table->dropUnique('sampling_sites_import_unique');
            $table->dropIndex('sampling_sites_org_project_status');
            $table->dropIndex('sampling_sites_org_project_type');
        });
        // site_code stays longer and country may stay empty: shortening them could lose data.
        Schema::table('sampling_sites', fn (Blueprint $table) => $table->dropColumn([
            'field_code', 'purpose', 'type_description', 'details', 'access_directions', 'pollution_sources', 'land_use', 'coordinate_source', 'coordinate_accuracy', 'coordinates_captured_at',
            'division', 'subdistrict', 'union_ward', 'village', 'postal_code', 'status_before_archive', 'import_key', 'version',
        ]));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('last_site_number'));
    }
};
