<?php

namespace Tests\Feature\Organizations;

use App\Enums\OrganizationRole;
use App\Enums\TeamRole;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Access\InvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Access\AccessTestCase;

abstract class OrganizationTestCase extends AccessTestCase
{
    protected Organization $org;

    protected OrganizationMember $owner;

    protected bool $sendsOrganization = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['metalindex.api.rate_limit' => 10000]);
        $this->org = Organization::factory()->create(['name' => 'River Institute', 'code' => 'RIVER']);
        $this->useOrganization($this->org); // for the queries of the tests; requests start without one
        $this->owner = $this->member(OrganizationRole::Owner);
    }

    /** Like the React app: a request below /organizations/{id} names that organization in the header. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if ($this->sendsOrganization && ! isset($server['HTTP_X_ORGANIZATION_ID']) && preg_match('#/organizations/(\d+)#', $uri, $match)) {
            $server['HTTP_X_ORGANIZATION_ID'] = $match[1];
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    protected function member(OrganizationRole $role = OrganizationRole::Member, ?Organization $organization = null, array $attributes = [], ?User $user = null): OrganizationMember
    {
        return OrganizationMember::factory()->create([
            'organization_id' => ($organization ?? $this->org)->id,
            'user_id' => ($user ?? $this->user())->id,
            'role' => $role,
            ...$attributes,
        ]);
    }

    /** Signs in as a new member with this role. */
    protected function as(OrganizationRole $role): OrganizationMember
    {
        $member = $role === OrganizationRole::Owner ? $this->owner : $this->member($role);
        $this->actAs($member);

        return $member;
    }

    protected function actAs(OrganizationMember|User $who): void
    {
        // A new browser: Sanctum refuses a session that belongs to another user.
        $this->app['auth']->forgetGuards();
        $this->app['session']->driver()->flush();
        $user = $who instanceof User ? $who : User::query()->findOrFail($who->user_id);
        $this->fromSpa()->actingAs($user, 'web');
    }

    protected function platformAdmin(): User
    {
        $admin = $this->user(UserRole::Admin);
        $this->actAs($admin);

        return $admin;
    }

    /** Signs in as a platform administrator who is visiting an organization. */
    protected function visitingAdmin(?Organization $organization = null): User
    {
        $admin = $this->platformAdmin();
        $this->postJson($this->url('/support-access', $organization), ['reason' => 'Ticket 4711: members list is empty'])->assertCreated();

        return $admin;
    }

    protected function department(array $attributes = [], ?OrganizationMember $head = null): Department
    {
        $department = Department::factory()->create(['organization_id' => $this->org->id, 'head_user_id' => $head?->user_id, ...$attributes]);
        $head?->forceFill(['department_id' => $department->id])->save();

        return $department;
    }

    protected function team(OrganizationMember $leader, array $attributes = []): Team
    {
        return $this->inOrganization($leader->organization_id, function () use ($leader, $attributes) {
            $team = Team::factory()->create($attributes);
            $team->members()->attach($leader->id, ['role' => TeamRole::Leader->value]);

            return $team;
        });
    }

    protected function url(string $path = '', ?Organization $organization = null): string
    {
        return self::API.'/organizations/'.($organization ?? $this->org)->id.$path;
    }

    /** The token from the most recent invitation email. */
    protected function token(): string
    {
        $mail = Notification::sent(new AnonymousNotifiable, InvitationNotification::class)->last()->toMail(new AnonymousNotifiable);
        preg_match('/#token=(\w+)/', json_encode($mail->viewData, JSON_UNESCAPED_SLASHES), $match);

        return $match[1] ?? $this->fail('No invitation link in the email.');
    }
}
