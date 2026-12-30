# Sampling planning

A sampling plan says where, how many and when to sample, before anybody goes to the field. It belongs to one
project. Its points are made by a method that can be explained in a paper and repeated exactly.

The points are rule-based suggestions. No AI is involved, and no coordinate leaves the server.

Related: [PROJECTS.md](PROJECTS.md) (projects and their roles), [SITES.md](SITES.md) (sampling sites),
[ACCESS.md](ACCESS.md) (platform roles), [TENANCY.md](TENANCY.md) (how data is kept apart),
[DATABASE.md](DATABASE.md) (tables).

**Contents**

1. [From a plan to sites](#1-from-a-plan-to-sites)
2. [Status and versions](#2-status-and-versions)
3. [Area and exclusion zones](#3-area-and-exclusion-zones)
4. [How distances and areas are calculated](#4-how-distances-and-areas-are-calculated)
5. [Grid](#5-grid)
6. [Random](#6-random)
7. [Stratified](#7-stratified)
8. [Along a line, and manual](#8-along-a-line-and-manual)
9. [Density, gaps and sample size](#9-density-gaps-and-sample-size)
10. [Repeating a plan](#10-repeating-a-plan)
11. [Reviewing points](#11-reviewing-points)
12. [Creating sites](#12-creating-sites)
13. [Schedule](#13-schedule)
14. [Export](#14-export)
15. [Who may do what](#15-who-may-do-what)
16. [API reference](#16-api-reference)
17. [Limits](#17-limits)
18. [Upgrading from STEP 10](#18-upgrading-from-step-10)

---

## 1. From a plan to sites

**Sampling plans → New plan.**

1. Choose the project, the name, the environment (soil, water, …) and the method.
2. Set the area: the study area of the project, a drawn shape, or a GeoJSON file.
3. Add exclusion zones and, for a stratified plan, the strata.
4. Enter the settings of the method and generate the points.
5. Review the points: accept, move, reject or replace each one.
6. A Project Manager approves the plan.
7. Create the sampling sites and plan the visits.

Every step on the map can also be done in a form or a table.

## 2. Status and versions

| Status | Meaning |
|---|---|
| Draft | Can be edited |
| Approved | Locked. Sites can be created and visits planned |
| Superseded | A newer version was approved |
| Archived | Put away. A Project Manager can restore it |

An approved plan is not edited. **New version** makes a draft from it, with a reason. When the draft is approved, the older
version becomes *superseded*. **Compare** shows two versions side by side: settings, number of points, density
and both sets of points on one map.

If two people edit the same draft, the second one to save is told so (409 `edit_conflict`). Nothing is
overwritten.

## 3. Area and exclusion zones

An area is one or more polygons in GeoJSON, WGS 84, longitude first. Holes are allowed.

An exclusion zone is a place where nobody can sample. Each one has a name and a reason: *building*,
*restricted*, *unsafe*, *no permission* or *other*. No point is generated inside a zone.

Uploaded files are checked before anything is saved: size, type of shape, coordinates on the Earth, closed
rings that do not cross themselves. The message names the shape that is wrong. Names from a file are kept as
plain text.

## 4. How distances and areas are calculated

Coordinates go in and out as WGS 84. Every calculation is done in metres, in a **Lambert azimuthal equal-area
projection** on the WGS 84 ellipsoid (EPSG method 9820), centred on the area of the plan. The centre is saved
with the points.

- Areas are exact in this projection, so an equal chance by area really is equal.
- Lengths are wrong by at most 0.02 % up to 250 km from the centre and 0.1 % up to 500 km.
- An area with a corner more than 250 km from its centre gives a warning. More than 500 km is refused.
- An area on both sides of the 180° meridian is refused.

The formulas are those of IOGP Guidance Note 7-2 and Snyder, *Map Projections: A Working Manual* (1987), chapter 24.

No geometry library is used. The few operations that are needed (projection, area, overlay, a fair random place, the
pieces of a line) are small classes in `backend/app/Support/Sampling`, each with its own tests. They have no database
or HTTP code in them. The server therefore needs no extension such as GEOS, and an update of a package can never
change the points of an old plan.

In the sections below, `A` is the usable area in m² (area minus exclusion zones) and `n` the number of points.

## 5. Grid

Points at equal distances. Good for mapping an area evenly.

| Setting | Meaning |
|---|---|
| Spacing `d`, or number of points | With a number, the spacing that comes closest is searched, in whole centimetres |
| Pattern | Square or triangular |
| Rotation | Degrees, counter-clockwise |
| Start | Random (from the seed) or a fixed place that is a point of the grid |

| Pattern | Distance between rows | Area per point | Expected points |
|---|---|---|---|
| Square | `d` | `d²` | `A / d²` |
| Triangular | `d · √3 / 2`; every second row is shifted by `d / 2` | `d² · √3 / 2` | `A / (d² · √3 / 2)` |

**Limits**

- The real number of points differs from the expected one, because the edge of the area cuts through the grid.
- An exact number is not always possible. The closest one is used, and the number is shown.
- If something in the area repeats with the same distance as the grid (furrows, streets), the results are biased. Turn the
  grid or change the spacing.
- With a fixed start the places are not random, so statistics that need a random sample do not apply.

## 6. Random

Every square metre of the usable area has the same chance.

The usable area is cut into flat trapezoids. For each point, one trapezoid is drawn with the probability
`area of the trapezoid / A`, and then a place inside it, evenly. This gives the same chance everywhere, also in areas
with holes and several parts.

With a minimum distance, a place that is too close to an earlier point is thrown away and drawn again (simple
sequential inhibition).

| Setting | Meaning |
|---|---|
| Number of points `n` | |
| Minimum distance | Optional, in metres |
| Maximum attempts | At most 1,000,000. Without a value: `200 · n`, but at least 10,000 |
| Seed | See [section 10](#10-repeating-a-plan) |

**Limits**

- Random points form clusters and leave gaps. That is normal.
- With a minimum distance the points are not fully independent of each other any more.
- If the points do not fit within the attempts, nothing is saved, and the message says how many could be placed. A plan
  never gets fewer points without saying so.

## 7. Stratified

The area is divided into strata, for example land use classes, and every stratum gets its own points. Strata are
drawn, or come from a property of a GeoJSON file.

| Share | Weight `w` of a stratum |
|---|---|
| Equal | 1 |
| By area | Its usable area |
| Custom | The number entered |

The points of stratum `i` are `n · wᵢ / Σw`, rounded with the **largest remainder method**: every stratum gets the whole
part, and the points that are left go to the largest remainders. The sum is always exactly `n`.

With a minimum per stratum, strata below it get the minimum, and the rest is shared again between the others.

Inside a stratum the points are random ([section 6](#6-random)) or a grid ([section 5](#5-grid)). A minimum distance
also holds between points of neighbouring strata. A grid is turned degree by degree until it gives exactly
the number that is needed.

**Before the points are made, the builder checks the strata:**

- Where strata overlap, the place belongs to the first one in the list.
- Parts of the area without a stratum get no points.
- A stratum outside the usable area gets no points.

Overlaps and uncovered parts are shown on the map with their size, and have to be confirmed.

**Limits**

- With *equal*, *custom* or a minimum, the strata are sampled with different densities. A mean for the whole area then
  has to be weighted: `x̄ = Σ (Aᵢ / A) · x̄ᵢ`.
- One point in a stratum gives no information about the variation in it. Two is the least, more is better.

## 8. Along a line, and manual

**Along a line**, for rivers, roads and transects. The line is drawn or uploaded.

| Setting | Where the points are |
|---|---|
| Spacing `d` and start `s` | At `s, s + d, s + 2d, …` metres along the line, up to its end |
| Number of points `n` | From one end to the other, `L / (n − 1)` apart. A single point is in the middle |

`L` is the length of the line. With a number of points, only the parts of the line outside the exclusion zones count.
With a spacing, points in an exclusion zone are left out, and a note says how many.

**Limits**

- Distances run along the line as it was drawn. A coarse line is shorter than the real river.
- A line of several parts is followed part by part, in the order of the file.
- Points along a line describe the line, not the area around it.

**Manual**: every point is placed by hand, by clicking or by typing coordinates, with a reason. This is judgement
sampling. It cannot be used for statistics about the whole area.

In a plan of any method, points can be added by hand.

## 9. Density, gaps and sample size

| Value | Formula |
|---|---|
| Density | `n / A`, in points per km². For a line, points per km |
| Area per point | `A / n` |
| Distance to the nearest point | Mean, minimum and maximum over all points |

Points that are rejected or replaced do not count.

**Target density.** A target needs a source, such as a guideline or a paper. The app compares the plan with the
target. It never says that a density is sufficient: that depends on the question and on how much the values vary.

**Gaps** are the places farthest from any point. They are looked for on a fine grid of about 3,000 places, so their
position is exact to `√(A / 3000)`. A gap is called large when it is farther from a point than `√(A / n)`, the side of a square with the
average area per point.

**Sample size helper**, for estimating a mean:

```text
n = (z · s / E)²        rounded up, at least 2
```

`s` is the expected standard deviation, `E` the accepted error in the same unit, and `z` comes from the confidence level:

| Confidence | 80 % | 90 % | 95 % | 98 % | 99 % |
|---|---|---|---|---|---|
| z | 1.2816 | 1.6449 | 1.9600 | 2.3263 | 2.5758 |

This is guidance only. It assumes independent random samples, a mean that is roughly normally distributed, and a known
standard deviation. Heavy metal concentrations are often skewed, and places close together are often alike. Then more
samples are needed.

## 10. Repeating a plan

With every generation the plan saves its complete input (method, settings, area, zones, strata), the random seed and
the version of the algorithm (now `1.0`). The same input with the same version gives the same points, to the last digit.

- The seed is a whole number from 0 to 2,147,483,647. Without one, the server draws it and shows it.
- Random numbers come from xoshiro256\*\*, started from the seed with SplitMix64. The upper 53 bits of each value are used.
- For another selection with the same settings, change the seed.

Decisions made afterwards (moved, rejected, replaced, added) are kept with their reason, and the old coordinates stay in the plan.

## 11. Reviewing points

| Action | What happens |
|---|---|
| Accept | One point, or all that have no decision yet |
| Reject | Needs a reason. The point stays in the plan |
| Move | Needs a reason. The first coordinates are kept |
| Replace | Needs a reason. A new point stands for the old one |
| Use an existing site | For a site of the project within 100 m |
| Suggest | Up to 5 new points in the largest gaps |
| Background | Marks the point as a background (reference) location |

If a point is moved into an exclusion zone, out of the area or into another stratum, the app warns but saves it. Points
within 100 m of an existing site are marked. The builder reminds you when the plan has no background location.

Generating again removes the points of the draft. If some were already reviewed or added by hand, you are asked first.

## 12. Creating sites

A Project Manager presses **Create sites** in an approved plan and chooses the site type. Every accepted point becomes a
sampling site with the status *Planned*, its own site ID and a link to the plan.

- A point remembers its site, so pressing it twice, or two people pressing it at the same time, makes no duplicates.
- A point that uses an existing site makes no new one.
- 250 sites are made per request. The app goes on until all are done, and can be asked again after an interruption.

## 13. Schedule

A visit has a first and last day, points (all or some), a team with a leader, equipment and notes.

| Repeat | Days |
|---|---|
| Weekly | Every 7 days |
| Monthly, quarterly | The same day of the month. In a shorter month, its last day |
| Seasonal | The same distance from the first day of each season, never later than its last day |

A visit is repeated a number of times or until a day, at most 200 times. Seasons are entered by the project, because they differ
between countries. They may run over the new year.

When the day of a repeated visit changes, the app asks: only this one, or this and all later ones.

| Status | Set by |
|---|---|
| Planned, in progress, completed | The team or a Project Manager |
| Missed, cancelled | The same, with a reason |
| *Overdue* | Nobody. It is worked out: the last day is over in the time zone of the organization, and the visit is still planned or in progress |

Visits outside the dates of the project, and people with two visits on the same day, get a warning.

**Schedule** in the sidebar shows the visits of all your projects as a calendar or a list. Visits are whole days, so a
time zone never shifts them.

A visit is carried out in **Field Mode** on a phone: [FIELD.md](FIELD.md). In the plan, **Required in each visit** sets the
blanks, duplicates and photos that the review of a visit asks for.

## 14. Export

| File | Content |
|---|---|
| CSV | All points with status, stratum, reasons, first coordinates and site ID |
| GeoJSON | The same, for GIS software |
| GPX | Waypoints for a GPS device, without rejected and replaced points |
| iCalendar | The visits, for a calendar app |
| Method summary | Text for the methods section of a paper: method, settings, seed, density, and every point that was changed and why |
| Field sheet | A page for printing, with a map and space to write |

A CSV cell that starts with `=`, `+`, `-` or `@` could run as a formula in a spreadsheet, so it gets an apostrophe in
front. Numbers such as a negative longitude stay as they are.

## 15. Who may do what

Within a project:

| | Project Manager | Researcher | Laboratory Analyst | Viewer |
|---|:---:|:---:|:---:|:---:|
| See approved plans and their visits | ✓ | ✓ | ✓ | ✓ |
| See drafts, superseded and archived plans | ✓ | ✓ | ✓ | |
| Create and edit drafts, generate and review points | ✓ | ✓ | | |
| Update the status and notes of a visit | ✓ | in its team | | |
| Approve, archive, restore, create sites, plan visits | ✓ | | | |

- The platform role must allow it too (`sampling_plans.view`, `.create`, `.manage`, see [ACCESS.md](ACCESS.md)).
- Not in the project: 404. In the project, but not allowed: 403.
- In projects that are **On Hold, Completed or Archived**, plans and visits are read-only for everybody (409).

## 16. API reference

Paths are below `/api/v1`. They need a signed-in, verified user and the header `X-Organization-Id`.

| Method | Path | Notes |
|---|---|---|
| GET | `/sampling-plans`, `/projects/{id}/sampling-plans` | `search`, `status`, `method`, `project_id`, `page`, `per_page` |
| POST | `/projects/{id}/sampling-plans` | `name`, `sample_environment`, `method`; the rest is optional |
| GET | `/sampling-plans/sample-size` | `deviation`, `margin`, `confidence` |
| GET PUT | `/sampling-plans/{id}` | PUT: `version` and the changed fields |
| GET PUT | `/sampling-plans/{id}/strata` | `version`, `zones` (`name`, `geometry`, `weight`), or `file` (GeoJSON) and `field` (the property) |
| GET PUT | `/sampling-plans/{id}/exclusions` | `version`, `zones` (`name`, `geometry`, `reason`), or `file` and `reason` |
| POST | `/sampling-plans/{id}/check` | Areas, strata and warnings, without making points |
| POST | `/sampling-plans/{id}/generate` | `version`, `confirm` (`strata`, `points`) |
| GET DELETE | `/sampling-plans/{id}/generate` | Progress; cancel |
| GET | `/sampling-plans/{id}/map` | Shapes, grid lines, density, gaps |
| GET POST | `/sampling-plans/{id}/points` | GET: `status`, `stratum`. POST: `latitude`, `longitude`, `reason`, `is_background` |
| POST | `/sampling-plans/{id}/points/decide` | `action` (`accept`, `reject`, `reset`), `points`, `reason` |
| POST | `/sampling-plans/{id}/points/suggest` | `count`, 1 to 5 |
| PUT | `/sampling-plans/{id}/points/{point}` | `latitude`, `longitude` and `reason`; or `sampling_site_id`; or `is_background` |
| POST | `/sampling-plans/{id}/points/{point}/replace` | `latitude`, `longitude`, `reason` |
| POST | `/sampling-plans/{id}/approve` | `version` |
| POST | `/sampling-plans/{id}/archive`, `/restore` | Optional `reason` for archive |
| GET POST | `/sampling-plans/{id}/versions` | POST: `reason` |
| POST | `/sampling-plans/{id}/create-sites` | `site_type`, `type_description`. Answers `created` and `left` |
| GET POST | `/sampling-plans/{id}/visits` | `start_date`, `end_date`, `point_ids`, `members`, `leader_id`, `equipment`, `notes`, `every`, `count` or `until`, `seasons` |
| PUT | `/sampling-plans/{id}/visits/{visit}` | The same without the repetition, with `version` and `scope` (`one`, `following`) |
| PUT | `/sampling-plans/{id}/visits/{visit}/status` | `status`, `reason`, `notes`, `version` |
| GET | `/sampling-plans/{id}/history` | Changes with old and new values |
| GET | `/sampling-plans/{id}/export` | `format=csv`, `geojson`, `gpx`, `ics`, `txt` or `sheet` |
| GET | `/sampling-visits` | `project_id`, `from`, `to`, `status` (also `overdue`), `mine` |

`settings` of a plan, by method:

| Method | Settings |
|---|---|
| `grid` | `by` (`spacing`, `count`), `spacing`, `count`, `pattern` (`square`, `triangular`), `rotation`, `start` (`fixed`, `random`), `start_point`, `seed` |
| `random` | `count`, `min_distance`, `max_attempts`, `seed` |
| `stratified` | `count`, `share` (`equal`, `area`, `custom`), `minimum`, `placement` (`random`, `grid`), `pattern`, `rotation`, `start`, `min_distance`, `max_attempts`, `seed` |
| `line` | `by`, `spacing`, `count`, `offset` |
| `manual` | None |

| Status | Meaning |
|---|---|
| 403 | You see the plan, but may not do this |
| 404 | No such plan, or you may not see it |
| 409 `edit_conflict` | Somebody else saved first. Load the plan again |
| 409 `plan_locked` | The plan is not a draft. Make a new version |
| 409 `draft_exists` | There is already a draft of this plan |
| 409 `points_removed` | The change would remove the points. Send it again with `remove_points: true` |
| 409 `confirm_strata`, `confirm_points` | Send it again with the word in `confirm` |
| 409 `choose_scope` | The visit is repeated. Send `scope` |
| 409 | The project is read-only |
| 422 | A value or a shape is wrong, or the points do not fit |

## 17. Limits

| | |
|---|---|
| Points per plan | 5,000 |
| Corners of all shapes in one file | 5,000 |
| Size of an uploaded file | 2 MB |
| Strata, exclusion zones | 200 each |
| Distance from the centre of the area | 500 km |
| Repetitions of a visit | 200 |

Up to 1,000 expected points are generated at once. Larger plans go to the queue, with progress and a cancel button. For
these a worker must be running:

```bash
cd backend
php artisan queue:work
```

## 18. Upgrading from STEP 10

Back up the database, then run `php artisan migrate`. Two migrations add 6 tables and 2 permissions
(`sampling_plans.view` and `sampling_plans.create`). They change no existing record.

Until they have run, the pages of sampling plans **and of sampling sites** give an error, because a site shows the plan it came from.
After a `migrate:rollback` the plans, points and visits are gone. The sites made from them stay.
