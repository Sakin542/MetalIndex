<?php

namespace Tests\Feature\Database;

use App\Enums\ProjectMemberRole;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Analysis;
use App\Models\AnalysisVersion;
use App\Models\Attachment;
use App\Models\Citation;
use App\Models\Dataset;
use App\Models\DatasetVersion;
use App\Models\IndexResult;
use App\Models\Instrument;
use App\Models\Laboratory;
use App\Models\Measurement;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Project;
use App\Models\QAQCRecord;
use App\Models\Report;
use App\Models\ResearchNote;
use App\Models\Role;
use App\Models\Sample;
use App\Models\SampleTransfer;
use App\Models\SamplingSite;
use App\Models\Standard;
use App\Models\StandardLimit;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelationshipsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useOrganization(Organization::factory()->create());
    }

    public function test_users_and_roles(): void
    {
        $user = User::factory()->withRoles(UserRole::Researcher, UserRole::Reviewer)->create();

        $this->assertEqualsCanonicalizing(['researcher', 'reviewer'], $user->roleSlugs()->all());
        $this->assertSame(UserRole::Researcher, $user->primaryRole());
        $this->assertTrue($user->hasRole('reviewer'));
        $this->assertFalse($user->isAdmin());
        $this->assertTrue(Role::where('slug', 'reviewer')->first()->users->contains($user));

        $user->assignRole(UserRole::Admin);
        $this->assertTrue($user->isAdmin());
        $this->assertSame(UserRole::Admin, $user->primaryRole());
    }

    public function test_roles_grant_permissions(): void
    {
        $permission = Permission::factory()->create(['slug' => 'samples.review']);
        Role::where('slug', 'reviewer')->first()->permissions()->attach($permission);

        $this->assertTrue(User::factory()->withRoles(UserRole::Reviewer)->create()->hasPermission('samples.review'));
        $this->assertFalse(User::factory()->create()->hasPermission('samples.review'));
    }

    public function test_organizations_projects_users_and_laboratories(): void
    {
        $organization = TenantContext::current()->organization();
        $project = Project::factory()->create(['organization_id' => $organization->id]);
        $lab = Laboratory::factory()->create(['organization_id' => $organization->id]);
        $member = User::factory()->create();
        $member->forceFill(['organization_id' => $organization->id])->save();

        $project->members()->attach($member, ['member_role' => ProjectMemberRole::Analyst->value, 'joined_at' => now()]);

        $this->assertTrue($organization->projects->contains($project));
        $this->assertTrue($organization->laboratories->contains($lab));
        $this->assertTrue($organization->users->contains($member));
        $this->assertTrue($member->organization->is($organization));
        $this->assertTrue($project->organization->is($organization));
        $this->assertTrue($project->manager->managedProjects->contains($project));
        $this->assertSame('analyst', $member->projects->first()->pivot->member_role);
    }

    public function test_project_sites_samples_and_measurements(): void
    {
        $site = SamplingSite::factory()->create();
        $sample = Sample::factory()->create(['sampling_site_id' => $site->id]);
        $measurement = Measurement::factory()->create(['sample_id' => $sample->id]);

        $this->assertTrue($site->project->samplingSites->contains($site));
        $this->assertTrue($site->samples->contains($sample));
        $this->assertTrue($sample->project->is($site->project));
        $this->assertTrue($sample->samplingSite->is($site));
        $this->assertTrue($sample->measurements->contains($measurement));
        $this->assertTrue($measurement->heavyMetal->measurements->contains($measurement));
        $this->assertTrue($measurement->analyst->measurements->contains($measurement));
    }

    public function test_measurement_laboratory_instrument_and_method(): void
    {
        $instrument = Instrument::factory()->create();
        $measurement = Measurement::factory()->create(['laboratory_id' => $instrument->laboratory_id, 'instrument_id' => $instrument->id]);

        $this->assertTrue($measurement->laboratory->instruments->contains($instrument));
        $this->assertTrue($measurement->instrument->measurements->contains($measurement));
        $this->assertTrue($measurement->analyticalMethod->measurements->contains($measurement));
        $this->assertTrue($measurement->laboratory->measurements->contains($measurement));
    }

    public function test_standards_and_limits(): void
    {
        $standard = Standard::factory()->create();
        $limit = StandardLimit::factory()->create(['standard_id' => $standard->id]);

        $this->assertTrue($standard->limits->contains($limit));
        $this->assertTrue($limit->heavyMetal->standardLimits->contains($limit));
        $this->assertSame($standard->id, $limit->standard->id);
    }

    public function test_analyses_versions_and_index_results(): void
    {
        $dataset = Dataset::factory()->create();
        $analysis = Analysis::factory()->create(['project_id' => $dataset->project_id, 'dataset_id' => $dataset->id]);
        $sample = Sample::factory()->create(['sampling_site_id' => SamplingSite::factory()->create(['project_id' => $analysis->project_id])->id]);
        $result = IndexResult::factory()->create([
            'analysis_id' => $analysis->id,
            'sample_id' => $sample->id,
            'sampling_site_id' => $sample->sampling_site_id,
        ]);
        AnalysisVersion::factory()->create(['analysis_id' => $analysis->id, 'version_number' => 1]);
        AnalysisVersion::factory()->create(['analysis_id' => $analysis->id, 'version_number' => 2]);

        $this->assertTrue($analysis->indexResults->contains($result));
        $this->assertTrue($result->pollutionIndex->indexResults->contains($result));
        $this->assertTrue($sample->indexResults->contains($result));
        $this->assertTrue($sample->samplingSite->indexResults->contains($result));
        $this->assertTrue($analysis->dataset->is($dataset));
        $this->assertTrue($dataset->analyses->contains($analysis));
        $this->assertSame([1, 2], $analysis->versions->pluck('version_number')->all());
        $this->assertSame(3, $analysis->nextVersionNumber());
    }

    public function test_datasets_and_versions(): void
    {
        $dataset = Dataset::factory()->create();
        DatasetVersion::factory()->create(['dataset_id' => $dataset->id, 'version_number' => 1]);

        $this->assertSame(1, $dataset->versions()->count());
        $this->assertSame(2, $dataset->nextVersionNumber());
        $this->assertTrue($dataset->project->datasets->contains($dataset));
    }

    public function test_qaqc_and_custody_records(): void
    {
        $measurement = Measurement::factory()->create();
        $qaqc = QAQCRecord::factory()->create([
            'sample_id' => $measurement->sample_id,
            'measurement_id' => $measurement->id,
            'laboratory_id' => $measurement->laboratory_id,
        ]);
        $transfer = SampleTransfer::factory()->create(['sample_id' => $measurement->sample_id]);

        $this->assertTrue($measurement->qaqcRecords->contains($qaqc));
        $this->assertTrue($measurement->sample->qaqcRecords->contains($qaqc));
        $this->assertTrue($measurement->laboratory->qaqcRecords->contains($qaqc));
        $this->assertTrue($measurement->sample->transfers->contains($transfer));
    }

    public function test_research_notes_citations_reports_and_attachments(): void
    {
        $note = ResearchNote::factory()->create();
        $citation = Citation::factory()->create(['project_id' => $note->project_id, 'research_note_id' => $note->id]);
        $report = Report::factory()->create(['project_id' => $note->project_id]);
        $attachment = Attachment::factory()->create([
            'project_id' => $note->project_id,
            'attachable_type' => $report->getMorphClass(),
            'attachable_id' => $report->id,
        ]);

        $this->assertTrue($note->citations->contains($citation));
        $this->assertTrue($note->author->researchNotes->contains($note));
        $this->assertTrue($report->attachments->contains($attachment));
        $this->assertTrue($attachment->attachable->is($report));
        $this->assertSame('report', $attachment->attachable_type, 'Morph map stores a stable alias');
        $this->assertTrue($note->project->reports->contains($report));
    }

    public function test_private_notes_are_visible_only_to_their_author(): void
    {
        [$author, $colleague, $owner] = User::factory()->count(3)->create()->all();
        $private = ResearchNote::factory()->create(['user_id' => $author->id, 'is_private' => true]);
        $shared = ResearchNote::factory()->create(['project_id' => $private->project_id]);

        foreach ([$author, $colleague, $owner] as $user) {
            OrganizationMember::factory()->create(['user_id' => $user->id, 'role' => $user->is($owner) ? 'owner' : 'member']);
            $user->is($owner) || $private->project->members()->attach($user, ['member_role' => 'manager']);
        }

        $this->assertEqualsCanonicalizing([$private->id, $shared->id], ResearchNote::visibleTo($author)->pluck('id')->all());
        // Not even the Owner, who sees every project.
        $this->assertSame([$shared->id], ResearchNote::visibleTo($colleague)->pluck('id')->all());
        $this->assertSame([$shared->id], ResearchNote::visibleTo($owner)->pluck('id')->all());
    }

    public function test_activity_logs_and_notifications(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $log = ActivityLog::factory()->create([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'subject_type' => $project->getMorphClass(),
            'subject_id' => $project->id,
            'new_values' => ['status' => 'active'],
        ]);

        $user->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'project.invitation',
            'data' => ['title' => 'Invitation', 'message' => 'You were added to a project.'],
        ]);

        $this->assertTrue($user->activityLogs->contains($log));
        $this->assertTrue($log->subject->is($project));
        $this->assertSame(['status' => 'active'], $log->new_values);
        $this->assertSame('Invitation', $user->notifications()->first()->title);
        $this->assertSame(1, $user->unreadNotifications()->count());
    }
}
