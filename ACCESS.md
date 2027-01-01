# Roles, Permissions and User Management

How access works in MetalIndex (STEP 06): the five roles, every permission, and the rules the
API enforces. Endpoints are listed in [BACKEND.md](BACKEND.md), tables in [DATABASE.md](DATABASE.md).

1. [Create the first administrator](#1-create-the-first-administrator)
2. [Roles](#2-roles)
3. [How permissions work](#3-how-permissions-work)
4. [AI tools and agents](#4-ai-tools-and-agents)
5. [Accounts and invitations](#5-accounts-and-invitations)
6. [Activity log and login history](#6-activity-log-and-login-history)
7. [Adding a permission](#7-adding-a-permission)
8. [Limiting roles to an organization or project](#8-limiting-roles-to-an-organization-or-project)
9. [Roles and permissions table](#9-roles-and-permissions-table)

---

## 1. Create the first administrator

No account is created by the seeders and no password is stored in the code.

1. Register in the web app and open the link in the verification email.
2. On the server, run:

   ```bash
   cd backend
   php artisan metalindex:make-admin you@example.org
   ```

The command asks for confirmation (`--force` skips the question) and refuses accounts that do not
exist, are not verified or are not active. The change is recorded in the activity log. After that,
administrators invite and promote other people in the web app.

---

## 2. Roles

Every user has exactly one platform role. New registrations always start as
**Viewer**. The register form asks for a role; any choice above Viewer opens a role request that an
administrator decides on once the email address is verified. Administrator is not on that list.

| Role | Slug | Can do now | Comes in later steps |
|---|---|---|---|
| Administrator | `admin` | Everything, in [every organization](TENANCY.md#7-platform-administrators) and project | Standards and index management, AI administration, backups, settings |
| Project Manager | `project_manager` | Projects, project members, sites, samples, field work and its settings, labels, custody events, transfers, storage places, disposal approval, custody records, tasks, approval of results and reports, comparison | Approval of analyses, AI |
| Researcher | `researcher` | Sites, samples, field work on a phone, transfers, labels, custody events, imports, analyses, indices, maps, notes, citations, datasets, reports, paper search | AI |
| Laboratory Analyst | `lab_analyst` | Receiving samples sent to their laboratory, custody events, storage, analysis use, transfers, results, imports, sign-off, laboratories, instruments, methods, QA/QC, unusual results | Reading scanned laboratory reports |
| Viewer | `viewer` | Approved results, indices, maps, datasets and reports of their projects | AI summaries |

A role opens a feature; the membership in an organization and in a project decides for which records.

Everyone manages their own profile, photo, email address, password and signed-in devices, and sees
their own login history. This needs no permission.

---

## 3. How permissions work

- **Names.** `resource.action`, for example `users.invite`. Code checks permission names, never role
  names. The only exceptions are the rules that protect administrators.
- **Enforced by the API.** Each route has a `can:` middleware or a policy. Not signed in: **401**.
  Signed in but not allowed: **403**. The frontend hides menus and buttons for convenience only.
- **Effective at once.** Permissions are read from the database on every request, so a change
  applies to the user's next click, without a new login.
- **Editable.** Administrators change the permissions of a role, or reset it to the defaults, on the
  Roles & Permissions page. They confirm with their current password.
- **Seeder.** `php artisan db:seed --class=PermissionSeeder` adds new permissions to their default
  roles and never overwrites changes made by administrators.

Rules that no setting can switch off:

| Rule | Why |
|---|---|
| The Administrator role always keeps its user, role and activity-log permissions | Nobody can lock everyone out |
| `roles.update` belongs to administrators only | A role could otherwise grant itself anything |
| Only administrators can change an administrator or make someone one | No privilege escalation |
| Nobody can change their own role, or suspend or deactivate themselves | Another administrator has to agree |
| The last active administrator cannot be suspended, deactivated or demoted | Checked inside a locked transaction, so it also holds when two administrators act at the same moment |

---

## 4. AI tools and agents

**AI tools and agents act with the permissions of the user who started them, never more.**

This applies to every AI feature (steps 57 to 72):

- An agent has no account and no permissions of its own. Each tool call runs as the user who started
  it and passes the same policies as that user's own requests.
- The user needs the AI permission **and** the permission for the data. `ai.documents.search` does
  not show documents the user could not open.
- Permissions are checked at every tool call, not only at the start. If the user is suspended or
  loses a permission, the agent stops being able to use it.
- `ai.agents.approve` allows confirming a proposed action. It does not add rights to the agent.
- Agent actions are logged under the user who started them.

---

## 5. Accounts and invitations

| Status | Meaning | Can sign in |
|---|---|:---:|
| `pending` | Registered, email address not verified yet | Yes, without modules that need a verified address¹ |
| `active` | Normal account | Yes |
| `suspended` | Blocked by an administrator, with a reason and optionally an end date | No |
| `deactivated` | Blocked until an administrator activates it again | No |

¹ With `AUTH_REQUIRE_VERIFIED_EMAIL_FOR_LOGIN=true` a pending account cannot sign in at all.

- Suspending or deactivating ends all sessions and API tokens at once. All data is kept.
- The reason for a refused login is shown only after the correct password.
- A suspension with an end date is lifted by the scheduler or at the next login, and logged.
- **Invitations** carry a role, expire after 7 days (`AUTH_INVITATION_EXPIRE_DAYS`) and work once.
  Resending creates a new link and the old one stops working. Only a hash of the token is stored.
  There is one open invitation per email address, and none for existing users. A link also stops working when
  its sender is blocked or may no longer invite; another administrator can resend it.
- **Role requests** need a reason (a role chosen at registration is recorded as such). One request can be open per user, and nobody can request
  Administrator. Rejecting needs a note, which the user can read.
- **Email changes** need the current password and take effect when the link sent to the new address
  is opened. The old address is informed. Changing or resetting the password, suspension and
  forced logout cancel a waiting change.

---

## 6. Activity log and login history

The activity log records invitations, role requests, role, permission, status and email changes,
forced logouts, password reset links and exports: who, what, when, IP address, old and new value,
reason. Entries cannot be edited or deleted. Passwords, tokens and invitation links are never logged.

Login history records every attempt with time, IP address, device and result. Entries older than 12
months (`AUTH_LOGIN_HISTORY_MONTHS`) are deleted daily by the scheduler.

CSV exports are logged themselves. Cells that start with `=`, `+`, `-` or `@` are escaped, so a
spreadsheet does not run them as formulas.

---

## 7. Adding a permission

1. Add it to `GROUPS` in `backend/app/Support/Access/PermissionCatalogue.php`. Set the step number to
   `null` once the feature exists: the matrix then shows "Available now".
2. Add it to the default roles in the same file.
3. Protect the route with `->middleware('can:resource.action')`, or use a policy when the decision
   depends on the record.
4. Run `php artisan db:seed --class=PermissionSeeder`.

---

## 8. Limiting roles to an organization or project

Organizations have their own roles since STEP 07; see [ORGANIZATIONS.md](ORGANIZATIONS.md).

- The role in an organization is stored on the membership (`organization_members.role`) and never
  gives platform rights.
- The platform permissions `organizations.*` are for platform Administrators, who look after all
  organizations.
- In a project, `project_user.member_role` decides: `manager`, `researcher` and `analyst` work in it,
  a `viewer` only reads. Writing needs that role **and** the platform permission.
- The project itself, its plan, people and status are changed only by its Project Managers
  ([PROJECTS.md](PROJECTS.md#2-roles-in-a-project)).
- Owners and Organization Admins see every project of their organization, work with its sites, samples and
  results, and can name a Project Manager.
- `projects.view_all` works only in organizations where the person is an active member.
- An Administrator has the rights of an Owner in every organization and of a Project Manager in every
  project; see [TENANCY.md, section 7](TENANCY.md#7-platform-administrators).
- The lists of all users, activities, sign-ins and role requests show people of every organization, so
  only the Administrator role has them.

---

## 9. Roles and permissions table

Default permissions. Administrators can change them, so the Roles & Permissions page shows the
current state. "Step N" means the permission exists, but its feature is built in that step.

### User management

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `users.view` | View users | **Now** | ✓ |  |  |  |  |
| `users.invite` | Invite users | **Now** | ✓ |  |  |  |  |
| `users.update` | Edit users | **Now** | ✓ |  |  |  |  |
| `users.assign_role` | Assign roles | **Now** | ✓ |  |  |  |  |
| `users.activate` | Activate users | **Now** | ✓ |  |  |  |  |
| `users.suspend` | Suspend users | **Now** | ✓ |  |  |  |  |
| `users.deactivate` | Deactivate users | **Now** | ✓ |  |  |  |  |
| `users.force_logout` | Force logout | **Now** | ✓ |  |  |  |  |
| `users.send_password_reset` | Send password reset link | **Now** | ✓ |  |  |  |  |
| `users.export` | Export users | **Now** | ✓ |  |  |  |  |

### Roles and access

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `roles.view` | View roles and permissions | **Now** | ✓ |  |  |  |  |
| `roles.update` | Edit role permissions | **Now** | ✓ |  |  |  |  |
| `role_requests.create` | Request a higher role | **Now** | ✓ |  | ✓ | ✓ | ✓ |
| `role_requests.review` | Review role requests | **Now** | ✓ |  |  |  |  |

### Monitoring

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `activity_logs.view` | View activity log | **Now** | ✓ |  |  |  |  |
| `activity_logs.export` | Export activity log | **Now** | ✓ |  |  |  |  |
| `login_history.view` | View login history | **Now** | ✓ |  |  |  |  |

### Organizations

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `organizations.view` | View all organizations | **Now** | ✓ |  |  |  |  |
| `organizations.create` | Create organizations | **Now** | ✓ |  |  |  |  |
| `organizations.update` | Supervise organizations | **Now** | ✓ |  |  |  |  |
| `organizations.delete` | Archive organizations | **Now** | ✓ |  |  |  |  |

### Projects

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `projects.view` | View projects | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `projects.view_all` | View all projects | **Now** | ✓ |  |  |  |  |
| `projects.create` | Create projects | **Now** | ✓ | ✓ |  |  |  |
| `projects.update` | Edit projects | **Now** | ✓ | ✓ |  |  |  |
| `projects.delete` | Archive projects | **Now** | ✓ | ✓ |  |  |  |
| `projects.manage_members` | Manage project members | **Now** | ✓ | ✓ |  |  |  |
| `projects.view_progress` | Track progress | **Now** | ✓ | ✓ |  |  |  |
| `projects.export` | Export project data | **Now** | ✓ | ✓ |  |  |  |

### Sampling

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `sampling_sites.view` | View sampling sites | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `sampling_sites.create` | Register sampling sites | **Now** | ✓ | ✓ | ✓ |  |  |
| `sampling_sites.update` | Edit sampling sites | **Now** | ✓ | ✓ | ✓ |  |  |
| `sampling_sites.delete` | Archive and delete sampling sites | **Now** | ✓ | ✓ |  |  |  |
| `sampling_plans.view` | View sampling plans | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `sampling_plans.create` | Draft sampling plans | **Now** | ✓ | ✓ | ✓ |  |  |
| `sampling_plans.manage` | Manage sampling plans | **Now** | ✓ | ✓ |  |  |  |
| `samples.view` | View samples | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `samples.create` | Register samples | **Now** | ✓ | ✓ | ✓ |  |  |
| `samples.update` | Edit samples | **Now** | ✓ | ✓ | ✓ |  |  |
| `samples.delete` | Archive samples | **Now** | ✓ | ✓ |  |  |  |
| `samples.print_labels` | Print sample labels; analysts only print again | **Now** | ✓ | ✓ | ✓ | ✓ |  |
| `samples.track` | Record custody events, use check lists | **Now** | ✓ | ✓ | ✓ | ✓ |  |
| `samples.manage_codes` | Replace codes, make pre-printed labels, export the timeline | **Now** | ✓ | ✓ |  |  |  |
| `samples.transfer` | Make and send transfers of the containers they hold | **Now** | ✓ | ✓ | ✓ | ✓ |  |
| `custody.manage` | Cancel transfers, explain problems, approve disposals, export custody records | **Now** | ✓ | ✓ |  |  |  |
| `storage.manage` | Set up storage places, their people and temperature ranges | **Now** | ✓ | ✓ |  | ✓ |  |
| `samples.review` | Receive samples | **Now** | ✓ |  |  | ✓ |  |
| `field.collect` | Collect data in the field: prepare, sync and sign assigned visits | **Now** | ✓ | ✓ | ✓ |  |  |
| `field.manage` | Reopen visits, approve proposed sites, decide about held records, make PDF records, change the field settings | **Now** | ✓ | ✓ |  |  |  |
| `field_data.import` | Import field data | **Now** | ✓ | ✓ | ✓ |  |  |

### Laboratory

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `laboratories.view` | View laboratories | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `laboratories.manage` | Manage laboratories | **Now** | ✓ |  |  | ✓ |  |

What a person may do in a laboratory depends on their role **there**: Manager, Quality, Analyst or Read only. See
[LABORATORY.md, section 12](LABORATORY.md#12-who-may-do-what).

### Measurements

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `measurements.view` | View measurements | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `measurements.create` | Enter results | **Now** | ✓ |  |  | ✓ |  |
| `measurements.import` | Import results | **Now** | ✓ |  |  | ✓ |  |
| `measurements.update` | Edit results | **Now** | ✓ |  |  | ✓ |  |
| `measurements.flag` | Flag results | **Now** | ✓ |  |  | ✓ |  |
| `measurements.sign_off` | Sign off results | **Now** | ✓ |  |  | ✓ |  |
| `measurements.correct` | Correct signed-off results | **Now** | ✓ |  |  | ✓ |  |
| `anomalies.review` | Review anomalies | **Now** | ✓ |  |  | ✓ |  |
| `measurements.approve` | Approve results | **Now** | ✓ | ✓ |  |  |  |

### QA/QC

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `qaqc.view` | View QA/QC | **Now** | ✓ | ✓ | ✓ | ✓ |  |
| `qaqc.create` | Record QA/QC | **Now** | ✓ |  |  | ✓ |  |
| `qaqc.review` | Review QA/QC | **Now** | ✓ |  |  | ✓ |  |

### Reference data

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `standards.view` | View standards | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `metals.propose` | Propose metals | **Now** | ✓ | ✓ | ✓ | ✓ |  |
| `metals.create` | Add metals and saved groups, accept drafts | **Now** | ✓ | ✓ |  |  |  |
| `metals.manage` | Manage standard metals | **Now** | ✓ |  |  |  |  |
| `units.manage` | Change the default units of standard metals | **Now** | ✓ |  |  |  |  |
| `standards.manage` | Manage standards | Step 27 | ✓ |  |  |  |  |
| `thresholds.manage` | Manage thresholds | Step 31 | ✓ |  |  |  |  |

### Pollution indices

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `indices.manage` | Manage index formulas | Step 30 | ✓ |  |  |  |  |
| `indices.view` | View pollution indices | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `indices.calculate` | Calculate pollution indices | **Now** | ✓ |  | ✓ |  |  |

### Maps and GIS

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `gis.view` | View maps | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `gis.analyze` | Run spatial analysis | **Now** | ✓ | ✓ | ✓ |  |  |
| `gis.export` | Export spatial data | **Now** | ✓ | ✓ | ✓ |  |  |
| `gis.layers.upload` | Upload map layers | **Now** | ✓ | ✓ | ✓ |  |  |
| `gis.layers.manage` | Manage map layers | **Now** | ✓ | ✓ |  |  |  |
| `gis.system_layers.manage` | Manage system map layers | **Now** | ✓ |  |  |  |  |

### Research

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `analyses.view` | View analyses | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `analyses.run` | Run analyses | **Now** | ✓ |  | ✓ |  |  |
| `analyses.compare` | Compare data | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `analyses.approve` | Approve analyses | Step 76 | ✓ | ✓ |  |  |  |
| `research_notes.view` | View research notes | **Now** | ✓ | ✓ | ✓ | ✓ |  |
| `research_notes.create` | Write research notes | **Now** | ✓ |  | ✓ |  |  |
| `citations.manage` | Manage citations | **Now** | ✓ |  | ✓ |  |  |

### Collaboration and review

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `alerts.view` | Receive alerts | **Now** | ✓ | ✓ |  |  |  |
| `notifications.update_preferences` | Set notification preferences | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `tasks.assign` | Assign tasks | **Now** | ✓ | ✓ |  |  |  |
| `submissions.create` | Submit data for review | **Now** | ✓ |  | ✓ |  |  |
| `submissions.review` | Review submitted data | **Now** | ✓ | ✓ |  |  |  |
| `unapproved_data.view` | View unapproved data | **Now** | ✓ | ✓ | ✓ | ✓ |  |

### Reports and datasets

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `datasets.view` | View datasets | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `datasets.upload` | Upload datasets | **Now** | ✓ |  | ✓ |  |  |
| `datasets.manage` | Manage datasets | **Now** | ✓ |  |  |  |  |
| `datasets.download` | Download datasets | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `reports.view` | View reports | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |
| `reports.create` | Create reports | **Now** | ✓ | ✓ | ✓ | ✓ |  |
| `reports.approve` | Approve reports | **Now** | ✓ | ✓ |  |  |  |
| `reports.export` | Export reports | **Now** | ✓ | ✓ | ✓ | ✓ | ✓ |

### Artificial intelligence

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `ai.models.manage` | Manage AI models | Step 57 | ✓ |  |  |  |  |
| `ai.predictions.run` | Run predictions | **Now** | ✓ |  | ✓ |  |  |
| `ai.ocr.use` | Use lab report OCR | Step 62 | ✓ |  |  | ✓ |  |
| `ai.documents.search` | Search research papers | **Now** | ✓ |  | ✓ |  |  |
| `ai.agents.approve` | Approve AI agent actions | Step 67 | ✓ | ✓ |  |  |  |
| `ai.assistant.use` | Use the AI assistant | Step 69 | ✓ | ✓ | ✓ |  |  |
| `ai.summaries.view` | Read AI summaries | Step 69 | ✓ | ✓ | ✓ | ✓ | ✓ |
| `ai.agents.run` | Run AI agents | Step 70 | ✓ |  | ✓ |  |  |
| `ai.usage.view` | View AI usage | Step 71 | ✓ |  |  |  |  |
| `ai.audit.view` | View AI audit log | Step 72 | ✓ |  |  |  |  |

### System

| Permission | What it allows | Status | Admin | PM | Researcher | Analyst | Viewer |
|---|---|---|:---:|:---:|:---:|:---:|:---:|
| `backups.manage` | Manage backups | Step 94 | ✓ |  |  |  |  |
| `settings.view` | View system settings | Step 100 | ✓ |  |  |  |  |
| `settings.manage` | Change system settings | Step 100 | ✓ |  |  |  |  |
