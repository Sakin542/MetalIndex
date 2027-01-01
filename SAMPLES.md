# Sample management

Every sample has one ID that never changes, a complete field record and a history that nobody can edit. So a
laboratory result can be traced to the place, time, depth and handling of its sample. Everybody in the project sees
a change within about a second.

Labels and scanning have a guide of their own: [TRACKING.md](TRACKING.md). Handovers, laboratory receipt, storage and
disposal: [CUSTODY.md](CUSTODY.md).

Related: [SITES.md](SITES.md) (sampling sites), [SAMPLING.md](SAMPLING.md) (plans and visits), [ACCESS.md](ACCESS.md)
(platform roles), [TENANCY.md](TENANCY.md) (how data is kept apart), [DATABASE.md](DATABASE.md) (tables),
[SPATIAL.md](SPATIAL.md) (WebSocket server in production).

**Contents**

1. [Setup](#1-setup)
2. [Live updates](#2-live-updates)
3. [Sample ID and field ID](#3-sample-id-and-field-id)
4. [Types and their fields](#4-types-and-their-fields)
5. [Collection](#5-collection)
6. [Date and time](#6-date-and-time)
7. [Depth](#7-depth)
8. [Containers, preservation and holding time](#8-containers-preservation-and-holding-time)
9. [Status](#9-status)
10. [Changing and deleting](#10-changing-and-deleting)
11. [Import and export](#11-import-and-export)
12. [Who may do what](#12-who-may-do-what)
13. [Settings of the organization](#13-settings-of-the-organization)
14. [API reference](#14-api-reference)
15. [Speed](#15-speed)
16. [Limits](#16-limits)
17. [Tests](#17-tests)
18. [Upgrading from STEP 13](#18-upgrading-from-step-13)
19. [Troubleshooting](#19-troubleshooting)

---

## 1. Setup

Back up the database, then run the migrations:

```bash
cd backend
php artisan migrate
```

For live updates set these in `backend/.env`. Make up the ID, key and secret yourself; they are not an account
anywhere. Never commit them.

```env
BROADCAST_CONNECTION=reverb
QUEUE_CONNECTION=database
REVERB_APP_ID=
REVERB_APP_KEY=
REVERB_APP_SECRET=
```

Then keep these running, each in its own terminal, besides the API and the frontend:

| Command (in `backend/`) | Purpose |
|---|---|
| `php artisan reverb:start` | WebSocket server, port 8090. Port 8080 belongs to phpMyAdmin |
| `php artisan queue:work --queue=live --sleep=0.2` | Sends the live messages. A worker of its own, so nothing long makes them wait |
| `php artisan queue:work --queue=spatial-fast,default,spatial --sleep=1` | Long imports, sampling plans and spatial analyses |

Restart the workers after every change of the code or of `.env`.

**Without them** nothing is lost: the pages ask every 30 seconds instead. Only files with more than 200 rows need the
last worker.

**In production** the web server passes `/app` on to the WebSocket server with HTTPS. The nginx and Supervisor
settings, with all three workers, are in [SPATIAL.md, section 3](SPATIAL.md#3-production). On each deploy run
`php artisan queue:restart` and `php artisan reverb:restart`.

## 2. Live updates

| Indicator | Meaning |
|---|---|
| Live | Connected to the WebSocket server |
| Reconnecting | The connection was lost. The page asks every 30 seconds until it is back, then loads what it missed |
| Checked every 30 seconds | There is no WebSocket server |
| Offline | The API does not answer |

The time next to it says when the page was last up to date. The list, the board, the sample, the site page, the counts
of the dashboard and the map follow by themselves. Page, selection and scroll position stay. A new sample that does
not match your filters is not added.

If somebody changes a sample that is open in your form, your text stays. The form shows what is different, and you
choose **Keep mine** or **Use theirs**. An old version is never saved over a newer one: the API answers 409.

**What is sent.** Channel `private-project.{organization}.{project}.{user}`, event `samples.changed`:

```json
{ "id": 512, "type": "status", "version": 4 }
```

`type` is `created`, `updated`, `status`, `deleted` or `bulk`. For `bulk`, which is one message for an import or a
bulk action, `id` and `version` are empty. There are no names, codes, places or notes in a message; the browser asks
the API for the sample, which checks the permission again.

Each person has a channel of their own, and whether they may see the sample is asked before each message. Somebody who
was removed from the project gets nothing more, although their connection is still open. Messages leave only after the
data is saved, through the queue `live`.

**For later features:** make an event with its own `broadcastAs()`, send it with `App\Services\Live\LiveChannels::send()`
and listen with `useLive(projects, userId, '…', onChange)` in `frontend/src/hooks/useLive.js`.

## 3. Sample ID and field ID

The server gives the ID when the sample is saved, for example `MI-2026-001-SW-0001`:

| Part | Meaning |
|---|---|
| `MI-2026-001` | Code of the project |
| `SW` | Type: `GW`, `SW`, `SO`, `SD` |
| `0001` | Next number of this project and type |

- The number comes from a counter in the database that only goes up. Two people who save at the same moment get two
  numbers.
- The ID never changes, not even when the type is corrected, and it is never given again after a sample was cancelled
  or deleted.
- An organization can choose another format from `{project}`, `{type}`, `{year}` and `{number}`. It applies to new
  samples only.

The **field ID** is the number your team wrote on the bottle. It is optional. If another sample of the project has it
already, the form warns you.

## 4. Types and their fields

Water is a group: choose Groundwater or Surface Water. The form shows only the fields of the type.

| Type | Fields |
|---|---|
| Groundwater (GW) | Well type, well depth, water level, purged and for how long or how much, pump or bailer |
| Surface Water (SW) | Water body, flow condition, distance from the bank |
| Soil (SO) | Horizon or layer, texture, colour, moisture, land use, tool |
| Sediment (SD) | Water depth above, layer, texture, sampler (grab or core) |

**Water** also has:

- *Filtered or not*, where, and the pore size of the filter. Filtered means dissolved metal, not filtered means total
  metal. The form warns while this is open.
- Field readings: pH, temperature, conductivity, dissolved oxygen, redox and turbidity, each with unit, instrument and
  time. All are optional. Impossible values are refused, unusual ones only give a warning. These limits find typing
  mistakes; they are not quality limits.

If a type is changed after the collection, a reason is needed and the form lists the fields that no longer apply. They
are removed only after you agree, and the history keeps them. Once there are results the type is fixed.

The types and their fields are in one place: `backend/app/Enums/SampleType.php`.

## 5. Collection

- **Samples from a visit:** open the visit of a sampling plan and press **Prepare samples**. Each site gets one planned
  sample. Pressing again only adds what is missing.
- **Save and add another** keeps the project and visit. **Copy previous sample** does not copy the ID, field ID, time,
  readings or photos.
- **Grab or composite.** A composite lists its sub-samples or says how many.
- **Quality control:** field duplicate (linked to its original), field blank, trip blank, equipment blank. Blanks need no
  depth. None of them counts as an environmental sample: they are left out of the counts, indices, statistics and
  spatial analyses.
- **Place:** the position where the sample was really taken, with its accuracy. If it is farther from the site than the
  organization allows, the form warns. The site is not moved.
- **Photos:** 10 per sample, private, with the same checks as the [photos of sites](SITES.md#7-photos).

While you type, the form keeps a draft on the device. It is removed when you save or log out. Photos are not part of it.

## 6. Date and time

Planned, collected and entered time are three separate fields. The collected time is saved in UTC together with the time
zone of the place, and shown as the local time with its zone.

- Date and time are required once a sample is collected. If the time is unknown, say why.
- A time in the future is refused, with 5 minutes for clocks that are not exact.
- A day outside the visit or the project gives a warning.
- An hour that the clock skipped at the start of summer time is refused.
- "Collected today" uses the time zone of the organization.

## 7. Depth

Top, bottom (can stay empty) and cm or m. Your numbers and unit are kept, next to the value in metres. The depth is
measured from the ground, the water surface or the bed; which of them are possible depends on the type.

- The bottom cannot be above the top.
- Surface water, soil and sediment need a depth. Groundwater does not, because it often comes out of a pipe.
- The planned depth of the site is shown, never filled in. A different depth gives a warning.
- Samples from several depths are separate samples. The page of the site shows them together as a depth profile.

## 8. Containers, preservation and holding time

A sample has one or more containers, each with a number, type, amount, purpose, condition, storage place and its own
preservation: method, chemical, amount, pH check, temperature, time and person.

**Preservation rules** belong to the organization: sample type, metal, containers, preservation, highest pH,
highest temperature, holding time and the source. MetalIndex comes without any rule. Enter those of the method your
laboratory uses under **Preservation rules**. A changed rule becomes a new version; the old one stays.

- The time left counts from the collection. If the time of day is unknown, it counts from the start of that day, so a
  sample never looks fresher than it is.
- It is shown until the laboratory starts with the sample. With several rules the shortest one counts.
- A warning comes before the end (48 hours, can be changed) and after it.
- Without a rule the page says "Holding time not set".
- A container that does not fit a rule can be saved with a reason.

**Chromium.** The catalogue has two entries: "Chromium (total)" (`Cr`) and "Chromium VI (hexavalent)" (`CrVI`).

- A rule for all metals, or for total chromium, never covers chromium VI or another form. It needs its own rule for each sample type
  ([METALS.md](METALS.md#4-forms-such-as-chromium-vi)).
- Until such a rule has a holding time, samples of projects with chromium VI among their target metals show a warning,
  "Holding time not set", in the list, on the board and on their page. The filter *Enough time left* leaves them out.
  The CSV export names the metal in `holding_time_not_set`.
- The time of the other metals still runs, and "Ends soon" and "Over" are shown beside the warning.
- A project without target metals gets no warning, because MetalIndex cannot know that chromium VI is measured.
- In a CSV file of results, write `CrVI` for chromium VI. `Cr` is always total chromium.

MetalIndex gives no safety advice for acids. If the organization has a safety procedure, the form links to it.

## 9. Status

```mermaid
stateDiagram-v2
    [*] --> Planned
    Planned --> Collected
    Collected --> Stored
    Collected --> Sent
    Stored --> Sent
    Sent: Sent to Laboratory
    Sent --> Received
    Received --> InAnalysis
    InAnalysis: In Analysis
    InAnalysis --> Completed
    Completed --> [*]
```

| From | Also possible |
|---|---|
| Planned | Cancelled |
| Collected, Stored | Lost, Damaged, Cancelled, Disposed |
| Sent to Laboratory | Rejected, Lost, Damaged |
| Received | Sent to Laboratory (handed on to another one), Rejected, Lost, Damaged, Disposed |
| In Analysis | Lost, Damaged |
| Completed, Rejected, Damaged | Disposed |

- Rejected, Lost, Damaged, Cancelled and Disposed need a reason.
- People set Planned, Collected, Stored, Cancelled, Lost and Damaged. The others come from custody, see
  [CUSTODY.md](CUSTODY.md#9-sample-status). A status set by hand must fit the containers.
- **Collected** needs the site, type, date and time (or why it is unknown), depth where it applies, collector and a
  container.
- A Project Manager can go back one status with a reason. The history stays and gets a new line.
- If two people change the status at once, one succeeds and the other sees the new status.

All allowed changes are in `backend/app/Enums/SampleStatus.php`. The status board moves a card by dragging or with its button
**Change status**, which works with the keyboard.

## 10. Changing and deleting

After the collection, a change of the site, type, date, time, depth or preservation needs a reason. The old and new
values are in the history.

After there are results only a Project Manager can correct these fields. The results are then marked for review.

Only a planned sample without containers, photos and results can be deleted. Cancel all others.

## 11. Import and export

**Import:** **Samples → Import**, a CSV file with up to 5,000 rows.

1. Choose the project and the file. A template is on the page.
2. Match the columns. Known names are matched by themselves.
3. Look at the preview: every row is checked, and each error names its row and column. Nothing is saved yet.
4. Confirm. Only valid rows are imported.

A row that was imported before is recognised, so the same file twice makes no second samples. More than 200 rows run in
the background with progress and **Cancel**. Rows that were saved before you cancel stay.

**Export:** the list with its filters as CSV (up to 10,000 rows), and one sample as a field record for printing. Text
that a spreadsheet would run as a formula gets an apostrophe; negative numbers stay numbers.

## 12. Who may do what

| | Project Manager | Researcher | Laboratory Analyst | Viewer |
|---|:---:|:---:|:---:|:---:|
| See samples | ✓ | ✓ | Those sent to a laboratory | ✓, without personal notes |
| Create, import | ✓ | ✓ | | |
| Change, containers, readings, photos, status | ✓ | Those they took, made or are assigned to | | |
| Go back one status | ✓ | | | |
| Correct after results | ✓ | | | |
| Delete a planned sample | ✓ | | | |

Owners and Organization Admins may do all of this in every project. They also manage the preservation rules.

Not in the project: 404. In the project without the permission: 403. Projects that are on hold, completed or archived
are read-only: 409.

## 13. Settings of the organization

**Organization → Settings → Samples**

| Setting | Default |
|---|---|
| Format of the sample ID | `{project}-{type}-{number}` |
| Warn when a sample is farther from its site than | 100 m |
| Warn before the end of a holding time | 48 hours |
| Report a custody gap after ([TRACKING.md](TRACKING.md#6-custody-events)) | 24 hours |
| Transfer reminders, arrival temperature, how long samples are kept ([CUSTODY.md](CUSTODY.md#16-settings)) | see there |
| Address of the safety procedure | empty |

The settings for work on the phone (required GPS accuracy, usual readings) are in [FIELD.md](FIELD.md#14-settings).

## 14. API reference

All paths start with `/api/v1` and need the header `X-Organization-Id`.

| Method | Path | Purpose |
|---|---|---|
| GET POST | `/projects/{project}/samples` | List, create |
| GET | `/projects/{project}/samples/summary`, `/options` | Counts; choices of the form |
| POST | `/projects/{project}/samples/check` | Errors and warnings without saving |
| GET POST | `/visits/{visit}/samples` | Samples of a visit; prepare the planned ones |
| GET | `/samples`, `/samples/summary`, `/board`, `/options` | The same over all projects of the person |
| GET PUT DELETE | `/samples/{sample}` | Open, change, delete a planned one |
| PUT | `/samples/{sample}/status` | `status`, `reason`, `version` |
| GET | `/samples/{sample}/history` | Status and changes |
| POST PUT DELETE | `/samples/{sample}/containers`, `/containers/{container}` | Containers |
| PUT | `/samples/{sample}/readings` | All field readings |
| GET POST DELETE | `/samples/{sample}/photos`, `/photos/{photo}`, `/photos/{photo}/image` | Photos |
| POST | `/samples/bulk` | Store or cancel several. The answer says which failed and why |
| GET | `/samples/export`, `/samples/import-template` | CSV |
| POST | `/samples/import` | `project_id`, `file`, `columns`; `preview=1` saves nothing |
| GET DELETE | `/samples/imports/{import}` | Progress; cancel |
| GET POST DELETE | `/samples/filters`, `/samples/filters/{filter}` | Own saved filters |
| GET POST PUT DELETE | `/preservation-rules`, `/preservation-rules/{rule}` | Rules of the organization |

- **Create** accepts a `request_key`. The same key gives the same sample again, so saving twice makes one.
- **Every change** sends the `version` it started from.

| Code | Status | Meaning |
|---|:---:|---|
| `edit_conflict` | 409 | Somebody else changed the sample. The answer has the newest one |
| `status_not_allowed` | 409 | This status does not follow the present one |
| `status_not_by_hand` | 409 | Set by a transfer or the laboratory |
| `custody_says_otherwise` | 409 | The status does not fit what was written down about the containers |
| `details_removed` | 409 | Fields do not apply to the new type; send `confirm_details` to agree |
| `results_exist` | 403, 409 | There are results |
| `collection_incomplete` | 422 | The field record lacks something |

## 15. Speed

Measured on the development computer (Windows 11, MySQL 8.4 in Docker, `php artisan serve`) with 10,060 samples in one
project. Middle value of several requests:

| | |
|---|---|
| A status change until another person sees it | 0.65–0.70 s |
| List, first page or page 400, filters, search | 190–210 ms |
| Counts | 200 ms |
| Status board | 245 ms |
| Map with the counts of all sites, first load | 680 ms |
| Export of 10,000 rows | 2.7 s |
| Preview of 5,000 rows | 14 s |
| Import of 5,000 rows in the background | about 150 s |

## 16. Limits

- An analyst is not linked to a laboratory yet, so analysts see the samples of their projects that went to any
  laboratory.
- In Analysis and Completed are prepared but not set yet. That comes with the laboratory steps.
- Live messages cover 30 projects per person. Others follow within 20 seconds.
- Without a connection nothing can be saved; the draft stays on the device.

## 17. Tests

```bash
cd backend
php artisan test tests/Feature/Samples

cd ../frontend
npx vitest run src/tests/samples.test.jsx src/tests/sampleForm.test.js src/tests/drafts.test.js
```

## 18. Upgrading from STEP 13

Four migrations: `2026_12_31_000001` to `000004`. They delete nothing. The third renames "Chromium" to "Chromium (total)" and adds chromium VI. The fourth moves one limit to chromium VI: the drinking water limit of Japan, which is for chromium VI only.

- Samples keep their code, type and values. *in transit* becomes *Sent to Laboratory*; *analyzed* and *archived* become
  *Completed*. The first line of the status history names the old status.
- Container, preservation and temperature are copied into the new tables; the old columns stay.
- An old sampling time has no time zone. It is not guessed: the page shows the time as it was written.
- Project Managers get the permissions to create, change, delete and import samples.
- The channel of the live messages has a new name. Restart the queue workers and the WebSocket server, and build the
  frontend again.

## 19. Troubleshooting

| Problem | Reason |
|---|---|
| *Checked every 30 seconds* | `php artisan reverb:start` is not running, or `BROADCAST_CONNECTION` is not `reverb` |
| *Live*, but changes come late | No worker for the queue `live` |
| An import stays at *queued* | No worker for the queue `default` |
| *Another import of this project is still running* | Wait for it, or cancel it on the import page |
| *Holding time not set* | The organization has no rule for this type and the metals of the project |
| *Holding time not set: Chromium VI (hexavalent)* | Chromium VI needs its own rule with a holding time for this type, see [section 8](#8-containers-preservation-and-holding-time) |
| A status is refused | See [section 9](#9-status); the message lists what is possible |
