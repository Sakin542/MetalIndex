# Chain of custody

For every container the team can show who had it, where, when and in what condition, from collection to disposal. A
handover counts only when the person who receives it confirms it, and everybody concerned sees it live.

The result is a **chain-of-custody record**: what people wrote down in MetalIndex. It is not certified and makes no
claim to be legally valid or to follow an ISO standard.

Related: [SAMPLES.md](SAMPLES.md) (samples, containers, status), [TRACKING.md](TRACKING.md) (codes, scanning, custody
events), [FIELD.md](FIELD.md) (collection on the phone, signatures), [ACCESS.md](ACCESS.md) (roles),
[TENANCY.md](TENANCY.md) (how data is kept apart), [DATABASE.md](DATABASE.md) (tables).

**Contents**

1. [Setup](#1-setup)
2. [Who has a container](#2-who-has-a-container)
3. [Collection, the first entry](#3-collection-the-first-entry)
4. [Transfers](#4-transfers)
5. [Laboratory receipt](#5-laboratory-receipt)
6. [Analysis use and sub-samples](#6-analysis-use-and-sub-samples)
7. [Storage and stock checks](#7-storage-and-stock-checks)
8. [Disposal](#8-disposal)
9. [Sample status](#9-sample-status)
10. [History and Check history](#10-history-and-check-history)
11. [Problems](#11-problems)
12. [Custody board and My custody](#12-custody-board-and-my-custody)
13. [PDF and CSV](#13-pdf-and-csv)
14. [Live updates](#14-live-updates)
15. [Phone and offline](#15-phone-and-offline)
16. [Settings](#16-settings)
17. [Who may do what](#17-who-may-do-what)
18. [Security](#18-security)
19. [API reference](#19-api-reference)
20. [Speed](#20-speed)
21. [Tests](#21-tests)
22. [Limits](#22-limits)
23. [Upgrading from STEP 16](#23-upgrading-from-step-16)
24. [Troubleshooting](#24-troubleshooting)

---

## 1. Setup

Back up the database, then:

```bash
cd backend
php artisan migrate
php artisan metalindex:custody-start      # shows the first entries for samples that exist already; writes nothing

cd ../frontend
npm run build
```

Nothing new has to be installed, and no paid service is used.

**Workers.** The same three as in [SAMPLES.md, section 1](SAMPLES.md#1-setup): `reverb:start`, a worker for the queue
`live`, and one for `spatial-fast,default,spatial`. The last one also makes the PDF files. Restart them after an update.

**Scheduler.** Reminders, late transfers and custody gaps are found by `metalindex:custody-watch` every five minutes:

```bash
php artisan schedule:work                                  # development
* * * * * cd /path/to/backend && php artisan schedule:run  # production, cron
```

**Before the first transfer to a laboratory**

1. **Laboratories:** an owner or admin adds the people of each laboratory. Until then a Laboratory Analyst sees no samples
   of a laboratory.
2. **Storage:** create the places, each with a responsible person.
3. **Organization → Settings → Samples:** check the hours in [section 16](#16-settings).

## 2. Who has a container

Custody belongs to the container, because the bottles of one sample can go to different places. Each has exactly one
holder:

| Holder | Meaning |
|---|---|
| A person | Responsible from the moment they accept it |
| A storage place | Its responsible person answers for it |
| Somebody outside | A carrier or laboratory without an account, marked *not verified by login* |

Only the receiver moves custody. Until they accept, the sender stays responsible and the page shows **Waiting for
acceptance**. Nobody can act in the name of another person.

All events and their order are defined once, in `app/Support/Custody/CustodyRules.php`. Everything else is refused with
the reason.

```mermaid
stateDiagram-v2
    [*] --> Held: Collected
    Held --> Stored: Put in storage
    Stored --> Held: Taken out
    Held --> Received: Laboratory accepts
    Stored --> Received: Laboratory accepts
    Held --> Rejected: Laboratory rejects
    Stored --> Rejected: Laboratory rejects
    Received --> InAnalysis: Taken for analysis
    InAnalysis --> Received: Returned
    InAnalysis --> UsedUp: Used up
    Received --> Held: Return is accepted
    Rejected --> Held: Return is accepted
    Held --> Disposed
    Stored --> Disposed
    Received --> Disposed
    Rejected --> Disposed
    UsedUp --> Disposed
    Held --> Lost
    Stored --> Lost
    Received --> Lost
    InAnalysis --> Lost
    Disposed --> [*]
```

| Event | Allowed when the container is |
|---|---|
| Collected, Sub-sample made | New. Always the first entry |
| Taken, Moved, Put in storage | Held, stored, received or rejected |
| Checked, Sealed | The same, and in analysis |
| Sent, Picked up, Accepted, Refused, Cancelled, Received, Rejected, Missing | Held, stored, received or rejected, through a transfer |
| Taken for analysis | Received |
| Returned from analysis, Used up | In analysis |
| Hold set or removed | Anything except lost and disposed of |
| Lost | Anything except used up and disposed of |
| Disposed of | Held, stored, received, rejected or used up, after approval |

While a container is in a sent transfer it is locked: only the transfer itself, or *Lost*, can change it. If a container
is with another person, it takes a transfer to get it. **Taken** works only from storage or when nobody has it.

Two people at the same moment: the rows are locked, one succeeds, and the other sees the new holder.

## 3. Collection, the first entry

The first entry is made by itself when a sample becomes *Collected*, at the desk or on the phone. It points to the
collection record with collector, time, site, condition and preservation. Nothing is asked twice. A container cannot be
sent before that.

**Samples from before this version**

```bash
php artisan metalindex:custody-start                                 # preview
php artisan metalindex:custody-start --apply --by=manager@example.org   # write
```

It uses only what the record says and marks the entries *created from existing record*. Samples without a collector or
time are listed and left alone. `--by` is the Project Manager or administrator who answers for the entries; they are
written only for projects this person manages. It can be run again.

**Seal.** A container can have a seal: number, who put it on and when. A number is used once in the organization.

## 4. Transfers

| Type | Receiver |
|---|---|
| Person to person | Somebody in the project, or in the same laboratory |
| To storage | The responsible person of the place |
| To laboratory | The people of the laboratory, or a laboratory without an account |
| Between laboratories | The other laboratory |
| Return | A project member |

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Sent: Sender signs
    Draft --> Cancelled
    Sent --> InTransit: Carrier picks it up
    Sent --> Cancelled: Before anything is accepted
    Sent --> Refused: Whole transfer, with a reason
    InTransit --> Refused
    Sent --> PartlyReceived
    InTransit --> PartlyReceived
    Sent --> Received
    InTransit --> Received
    PartlyReceived --> Received: The rest arrives or is resolved
```

- **Number:** `TR-2026-0001`, made by the server, a new series each year, never used twice.
- **Containers:** up to 200, scanned or chosen from a list. A container can be in one open transfer.
- **Details:** reason, planned times, transport, carrier and tracking number, cooler, seals, cooling, departure
  temperature, requested analyses, notes and photos. Chromium VI is a separate analysis from total chromium.
- **Check before sending**

| Error, must be solved | Warning, needs a reason |
|---|---|
| The sender does not have the container | The label was never printed |
| The container is in another transfer, in analysis, used up, lost or disposed of | The last condition is a problem |
| The sample is not collected yet | The preservation is missing or does not match the rule |
| No tracking code | The holding time is over, ends soon, or ends before the planned arrival |
| A rejected container goes anywhere but back | No holding time is set for a metal |
| The laboratory or storage place is not active | No analysis is requested |

- **Sending** needs the signature from [FIELD.md, section 11](FIELD.md#11-field-record-signature). After that the
  transfer cannot be edited. To change it, cancel it with a reason.
- **Accepting:** everything, some of it, or nothing. Each container gets its own result, and the receiver signs.
- **Missing containers** can still be received later. The sender can also take one back or report it lost.
- **Carrier and laboratory without an account:** the sender writes down name, organization, time and proof of the
  handover. It is marked *not verified by login* everywhere, also in the PDF.

The receiver is told live and in the notifications. If a transfer is not accepted or is late, both sides are reminded
once.

## 5. Laboratory receipt

Open **Laboratory receipt**, choose the transfer, and scan what arrives. The page compares it live with the list:
**Received**, **Missing**, **Unexpected**. Several people can receive one transfer together; each container counts once.

For each container: condition, seal (intact, broken, missing, number different), label readable, amount enough, correct
container, preservation, pH where it applies, and the holding time left.

| Result | |
|---|---|
| Accepted | Not possible while a check shows something wrong |
| Accepted with a problem | Needs a reason. The Project Managers are told |
| Rejected | Needs a reason. The laboratory has the container, but can only send it back or dispose of it |

- **Arrival temperature** per cooler or container, with the thermometer ID. It is compared with the range of the
  laboratory, or else of the organization. Without one the page says **Range not set**. MetalIndex never suggests a range.
- **Laboratory sample number:** typed, or made from a format such as `LAB-{year}-{number}`. Unique in the laboratory. It
  never replaces the sample ID.
- **Unexpected container:** becomes a problem and is never added to the transfer. If the person may not see it, the page
  says only *Sample not found*.
- **The signature** completes the receipt and locks it.

## 6. Analysis use and sub-samples

Only accepted containers can be taken for analysis. The record holds who, when, for which metals, how much was used, how
much is left, and whether the rest went back or was used up. If the holding time is over or not set, a reason is needed.
For chromium VI only its own rule counts, never the one of total chromium.

An approved method and an instrument of the laboratory can be chosen. Then the server checks at that moment that the method is for these metals
and this sample type, that the person is authorized for it, and that the instrument is available and its calibration is not late
([LABORATORY.md](LABORATORY.md#3-people-and-authorizations)).

Amounts can be written in another unit of the same kind (µL, mL, L or mg, g, kg). Volume is never turned into mass. More
than what is left is refused.

A **sub-sample** (aliquot or digest) is a container of its own with its own tracking code and history. The custody tab
shows parent and children as a tree.

Results are not entered here. They come with a later step.

## 7. Storage and stock checks

Places form a tree: building, room, fridge or freezer, shelf, box, position. Each has a code, a responsible person, and if
you want a capacity and an allowed temperature range. A place belongs to the organization or to one laboratory, and has a
printable label.

- **Put in, move, take out:** scan the container and the place. If the place is full or the preservation does not match,
  the page warns and asks again.
- **Temperature:** typed by hand, with time and thermometer ID. Outside the range it becomes a live warning with the
  containers that are affected. Nothing is measured automatically.
- **Stock check:** the check list of [TRACKING.md](TRACKING.md#9-batch-scan-and-check-lists) with everything that should
  be in the place. Containers that you may not open are counted, not named.
- **Keep until:** the collection date plus the days in the settings. The page lists what ends soon. Nothing is disposed of
  by itself.

## 8. Disposal

1. Somebody who has the container **requests** it with a reason.
2. **Another person** with permission approves or refuses. Whoever asked cannot approve.
3. The disposal is **recorded** with method, date, person and note.

**Hold, do not dispose** blocks all three until the mark is removed.

## 9. Sample status

The status follows from all containers and is saved in the same transaction as the custody event, so the two cannot
disagree. The first line that fits counts. Containers that are used up, rejected, lost or disposed of are left out while
others are still in use.

| # | Containers | Sample status |
|:---:|---|---|
| 1 | Any with a team member, never sent | Collected |
| 2 | Any in the team's storage, or returned | Stored |
| 3 | Any on the way to a laboratory | Sent to Laboratory |
| 4 | All at a laboratory, at least one in analysis | In Analysis |
| 5 | All at a laboratory, none in analysis | Received |
| 6 | Some rejected, the rest received | Received |
| 7 | None in use, one or more rejected and still there | Rejected |
| 8 | None in use, one or more disposed of | Disposed |
| 9 | None in use, all used up | In Analysis, until results exist |
| 10 | All lost | Lost |

The page always shows the counts too, for example *2 of 3 received, 1 rejected*. A transfer between two people of the team
does not change the status. Custody never overwrites *Completed* (except by *Disposed*), *Cancelled*, or *Lost* and
*Damaged* set by hand. The laboratory status follows the same rules.

If somebody changes the status by hand, it must fit the containers. Otherwise the page says what to write down instead.

## 10. History and Check history

The entries are in the **Timeline** of [TRACKING.md](TRACKING.md#7-timeline) and in the **Custody** tab: event, container,
from, to, both times, place, condition, temperature, seal, reason, signatures, photos and transfer number.

No entry can be changed or deleted. A mistake is corrected by a new entry that names the wrong one and gives a reason.
Both stay visible.

**Fingerprints.** Each entry holds a SHA-256 value of its own data and of the entry before it, one chain per container.
**Check history** calculates them again and shows the first entry that does not match.

> [!NOTE]
> This finds accidental changes and simple ones, for example a changed row. A person with full access to the database
> could calculate the whole chain again. For more protection, keep exported PDF files somewhere else.

**Format `metalindex-custody/1`**, UTF-8:

1. The line `metalindex-custody/1`, then a line feed.
2. A JSON array without extra spaces, where `/` and letters such as Bangla are not escaped, with these values in this
   order:

```text
sequence, previous_fingerprint, organization_id, project_id, sample_id, sample_container_id, type, user_id,
occurred_at, device_at, created_at, previous_holder_id, from_storage_place_id, from_outside, to_user_id,
storage_place_id, outside_holder, laboratory_id, sample_transfer_id, location, latitude, longitude, gps_accuracy,
condition, temperature, seal_number, note, photo_sha256, corrects_id, did_not_happen, is_late, source
```

IDs and the sequence are numbers; `did_not_happen` and `is_late` are `true` or `false`; missing values are `null`; all
others are text. Times are UTC as the database writes them. Latitude and longitude have 7 decimals, accuracy and
temperature 2. The fingerprint is the SHA-256 of this text in lowercase hex. A unit test keeps the format from changing.

Entries from before this version have no fingerprint. They stay readable and are not part of the chain.

## 11. Problems

Found automatically and shown as **Open** or **Explained**:

| Problem | When |
|---|---|
| Custody gap | A person has it and nothing was written for longer than the limit |
| Not accepted, Late | A transfer waits longer than the limits |
| Seal, Condition | Broken, missing or different seal; damaged or leaking container |
| Temperature | Outside the range that was set |
| Times in the wrong order | An entry is earlier than the one before it |
| Holder conflict | An offline entry arrived after somebody else had received the container |
| Missing, Unexpected | At a laboratory receipt |
| Rejected, Accepted with a problem | Decided at a receipt |

A Project Manager explains a problem with a reason. It is then marked with name and time, and never disappears. A sample is
**Complete** or has **Open problems**, with the list. There is no score.

## 12. Custody board and My custody

**Custody board**, for a project or a laboratory: to send, waiting for acceptance, in transit, late, to receive, in
storage, in analysis, problems, and holding time ending soon. Filter by project, site, type, holder, laboratory, status and
date. The filters are in the address, so a view can be shared.

**My custody:** everything you have now, and what waits for your acceptance.

*Location* is the last place that somebody wrote down. It is never a live position.

## 13. PDF and CSV

A Project Manager can export a transfer or a sample: containers, requested analyses, every handover, signatures, problems,
page numbers and the time it was made. Bangla text prints correctly. The PDF is made by the worker; the page shows when it
is ready. Exports are in the activity log.

## 14. Live updates

The same connection and indicator as in [SAMPLES.md, section 2](SAMPLES.md#2-live-updates). Two kinds of private
channels:

| Channel | For |
|---|---|
| `project.{organization}.{project}.{user}` | The pages of one project |
| `custody.{organization}.{user}` | My custody, laboratory board, receipt, notifications |

A message goes only to people who may see the record at that moment, so a removed member gets nothing more.

```json
{ "id": 23, "type": "transfer", "version": 87 }
```

New types: `transfer`, `storage`, `disposal`, `problem`, `laboratory` and `export`. There are no names, codes, places or
notes in it; the page asks the API. A transfer of 100 containers sends one message. Messages leave after the data is
saved. An older version never replaces a newer one.

Without a connection the page shows *Offline*, loads again every 30 seconds, and catches up when it is back.

## 15. Phone and offline

All custody pages work on a phone, with the camera or a scanner.

| Without a connection | Needs a connection |
|---|---|
| Prepare a transfer as a draft in Field Mode | Send, accept, refuse, receive, dispose of |
| Write custody events of [TRACKING.md](TRACKING.md#6-custody-events) | Anything that changes who has a container through a transfer |

The server must know who has the container now, and the page says so. Offline events are checked again when they arrive. If
somebody else has the container by then, the event is kept as **Needs attention** for a decision
([FIELD.md](FIELD.md#8-conflicts-and-records-that-need-a-decision)). Late events show when it happened and when the server
got it.

## 16. Settings

**Organization → Settings → Samples**

| Setting | Key | At first |
|---|---|---|
| Remind when a transfer is not accepted after | `transfer_reminder_hours` | 24 hours |
| Report a transfer as late after | `transfer_late_hours` | 2 hours after the planned arrival |
| Report a custody gap after | `custody_gap_hours` | 24 hours |
| Warn before the end of a holding time | `holding_warning_hours` | 48 hours |
| Accepted arrival temperature | `arrival_temperature_min`, `_max` | Empty: *Range not set* |
| Keep samples for | `sample_keep_days` | Empty: no date is shown |

**Laboratories → a laboratory:** its own temperature range and the format of the laboratory sample number.

## 17. Who may do what

| | Project Manager | Researcher | Laboratory Analyst | Viewer |
|---|:---:|:---:|:---:|:---:|
| Read the custody history | ✓ | ✓ | Own laboratory | ✓ |
| Signature pictures, contact details, notes | ✓ | ✓ | Own laboratory | |
| Create and send a transfer of what they have | ✓ | ✓ | From their laboratory | |
| Accept what is sent to them | ✓ | ✓ | ✓ | |
| Laboratory receipt | | | ✓ | |
| Store and move | ✓ | ✓ | ✓ | |
| Create and change storage places | ✓ | | Own laboratory | |
| Take for analysis, make sub-samples | | | ✓ | |
| Request a disposal of what they have | ✓ | ✓ | ✓ | |
| Approve a disposal, explain a problem, export | ✓ | | | |
| Cancel a transfer | All of the project | Own | Own | |

Administrators and the owners and admins of an organization can do everything in it, but they cannot approve a disposal
that they requested. They and the manager of a laboratory choose its people
([LABORATORY.md](LABORATORY.md#12-who-may-do-what)). A laboratory that is suspended gets no new transfers. A Project Manager can also send what a person had who has
left the project.

Permissions: `samples.transfer`, `samples.review` (receive), `samples.track`, and the new `custody.manage` and
`storage.manage`. The roles can be changed in [ACCESS.md](ACCESS.md).

**Stopped projects** (On Hold, Completed, Archived): nothing new can be sent to a laboratory. What is on its way can still
be received, returned, stored and disposed of.

## 18. Security

- Every action checks login, organization, project, role, holder and state again on the server, inside the transaction.
- A tracking code or transfer number gives no access. Too many wrong scans are slowed down.
- People of a laboratory see only what was sent to it, without project name, site and coordinates.
- Not a project member: 404. Without permission: 403.
- Signatures, photos and PDF files are in private storage. Each download checks the permission. Photos are checked by
  content and size, and their GPS data is removed.
- Each action has a `request_key`. The same one twice makes one record.
- Transfer actions, receipts, storage, analysis use, disposal, corrections, explained problems, settings and exports are
  in the activity log.

## 19. API reference

Everything is under `/api/v1`, with the envelope of [BACKEND.md](BACKEND.md). Actions take a `request_key` (UUID), and
where a record can change in the meantime also its `version`.

| Method | Endpoint | |
|---|---|---|
| GET POST | `/projects/{id}/transfers` | List with filters, create |
| POST | `/transfers` | Create; the project comes from the containers |
| GET | `/transfer-options` | Receivers, laboratories, places, metals |
| GET PUT | `/transfers/{id}` | Open, change a draft |
| POST | `/transfers/{id}/check` | Errors and warnings |
| POST | `/transfers/{id}/send` | `signature`, `seals`, `warning_reason` |
| POST | `/transfers/{id}/pick-up`, `/hand-over` | Carrier, or laboratory without an account |
| POST | `/transfers/{id}/accept`, `/refuse`, `/cancel` | |
| POST | `/transfers/{id}/items/{container}/resolve` | A container that did not arrive |
| POST GET | `/transfers/{id}/photos`, `/photos/{photo}/image`, `/signatures/{signature}/image` | |
| POST DELETE | `/transfers/{id}/scans`, `/scans/{container}` | Count at the receipt |
| PUT | `/transfers/{id}/items` | Checks and results |
| POST | `/transfers/{id}/temperatures`, `/receive` | Arrival temperature, sign the receipt |
| POST GET | `/transfers/{id}/pdf`, `/csv` | |
| GET POST | `/storage-places`, `/storage-places/people` | |
| GET PUT | `/storage-places/{id}` | |
| GET POST | `/storage-places/{id}/label`, `/temperatures`, `/stock-checks` | |
| GET | `/storage-ending` | Keep-until date ends soon |
| GET | `/custody-laboratories` | |
| POST DELETE | `/laboratories/{id}/members`, `/members/{user}` | |
| PUT | `/laboratories/{id}/receipt-settings` | |
| POST | `/custody-events` | Take, move, store, check ([TRACKING.md](TRACKING.md#14-api-reference)) |
| POST | `/containers/{id}/analysis-use`, `/analysis-uses/{id}/end` | |
| POST | `/containers/{id}/sub-samples`, `/seal`, `/disposal` | |
| PUT | `/containers/{id}/hold` | |
| GET POST | `/disposals`, `/disposals/{id}/decide`, `/finish` | |
| GET | `/me/custody`, `/projects/{id}/custody-board`, `/laboratories/{id}/custody-board` | |
| GET | `/samples/{id}/custody`, `/custody/verify` | |
| POST GET | `/samples/{id}/custody/pdf`, `/custody/csv` | |
| GET | `/custody-exports/{id}`, `/custody-exports/{id}/file` | State of a PDF, download |
| POST | `/custody-problems/{id}/explain` | |

`/sample-transfers` of older versions can still be read and exported. Creating and receiving there is switched off.

| Status | `code` | |
|:---:|---|---|
| 409 | `holder_changed` | Somebody else has it now |
| 409 | `custody_not_allowed` | This event is not possible in this state |
| 409 | `in_transfer` | The container is locked in a transfer |
| 409 | `transfer_state` | The transfer moved on |
| 409 | `custody_says_otherwise` | The status does not fit the containers |
| 409 | `storage_warning` | Full or wrong preservation; send again with `confirmed` |
| 422 | `receipt_not_ready` | A container has no result yet |
| 409 | `nothing_counted` | Nothing was scanned, so there is nothing to sign |
| 409 | `on_hold`, `disposal_state`, `analysis_ended`, `problem_explained` | |
| 422 | `transfer_not_ready`, `needs_reason` | Errors, or warnings without a reason |
| 403 | `own_request` | The same person cannot approve |

## 20. Speed

Measured on the development computer (Windows 11, MySQL 8.4 in Docker) with 10,221 containers and 100,000 custody events.

| | |
|---|---|
| Custody board | 97–201 ms |
| My custody | 191 ms |
| Custody tab of a sample / Check history | 61 ms / 25 ms |
| Storage / list of transfers | 25 ms / 36 ms |
| Transfer of 100: create / check / send | 145 ms / 170 ms / 1.5 s |
| Receipt of 100: one scan / save all checks / sign | 125 ms / 292 ms / 1.2 s |
| `custody-watch` with 2,000 new problems | 15.7 s |
| Migration with these containers | 49 s, once |

Time from the saved change until another open page shows it, in the browser tests:

| | |
|---|---|
| Sent, seen by the laboratory | 1.0–1.5 s |
| Accepted, seen by the sender | 1.2–2.0 s |
| Container scanned at the receipt, seen by the sender | 0.5–1.1 s |
| Taken for analysis | 0.5–1.1 s |
| Up to date again after a lost connection | 1.4–3.4 s |

## 21. Tests

```bash
cd backend  && php artisan test tests/Unit/Custody tests/Feature/Custody
cd frontend && npx vitest run src/tests/custody.test.jsx
```

**Browser tests** use the installed Chrome and a real API. They make their own projects, so give them a **test database**,
never the real one. They refuse every address outside this computer. They need a Project Manager, a Researcher and a
Laboratory Analyst of one organization, and the analyst must belong to a laboratory.

```bash
cd frontend
E2E_URL=http://localhost:4173 E2E_MANAGER=... E2E_RESEARCHER=... E2E_ANALYST=... E2E_PASSWORD=... node e2e/custody.mjs
node e2e/custody.mjs laboratory        # only the tests with this word
```

## 22. Limits

- The fingerprints do not protect against somebody who controls the database ([section 10](#10-history-and-check-history)).
- A signature is a drawn or typed name of a signed-in person. It is not a certified electronic signature.
- Temperatures are typed. There are no sensors, GPS trackers or connections to carriers.
- 200 containers per transfer.
- Without the scheduler there are no reminders, and gaps are not reported.
- Results, methods and the status *Completed* come in a later step.

## 23. Upgrading from STEP 16

Two migrations: `2027_01_03_000001` and `000002`. They add 9 tables, new columns and two permissions. Nothing is deleted.

1. Back up the database and run `php artisan migrate`.
2. Run `php artisan metalindex:custody-start`, read the preview, then run it with `--apply --by=...`.
3. Start the scheduler ([section 1](#1-setup)), restart the workers, and build the frontend again.
4. Add the people of your laboratories and the storage places.

What changes:

- **Laboratory Analysts** see only samples that were sent to their laboratory. Before they are added to one, they see none.
- **Taking a container from another person** needs a transfer. A note is no longer enough.
- **Put in storage** needs a storage place. Old places that were typed stay readable as text.
- **Old sample transfers** stay readable. New ones are made under **New transfer**.

## 24. Troubleshooting

| What you see | Reason |
|---|---|
| An analyst sees no samples | They are not in a laboratory yet: an owner or admin opens **Laboratories** |
| *nobody wrote down who has it* when sending | The sample is older than this version. Run `metalindex:custody-start` |
| *The PDF takes longer than usual* | The worker for the queue `default` is not running |
| No reminders | The scheduler is not running |
| *Checked every 30 seconds* instead of *Live* | Reverb or the worker for `live` is not running ([SAMPLES.md](SAMPLES.md#1-setup)) |
| *Range not set* | Enter the temperature range of the organization or laboratory |
| The status cannot be changed by hand | The containers say something else. Write down what happened to them |
