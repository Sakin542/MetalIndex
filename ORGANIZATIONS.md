# Organizations

How a university, laboratory or agency manages its own people, departments, research teams and
settings in MetalIndex, without access to any other organization's information.

Related: [ACCESS.md](ACCESS.md) (platform roles), [BACKEND.md](BACKEND.md) (API conventions),
[DATABASE.md](DATABASE.md) (tables), [TENANCY.md](TENANCY.md) (how the data of organizations is kept apart).

**Contents**

1. [First steps](#1-first-steps)
2. [Roles in an organization](#2-roles-in-an-organization)
3. [Members](#3-members)
4. [Invitations](#4-invitations)
5. [Departments](#5-departments)
6. [Research teams](#6-research-teams)
7. [Settings](#7-settings)
8. [Suspended and archived organizations](#8-suspended-and-archived-organizations)
9. [Security rules](#9-security-rules)
10. [API reference](#10-api-reference)
11. [Upgrading from STEP 06](#11-upgrading-from-step-06)
12. [For developers](#12-for-developers)

---

## 1. First steps

1. A platform Administrator opens **Organizations** in the dashboard and chooses **New organization**.
2. On its Overview page, **Assign Owner** and an email address. A member becomes Owner at once;
   anybody else becomes Owner after accepting an invitation.
3. The Owner invites people, creates departments and research teams, and checks the settings.

Every signed-in, verified user finds their organization under **My Organization**. People who belong
to several organizations change between them with the switcher in the top bar. The last one is
remembered. Every browser tab keeps its own organization.

## 2. Roles in an organization

A role belongs to one membership. The same person can be Owner in one organization and Member in
another. It never gives rights on the platform, and the platform role gives no rights inside an
organization, except for platform Administrators (see below).

| Permission | Meaning | Owner | Organization Admin | Department Head | Member |
|---|---|:---:|:---:|:---:|:---:|
| `organization.view` | See the profile, departments and teams | ✓ | ✓ | ✓ | ✓ |
| `members.view` | See names and roles of members | ✓ | ✓ | ✓ | ✓ |
| `organization.update` | Change name, logo and contact details | ✓ | ✓ | | |
| `members.invite` | Send, resend and cancel invitations | ✓ | ✓ | | |
| `members.update` | Change role or department, suspend, reactivate | ✓ | ✓ | | |
| `members.remove` | End a membership | ✓ | ✓ | | |
| `departments.manage` | Create, edit, archive, restore departments | ✓ | ✓ | | |
| `teams.manage` | Create, edit, archive, restore any team | ✓ | ✓ | | |
| `settings.manage` | Change the settings | ✓ | ✓ | | |
| `organization.transfer` | Transfer the ownership | ✓ | | | |
| `organization.archive` | Archive the organization | ✓ | | | |

Rights that come from a position, not from the table:

- A **Department Head** manages the teams of their own department.
- A **Team Leader** edits their own team and adds or removes existing members of the organization.
- Everybody can leave, except the last Owner.

An Organization Admin cannot change or remove an Owner. Nobody can give a role higher than their own.

**Platform Administrators** create, suspend, archive and restore organizations and assign the first
Owner. They can open every organization with the rights of its Owner. To only look, they can start a
visit with a reason: read-only, 60 minutes, and visible to the Owner
([TENANCY.md, section 7](TENANCY.md#7-platform-administrators)).

## 3. Members

- Owners and Admins see email addresses, status and dates. Other members see names, roles and
  departments.
- **Suspend** stops access until the membership is reactivated. The account itself and other
  organizations are not affected.
- **Remove** and **Leave** end the access, the team memberships and headships. The record, past work
  and history are kept. Coming back needs a new invitation.
- Someone who leads a team must be replaced as leader before they can leave, be removed or be suspended.
- Every active organization keeps at least one active Owner.

## 4. Invitations

- The link works once and expires (7 days, changeable in the settings). It can be resent (a new link;
  the old one stops working) or cancelled.
- A person with an account logs in and joins; no second account is created. A new person chooses a
  password. The invitation only works for the address it was sent to.
- `ORGANIZATION_INVITATIONS_PER_HOUR` (default 30) limits invitations per organization.

## 5. Departments

Each member has one main department in each organization. The code is unique inside the
organization. The head must be an active member. A department with active members or teams cannot be
archived until they are moved.

## 6. Research teams

A team has a leader, members and an optional department. A member can join several teams. The leader
can be replaced but not simply removed. Restoring a team whose leader has left asks for a new leader.

## 7. Settings

| Key | Values | Default |
|---|---|---|
| `timezone` | IANA name, e.g. `Asia/Dhaka` | `UTC` |
| `language` | `en`, `bn` | `en` |
| `date_format` | `DD/MM/YYYY`, `YYYY-MM-DD`, `MM/DD/YYYY`, `DD MMM YYYY` | `DD/MM/YYYY` |
| `number_format` | `comma_dot`, `dot_comma`, `space_dot`, `south_asian` | `comma_dot` |
| `water_unit` | `mg/L`, `ug/L` | `mg/L` |
| `soil_sediment_unit` | `mg/kg`, `ug/kg` | `mg/kg` |
| `allowed_email_domains` | List of up to 50 domains; empty allows all | empty |
| `invitation_expiry_days` | 1 to 30 | `AUTH_INVITATION_EXPIRE_DAYS` (7) |
| `default_member_role` | `admin`, `department_head`, `member` | `member` |

The settings of samples are in [SAMPLES.md](SAMPLES.md#13-settings-of-the-organization), those of field work in
[FIELD.md](FIELD.md#14-settings). Project Managers can change the settings of field work, and no others.

Dates, numbers and units are shown with these settings. They change the display only; stored values
stay as they were reported. The order is: own preference (**Profile**, section **Display**), then the
organization, then the default of the platform. The language is only saved for now; translation is a
later step.

The settings page also shows how many members and projects the organization has and how much storage it uses.

## 8. Suspended and archived organizations

| Status | Members | Who sets it |
|---|---|---|
| Suspended | No access, from the next request on | A platform Administrator, with a reason |
| Archived | Can read everything, change nothing | The Owner or a platform Administrator, with the password |

Only a platform Administrator restores. Nothing is deleted in either case.

## 9. Security rules

| Situation | Answer |
|---|---|
| Not logged in | 401 |
| Email address not verified | 403 |
| An organization you do not belong to, or a record of another organization | **404**, the same as for an unknown ID |
| Your organization, but the permission is missing | 403 |
| Invalid input, wrong password | 422 |
| Not possible in the current state (e.g. last Owner) | 409 |

- Every request is decided by a policy on the server. IDs in the body are looked up inside the
  organization of the URL.
- Changes run in a transaction that locks the organization and checks the permission again, so two
  requests at the same time cannot remove the last Owner.
- Transferring ownership, archiving and making someone Owner need the password again.
- Logos: JPG, PNG or WebP up to 2 MB, stored privately. No SVG.
- The activity log keeps who, what, when, old and new value. Passwords and invitation tokens are
  never logged.

## 10. API reference

Requests to `/organizations/{id}` and below also need the header `X-Organization-Id` with the same ID,
except the logo and the platform actions. See [TENANCY.md, section 2](TENANCY.md#2-how-a-request-is-isolated).

Base URL `/api/v1`. Every route needs a signed-in, verified user. Lists accept `page` and `per_page`
(max 100). The response envelope is described in [BACKEND.md](BACKEND.md#response-format).

**The signed-in user**

| Method | Endpoint | Description |
|---|---|---|
| GET | `/auth/organizations` | Own organizations and the current one |
| PUT | `/auth/organizations/current` | `organization_id`. Remembers the choice |
| POST | `/auth/invitations/join` | `token`. Joins with the signed-in account |
| GET PUT | `/auth/preferences` | Own time zone, language, formats and units; `null` uses the organization's |

**Platform Administrators**

| Method | Endpoint | Description |
|---|---|---|
| GET | `/organizations` | `?search=`, `?type=`, `?status=`, `?owner=missing` |
| POST | `/organizations` | `name`, `code`, `organization_type`, `country`; optional `description`, `email`, `phone`, `website`, `address`, `city` |
| POST | `/organizations/{id}/owner` | `email`. First Owner only |
| POST | `/organizations/{id}/suspend`, `/restore` | `reason` for suspend |
| POST | `/organizations/{id}/support-access` | `reason`. Starts a visit |
| DELETE | `/support-access` | Ends the own visit |

**One organization** (`/organizations/{id}` + path)

| Method | Path | Needs | Description |
|---|---|---|---|
| GET | | `organization.view` | Profile, own role and permissions |
| PUT | | `organization.update` | Same fields as create; only the platform changes `code` |
| GET | `/overview` | `organization.view` | Counts |
| GET | `/activity` | Owner, Admin, platform | Activity log |
| GET | `/roles` | `organization.view` | Role matrix |
| GET POST DELETE | `/logo` | view / update | File field `logo` |
| GET PUT | `/settings` | `settings.manage` | Only the keys sent are changed. Owner and Admin can still read them while the organization is archived |
| GET PUT | `/settings/field` | `field.manage` or `settings.manage` | Only the settings of field work ([FIELD.md](FIELD.md#14-settings)) |
| GET | `/usage` | `settings.manage` | Members, projects and storage |
| POST | `/transfer-ownership` | `organization.transfer` | `member_id`, `current_password`. The previous Owner becomes Admin |
| POST | `/archive` | `organization.archive` | `current_password`, optional `reason` |
| POST | `/leave` | member | |
| GET | `/members`, `/members/{id}` | `members.view` | `?search=`, `?role=`, `?department=`, `?team=`, `?status=` |
| PUT | `/members/{id}/role` | `members.update` | `role`; `current_password` for `owner` |
| PUT | `/members/{id}/department` | `members.update` | `department_id` or `null` |
| POST | `/members/{id}/suspend`, `/reactivate` | `members.update` | |
| DELETE | `/members/{id}` | `members.remove` | |
| GET POST | `/invitations` | `members.invite` | `email`, optional `role`, `department_id` |
| POST | `/invitations/{id}/resend`, `/cancel` | `members.invite` | |
| GET POST PUT | `/departments`, `/departments/{id}` | view / `departments.manage` | `name`, `code`, `description`, `head_member_id` |
| POST | `/departments/{id}/archive`, `/restore` | `departments.manage` | |
| GET POST PUT | `/teams`, `/teams/{id}` | view / `teams.manage`, head, leader | `name`, `research_focus`, `description`, `department_id`; `leader_member_id` on create. Filters `?search=`, `?status=`, `?department=`, `?mine=1` |
| GET POST DELETE | `/teams/{id}/members`, `/teams/{id}/members/{member}` | view / may edit the team | `member_id` |
| PUT | `/teams/{id}/leader` | may edit the team | `member_id` |
| POST | `/teams/{id}/archive`, `/restore` | `teams.manage` or head | Restore: optional `leader_member_id` |

## 11. Upgrading from STEP 06

```bash
cd backend
php artisan migrate
```

- Existing `users.organization_id` links become memberships with the role Member. The column stays
  and now holds the organization last worked in.
- Organizations without a code get one.
- **Nobody is made Owner automatically.** Administrators find these organizations under
  Organizations with the filter **Without an Owner**.

## 12. For developers

| Part | Where |
|---|---|
| Roles and permissions | `app/Enums/OrganizationRole.php`, `OrganizationPermission.php` |
| Who may do what | `app/Support/Organizations/OrganizationAccess.php`, used by the policies |
| Business rules | `app/Services/Organizations/` |
| Lock, reload the user, authorize | `OrganizationTransaction` |
| Settings with defaults and rules | `app/Support/Organizations/SettingsCatalogue.php` |
| Pages | `frontend/src/pages/org/`, `frontend/src/components/organization/` |
| Tests | `backend/tests/Feature/Organizations/`, `frontend/src/tests/organizations.test.jsx` |

How to add a table or an endpoint of an organization: [TENANCY.md](TENANCY.md#3-add-a-table-safely).
