# Sampling sites

A sampling site is one exact place, described so that anyone can find it again and trust its
coordinates. It belongs to one project. Samples are taken at sites.

Related: [PROJECTS.md](PROJECTS.md) (projects and their roles), [SAMPLING.md](SAMPLING.md) (plans that sites can come from), [ACCESS.md](ACCESS.md) (platform
roles), [TENANCY.md](TENANCY.md) (how data is kept apart), [BACKEND.md](BACKEND.md) (API conventions),
[DATABASE.md](DATABASE.md) (tables).

**Contents**

1. [Register a site](#1-register-a-site)
2. [Site ID](#2-site-id)
3. [Coordinates](#3-coordinates)
4. [Administrative area](#4-administrative-area)
5. [Site type and purpose](#5-site-type-and-purpose)
6. [Planned depths](#6-planned-depths)
7. [Photos](#7-photos)
8. [Notes](#8-notes)
9. [Archive, restore, delete](#9-archive-restore-delete)
10. [Who may do what](#10-who-may-do-what)
11. [Import and export](#11-import-and-export)
12. [Sites saved in the browser](#12-sites-saved-in-the-browser)
13. [Live data](#13-live-data)
14. [API reference](#14-api-reference)
15. [Upgrading from STEP 09](#15-upgrading-from-step-09)

---

## 1. Register a site

**Sampling sites → Register site.** Name, project, site type and coordinates are required; everything else
can be added later. **Save and add another** keeps the project and opens an empty form.

The list has search, sorting, filters (project, type, status, purpose, area, date) and a map. Archived sites
are hidden until you filter by *Archived*.

## 2. Site ID

The ID comes from the project code: `MI-2026-001-S001`, `MI-2026-001-S002`, and so on.

- MetalIndex gives the ID. It cannot be typed or changed.
- Two people who register at the same moment get different IDs.
- The ID of an archived or deleted site is never given again.
- The label your team uses itself goes into **Field code**.

## 3. Coordinates

All coordinates are WGS84. They are stored as decimal degrees with 7 places (about 1 cm).

| Way | Notes |
|---|---|
| Type them | `23.7104123`, or degrees, minutes and seconds such as `23°42'37.5"N`. Always works |
| Map | Click the map or drag the pin. **Map tools** has the map styles (**Satellite**: sharp pictures of the river and the land, **Latest**: the newest photo) and the layers |
| Device GPS | Shows the accuracy in metres and can be tried again. Warns above 20 m |

The browser gives its position only on **HTTPS or localhost**. A phone that opens the app through
`http://192.168.x.x` cannot use GPS; typing and the map still work.

| Check | What happens |
|---|---|
| Latitude outside ±90 or longitude outside ±180 | Refused |
| 0, 0 | Must be confirmed |
| Values look exchanged | A hint. MetalIndex never exchanges them itself |
| Outside the study area | A warning, not a stop |
| Within 10 m of another site of the project | A warning, not a stop |
| Site already has samples | A change needs a reason. The history keeps the old and the new place |

## 4. Administrative area

Country, division, district, sub-district (upazila), union or ward, village and postal code. For
Bangladesh the first three levels are lists; the rest, and other countries, are free text. The form
suggests the area from the coordinates and the person confirms it.

- The list is `frontend/src/data/geo/areas.json`, from
  [geoBoundaries BGD ADM3](https://data.humdata.org/dataset/administrative-boundaries-of-bangladesh-as-of-2015)
  (Bangladesh Bureau of Statistics, OCHA ROAP), 2020, licence **CC BY 3.0 IGO**. Upazilas created later are
  missing and can be typed.
- The suggestion is worked out in the browser. No address service receives the coordinates.
- Maps load pictures of the area on the screen from OpenStreetMap, from Esri after **Satellite** is
  pressed, and from NASA after **Latest** is pressed. These servers can see which area is viewed, but not the names or data of a site.
- Every dashboard map shows division borders, district borders and main rivers; **Map tools** hides them.
  The dashboard of each role has a map of the sites its user may see, and asks for changes every 20 seconds.
- The button **Go to my location** only moves the map. It does not save the position or fill in the coordinates.
- **Satellite** is sharp, but the photos can be years old. **Latest** is usually a few days old and shows its date,
  with buttons for older photos of the last 30 days. It shows 30 m per pixel, and clouds can hide the place.
  Neither is live video: a satellite passes only every few days.

## 5. Site type and purpose

| Group | Types | Extra fields |
|---|---|---|
| Surface water | River, Canal | Name of the water, flow direction, distance from the source |
| Surface water | Lake, Pond, Wetland, Coastal | |
| Groundwater | Tube well, Dug well | Total depth, use, owner, installation year |
| Soil | Agricultural, Industrial, Urban, Roadside, Landfill | Crop, soil texture (USDA classes) |
| Sediment | Riverbed, Lakebed | |
| Other | Other | A description is required |

If a new type has other extra fields, the form asks before it removes values.

Purpose: Impact, Upstream, Downstream, Background or control, Reference.

## 6. Planned depths

Up to 20 intervals, in cm or m, measured from the ground, the water surface or the bed. The value and unit
you typed are kept, next to the value in metres.

- The upper end is not deeper than the lower end, and nothing is negative.
- Intervals from the same surface do not overlap. 0–15 and 15–30 only touch, which is fine.
- These are plans. The real depth of a sample belongs to the sample.

## 7. Photos

JPG, PNG or WebP, up to 10 MB each and 20 per site, from a file or the phone camera. Each has a caption,
direction, date and author, and one is the cover.

- The API checks the content of the file, not its name.
- Photos are saved again without the hidden location and device details.
- If the photo was taken more than 500 m from the site, the page says so.
- Photos are private files. Only people who see the site can open them.
- A failed upload can be tried again without choosing the photo a second time.
- The list and the map popups show the cover, or "No photo".

### Example photos

The type cards of the form, and the page of a site without photos, show an example of the site **type**. An
example is never a photo of the site:

- On the page of a site it carries the label "Example of a river, not this site" and disappears with the first
  uploaded photo.
- The files are in `frontend/src/assets/site-types/`, their authors, licenses and sources in `credits.json`
  there. `frontend/src/lib/examplePhotos.js` maps each type to its photo. The type Other has none.
- The API does not know them, so they are never in the photo list, the cover, the count, an export or a report.
- They keep their own Creative Commons licenses. The page `/photo-credits` lists all of them.

A site that a researcher proposes during a visit has the status *proposed* until a Project Manager approves or refuses it
([FIELD.md](FIELD.md#4-a-visit-from-start-to-signature)).

## 8. Notes

A note has a category: General, Access, Safety, Pollution source, Weather or Observation. Notes can be
pinned. Authors edit their own notes, which are then marked as edited. A Project Manager can remove notes;
the activity log records it.

## 9. Archive, restore, delete

- **Archive** hides the site and makes it read-only. **Restore** brings it back with the status it had.
- **Delete** is permanent and only for a site without samples. Type the site ID to confirm. Photos, notes and
  depths are deleted with it.

## 10. Who may do what

| | Project Manager | Researcher | Laboratory Analyst, Reviewer | Viewer |
|---|:---:|:---:|:---:|:---:|
| See sites, photos and depths | ✓ | ✓ | ✓ | ✓ |
| See access directions, access and safety notes | ✓ | ✓ | ✓ | |
| Register, edit and import sites; add photos and notes | ✓ | ✓ | | |
| Archive, restore, delete; remove notes | ✓ | | | |

- The platform role must allow it too (`sampling_sites.*`, see [ACCESS.md](ACCESS.md)).
- Not in the project: 404. In the project, but not allowed: 403.
- In projects that are **On Hold, Completed or Archived**, sites are read-only for everybody (409).

## 11. Import and export

**Import CSV**, up to 1,000 rows:

1. Choose the project and the file. A template can be downloaded.
2. Match the columns of the file with the fields.
3. Look at the preview. Every wrong row says what is wrong.
4. Confirm. The right rows are saved and the wrong ones are left out.

A row without a country gets the country of the study area. Importing the same row twice does not create a second site. Depths are written like
`0-15 cm ground; 15-30 cm ground`.

**Export** gives the filtered list as CSV or GeoJSON. In CSV files, text that a spreadsheet could run as a
formula is made harmless. Negative coordinates stay numbers.

## 12. Sites saved in the browser

The first dashboard kept sites in the browser. If there are any, the Sampling sites page offers to import them.

- Choose the project for each group, look at the preview, then import.
- The copy in the browser stays until you choose to remove it.
- Samples in the browser are not changed.

## 13. Live data

Pages that show data ask the API again every 20 seconds, and when you come back to the tab. They stop while the
tab is hidden and after 30 minutes without use. A form you are filling in is not overwritten: if somebody
else saved first, your save is refused with a message.

## 14. API reference

Paths are below `/api/v1`. They need a signed-in, verified user and the header `X-Organization-Id`.

| Method | Path | Notes |
|---|---|---|
| GET | `/sites`, `/projects/{id}/sites` | Filters below |
| GET | `/sites/points` | For maps: at most 1,000 with their cover, and `meta.total` and `meta.shown` |
| GET | `/sites/export` | `format=csv` or `geojson`, with the same filters |
| GET | `/sites/import-template` | CSV |
| GET | `/projects/{id}/sites/check` | `latitude`, `longitude`, `except`. Warnings: `zero`, `outside_area`, `swapped`, `nearby` |
| POST | `/projects/{id}/sites` | `site_name`, `site_type`, `latitude`, `longitude`; the rest is optional. `confirm_zero` |
| POST | `/projects/{id}/sites/import` | `file` and `columns[field]`, or JSON `sites`; `preview` |
| GET | `/sites/{id}` | |
| PUT | `/sites/{id}` | `version` and the changed fields; `reason`, `confirm_zero`, `confirm_details` |
| DELETE | `/sites/{id}` | `code` |
| POST | `/sites/{id}/archive`, `/restore` | Optional `reason` for archive |
| GET | `/sites/{id}/history` | Changes with old and new values |
| GET PUT | `/sites/{id}/depths` | `depths`: `measured_from`, `min_depth`, `max_depth`, `unit` |
| GET POST | `/sites/{id}/photos` | `photo`, `caption`, `direction`, `taken_on` |
| PUT DELETE | `/sites/{id}/photos/{photo}` | |
| GET | `/sites/{id}/photos/{photo}/image` | `size=thumb`, `download=1` |
| GET POST | `/sites/{id}/notes` | `category`, `body`, `is_pinned` |
| PUT DELETE | `/sites/{id}/notes/{note}` | |

Filters: `project_id`, `search`, `site_type`, `purpose`, `site_status`, `area`, `from`, `to`, `sort` (`site_code`,
`site_name`, `site_type`, `site_status`, `district`, `created_at`, `updated_at`), `direction`, `page`, `per_page`.

| Status | Meaning |
|---|---|
| 403 | You see the site, but may not do this |
| 404 | No such site, or you are not in its project |
| 409 `edit_conflict` | Somebody else saved first. Load the site again |
| 409 `details_removed` | The new type would remove values. Send it again with `confirm_details: true` |
| 409 | The project or the site is read-only |
| 422 | A value is wrong, `confirm_zero` is missing, or a `reason` is needed |

## 15. Upgrading from STEP 09

Back up the database, then run `php artisan migrate`. Two migrations change the data like this:

| Before | After |
|---|---|
| Types *reservoir*, *groundwater*, *well*, *mining area*, or a type that did not fit its environment | *Other*, with the old type in words |
| River or lake with the environment sediment | *Riverbed* or *Lakebed* |
| Status *decommissioned* | *Inactive*, with a note that says so |
| Archived (soft-deleted) sites | Status *Archived*, and they remember the status before |
| Project Managers could only see sites | They may also register, edit, archive and delete them |

Site IDs that exist already stay as they are. The old path `/sampling-sites` is replaced by `/sites`. After a
`migrate:rollback` the fields, depths and notes that are new in STEP 10 are gone.
