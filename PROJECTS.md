# Projects

How a research team plans, runs and closes a heavy-metal study in MetalIndex. Sampling sites,
samples, results and reports all belong to a project.

Related: [ORGANIZATIONS.md](ORGANIZATIONS.md) (people of an organization), [ACCESS.md](ACCESS.md)
(platform roles), [TENANCY.md](TENANCY.md) (how data is kept apart), [BACKEND.md](BACKEND.md) (API
conventions), [DATABASE.md](DATABASE.md) (tables).

**Contents**

1. [Create a project](#1-create-a-project)
2. [Roles in a project](#2-roles-in-a-project)
3. [Status](#3-status)
4. [Objectives and progress](#4-objectives-and-progress)
5. [Study area](#5-study-area)
6. [Researchers](#6-researchers)
7. [Timeline](#7-timeline)
8. [Archive, delete, duplicate](#8-archive-delete-duplicate)
9. [Two people edit at the same time](#9-two-people-edit-at-the-same-time)
10. [Projects saved in the browser](#10-projects-saved-in-the-browser)
11. [API reference](#11-api-reference)
12. [Upgrading from STEP 08](#12-upgrading-from-step-08)

---

## 1. Create a project

**Projects → New project** goes through six steps: Basic details, Objectives, Study area,
Researchers, Timeline, Review. A title is enough to save a draft. Stop at any step and go on later
with **Finish setup**.

- An empty code becomes the next number of the organization, for example `MI-2026-001`. Two people who
  create at the same moment get different codes.
- Whoever creates the project is its first Project Manager.

## 2. Roles in a project

Each person has one role per project.

| | Project Manager | Researcher | Laboratory Analyst | Reviewer | Viewer | Owner or Admin of the organization |
|---|:---:|:---:|:---:|:---:|:---:|:---:|
| See the project and its plan | ✓ | ✓ | ✓ | ✓ | ✓ | ✓, every project |
| Status of own objectives | ✓ | ✓ | | | | |
| Status of own milestones | ✓ | ✓ | ✓ | | | |
| Change details, objectives, study area, timeline | ✓ | | | | | |
| Add and remove people | ✓ | | | | | Only name a Project Manager |
| Change status, archive, restore, delete a draft | ✓ | | | | | |

- To change anything else, an Owner or Organization Admin joins the project as Project Manager.
- A platform Administrator can do everything a Project Manager can, in every project.
- The platform role must allow it too: a Project Manager needs `projects.update` for the details, plan
  and status, `projects.manage_members` for people and `projects.delete` to archive. Somebody whose
  platform role has no `projects.update` cannot be made Project Manager, unless they are Owner or Admin of the organization.
- Creating and duplicating need `projects.create`.
- Not in the project: 404. In the project, but not allowed: 403.
- Everything is checked in the API (`app/Policies/RecordPolicy.php`); the pages only hide what would be refused.

## 3. Status

| From | To | Reason needed |
|---|---|:---:|
| Draft | Active | |
| Active | On Hold | ✓ |
| Active | Completed | |
| On Hold | Active, Completed | |
| Completed | Active (reopen) | ✓ |
| Draft, On Hold, Completed | Archived | ✓ |
| Archived | The status before | |

An active project must be put on hold or completed before it can be archived.

To become **Active** a project needs a title, a start date, at least one objective, a study area and an
active Project Manager. The answer lists what is missing. An active project cannot lose any of these.

**Completed and Archived projects are read-only**, for everybody and for everything in them: sites,
samples, results, files and reports too. The API answers 409. **On Hold** also stops changes to
sampling sites.

## 4. Objectives and progress

An objective has a title, description, owner, status (Not Started, In Progress, Achieved, Dropped), and
optionally a target date and a measure of success. Project Managers sort them.

**Progress = achieved objectives ÷ objectives that were not dropped.** Without objectives there is no
progress to show, not 0 %.

## 5. Study area

Name, country, division, district, sub-district, land use and known pollution sources. The boundary is
optional: draw it on the map, or upload GeoJSON.

| Rule for a boundary | |
|---|---|
| Kind | One Polygon or MultiPolygon, also inside a Feature or a FeatureCollection with one feature |
| Size | At most 1 MB and 2,000 points |
| Points | Longitude first (−180 to 180), then latitude (−90 to 90) |
| Outline | Closed, at least three corners, does not cross itself |

The area in km² is measured on the surface of the Earth, not on the flat map.

## 6. Researchers

- Only active members of the organization can be added. Other people join the organization first.
- A project always keeps at least one active Project Manager. This holds even when two managers remove
  each other at the same moment.
- Removing a person ends the access at once. Their work and their name on it stay.
- Leaving the organization ends the access to its projects as well.

## 7. Timeline

A milestone has a title, category (planning, sampling, laboratory, analysis, reporting), start and due
date, owner and status (Planned, In Progress, Done, Cancelled). The page shows a list or a chart; phones
show the list.

- **Overdue** is not stored. It follows from the due date and today's date in the time zone of the
  organization.
- Milestones stay inside the project dates. New project dates first show which milestones would move.
- An empty timeline can start with five usual milestones. They are edited like any other.

## 8. Archive, delete, duplicate

- **Archive** hides the project from the list and makes it read-only. Nothing is lost.
  Filter the list by *Archived* to find it.
- **Delete** is permanent and only for a draft without sites, samples, files or results. Type the
  project code to confirm.
- **Duplicate** copies the details, objectives and study area into a new draft. People, dates,
  milestones, samples and results are not copied.

## 9. Two people edit at the same time

Each record has a `version`. If somebody else saved in the meantime, your save is refused with a message
and nothing is overwritten. The activity page shows who changed what and when, with the old and the new
value.

## 10. Projects saved in the browser

The first dashboard kept projects in the browser. If there are any, the Projects page offers to import them.

- A preview shows what can be imported and what is wrong with the rest. Only selected projects are sent.
- Each one becomes a draft that you lead. Its place becomes the name of the study area.
- Importing twice does not create a second copy.
- The copy in the browser stays until you choose to remove it.
- Sites are imported on the Sampling sites page ([SITES.md](SITES.md#12-sites-saved-in-the-browser)). Samples
  in the browser are not imported, changed or deleted.

## 11. API reference

Paths are below `/api/v1`. They need a signed-in, verified user and the header `X-Organization-Id`.

| Method | Path | Notes |
|---|---|---|
| GET | `/projects` | Filters below. Archived projects only with `status=archived` |
| GET | `/projects/export` | The same filters, as CSV |
| POST | `/projects` | `name`; optional `project_code`, `summary`, `description`, `research_type`, `environments`, `target_metals`, `start_date`, `end_date`, `funding_source`, `grant_number`, `keywords` |
| POST | `/projects/import` | `projects` (at most 100), `preview`. One result per row: `ready`, `exists`, `imported` or `invalid` |
| GET | `/projects/{id}` | With objectives, study area, next milestones, recent activity, `missing`, `next_statuses` and `can` |
| PUT | `/projects/{id}` | `version` and the changed fields; `adjust_milestones` |
| DELETE | `/projects/{id}` | `code` |
| POST | `/projects/{id}/status` | `status`, `reason` |
| POST | `/projects/{id}/archive`, `/restore` | `reason` for archive |
| POST | `/projects/{id}/duplicate` | Optional `name` |
| GET | `/projects/{id}/activity` | 20 per page |
| GET | `/projects/{id}/progress` | Numbers of sampling, laboratory and QA/QC |
| GET POST | `/projects/{id}/objectives` | `title`, `description`, `owner_id`, `status`, `target_date`, `success_measure` |
| PUT | `/projects/{id}/objectives/order` | `ids`: all objectives in the new order |
| PUT DELETE | `/projects/{id}/objectives/{objective}` | `version` for PUT |
| PUT | `/projects/{id}/objectives/{objective}/status` | `status`. Also for its owner |
| GET PUT | `/projects/{id}/study-area` | `name`, `country`, ..., `boundary`, `version` (`null` the first time) |
| GET POST | `/projects/{id}/milestones` | `title`, `category`, `start_date`, `due_date`, `description`, `owner_id`, `status` |
| POST | `/projects/{id}/milestones/starter` | Only on an empty timeline |
| PUT DELETE | `/projects/{id}/milestones/{milestone}` | `version` for PUT |
| PUT | `/projects/{id}/milestones/{milestone}/status` | `status`. Also for its owner |
| GET POST | `/projects/{id}/members` | `user_id`, `member_role`, `responsibility`, `joined_at`. POST again changes the role |
| DELETE | `/projects/{id}/members/{user}` | |
| GET | `/projects/{id}/candidates` | People who can be added |

Filters of the list: `search`, `status`, `research_type`, `environment`, `metal_id`, `manager_id`, `from`,
`to`, `mine`, `sort` (`name`, `project_code`, `status`, `start_date`, `end_date`, `created_at`, `updated_at`),
`direction`, `page`, `per_page`.

| Status | Meaning |
|---|---|
| 403 | You see the project, but may not do this |
| 404 | No such project, or you are not in it |
| 409 `edit_conflict` | Somebody else saved first. Load the record again |
| 409 `milestones_outside_dates` | `data.milestones` lists the ones that would move. Send it again with `adjust_milestones: true` |
| 409 | The project is read-only, or this change of status is not allowed |
| 422 | A value is wrong, or something is missing before the project can be active |

## 12. Upgrading from STEP 08

Back up the database, then run `php artisan migrate`. Two migrations change the data like this:

| Before | After |
|---|---|
| Status *planning* | *Draft* |
| Text field with the objectives | The first objective; long text goes to its description |
| Archived (soft-deleted) projects | Status *Archived*, and they remember the status before |

No project is lost, and `migrate:rollback` turns the changes back. After a rollback the fields that are new in
STEP 09 are gone.
