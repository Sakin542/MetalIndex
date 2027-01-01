# QR and barcode tracking

Every bottle and bag has a code of its own. Scan it to see which sample it is, where it was last and who has it now.
When one person records something, everybody else in the project sees it after about a second.

This guide is about codes, labels, scanning and single custody events. Handovers with acceptance and signature, laboratory
receipt, storage places and disposal are in [CUSTODY.md](CUSTODY.md).

Related: [SAMPLES.md](SAMPLES.md) (samples, containers, status), [ACCESS.md](ACCESS.md) (platform roles),
[TENANCY.md](TENANCY.md) (how data is kept apart), [DATABASE.md](DATABASE.md) (tables), [SPATIAL.md](SPATIAL.md)
(Python, workers and WebSocket server in production).

**Contents**

1. [Setup](#1-setup)
2. [Tracking codes](#2-tracking-codes)
3. [Labels and printing](#3-labels-and-printing)
4. [Pre-printed labels](#4-pre-printed-labels)
5. [Scanning](#5-scanning)
6. [Custody events](#6-custody-events)
7. [Timeline](#7-timeline)
8. [Laboratory status](#8-laboratory-status)
9. [Batch scan and check lists](#9-batch-scan-and-check-lists)
10. [Tracking board](#10-tracking-board)
11. [Live updates](#11-live-updates)
12. [Who may do what](#12-who-may-do-what)
13. [Security](#13-security)
14. [API reference](#14-api-reference)
15. [Libraries](#15-libraries)
16. [Speed](#16-speed)
17. [Limits](#17-limits)
18. [Tests](#18-tests)
19. [Upgrading from STEP 14](#19-upgrading-from-step-14)
20. [Troubleshooting](#20-troubleshooting)

---

## 1. Setup

Back up the database, then:

```bash
cd backend
php artisan migrate
php artisan metalindex:tracking-codes      # codes for containers that exist already; safe to run again

# Labels use the same Python environment as the spatial analyses (SPATIAL.md, section 1)
spatial/.venv/Scripts/python -m pip install -r labels/requirements.txt      # Linux: spatial/.venv/bin/python

cd ../frontend
npm install
```

Set the address that goes into the QR codes in `backend/.env`:

```env
FRONTEND_URL=https://metalindex.example.org
```

> [!IMPORTANT]
> Set the final address before you print. A printed QR code cannot change. The print page warns while the address is
> `localhost` or not HTTPS.

**Camera.** Browsers allow the camera only on HTTPS or on `localhost`. A phone that opens the development computer by
its IP address over HTTP cannot use the camera. Typing the code and keyboard scanners work everywhere.

**Workers.** The same three as in [SAMPLES.md, section 1](SAMPLES.md#1-setup): `reverb:start`, a worker for the queue
`live`, and one for `spatial-fast,default,spatial`. The last one also makes files with more than 100 labels.

## 2. Tracking codes

- **Form:** 10 random characters and a check character.
- **Alphabet:** `23456789ABCDEFGHJKMNPQRSTUVWXYZ`. There is no 0, O, 1, I or L.
- **Check character:** finds every single wrong character, so a typing mistake never opens another sample.
- **Content:** nothing. No name, place, project or result. The sample ID stays the name for people.
- **One per container.** Every new container gets its code by itself.
- **Never used again.** A code does not move to another container, also not after the container was removed.

**Lost or copied label.** A Project Manager chooses **Replace code** and gives a reason. The old code is marked
*Replaced* and the container gets a new one. Scanning the old label still finds the container, with a warning.

## 3. Labels and printing

**Tracking → Print labels.** Choose containers, samples or a whole visit, then size and fields.

| Size | Millimetres | Use |
|---|---|---|
| Small | 50 × 25 | Vials and small bags |
| Bottle | 100 × 50 | Bottles |
| A4 sheet | 21 labels of 63.5 × 38.1 (3 × 7) | Office printer; the common L7160 sheet |
| Custom | 20–210 × 10–297 | Label printers |

- **On the label:** the code and the sample ID always. You choose QR code, barcode or both, and container number, sample
  type, sampling date and preservation.
- **QR code:** a link `{FRONTEND_URL}/s/{code}`, error correction level M, with the white border of 4 modules.
- **Barcode:** Code 128 with the tracking code, and the code in letters below it.
- **Too small:** the page warns when the lines are finer than a normal scanner reads (0.25 mm for the QR code, 0.19 mm
  for the barcode).
- **A4 sheet:** set the start position to use up a sheet that is partly used.
- **Test page:** print it first and measure it. Print at 100 %, without *Fit to page*.
- **Long and Bangla text** is shortened to fit. It never covers the code.
- **One code** can also be downloaded as SVG or PNG.

Up to 100 labels are ready at once. More are made in the background with live progress, 1,000 per file at most. Who made
which file, when, and how often it was printed again stays on record.

## 4. Pre-printed labels

For field work without a printer: **Tracking → Pre-printed labels** makes a batch of unused codes for a project. Stick one
on the bottle, then open the container, choose **Link a label** and scan it.

- A code can be linked once. If two people link the same one at the same moment, one succeeds and the other gets a message.
- If the container's own code was never printed, it is replaced without a question.
- If it was printed, only a Project Manager can replace it, with a reason.

## 5. Scanning

**Scan** is in the menu and, on every page, as a button in the bar at the top, also on phones.

| Way | Notes |
|---|---|
| Camera | Asks for permission only after you press **Use the camera**. Front or back camera, flashlight where the device has one. The camera stops when you leave the page |
| USB or Bluetooth scanner | Works like a keyboard. The page takes only fast input that looks like a code, and nothing while you type in another field |
| Typing | Upper or lower case, with or without spaces |

- The scanner reads the link and also a QR code or barcode that holds only the code.
- **Foreign codes** are refused. An address in another QR code is shown as not belonging to MetalIndex and never opened.
- Every result gives text, a sound and a vibration. The sound can be muted.
- **Not signed in:** you go to the login and then back to the sample.
- **Unknown code, or a sample you may not see:** the same message, *Sample not found*.
- **Warnings** for a replaced code and for samples that were rejected, lost, damaged, cancelled or disposed.

Looking at a sample is not recorded. Something is written down only when you choose an action.

## 6. Custody events

| Event | Who has it afterwards |
|---|---|
| Taken into custody | You |
| Moved to location | No change. You, if nobody had it |
| Placed in storage | The storage place, and its responsible person answers for it |
| Checked | No change |

Each event can hold a location, GPS position (only after you allow it), condition, temperature, note and photo.

- **Only for yourself.** Nobody can record custody in the name of another person.
- **Somebody else has it:** you cannot take it. They send a transfer, and you accept it ([CUSTODY.md](CUSTODY.md#4-transfers)).
- **At the same moment:** the events are saved one after the other. The second person sees who has it now.
- **Damaged, Leaking or Seal broken:** needs a note, and the Project Managers are notified.
- **Wrong entry:** it is never changed. **Correct** writes a new entry that is linked to it. The person who made the entry
  or a Project Manager can do this.
- **Time:** the clock of the server counts. If the clock of the device differs by more than a minute, that time is kept too.
- **In a sent transfer** the container is locked until the transfer is accepted, refused or cancelled.
- The status of the sample follows from its containers ([CUSTODY.md](CUSTODY.md#9-sample-status)).

**Custody gap.** A container that a person has, or nobody, has a gap when nothing was recorded for longer than the limit in **Organization → Settings →
Samples** (24 hours at first). Without any event, the time counts from the sampling. Containers in a storage place do not count.
Samples that are Planned, Completed, Rejected, Lost, Cancelled or Disposed do not.

**Last location** is the last one that somebody recorded. It is not a live position, and nobody is followed in the background.

Events and labels that were recorded offline in Field Mode are checked again when they arrive, and show both times
([FIELD.md](FIELD.md#7-sync)).

## 7. Timeline

The **Timeline** tab of a sample puts existing records in one list: creation, collection, status changes, labels, custody
events, corrections and photos. Nothing is copied.

Filter by kind of event and container. While you read further down, new entries wait behind a button, so that the text does
not move. Project Managers can export PDF and CSV. There is no way to change or delete an entry, also not through the API.

## 8. Laboratory status

It is worked out from the sample status each time and is not stored.

| Sample status | Laboratory status |
|---|---|
| Planned, Collected, Stored | Not Sent |
| Sent to Laboratory | In Transit |
| Received | Received |
| In Analysis | In Analysis |
| Completed | Completed |
| Rejected | Rejected |
| Disposed | Disposed |
| Lost, Damaged, Cancelled | None. The page shows *Not at a laboratory* and the sample status |

It belongs to the sample. For its containers the page shows only what was recorded, and never says that one container was
received. The sample list has live counts and a filter for each laboratory status. Receipt and analysis use set the sample
status: [CUSTODY.md](CUSTODY.md#5-laboratory-receipt).

## 9. Batch scan and check lists

**Batch scan.** Scan up to 200 containers into a list, then record one event for all. Repeats are reported and count once.
The answer lists every container that failed, and why; the others are saved.

**Check list.** Choose what you expect, for example the containers of a visit, up to 2,000. Then scan:

| Result | Meaning |
|---|---|
| Found | Expected and scanned |
| Missing | Expected, not scanned yet |
| Unexpected | Scanned, but not on the list |

Several people can scan into one list and see each other's scans at once. A scan shows *Sending*, *Saved* or *Failed* with
**Retry**, and is *Saved* only after the server confirmed it.

A list can also belong to a storage place: that is a [stock check](CUSTODY.md#7-storage-and-stock-checks).

## 10. Tracking board

One page per project: containers by holder and by location, the latest events, custody gaps, holding times that end soon,
and open problems. Filter by site, type, status, holder and location. **Pause** stops the live updates while you read.

## 11. Live updates

The same connection, channels and indicator as in [SAMPLES.md, section 2](SAMPLES.md#2-live-updates). The event is
`tracking.changed`:

```json
{ "id": 512, "type": "custody", "version": 87 }
```

| `type` | `id` |
|---|---|
| `custody`, `code` | Sample |
| `label` | Label file |
| `list` | Check list |
| `notice` | Only for the people concerned |
| `bulk` | Empty: several changed. An action for 100 containers sends one message |

More types and the channel of each person for custody: [CUSTODY.md](CUSTODY.md#14-live-updates).

No codes, names, places or notes are sent. The browser asks the API, which checks the permission again. An older version
never replaces a newer one, and a repeated message does nothing. Messages leave only after the data is saved.

*Time since the last event* and the holding time are counted on the page with the clock of the server.

## 12. Who may do what

| | Project Manager | Researcher | Laboratory Analyst | Viewer |
|---|:---:|:---:|:---:|:---:|
| Scan and open samples they can see | ✓ | ✓ | ✓ | ✓ |
| Record custody events | ✓ | ✓ | ✓ | |
| Batch scan and check lists | ✓ | ✓ | ✓ | |
| Print labels | ✓ | ✓ | Again only | |
| Link pre-printed labels | ✓ | ✓ | | |
| Replace codes, make pre-printed batches | ✓ | | | |
| Export the timeline | ✓ | | | |

| Project | Read | Custody events, check lists | Labels, codes |
|---|:---:|:---:|:---:|
| Active | ✓ | ✓ | ✓ |
| On Hold | ✓ | ✓ | |
| Completed, Archived | ✓ | Custody events only, so that custody is never left open | |

The permissions are `samples.track`, `samples.manage_codes` and `samples.print_labels`. The API checks them each time.

## 13. Security

- A code identifies a container. It never gives access.
- After 20 codes in 10 minutes that were not found or not allowed, the person has to wait (429). At 10 it goes into the
  activity log.
- QR codes and barcodes are made on the server and read in the browser. No code goes to an outside service.
- The activity log records codes, labels, printing again, linking, replacing, custody events and exports.
- Label files and photos are in private storage and outside Git.

## 14. API reference

All paths start with `/api/v1` and need the header `X-Organization-Id`.

| Method | Path | Purpose |
|---|---|---|
| GET | `/scan/{text}` | Finds the container. `text` is a code, or the encoded link |
| GET | `/containers/{container}` | The same for a container ID |
| GET | `/samples/{sample}/timeline`, `/timeline/export` | Timeline; `format=pdf` or `csv` |
| GET POST | `/containers/{container}/codes` | Codes; link a pre-printed `code` |
| POST | `/codes/{code}/replace` | `reason` |
| GET | `/codes/{code}/image` | SVG or PNG |
| GET POST | `/containers/{container}/custody-events` | History; record one event |
| POST | `/custody-events/batch` | One event for several containers; a result for each |
| POST | `/custody-events/{event}/correct` | New entry that corrects this one |
| GET | `/custody-events/{event}/photo` | Photo |
| GET | `/projects/{project}/containers`, `/tracking-options`, `/tracking-board` | List with filters; choices; board |
| GET POST | `/projects/{project}/labels` | Label files; make one |
| POST | `/projects/{project}/labels/check` | Warnings without making a file |
| GET | `/projects/{project}/labels/test-page` | Test page |
| GET POST | `/projects/{project}/label-batches` | Batches of pre-printed labels |
| GET | `/label-batches/{batch}`, `/label-batches/{batch}/file` | Progress; PDF |
| POST | `/label-batches/{batch}/reprint` | Print again |
| GET POST | `/projects/{project}/check-lists` | Lists; `kind` is `check` or `batch` |
| GET | `/check-lists/{list}` | List with its totals |
| POST | `/check-lists/{list}/scans`, `/check-lists/{list}/close` | Add a scan; close |
| DELETE | `/check-lists/{list}/items/{container}` | Take one off an open list |

`{code}` in `/codes/{code}` is the database ID, not the tracking code.

**Custody event:** `type` (`taken`, `moved`, `stored`, `checked`), `location`, `latitude`, `longitude`, `gps_accuracy`,
`condition`, `temperature`, `note`, `photo`, `holder_seen` and `request_key`. `holder_seen` is the ID of the person that the
page showed as holder. `request_key` is a UUID; the same key never makes a second event.

| Code | Status | Meaning |
|---|:---:|---|
| `sample_not_found` | 404 | Unknown code, or not allowed. Deliberately the same |
| `holder_changed` | 409 | Somebody else has it. They must send a transfer |
| `custody_not_allowed` | 409 | This event is not possible now ([CUSTODY.md](CUSTODY.md#2-who-has-a-container)) |
| `code_used` | 409 | The label is linked already |
| `code_replaced` | 409 | The code was replaced already |
| `list_closed` | 409 | The check list is closed |
| `label_exists` | 403 | The printed code can only be replaced by a Project Manager |

## 15. Libraries

| Library | License | Used for |
|---|---|---|
| [zxing-wasm](https://github.com/Sec-ant/zxing-wasm) 3.1.9 | MIT | Reading codes in the browser. Loaded only on scan pages, from our own server |
| [segno](https://github.com/heuer/segno) 1.6.6 | BSD | QR codes |
| [fpdf2](https://github.com/py-pdf/fpdf2) 2.9.0 | LGPL-3.0 | PDF |
| [uharfbuzz](https://github.com/harfbuzz/uharfbuzz) 0.57.0 | Apache-2.0 | Correct Bangla letters |
| Noto Sans, Noto Sans Bengali | OFL-1.1 | Fonts, in `backend/labels/fonts` |
| zxing-cpp, pypdfium2 | Apache-2.0, BSD | Tests only: read the printed codes back |

**Why zxing-wasm:** it is maintained, reads QR and Code 128, works in every current browser and has a free license. The
browser's own `BarcodeDetector` is missing in Firefox and in Chrome on Windows. It needs `'wasm-unsafe-eval'` in the content
security policy, which allows WebAssembly but not `eval`.

## 16. Speed

Measured on the development computer (Windows 11, MySQL 8.4 in Docker, `php artisan serve`) with 10,000 containers in one
project. Middle value of several requests. About 155 ms of each request is the start of the development server.

| | |
|---|---|
| A custody event until another person sees it | 0.83–1.06 s |
| Scan | 190 ms |
| Timeline | 216 ms |
| Container list, page 1 or page 400, search | 212–241 ms |
| Tracking board | 398 ms |
| Record one event | 241 ms |
| Record 100 / 200 events | 3.1 s / 6.0 s |
| New check list with 2,000 containers | 550 ms |
| Scan into it | 431 ms |
| 1 / 100 labels | 0.9 s / 2.8 s |
| 1,000 labels in the background | 23.5 s |
| Codes for 10,000 existing containers | 88 s, once |

## 17. Limits

- Offline scanning works in Field Mode only ([FIELD.md](FIELD.md)).
- 200 containers per batch, 2,000 per check list, 1,000 labels per file.
- The camera needs HTTPS or `localhost`.
- How well a printed label can be read depends on printer, material and scanner. Try the test page with your own.

## 18. Tests

```bash
cd backend
spatial/.venv/Scripts/python -m pip install -r labels/requirements-dev.txt
php artisan test tests/Unit/Tracking tests/Feature/Tracking

cd ../frontend
npx vitest run src/tests/tracking.test.js src/tests/trackingPages.test.jsx
```

`LabelPrintTest` makes real PDF files, turns them into pictures and reads the codes back at each label size.

## 19. Upgrading from STEP 14

Two migrations: `2027_01_01_000001` and `000002`. They delete nothing.

1. Back up the database and run `php artisan migrate`.
2. Install the Python packages and set `FRONTEND_URL` ([section 1](#1-setup)).
3. Run `php artisan metalindex:tracking-codes`. It can be stopped and started again.
4. Restart the workers and the WebSocket server, and build the frontend again.

A container that is removed now stays in the database, hidden, because its code must never be used again. The label page of
older versions, which printed the sample ID, is replaced by **Print labels**.

## 20. Troubleshooting

| Problem | Reason |
|---|---|
| The camera does not start | Not HTTPS or `localhost`, or permission was refused. The page shows how to allow it. Type the code meanwhile |
| The QR code opens the wrong address | `FRONTEND_URL` was wrong when it was printed. Set it and print again; the code itself still works when it is typed |
| No label file is made | `labels/requirements.txt` is not installed in `spatial/.venv` |
| A label file stays at *queued* | No worker for the queue `default` |
| *Checked every 30 seconds* | See [SAMPLES.md, section 19](SAMPLES.md#19-troubleshooting) |
| The printed label has the wrong size | Print at 100 %, not *Fit to page* |
| *Too many codes that were not found* | Wait ten minutes |
