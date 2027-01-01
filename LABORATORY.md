# Laboratory management

For every laboratory the team can see who works there, which instruments and methods it uses, what it is accredited for
and which reports it issued. Later, a result can be traced to the laboratory, analyst, instrument and method version.

MetalIndex stores what people write down. It is not accredited, it does not make a laboratory compliant, it is not
connected to any instrument, and it does not ask the websites of accreditation bodies. What is not known is shown as
**Not set**.

Related: [CUSTODY.md](CUSTODY.md) (transfers, receipt, storage, analysis use), [METALS.md](METALS.md) (metals, forms, units),
[TRACKING.md](TRACKING.md) (labels and scanning), [ACCESS.md](ACCESS.md) (roles), [TENANCY.md](TENANCY.md) (how data is
kept apart), [DATABASE.md](DATABASE.md) (tables).

**Contents**

1. [Setup](#1-setup)
2. [Laboratories](#2-laboratories)
3. [People and authorizations](#3-people-and-authorizations)
4. [Instruments](#4-instruments)
5. [Methods](#5-methods)
6. [Accreditation](#6-accreditation)
7. [Reports](#7-reports)
8. [Capability search](#8-capability-search)
9. [Dashboard of a laboratory](#9-dashboard-of-a-laboratory)
10. [Reminders and settings](#10-reminders-and-settings)
11. [Live updates](#11-live-updates)
12. [Who may do what](#12-who-may-do-what)
13. [Files and security](#13-files-and-security)
14. [API reference](#14-api-reference)
15. [Tests and measured times](#15-tests-and-measured-times)
16. [Limits](#16-limits)
17. [Upgrading from STEP 18](#17-upgrading-from-step-18)
18. [Troubleshooting](#18-troubleshooting)

---

## 1. Setup

Back up the database, then:

```bash
cd backend
php artisan migrate
php artisan metalindex:install-methods --checked-by=admin@your-domain

cd ../frontend
npm run build
```

`install-methods` adds the 11 published methods of [section 5](#published-methods). `--checked-by` is the administrator who
compared them with the documents; without it the page names the release. `php artisan db:seed` installs the same rows. Both can
run again at any time and never replace what a person changed.

| Setting in `backend/.env` | Default | |
|---|---|---|
| `LABORATORY_UPLOAD_MAX_KB` | `20480` | Largest file. `upload_max_filesize` and `post_max_size` of PHP must allow it too |
| `CLAMAV_ADDRESS` | empty | A ClamAV server, for example `tcp://127.0.0.1:3310`. Empty: files are **not scanned**, and the app says so beside each file |

**Workers.** Live updates need `reverb:start` and a worker for the queue `live`. Reminders need `php artisan schedule:work`
(or cron). Restart the workers after an update.

## 2. Laboratories

Under **Laboratories**. An Owner or Admin of the organization adds one. It starts as a draft and belongs to that organization;
no other organization sees it. If name, registration number or address is like that of another laboratory, the app shows it and the person decides.

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Active
    Draft --> Archived
    Active --> Suspended: reason
    Suspended --> Active
    Active --> Archived: nothing is open
    Suspended --> Archived: nothing is open
    Archived --> Draft
```

- **Suspended:** no new transfer can be sent to it. Samples that are there or on their way can still be received, returned, stored
  and disposed of. Projects with an open transfer are told at once.
- **Archived** is the only way out for a laboratory that was used. Only one without any record can be deleted.
- **Readiness** lists what is missing, for example a contact or an approved method. It is not a score of quality.
- An empty time zone means that of the organization. All due dates of the laboratory use it.

## 3. People and authorizations

A laboratory manager adds people who are already in the organization. New people are invited by email by an Owner or Admin,
with the existing invitation. One person can work in several laboratories.

A person without an account can be recorded by name, marked *No login*. They cannot sign, review or approve anything.

**Authorization:** which person may use which method, for which sample types and work (prepare, analyse, review, authorize reports),
on which instrument, from when until when.

- Nobody can approve their own.
- The last day still counts. After it, or after it was ended, it allows no new work. Old records never change.
- Whoever chooses a method when they take a container for analysis needs a valid one. Without a chosen method the step works
  as in STEP 17.

When somebody leaves, a manager ends the membership. Access and live updates stop at once; the name stays in old records. A
membership with a last day ends by itself.

Training documents and personal contact details are visible only to that person and to those who manage the laboratory.

## 4. Instruments

The serial number is unique together with the manufacturer inside one laboratory. An instrument without one needs a reason.
The internal number, for example `INS-0001`, is unique in the organization.

```mermaid
stateDiagram-v2
    [*] --> Available
    Available --> InUse
    InUse --> Available
    Available --> Maintenance
    Available --> OutOfService
    InUse --> Maintenance
    InUse --> OutOfService
    Maintenance --> OutOfService
    OutOfService --> Maintenance
    Maintenance --> Available
    OutOfService --> Available
    Available --> Retired
    Maintenance --> Retired
    OutOfService --> Retired
    InUse: In Use
    OutOfService: Out of Service
```

Every change needs a reason and stores person and time. Retired is final.

**Calibration.** The laboratory sets the interval. Without one the page says *Interval not set*, and nothing becomes late.

- **Late:** the instrument cannot be used for an analysis. A manager can allow **one** use with a reason, and that stays visible.
- **Failed:** the instrument goes out of service. The app lists the analyses since the last passed calibration, for a person to
  look at. It never changes them. To become available again it needs a passed calibration.

**Logbook:** use, calibration, maintenance, faults, repairs and changes of state, in order of time. An entry cannot be changed or
deleted. A mistake gets a new entry that names the old one.

**Label:** a QR code of the kind used for samples. The code only finds the instrument; who may see it is checked again at every scan. *New
code* makes the old label invalid.

## 5. Methods

### Published methods

Each row was read in the document of the U.S. EPA on 1 January 2027. The metals are those the document lists. A published
method is a reference: it does not mean that a laboratory uses it or is accredited for it.

| Method | Revision, date | Technique | Metals of MetalIndex in its list |
|---|---|---|---|
| [EPA 200.7](https://www.epa.gov/sites/default/files/2015-08/documents/method_200-7_rev_4-4_1994.pdf) | 4.4, 1994 | ICP-AES | All 12, not chromium VI |
| [EPA 200.8](https://www.epa.gov/sites/default/files/2015-08/documents/method_200-8_rev_5-4_1994.pdf) | 5.4, 1994 | ICP-MS | All but iron and chromium VI |
| [EPA 200.9](https://www.epa.gov/sites/default/files/2015-08/documents/method_200-9_rev_2-2_1994.pdf) | 2.2, 1994 | Graphite furnace AAS | Pb, Cd, Cr, As, Ni, Cu, Fe, Mn, Co |
| [EPA 245.1](https://www.epa.gov/sites/default/files/2015-08/documents/method_245-1_rev_3_1994.pdf) | 3.0, 1994 | Cold vapour AAS | Mercury |
| [EPA 1631](https://www.epa.gov/sites/default/files/2015-08/documents/method_1631e_2002.pdf) | E, August 2002 | Cold vapour AFS | Mercury |
| [EPA 218.6](https://www.epa.gov/sites/default/files/2015-08/documents/method_218-6_rev_3-3_1994.pdf) | 3.3, May 1994 | Ion chromatography | Chromium VI, dissolved. The document does not name surface water |
| [EPA 3050B](https://www.epa.gov/sites/default/files/2015-12/documents/3050b.pdf) | 2, December 1996 | Acid digestion (preparation) | All but mercury and chromium VI. Two digestions that cannot be exchanged |
| [EPA 3060A](https://www.epa.gov/sites/default/files/2015-12/documents/3060a.pdf) | 1, December 1996 | Alkaline digestion (preparation) | Chromium VI |
| [EPA 7196A](https://www.epa.gov/sites/default/files/2015-12/documents/7196a.pdf) | 1, July 1992 | Colorimetry | Chromium VI, dissolved. Soil and sediment only after EPA 3060A. The document does not name surface water |
| [EPA 7199](https://www.epa.gov/sites/default/files/2015-12/documents/7199.pdf) | 0, December 1996 | Ion chromatography | Chromium VI. Soil and sediment only after EPA 3060A. The document does not name surface water |
| [EPA 6020B](https://www.epa.gov/sites/default/files/2015-12/documents/6020b.pdf) | 2, July 2014 | ICP-MS | All but molybdenum and chromium VI |

The detection limits and ranges in these documents are **not** in MetalIndex, because they are not those of any laboratory. An Owner,
Admin, or a manager or quality person of a laboratory can add another published method for the organization, with its source. Store
only the reference and link of a paid standard such as ISO or ASTM, never a copy.

### Methods of a laboratory

Its own version of a published method, or an in-house method: SOP, changes from the published method, metals, sample types and instruments.

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> InReview
    InReview --> Draft: sent back with a reason
    InReview --> Approved: another person
    Approved --> Replaced: the next version is approved
    InReview: In Review
```

An approved version is locked. A change starts a new version, and work that used the old one keeps it.

**Chromium VI** needs a method made for it. A method based on a published one that does not list chromium VI is refused for it, and a
method for chromium VI is for it alone. For another metal outside the list of the published method the page shows *Not in the list of the method*.

**Performance** is entered by the laboratory, for each metal, sample type and instrument. The app checks that the detection limit is not above the
quantification limit, that the range is in order and that the unit fits the sample type.

**Compared with limits:** the quantification limit is converted to the unit of each stored limit for that metal and sample type.

| Shown | Meaning |
|---|---|
| Low enough | At or below every stored limit that can be compared |
| Cannot measure low enough | Above at least one stored limit, which is named |
| No limit stored | There is nothing to compare with |
| Not set | The laboratory entered no quantification limit |

## 6. Accreditation

A certificate has scope lines, each for one metal, one sample type and one method. **Accreditation belongs to these lines, never to the
whole laboratory.**

| Shown | When |
|---|---|
| Accredited for this test | Metal, sample type, method and date all match a line of a certificate that is valid on that day |
| Not in the accredited scope | There is a checked certificate, and no line matches |
| Not checked | Nobody has compared the certificate with the page of the body yet |

States of a certificate: Valid, Ends soon, Expired, Suspended, Withdrawn, Not checked. They follow from its dates and the last check, in the time zone of
the laboratory, so nothing has to run for a certificate to expire. The last day still counts.

**Check by a person:** open the official page of the body, then write down the date, what it says, the link and a screenshot. The app asks to
look again after the time in the settings. It never says that it checked anything itself.

**Bodies** are records with a source. The list starts empty and people add what they need, for example the Bangladesh Accreditation Board. ILAC and IAF
were replaced by Global Accreditation Cooperation Incorporated on 1 January 2026. Older certificates can still show the ILAC MRA mark: write
down what the certificate says under *Marks*. It is not refused for that. MetalIndex shows no logo or mark of any body.

What a report says about accreditation is kept as it was on the day of the test.

## 7. Reports

The PDF that the laboratory issued, unchanged, with its SHA-256 fingerprint. Nothing is read out of it, and no number in it counts as a result;
results come in STEP 22.

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Received: PDF uploaded
    Received --> InReview
    InReview --> Accepted: another person
    InReview --> Questioned
    Questioned --> InReview: answered
    Accepted --> Questioned
    Received --> Replaced
    InReview --> Replaced
    Accepted --> Replaced
    Questioned --> Replaced
    InReview: In Review
```

Every report that is not final can also be **withdrawn** with a reason. Replaced and Withdrawn are final.

- The number is unique in the laboratory. After *Received* the file and the fields are locked.
- **Completeness check:** 16 points of a common report, for example the number, the method and the dates. A person marks each as present, missing or not
  applicable. It does not show that a report follows ISO/IEC 17025.
- **Compared with custody:** sample not sent to this laboratory, sample missing in the report, analysis before receipt, holding time over or not set, no method for a metal, same
  file as another report. Each one is a **question for a person**. Whoever accepts the report with open points has to confirm it.
- **Questions and answers** stay with the report.
- **Correction:** a new report with its own number, a reason and a link to the old one. Both stay available, and the old one is marked *Replaced*.
- Whoever started or uploaded a report cannot accept it.

If the stored file is changed by anything, its fingerprint is different and it is not opened (`file_changed`).

## 8. Capability search

*Which laboratory can measure this metal in this sample type?* For each match: method and version, quantification limit compared with the stored limits, state
and calibration of the instruments, and accreditation on the chosen day. Laboratories are in order of name; they are not ranked. Only active laboratories and
approved measurement methods are shown. The form of a transfer shows the same facts for the chosen laboratory.

## 9. Dashboard of a laboratory

Counts from the records: samples to receive, in storage, in analysis, holding time ending, instruments by state, calibration due,
authorizations and accreditation ending, reports to review.

**From receipt to report** is the median number of days from the date of receipt to the date of issue, with the number of reports behind it. Below the
number in the settings it says *Not enough data*.

## 10. Reminders and settings

`metalindex:laboratory-watch` runs every 5 minutes. It tells the managers, and the person concerned, what ends soon or is over. Each reminder is sent once, also if the job
runs twice at the same time. The job only tells people: the server checks the dates again at the moment of use, so a stopped job never allows work that is not allowed.

Under **Organization → Settings → Laboratories**:

| Setting | Default |
|---|---|
| Days before the end of an authorization, calibration or maintenance | 30 |
| Days before the end of a certificate | 90 |
| Days until the page of an accreditation body is looked at again | 180 |
| Reports needed for the median time | 5 |

## 11. Live updates

Channel `laboratory.{organization}.{user}`, event `laboratory.changed`:

```json
{ "kind": "instrument", "id": 12, "laboratory_id": 3, "type": "state", "version": 1798801200000 }
```

`kind` is `laboratory`, `member`, `authorization`, `instrument` (also its logbook), `method`, `accreditation` or `report`. `laboratory_id` is empty for
published methods and accreditation bodies. There are no names, file names, notes or numbers in it. It is sent after the data is saved, and before each message the server
asks again whether the person may see the record. Somebody who was removed hears nothing more.

- A repeated or older message changes nothing.
- **Two people edit the same record:** the second one sees both versions and decides.
- **No connection:** the page shows *Offline* or *Reconnecting*, checks every 30 seconds and loads what it missed.

## 12. Who may do what

Two things decide: the role in the organization, and the role in the laboratory.

| | Owner, Admin | Laboratory manager | Quality | Analyst | Read only |
|---|:---:|:---:|:---:|:---:|:---:|
| Add, activate, suspend and archive laboratories, name managers | ✓ | | | | |
| Profile, people, authorizations, instruments | ✓ | ✓ | | | |
| Allow one use with late calibration | ✓ | ✓ | | | |
| Approve methods and reports, accreditation, checks | ✓ | ✓ | ✓ | | |
| Logbook, state of an instrument, calibration record, drafts of methods, upload of reports | ✓ | ✓ | | ✓ | |
| Retire an instrument | ✓ | ✓ | | | |
| Read SOPs, validation documents and the logbook | ✓ | ✓ | ✓ | ✓ | ✓ |
| Training documents | ✓ | ✓ | own | own | own |

People who are in no laboratory:

| | Project Manager | Researcher | Viewer |
|---|:---:|:---:|:---:|
| Profiles, instruments, methods, accreditation, capability search | ✓ | ✓ | ✓ |
| Reports of their projects | ✓ | ✓ | ✓ |
| Accept or question reports of their projects | ✓ | | |
| SOPs, training documents, logbook | | | |

- The platform role *Laboratory Analyst* is still needed to receive samples, as in STEP 17.
- Somebody who works in a laboratory and is in no project sees only their own laboratories.
- A record that a person may not know about answers 404. A member without the permission gets 403.

## 13. Files and security

- Private storage. Every download checks who asks, compares the fingerprint and is written in the activity log.
- PDF, JPG and PNG. The type is checked in the content, not only in the name.
- Evidence, calibration certificates, accreditation documents and screenshots cannot be removed.
- Uploads and approvals carry a `request_key`, so pressing twice does not create two.
- CSV exports are safe against formulas in spreadsheets.

| Purpose of a file | Who sees it |
|---|---|
| `training`, `evidence` | The person, and who manages the laboratory |
| `sop`, `validation`, `manual`, `calibration` | People inside the laboratory |
| `certificate`, `scope`, `check`, `photo` | Who sees the laboratory |

## 14. API reference

All under `/api/v1`, with the header `X-Organization-Id`. Changes of a record need its `version`; what is marked * needs a `request_key` (UUID).

**Laboratories and people**

| Method | Endpoint | |
|---|---|---|
| GET | `/laboratories`, `/laboratories/export`, `/laboratory-options` | `search`, `status`, `type` |
| POST | `/laboratories`, `/laboratories/duplicates` | `confirmed` after the person saw possible duplicates |
| GET PUT DELETE | `/laboratories/{id}` | |
| PUT | `/laboratories/{id}/state` | `state`, `reason` |
| GET | `/laboratories/{id}/dashboard`, `/history`, `/capabilities` | |
| GET POST DELETE | `/laboratories/{id}/logo` | |
| GET POST | `/laboratories/{id}/people` | `user_id` or `name`. `/members` is the older address of STEP 17 |
| PUT | `/laboratory-people/{id}` | |
| POST | `/laboratory-people/{id}/end`, `/laboratory-authorizations/{id}/end` | |
| GET POST* | `/laboratories/{id}/authorizations` | |

**Instruments**

| Method | Endpoint | |
|---|---|---|
| GET POST | `/laboratories/{id}/instruments` | |
| GET | `/instruments`, `/instruments/export` | Of all laboratories |
| GET PUT | `/instruments/{id}` | |
| PUT | `/instruments/{id}/state` | `state`, `reason` |
| GET POST* | `/instruments/{id}/logs`, GET `/logs/export` | `kind`, `text`, `corrects_id` |
| GET POST* | `/instruments/{id}/calibrations` | `kind`, `done_on`, `done_by`, `result`, `next_due_on` |
| POST* | `/instruments/{id}/permits` | One use with late calibration: `reason` |
| GET POST | `/instruments/{id}/label`, `/code` | QR code as SVG; a new code |

**Methods**

| Method | Endpoint | |
|---|---|---|
| GET POST | `/analytical-methods` | Published methods |
| GET PUT | `/analytical-methods/{id}` | |
| GET POST* | `/laboratories/{id}/methods` | |
| GET | `/laboratory-methods/{id}` | With all versions |
| POST | `/laboratory-methods/{id}/versions` | The next version |
| PUT | `/method-versions/{id}`, `/method-versions/{id}/performances` | Drafts only |
| POST | `/method-versions/{id}/submit`, `/approve`, `/return` | |
| GET | `/containers/{id}/analysis-options` | `metal_ids[]`: what can be chosen for an analysis |
| GET | `/capabilities` | `metal_id`, `sample_type`, `date` |

**Accreditation**

| Method | Endpoint | |
|---|---|---|
| GET POST PUT | `/accreditation-bodies`, `/accreditation-bodies/{id}` | |
| GET POST* | `/laboratories/{id}/accreditations` | |
| PUT | `/accreditations/{id}` | |
| POST | `/accreditations/{id}/scope-lines`, `/scope-lines/{line}/end` | |
| POST* | `/accreditations/{id}/checks` | `checked_on`, `result`, `url` |

**Reports and files**

| Method | Endpoint | |
|---|---|---|
| GET | `/laboratory-reports`, `/laboratory-reports/export`, `/laboratories/{id}/reports`, `/report-options` | `/reports` are the research reports of STEP 08 |
| POST* | `/laboratories/{id}/reports` | |
| GET PUT | `/laboratory-reports/{id}` | PUT: drafts only |
| GET POST | `/laboratory-reports/{id}/file` | |
| POST | `/laboratory-reports/{id}/submit`, `/review`, `/accept`, `/question`, `/answer`, `/withdraw`, `/replace` | |
| PUT | `/laboratory-reports/{id}/checks` | Completeness check |
| POST GET DELETE | `/laboratory-files`, `/laboratory-files/{id}` | `purpose`, `id` (of the record), `file` |

Error codes:

| Code | Meaning |
|---|---|
| `edit_conflict` | Somebody saved in the meantime |
| `possible_duplicate` | A similar laboratory is there; send `confirmed` after the person has looked |
| `state_not_allowed` | This change of state does not exist |
| `laboratory_in_use` | It cannot be deleted, or something is still open |
| `instrument_not_available`, `calibration_late`, `calibration_failed` | The instrument cannot be used now |
| `not_authorized`, `version_not_approved` | The person or the method version is not approved for this work |
| `own_authorization`, `own_version`, `own_report` | Another person has to decide |
| `version_locked`, `draft_exists`, `report_locked`, `file_kept` | It is final or kept; make a new version or report |
| `open_questions`, `check_incomplete` | Something has to be looked at or confirmed first |
| `file_changed` | The stored file is not the one that was uploaded |
| `scanner_unavailable` | A virus scanner is set but does not answer; the file is not stored |

## 15. Tests and measured times

```bash
cd backend  && php artisan test tests/Feature/Laboratory
cd frontend && npx vitest run src/tests/laboratory.test.jsx
```

**Browser tests** use the installed Chrome with several people at once. They add laboratories, so give them a **test database**, never the real one.
They need the people of [METALS.md, section 13](METALS.md#13-tests-and-measured-times), and two more members: one is *Manager* and one *Quality* of a laboratory
in which the analyst is *Analyst*.

```bash
cd frontend
E2E_URL=http://localhost:4173 E2E_OWNER=... E2E_MANAGER=... E2E_RESEARCHER=... E2E_ANALYST=... E2E_HEAD=... E2E_QUALITY=... E2E_OUTSIDER=... E2E_PASSWORD=... node e2e/laboratory.mjs
node e2e/laboratory.mjs offline        # only the tests with this word
```

From the answer of the server until another person sees it, without a refresh, on the development computer (Windows 11, MySQL 8.4 in Docker,
one API process):

| | |
|---|---|
| Instrument out of service, in the list | 1.5 s |
| Logbook entry | 1.4 s |
| Method sent for review / approved | 0.7 s / 0.7 s |
| Certificate | 1.0 s |
| Question / answer / accepted report | 0.7 s / 0.7 s / 1.1 s |
| Membership ended, access gone | 1.3 s |
| Up to date again after a lost connection | 0.8 s |

The goal is 2 seconds, and the tests fail above it. With about 20 pages open at once, one change took 2.1 s, because the development server answers one request at a
time.

## 16. Limits

- No results are entered here (STEP 22), and no QA/QC is calculated. The tables are ready to link a result to report, sample, metal, method version, instrument and analyst.
- The state of an instrument is what people record.
- Nothing is looked up on the website of an accreditation body.
- Signatures in the app are not certified electronic signatures.
- There is no published method for chromium VI in surface water in the starting list. A laboratory can add one with its source.

## 17. Upgrading from STEP 18

Two migrations, `2027_01_05_000001` and `000002`. They add tables, columns and one permission of the Viewer. Nothing is deleted, and the IDs stay.

1. Back up the database and run `php artisan migrate`.
2. Run `php artisan metalindex:install-methods --checked-by=...`.
3. Restart the workers and build the frontend again.

What changes:

- Laboratories, instruments and methods are changed only through the routes above. The general `POST`, `PUT` and `DELETE` of STEP 08 for instruments are gone.
- The permission `laboratories.manage` no longer lets an analyst change every laboratory. The role in the laboratory decides. Everybody who was in a laboratory stays in it as
  *Analyst*; an Owner or Admin names the managers.
- Viewers can see laboratories (`laboratories.view`).
- Instrument state *operational* is now *available*, and *calibration* is *maintenance*. A laboratory that was *inactive* is *suspended*, with that reason.

## 18. Troubleshooting

| Problem | Solution |
|---|---|
| The page says *Checked every 30 seconds* | Set `BROADCAST_CONNECTION=reverb` and the `REVERB_*` values in `.env`, start `reverb:start` and the worker for `live` |
| No reminders | Run `php artisan schedule:work` |
| *The file can be 20 MB at most*, for a smaller file | Raise `upload_max_filesize` and `post_max_size` of PHP |
| A method cannot be chosen for an analysis | It is not approved, or not for all chosen metals or this sample type |
| *You have no valid authorization* | A manager adds one under **Analysts**; nobody can do it for themselves |
| *Not checked* although there is a certificate | Somebody has to open the page of the body and use **Record a check** |
| The label of an instrument is not shown | Install the Python packages of `backend/labels/requirements.txt` |
