# Multi-Tenant Architecture

How MetalIndex keeps the data of one organization away from every other one (STEP 08), and what to do
when you add a table, an endpoint, a job or a file.

Related: [ORGANIZATIONS.md](ORGANIZATIONS.md) (members, roles, settings), [ACCESS.md](ACCESS.md)
(platform roles and permissions), [DATABASE.md](DATABASE.md) (tables), [BACKEND.md](BACKEND.md) (API).

**Contents**

1. [The rule](#1-the-rule)
2. [How a request is isolated](#2-how-a-request-is-isolated)
3. [Add a table safely](#3-add-a-table-safely)
4. [Add an endpoint safely](#4-add-an-endpoint-safely)
5. [Files, cache, jobs and scheduled tasks](#5-files-cache-jobs-and-scheduled-tasks)
6. [AI features (steps 57 to 72)](#6-ai-features-steps-57-to-72)
7. [Platform Administrators](#7-platform-administrators)
8. [The web app](#8-the-web-app)
9. [Check the data](#9-check-the-data)
10. [Upgrade from STEP 07](#10-upgrade-from-step-07)
11. [Every endpoint and its isolation test](#11-every-endpoint-and-its-isolation-test)
12. [Known limits](#12-known-limits)

---

## 1. The rule

**Nobody can see, change, count or guess data of an organization they are not in.**

All organizations share one database and the same tables. Every row that belongs to an organization
has an `organization_id`. Four layers protect it, so one forgotten line does not open anything:

| Layer | What it does | Where |
|---|---|---|
| Middleware `tenant` | Reads the header, checks the membership or the Administrator role, sets the current organization for this request only | `app/Http/Middleware/ResolveOrganization.php` |
| Global scope | Limits every query of a tenant model. **Without a current organization the query fails**; it never returns everything | `app/Support/Tenancy/TenantScope.php` |
| Model trait | Sets `organization_id`, never lets it change, refuses parents of another organization | `app/Models/Concerns/BelongsToOrganization.php` |
| Database | Foreign keys on (`organization_id`, parent) refuse a link across organizations | migration `000016` |

Projects are a second border inside an organization. People see the projects they are a member of.
Owners, Organization Admins and people with `projects.view_all` see all projects of that organization.
Everything in a project follows the access of the project (`BelongsToProject`, `ProjectAccess`,
`RecordPolicy`). Two rules of STEP 09 come on top, for everybody: nothing in a completed or archived project
can be changed (409), and a project itself is changed only by its Project Managers. Owners and Organization
Admins see it and can name a manager ([PROJECTS.md](PROJECTS.md#2-roles-in-a-project)). Platform
Administrators have the rights of an Owner and of a Project Manager everywhere ([section 7](#7-platform-administrators)).

---

## 2. How a request is isolated

Every request to organization data names the organization:

```http
GET /api/v1/samples
X-Organization-Id: 12
```

An `organization_id` in the body is ignored. For `/organizations/{id}/...` the ID in the address must
be the same as the one in the header.

| Situation | Status | `code` |
|---|---|---|
| No header, or not a number | 400 | `organization_required` |
| Not a member (never, suspended, removed, left), or no such organization | 404 | `organization_not_found` |
| The organization is suspended | 403 | `organization_suspended` |
| Writing during a support visit | 403 | `support_read_only` |
| A record of another organization, or of a project you cannot see | 404 | same message as for an ID that does not exist |
| Your organization, but the permission is missing | 403 | |

The membership is read from the database on every request, so removing a person works with their next click.

---

## 3. Add a table safely

Example: a table `field_photos` that belongs to a project.

**1. Migration.** `organization_id` is required, indexes start with it, links to other tenant tables
are composite, and nothing cascades.

```php
Schema::create('field_photos', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('organization_id');
    $table->unsignedBigInteger('project_id');
    $table->string('code');
    $table->timestamps();

    $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
    $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
    $table->unique(['organization_id', 'code']);
    $table->index(['organization_id', 'project_id']);
});
```

If other tenant tables will point to this one, also add `unique(['organization_id', 'id'])`.

**2. Model.** Use the traits, name the tenant parents, and leave `organization_id` out of `$fillable`.

```php
class FieldPhoto extends Model
{
    use BelongsToOrganization, BelongsToProject;

    protected $fillable = ['project_id', 'code'];

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
```

A table without `project_id` that belongs to a project through another record names the relation:
`protected static function projectThrough(): array { return ['sample']; }`.

**3. Choose the kind** if an empty `organization_id` has a meaning. Override `tenancy()`:

| Kind | Empty `organization_id` means | Example |
|---|---|---|
| `Tenancy::Owned` (default) | Not allowed | `samples` |
| `Tenancy::Shared` | Shared with everybody, read-only for organizations | `standards`, `heavy_metals` |
| `Tenancy::Platform` | Belongs to the platform; organizations never see it | `activity_logs` |
| `Tenancy::Personal` | Personal; the person sees it in every organization | `notifications` |

**4. Policy.** Add the model and its permissions to `RecordPolicy::PERMISSIONS`.

**5. Run the guard.** `php artisan test tests/Feature/Tenancy/TenancyGuardTest.php` fails and says what
is missing if you forgot the trait, an index, a composite key, a parent or the policy.

---

## 4. Add an endpoint safely

1. Put the route in the group with the middleware `auth:sanctum`, `active`, `verified`, `tenant`. A
   route that does not work inside an organization must be listed with a reason in `TenancyGuardTest`.
2. Load records of a project with `->visibleTo($user)`, not only with `find()`. Route binding does this by itself.
3. Check IDs from the body with `TenantRule::exists()`, `TenantRule::unique()` and
   `TenantRule::memberUser()`. Laravel's own `exists:` and `unique:` look at **all** organizations.
4. Do not use `DB::table()` on a tenant table. It has no scope.
5. Test it with a record of another organization and one of a hidden project: same 404 as for an
   unknown ID, not in lists, search, counts or exports, and unchanged after PUT and DELETE. Research
   endpoints go into `ResearchApiIsolationTest`; a test there fails until the new endpoint is listed.

Reading across organizations is allowed in one file only: `app/Support/Tenancy/AcrossOrganizations.php`.
Each method there has one narrow purpose and cannot write. Add a method instead of removing the scope
somewhere else.

---

## 5. Files, cache, jobs and scheduled tasks

| What | Use | Why |
|---|---|---|
| Files | `TenantFiles` | Private disk, below `organizations/{id}/`; refuses paths outside it |
| Download links | `GET /attachments/{id}/link` | Signed and short-lived. Opening one checks the membership and the record again |
| Cache | `TenantCache::remember()`; `rememberFor($user, ...)` if the value depends on what the person may see | The organization (and user) ID is always in the key |
| Queued jobs and emails | Nothing to do | The organization is stored with the job and set again before it runs. A job cannot load a model of another organization |
| Scheduled tasks | `TenantContext::current()->run($organization, fn () => ...)` for each organization | A task starts without an organization, so its queries fail until you choose one |

---

## 6. AI features (steps 57 to 72)

None of these features exists yet. When they are built, the same rule applies to them:

- **Embeddings and search indexes** store `organization_id` and `project_id` with every entry. The
  filter is part of the search itself, never applied to the results afterwards.
- **Chat history** belongs to one person in one organization. It uses `BelongsToOrganization` and is
  only shown to its owner.
- **Training data** of one organization never trains a model that another organization uses.
- **Cached answers** use `TenantCache::rememberFor()`.
- **Agents and tools** act as the person who started them, in the organization they were started in.
  Every tool call goes through the same policies ([ACCESS.md, section 4](ACCESS.md#4-ai-tools-and-agents)).
- **Prompts** contain only records that this person can open now.

---

## 7. Platform Administrators

An Administrator sees and changes everything in every organization, without being a member:

- They have the rights of its Owner, and of a Project Manager in every project. A lower role as a
  member takes nothing away.
- All organizations are in their switcher and on the Organizations page. They work in one at a time,
  like everybody else, and can also open a suspended one.
- What they change is in the activity log with their name. Opening and reading is not logged.
- A project they create has them as Project Manager. That place counts only while they are an Administrator.

These rules hold for Administrators too: private notes are only for their author, nothing changes in
a completed or archived project or in a suspended or archived organization until it is opened again,
and nobody changes their own membership or account role.

**Read-only visits.** An Administrator who only wants to look can start a visit instead:

- They choose the organization and write a reason. The Owner sees both in the activity log.
- A visit is **read-only** and ends after 60 minutes, or earlier when they end it or lose the role.
- A banner is shown the whole time.
- After the visit the Administrator has full access again. Members of the organization cannot visit it.

---

## 8. The web app

- `src/lib/workspace.js` is the only place that holds the current organization. `src/lib/api.js` adds
  it to every request.
- It is kept per browser tab, so two tabs can work in two organizations.
- Switching cancels running requests and builds the pages again, so no list, form or filter stays.
- Logging out clears what the app saved about the organization.
- Projects, sites and samples that older versions saved in the browser (`metalindex.db`) are **not
  deleted and not uploaded** by themselves. Nobody knows which organization they belong to. Projects are
  imported on request since STEP 09 ([PROJECTS.md](PROJECTS.md#10-projects-saved-in-the-browser)), sites since
  STEP 10 ([SITES.md](SITES.md#12-sites-saved-in-the-browser)). Samples follow in step 14.

---

## 9. Check the data

```bash
php artisan metalindex:check-tenancy
```

Lists records without an organization, links across organizations or projects, people in a project who
are not in its organization, and duplicate codes. It only reports; it never repairs anything.

---

## 10. Upgrade from STEP 07

Make a backup first ([DATABASE.md, section 9](DATABASE.md#9-migrations)), then:

```bash
cd backend
php artisan migrate
php artisan metalindex:check-tenancy
```

- **Order.** `000014` adds the column, `000015` fills it from the parent record, `000016` checks
  everything and only then makes it required.
- **Duplicate codes** inside an organization stop the migration before anything changes. The message
  names them; rename them and run it again.
- **Records without any link** are kept in an archived organization with the code `UNASSIGNED`. The
  activity log says how many. Nothing is guessed and nothing is deleted.
- **Permissions.** The lists of all users, all activity, all sign-ins and all role requests stay with
  Administrators only. Other roles lose them, and that is logged.
- **API clients** must send `X-Organization-Id`.

---

## 11. Every endpoint and its isolation test

Tests are in `backend/tests/Feature/`. Paths are below `/api/v1`.

| Test class | Short name |
|---|---|
| `Research/ResearchApiIsolationTest` | **Research** |
| `Projects/ProjectRolesTest` | **Projects** |
| `Organizations/IsolationTest` | **Organization** |
| `Tenancy/RequestContextTest`, `FilesCacheJobsTest`, `UserIsolationTest`, `SupportAccessTest`, `TenantScopeTest` | by name |

`GET list`, `POST`, `GET export`, `GET {id}`, `PUT {id}` and `DELETE {id}` of the 15 modules:

| Endpoints | Test |
|---|---|
| `/projects`, `/samples`, `/sample-transfers`, `/laboratories`, `/instruments`, `/analytical-methods`, `/measurements`, `/qaqc-records`, `/datasets`, `/analyses`, `/index-results`, `/reports`, `/research-notes`, `/citations`, `/tasks`: list, search, count, export, open, change, delete | Research: `test_records_of_others_cannot_be_listed_found_opened_changed_or_used` (once per module) |
| `POST` on the same modules | Research: `test_ids_of_others_in_the_body_are_refused_everywhere`. Projects, laboratories, instruments, methods and datasets: `TenantScopeTest::test_the_organization_is_set_on_create_and_never_changes` and `test_a_parent_of_another_organization_is_refused_like_one_that_does_not_exist` |

Other research endpoints:

| Endpoints | Test |
|---|---|
| `/projects/{id}/members` (GET, POST, DELETE), `/candidates`, `/progress` | Research: `test_records_of_others_...` |
| `/projects/{id}/objectives`, `/study-area`, `/milestones`, `/activity`, `/status`, `/archive`, `/restore`, `/duplicate` (all methods) | Projects: `test_people_outside_the_project_get_404_for_everything` |
| `/sites...`, `/projects/{id}/sites...` (all methods) | Research: `test_records_of_others_...` and `SiteAccessTest::test_nobody_outside_the_project_or_the_organization_finds_anything` |
| `/samples...`, `/projects/{id}/samples...`, `/visits/{id}/samples`, `/preservation-rules` (all methods) | Samples: `SampleAccessTest::test_others_do_not_learn_that_it_exists` and `test_another_organization_finds_nothing` |
| `/sync/*`, `/visits/{id}/*` of field work, `/projects/{id}/field-monitor`, `/held-records`, `/field/devices` | Field work: `FieldAccessTest`, `HeldRecordsTest` |
| `/scan`, `/containers`, `/codes`, `/custody-events`, `/label-batches`, `/check-lists`, `/samples/{id}/timeline`, `/projects/{id}/labels`, `/tracking-board` | Tracking: `TrackingAccessTest` |
| `/transfers`, `/storage-places`, `/disposals`, `/custody-laboratories`, `/me/custody`, `/custody-board`, `/samples/{id}/custody`, `/custody-problems`, `/custody-exports` and the container actions of custody | Custody: `CustodyAccessTest` |
| `/laboratories/{id}/...`, `/laboratory-people`, `/laboratory-authorizations`, `/instruments/{id}/...`, `/laboratory-methods`, `/method-versions`, `/accreditations`, `/accreditation-bodies`, `/laboratory-reports`, `/laboratory-files`, `/capabilities`, `/containers/{id}/analysis-options` | Laboratories: `LaboratoryAccessTest` |
| `/projects/{id}/objectives/{objective}`, `/milestones/{milestone}` | Projects: `test_objectives_and_milestones_of_another_project_are_not_found` |
| `/measurements/{id}/sign-off`, `/review`, `/qaqc-records/{id}/review`, `/tasks/{id}/done` | Research: `test_records_of_others_...` |
| `/datasets/{id}/download`, `/versions`, `/analyses/{id}/run`, `/reports/{id}/submit`, `/review`, `/refresh`, `/export` | Research: `test_records_of_others_...` |
| `POST /index-runs`, `POST /attachments` | Research: `test_ids_of_others_in_the_body_are_refused_everywhere` |
| `POST /samples/import`, `POST /measurements/import` | Research: `test_files_and_imports_of_others_are_refused` |
| `GET /attachments`, `GET /attachments/{id}/link`, `DELETE /attachments/{id}` | Research: `test_files_and_imports_of_others_are_refused` |
| `GET /files/...` (signed link) | `FilesCacheJobsTest::test_a_file_link_is_short_lived_and_checks_access_again_when_it_is_opened` |
| `/gis`, `/compare`, `/anomalies`, `/reviews`, `/notifications`, `/research/summary`, `/research/overview` | Research: `test_calculations_maps_reviews_and_notifications_stay_inside` |
| `/gis/export`, `POST /notifications/read` | Research: `test_exports_and_marking_as_read_stay_inside` |
| `/papers` | Reads no organization data. `ResearchWorkflowTest::test_paper_search_sends_only_the_words_and_mutes_work` |

Organization endpoints (`/organizations/{id}` + path):

| Endpoints | Test |
|---|---|
| Profile, `/overview`, `/activity`, `/roles`, `/usage`, `/settings`, `/settings/field`, `/logo`, `/leave`, `/transfer-ownership`, `/archive`, `/suspend`, `/restore`, `/owner`, `/support-access` | Organization: `test_every_route_of_another_organization_answers_404` |
| `/members...`, `/invitations...`, `/departments...`, `/teams...` (all methods) | Organization: `test_every_route_of_another_organization_answers_404`, `test_ids_of_another_organization_in_the_body_are_refused` |
| `/activity` content | Organization: `test_the_activity_list_shows_only_the_own_organization` |

For all of them at once:

| Rule | Test |
|---|---|
| Missing, invalid or foreign header | `RequestContextTest::test_a_missing_or_invalid_organization_gives_an_error_with_a_code` |
| Removed member, suspended organization | `RequestContextTest::test_losing_the_membership_ends_access_...`, `test_a_suspended_organization_is_closed_to_its_members_at_once` |
| Two projects in one organization | Research and `ResearchRecordIsolationTest` (second record in each test) |
| Cache, jobs | `FilesCacheJobsTest` |
| Preferences, sessions, sign-ins | `UserIsolationTest` |
| Administrators: full access, and nobody else has it | `PlatformAdminTest` |
| Visits by Administrators | `SupportAccessTest`, `ResearchWorkflowTest`/`ResearchRulesTest` for the modules |

**Nothing can be forgotten:** `ResearchApiIsolationTest::test_every_research_endpoint_is_proven` and the
organization test compare their lists with the registered routes. `TenancyGuardTest` checks that every
other route is listed with a reason.

---

## 12. Known limits

- The database refuses wrong links, but it does not filter reads. Someone with direct access to MySQL
  sees all organizations. Give people access to the API, not to the database.
- Raw queries are found by a text search in `TenancyGuardTest`. It knows the usual spellings, so
  reviewers should still look at every new `DB::` call.
- The scope is not applied to a queue payload created before STEP 08. Let the queue run empty before
  the upgrade.
- Custom domains, billing and a separate database per organization are not part of this step.
