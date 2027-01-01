# Field data collection

A researcher finishes a whole sampling visit on a phone, with or without a connection. While the phone is online, the
team sees the progress live. Without a connection everything stays on the phone and is sent later, once.

Related: [SAMPLING.md](SAMPLING.md) (plans and visits), [SAMPLES.md](SAMPLES.md) (samples, containers, holding times),
[SITES.md](SITES.md) (sites, photos), [TRACKING.md](TRACKING.md) (codes, custody), [ACCESS.md](ACCESS.md) (roles),
[TENANCY.md](TENANCY.md) (how data is kept apart), [DATABASE.md](DATABASE.md) (tables).

**Contents**

1. [Setup](#1-setup)
2. [Testing on a real phone (HTTPS)](#2-testing-on-a-real-phone-https)
3. [Installing the app, supported browsers](#3-installing-the-app-supported-browsers)
4. [A visit from start to signature](#4-a-visit-from-start-to-signature)
5. [Position](#5-position)
6. [Working without a connection](#6-working-without-a-connection)
7. [Sync](#7-sync)
8. [Conflicts and records that need a decision](#8-conflicts-and-records-that-need-a-decision)
9. [Photos and notes](#9-photos-and-notes)
10. [Checks](#10-checks)
11. [Field record signature](#11-field-record-signature)
12. [Field monitor and field record](#12-field-monitor-and-field-record)
13. [Live updates](#13-live-updates)
14. [Settings](#14-settings)
15. [Who may do what](#15-who-may-do-what)
16. [Security, and what a phone cannot protect](#16-security-and-what-a-phone-cannot-protect)
17. [API reference](#17-api-reference)
18. [Libraries](#18-libraries)
19. [Speed](#19-speed)
20. [Tests](#20-tests)
21. [Limits](#21-limits)
22. [Upgrading from STEP 15](#22-upgrading-from-step-15)
23. [Troubleshooting](#23-troubleshooting)

---

## 1. Setup

Back up the database, then:

```bash
cd backend
php artisan migrate

cd ../frontend
npm install
npm run build
```

Two queue workers and the WebSocket server have to run, as before:

```bash
php artisan queue:work --queue=live --sleep=0.2
php artisan queue:work --queue=spatial-fast,default,spatial --sleep=1      # also makes the PDF of a visit
php artisan reverb:start
```

`BROADCAST_CONNECTION=reverb` and the `REVERB_*` values in `backend/.env` switch the live updates on
([SAMPLES.md](SAMPLES.md#1-setup)). Without them the pages ask for changes on a timer.

`npm run dev` shows Field Mode at `/field`, but it does **not** open offline: the service worker is only in a build
(`npm run build`, then `npm run preview`). PDF records need the Python packages of the labels
([TRACKING.md](TRACKING.md#1-setup)).

---

## 2. Testing on a real phone (HTTPS)

Browsers give the position, the camera and the service worker only to `https://` or `localhost`. The address
`http://192.168.…` of a computer is neither.

### Android with a USB cable (no certificate)

1. `npm run build && npm run preview` (port 4173).
2. Add `localhost:4173` to `SANCTUM_STATEFUL_DOMAINS` in `backend/.env` and restart the API. To test the live updates
   too, forward port 8090 in the same way.
3. On the phone, switch on USB debugging. On the computer, open `chrome://inspect/#devices`, choose
   **Port forwarding** and forward `4173` to `localhost:4173`.
4. Open `http://localhost:4173/field` in Chrome on the phone.

### iPhone, or any phone in the same Wi-Fi

An iPhone needs a certificate that it trusts, for example from [mkcert](https://github.com/FiloSottile/mkcert):

```bash
mkcert -install
mkcert 192.168.0.10            # the address of your computer in this network
```

Send **only** the file `rootCA.pem` (folder: `mkcert -CAROOT`) to the iPhone, install the profile, and switch it on in
Settings, General, About, Certificate Trust Settings. Never copy `rootCA-key.pem` anywhere, and keep all these files out
of the repository.

`frontend/.env`:

```env
PHONE_HTTPS_CERT=C:/certs/192.168.0.10.pem
PHONE_HTTPS_KEY=C:/certs/192.168.0.10-key.pem
VITE_LIVE_URL=wss://192.168.0.10:4173
```

`backend/.env`:

```env
SANCTUM_STATEFUL_DOMAINS=localhost:5173,127.0.0.1:5173,192.168.0.10:4173
CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173,https://192.168.0.10:4173
FRONTEND_URL=https://192.168.0.10:4173
REVERB_PUBLIC_HOST=192.168.0.10
REVERB_PUBLIC_PORT=4173
REVERB_PUBLIC_SCHEME=https
```

Then `npm run build && npm run preview`, and open `https://192.168.0.10:4173/field`. The preview forwards the API and the
live messages, so only port 4173 has to be open in the firewall. Undo the settings after the test.

Do not use a public tunnel service for this: it would send field data and logins through a company you did not choose.

---

## 3. Installing the app, supported browsers

**Phone** in Field Mode shows the steps for the phone in use.

| Phone | How |
|---|---|
| Android, Chrome | Menu, **Add to Home screen** or **Install app** |
| iPhone, iPad, Safari | Share, **Add to Home Screen** |

> [!IMPORTANT]
> On an iPhone, install the app **before** you prepare a visit and use only the icon afterwards. The installed app and
> Safari keep separate data.

| Browser | Field Mode |
|---|---|
| Chrome on Android, current | Everything |
| Safari on iPhone and iPad, current | Everything, except that it does not say whether the phone is on Wi-Fi: with **photos on Wi-Fi only**, it asks |
| Chrome and Edge on a computer | Everything. The automatic browser tests use Chrome |
| Firefox | Works in the browser; it says nothing about Wi-Fi either |
| Private windows | Not supported: the browser deletes the data |

What browsers do with stored data, checked in December 2026:

- Safari may delete the data of a website after 7 days in which the person used the browser but not the site. Apps on the
  Home Screen have a counter of their own ([WebKit](https://webkit.org/?p=14403)).
- Safari and Firefox have no Background Sync ([caniuse](https://caniuse.com/background-sync)). Field Mode does not need
  it in any browser: it sends while it is open.
- Any browser can delete stored data when the phone is full, unless it granted **persistent storage**. Field Mode asks for
  it when a visit is prepared, and **Phone** shows the answer.

---

## 4. A visit from start to signature

Field Mode has seven screens: today's visits, visit, site, collect sample, scan, review and sign, sync. Each asks one
thing at a time ("Site 3 of 8", "Sample 2 of 4"), and the app opens again where it was left.

1. **Prepare for offline** loads the visit. It shows the size, the time and **Ready for offline**.
2. **Start the visit**, tick the equipment, pause and go on as needed.
3. For each site: *not started*, *in progress*, *done*, or *skipped* with a reason. **Open directions** gives the
   coordinates of the site to the map app of the phone, only after that press.
4. **Collect sample**: position, date and depth, containers, readings, label, photos and notes. The rules are those of
   [SAMPLES.md](SAMPLES.md).
5. An **unplanned sample** and a **new site** need a reason. A Project Manager approves the site. When it is refused, the
   samples move to another site that the Project Manager chooses.
6. **Review and sign** lists every problem. A tap opens the field. Then the visit is finished and signed.

The field settings of a plan (**Required in each visit**) say how many blanks and duplicates a visit needs, and which
photos.

### Temporary ID

A sample gets its official ID from the server. Until then the app shows **Temporary T-…**. Write your own **field ID** on
the bottle, or use a pre-printed label. The app never prints a temporary ID as if it were the official one.

---

## 5. Position

- The browser is asked only after **Capture GPS**, and capturing stops after 60 seconds or when the person leaves the
  screen. Nobody is followed.
- While it runs, latitude, longitude, accuracy and age are shown, with distance and direction to the site. The best
  reading of the last 60 seconds is kept. The person accepts it or tries again.
- Stored: coordinates (WGS84), accuracy, altitude if the phone gives one, time, and the source: *GPS*, *typed by hand* or
  *map*. A typed position is never called GPS and needs a reason.
- A reading that is worse than the accuracy of the organization, or far from the site, needs a reason. The site never
  moves by itself.
- `0, 0` and impossible values are refused. When GPS fails, no position is made up.

---

## 6. Working without a connection

| What | Where |
|---|---|
| Files of the app | Service worker, scope `/field`. About 3 MB. Never an answer of the API |
| Prepared visits, records, photos | IndexedDB, database `metalindex-field` |
| Login | Cookie of the browser (httpOnly). Never in IndexedDB or the service worker |

Every change is written at once, also in a draft that is not finished. Closing the browser or an empty battery loses at
most the letter that was being typed.

Stored for a visit: sites, plan, lists of the forms, preservation rules, summaries of existing samples, tracking codes and
the boundary of the project. Visits of other people are not stored.

The **map** without a connection shows sites, study area and the own position on a plain background. The
[tile policy of OpenStreetMap](https://operations.osmfoundation.org/policies/tiles/) forbids downloading its map for
offline use.

A visit is removed from the phone 7 days after its last sync (a [setting](#14-settings)), or on logout. **Work that was
not sent is never removed automatically.** Logging out with such work asks: send it, or delete it on purpose.

A new version of the app starts only when everything is on the server and the person agrees.

---

## 7. Sync

Field Mode sends when something changed, when the connection returns, when the app is opened or shown again, every five
minutes while it is open, and with **Sync now**. It does not send while it is closed.

| State | Meaning |
|---|---|
| On this phone | Not sent yet, or a draft |
| Sending | On the way |
| Saved on server | The server confirmed it. Never shown before that |
| Needs attention | The server refused it and says why; the record stays on the phone |

Order: visit, new site, sample with containers and readings, status, codes, custody events, notes, photos, finish,
signature. A record waits for the records it needs; all others go on.

- Up to 50 records per request. One bad record does not stop the others.
- Each record has a key. The same key gives the same answer and never a second record.
- After a failure the app waits 5 seconds, then twice as long each time, up to 5 minutes.
- Photos go separately in pieces of 1 MB and continue where they stopped. The checksum is compared at the end.
- Records show **collected at** and **received by the server** when they arrived late.

---

## 8. Conflicts and records that need a decision

**Two people changed the same sample.** Different fields are combined. For the same field the app shows both values and
the person chooses. The value that was not chosen stays in the history of the sample.

**Status and custody.** The server checks again. When it is no longer allowed, for example because
somebody else has the container now, the record needs attention, with the reason.

**Two phones used the same label.** The first one wins. The other one is told to use another label.

**The project was stopped, or the person is no longer a member.** What was collected **before** is kept as a *held record*,
outside the project. A Project Manager adds or refuses it on the page of the visit. Nothing is dropped.

**Login expired.** Everything stays. After the login of the **same** account the sync goes on. Work of another account
stays on the phone; only that person can send it.

---

## 9. Photos and notes

- Photos from the camera or the gallery; the record says which. Categories: site overview, sampling point, sample and
  container, label, equipment, problem.
- The longest side is reduced to 2,400 pixels and the picture is turned upright. HEIC becomes JPEG on the phone. The
  picture gets no stamp: time and position stand beside it.
- The server draws each photo again, so the stored copy has no hidden GPS data ([SITES.md](SITES.md#7-photos)). At most
  50 photos of a visit itself, 20 of a site and 10 of a sample.
- Avoid faces and private property.
- Notes save themselves, with author and time. Bangla and English work. Voice typing is that of the keyboard of the phone.
- A note can be **Important** or a **Problem**. Project Managers see problems at once, and can comment on them and close them.
- After the signature a note cannot change. A correction is a new note, linked to the old one.

---

## 10. Checks

The same rules run on the phone ([rules.js](frontend/src/lib/field/rules.js)) and on the server
([FieldChecks.php](backend/app/Services/Field/FieldChecks.php)). Both are tested with the same cases
(`backend/tests/Fixtures/field-rules.json`), word for word. The server decides.

| Level | Effect | Examples |
|---|---|---|
| Error | The visit cannot be finished | Missing required field, no container, bottom above top, future time, label in use, a site that is not done or skipped |
| Warning | Needs a reason | Poor accuracy, far from the site, unusual reading, field ID used twice, required photo or blank missing, wrong container, time outside the visit |
| Info | For information | Holding time not set, site waits for approval, not signed yet |

An unfinished sample can always be kept as a draft. A draft is never sent as a finished sample.

**Holding time:** only the rules of your organization count, and chromium VI is separate from total chromium. Without a rule
the app says **Holding time not set**.

---

## 11. Field record signature

> [!NOTE]
> This is a *field record signature*. It shows who confirmed which data, and that the data did not change since. It is not
> a certified electronic signature, and MetalIndex does not claim any legal effect.

The person sees a summary, agrees to a sentence and signs with finger, pen or mouse, or types the name. The collector signs
first, which locks the record. A team leader signs with their own login. A witness without an account is marked **not
verified by login**. Nobody can sign for somebody else, and a signature is never used again.

A signed visit cannot change. A Project Manager can **reopen** it with a reason. The old signatures stay, marked
*replaced*, and the visit needs a new one.

### The signed text

Stored with each signature: picture, printed name, role, account, time of the phone, time of the server, and the SHA-256
fingerprint of the text below. The server writes the text again from its own data. If the fingerprints differ, the
signature is refused and the phone says so.

Format `metalindex-field-record/1`:

- UTF-8, lines separated by `\n`, no line break at the end. The first line is `metalindex-field-record/1`.
- Each other line is a JSON array without spaces. `/` and letters outside ASCII are not escaped.
- Every value is text or `null`. Yes and no are `"yes"` and `"no"`. Numbers have no zeros at the end. Times are UTC,
  `2026-06-15T09:30:00Z`. Empty text is `null`. Control characters and marks that turn text around are removed.
- A reference is the UUID of the phone, or `#` and the ID of the server for records that the phone did not create.
- Lines of the same kind are sorted by the bytes of their second and third value.

| Line | Values after the name |
|---|---|
| `visit` | ID, revision, first day, last day, started, finished, reasons for warnings |
| `team` | IDs of the people, ascending |
| `proposed_site` | Reference, name, type, latitude, longitude, accuracy, reason |
| `site` | Reference, status, reason |
| `sample` | Reference, state, site, type, QC kind, original, field ID, reason if unplanned, date, time, time zone, reason if the time is unknown, collector, team, depth from, to, unit, reference, latitude, longitude, accuracy, altitude, source, time of the position, kind, number of parts, parts, filtered, where, pore size, method, weather, description, details, reasons |
| `container` | Sample, reference, type, amount, unit, purpose, condition, place, preservation method, chemical, amount, pH, temperature, time, person, reason |
| `reading` | Sample, parameter, value, unit, instrument, time |
| `note` | UUID, about, author, time, mark, choices, text |
| `photo` | UUID, about, category, camera or gallery, taken, latitude, longitude, accuracy, caption, SHA-256 of the sent file |

Written by [FieldText.php](backend/app/Support/Field/FieldText.php) and [record.js](frontend/src/lib/field/record.js). A
change of the format needs a new number in the first line.

---

## 12. Field monitor and field record

**Field monitor** (dashboard) shows for a project: active visits, sites done, samples against the plan, open problems,
signatures, held records, the last sampling points, and for each phone **Last sync 14:20** and how much waited then. It
never says that a phone is offline, because the server cannot know that, and it never shows where a person is.

**Field record** of a visit shows everything that was collected. A Project Manager can reopen the visit, decide about
proposed sites and held records, comment on problems, and sign out a phone. **Make PDF** creates a printable record in the
background.

---

## 13. Live updates

One event, `field.changed`, on the private channel of each member: `{ "id": 12, "type": "sample", "version": 7 }`. The ID is
that of the visit. No names, notes, coordinates or photos. The page then asks the API, which checks the rights again.

The event is sent after the transaction. A sync with 100 records gives grouped events, not 100. Who loses access stops
getting events at once.

---

## 14. Settings

**Organization, Settings, Field work.** Owners, organization admins and Project Managers can change them.

| Setting | Default |
|---|---|
| Required GPS accuracy | Not set: no warning until you enter one |
| Keep a visit on the phone | 7 days after its last sync |
| Second signature | Possible |
| Usual readings | The limits that the sample form already used in STEP 14 |
| Source of these limits | Empty, shown as **no source recorded** |

> [!NOTE]
> The usual readings only decide when the app asks "Check it again". They come from no standard. Enter the limits of your
> method and their source.

---

## 15. Who may do what

| | Project Manager | Researcher | Analyst | Viewer |
|---|:---:|:---:|:---:|:---:|
| Prepare, collect, sync and sign assigned visits | ✓ | ✓ | | |
| Field monitor, field settings, reopen, decide about sites and held records | ✓ | | | |
| Read the field record | ✓ | ✓ | ✓ | Finished visits, without notes, problems and signature images |

Permissions: `field.collect` and `field.manage` ([ACCESS.md](ACCESS.md#sampling)). Not in the project: 404. In the project
without the right: 403. Projects that are on hold, completed or archived accept no new field work.

---

## 16. Security, and what a phone cannot protect

- Each synced record is checked again: login, organization, project, role, values, file. User, project and server time of
  the phone are never trusted.
- Photos and signature pictures are private files, served only after a check of the rights.
- Notes and captions are shown as text, never as HTML.

> [!WARNING]
> **Data in a browser is not strongly protected.** It is not encrypted by MetalIndex. Whoever has the unlocked phone can
> read the prepared visits, notes and photos. Use a screen lock, prepare only the visits you need, and log out on a phone
> that is not yours.

**Sign out this device** (Security, Phone, or the monitor) ends the login of a lost phone and blocks its next sync. It
cannot delete what is stored on it. A device is one browser of one person; a different browser on the same phone is
another device.

Clearing the browser data deletes work that was not sent.

---

## 17. API reference

All paths start with `/api/v1` and need the header `X-Organization-Id`.

| Method | Path | Who |
|---|---|---|
| GET | `/visits/{visit}/offline-package?device={uuid}` | Collects |
| POST | `/visits/{visit}/start`, `/pause`, `/resume`, `/finish` | Collects |
| PUT | `/visits/{visit}/sites/{site}/status` | Collects |
| POST | `/visits/{visit}/samples` | `samples.create` |
| GET, POST | `/visits/{visit}/notes` | Reads / collects |
| PUT | `/visits/{visit}/notes/{note}/closed` | Collects |
| GET, POST | `/visits/{visit}/signatures` | Reads / collects |
| GET | `/visits/{visit}/signatures/{id}/image` | Reads, not a Viewer |
| GET | `/visits/{visit}/validation`, `/field-record` | Reads |
| GET | `/visits/{visit}/photos/{photo}/image?size=thumb` | Reads |
| DELETE | `/visits/{visit}/photos/{photo}` | Collects |
| POST, GET | `/visits/{visit}/field-record/pdf` | Make / download |
| POST | `/visits/{visit}/reopen` `{reason}` | Manages |
| POST | `/visits/{visit}/sites/{site}/decision` `{approve, reason, replace_with}` | Manages |
| GET | `/projects/{project}/field-monitor` | Manages |
| POST | `/projects/{project}/held-records` `{ids, accept, reason}` | Manages |
| POST | `/sync/batch` `{device, sent_at, items, visits}` | Login |
| POST | `/sync/status` `{device, keys}` | Login |
| POST | `/sync/photos`, then PATCH `/sync/photos/{key}?device=&offset=` | Login |
| GET | `/field/devices` | Own devices |
| POST | `/field/devices/{device}/block` `{blocked}` | Owner of the device, or manages; only a Project Manager unblocks |
| GET, PUT | `/organizations/{organization}/settings/field` | Manages |

One item of a batch:

```json
{ "key": "uuid", "uuid": "uuid", "kind": "note", "visit_id": 12, "recorded_at": "2026-06-15T09:30:00Z", "values": {} }
```

Kinds: `visit`, `site`, `site_status`, `sample`, `status`, `code`, `custody`, `note`, `finish`, `signature`. Photos have
their own path. The answer has one result per item, with `status` and, if it was not saved, `code` and `message`.

| `status` | Meaning |
|---|---|
| `saved`, `accepted` | On the server |
| `uploading` | A photo that is not complete; `received` says where to go on |
| `attention` | Not saved. The person has to do something |
| `held` | Kept for a Project Manager |
| `refused` | A Project Manager refused it |

| `code` | Cause |
|---|---|
| `invalid` | A value is not allowed; `errors` names the fields |
| `edit_conflict` | Somebody else changed it; `current` has the new state |
| `parent_missing` | The site, sample or container is not on the server |
| `status_changed`, `holder_changed` | Not allowed any more after what others did |
| `code_used`, `label_exists` | The label belongs to another container, or the container has one |
| `visit_not_ready` | The visit has errors, or warnings without a reason |
| `record_differs` | The signed text is not the one of the server |
| `field_record_signed` | The visit is signed |
| `project_stopped`, `access_lost` | Kept as a held record |
| `forbidden`, `visit_not_found`, `not_accepted`, `conflict`, `server_error` | As the message says |

A blocked device gets 403 `device_blocked` for the whole request.

---

## 18. Libraries

| Library | Version | License | Used for |
|---|---|---|---|
| [idb](https://github.com/jakearchibald/idb) | 8.0.4 | ISC | IndexedDB with promises; small and maintained |
| [vite-plugin-pwa](https://github.com/vite-pwa/vite-plugin-pwa) with Workbox | 2.0.0 | MIT | Service worker and manifest from the build |
| [heic-to](https://github.com/hoppergee/heic-to) | 1.6.7 | LGPL-3.0 | HEIC to JPEG on the phone; loaded only for such a file, as a file of its own |
| [playwright-core](https://github.com/microsoft/playwright) | 1.66.1 | Apache-2.0 | Browser tests only |
| [fake-indexeddb](https://github.com/dumbmatter/fakeIndexedDB) | 6.2.9 | Apache-2.0 | Tests only |

Signature, sync and map are own code.

---

## 19. Speed

Measured on one Windows computer with the development server of PHP, which answers one request after the other. Photos had
675 KB each. A phone on a mobile network needs longer for the photos: about 130 MB for 200 of them.

| What, for a visit with 100 samples and 200 photos | Time |
|---|---|
| Send 100 samples (2 requests) | 12.0 s |
| Send 200 photos, one after the other | 160 s, about 0.8 s each |
| Load the visit for offline use, before and after | 0.31 s, 0.44 s (442 KB) |
| Field record for the desktop | 0.34 s |
| Field monitor | 0.21 s |
| Make the PDF | 4.5 s |
| Phone: prepare the visit, open it, open the review | 1.1 s, 0.9 s, 0.9 s |

**Live updates:** another person saw a collected sample 0.67 to 1.07 s after the answer of the server (five samples, two
browsers). For a person with very many projects, the development server needs a few seconds to join all live
channels after a page was opened. The page says "Live" only when all are joined, and then loads what it missed.

---

## 20. Tests

```bash
cd backend  && php artisan test tests/Feature/Field
cd frontend && npm test
```

**Browser tests** use the installed Chrome and a real API. They make their own projects, so give them a **test database**,
never the real one. They refuse every address outside this computer.

```bash
# API, both workers, Reverb and `npm run preview` run on a test database with two accounts:
# a Project Manager and a Researcher of the same organization.
cd frontend
E2E_URL=http://localhost:4173 E2E_MANAGER=... E2E_RESEARCHER=... E2E_PASSWORD=... node e2e/field.mjs
node e2e/field.mjs "two phones"        # only the tests with these words
```

`E2E_DIST` is the folder of the build that is served; the test of a new app version needs it. `E2E_SHOTS` is a folder for
pictures of failures.

---

## 21. Limits

- Field Mode sends only while it is open. This is a limit of phones.
- A prepared visit is a copy. Changes by others arrive when the phone is online.
- The app trusts no phone clock, but it cannot repair one: with a wrong clock it warns on every screen, and times in the
  future are refused.
- An offline map has no streets.
- A transfer can be prepared offline as a draft. Sending and accepting need a connection ([CUSTODY.md](CUSTODY.md#15-phone-and-offline)).
- Bluetooth instruments and native apps are not part of this step.

---

## 22. Upgrading from STEP 15

Two migrations add 7 tables, new columns and two permissions. Nothing is deleted or changed
([DATABASE.md](DATABASE.md#9-migrations)). Existing samples have no GPS source, so none of them claims to be measured by GPS.

---

## 23. Troubleshooting

| Problem | Cause |
|---|---|
| "The position is only available over HTTPS" | See [section 2](#2-testing-on-a-real-phone-https) |
| The app does not open offline | It runs with `npm run dev`, or it was never opened with a connection |
| The monitor changes only after a while | The worker of the queue `live` or Reverb does not run |
| "Log in to send" does not go away | Another account is logged in. Log in as the person who collected the data |
| The PDF stays in preparation | The worker of the queue `default` does not run, or the Python packages are missing |
| "The storage of this phone is full" | Delete photos or apps, then change the last entry again. It says so because that entry is not saved |
