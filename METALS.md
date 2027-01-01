# Heavy metals

One list of metals for projects, samples, transfers, rules, limits and results. Every scientific value names its source.
What nobody has confirmed is shown as **Not set**. Nothing is guessed, and no page asks an outside website.

Related: [SAMPLES.md](SAMPLES.md) (holding times), [PROJECTS.md](PROJECTS.md), [ACCESS.md](ACCESS.md) (roles),
[TENANCY.md](TENANCY.md) (how data is kept apart), [DATABASE.md](DATABASE.md) (tables).

**Contents**

1. [Setup](#1-setup)
2. [Standard metals and their sources](#2-standard-metals-and-their-sources)
3. [What is not set](#3-what-is-not-set)
4. [Forms, such as chromium VI](#4-forms-such-as-chromium-vi)
5. [Units](#5-units)
6. [Metals of an organization](#6-metals-of-an-organization)
7. [Favourites, order, units and saved groups](#7-favourites-order-units-and-saved-groups)
8. [Target metals of a project](#8-target-metals-of-a-project)
9. [History](#9-history)
10. [Live updates](#10-live-updates)
11. [Who may do what](#11-who-may-do-what)
12. [API reference](#12-api-reference)
13. [Tests and measured times](#13-tests-and-measured-times)
14. [Limits](#14-limits)
15. [Upgrading from STEP 17](#15-upgrading-from-step-17)
16. [Troubleshooting](#16-troubleshooting)

---

## 1. Setup

Back up the database, then:

```bash
cd backend
php artisan migrate
php artisan metalindex:install-metals --checked-by=admin@your-domain

cd ../frontend
npm run build
```

`install-metals` adds the 13 standard metals with their sources. `--checked-by` is the administrator who compared them
with the sources; without it the release is named. `php artisan db:seed` installs the same values. Both can run again at
any time: they never replace something a person changed.

**Workers.** Live updates need `reverb:start` and a worker for the queue `live`, as in
[SAMPLES.md, section 1](SAMPLES.md#1-setup). Restart the workers after an update. Without them every page still loads new
data every 30 seconds.

## 2. Standard metals and their sources

Read on 1 January 2027. The numbers in brackets are the sources at the end of this section.

| Metal | Bangla | Atomic number | Atomic weight, g/mol | CAS number | Role |
|---|---|---|---|---|---|
| Lead (`Pb`) | সীসা | 82 [1] | 207.2 [1] | 7439-92-1 [2] | Not known to be essential [3] |
| Cadmium (`Cd`) | ক্যাডমিয়াম | 48 [1] | 112.41 [1] | 7440-43-9 [6] | Not known to be essential [3] |
| Chromium (total) (`Cr`) | ক্রোমিয়াম (মোট) | 24 [1] | 51.996 [1] | 7440-47-3 [8] | Essential. As chromium(III) only. [9] |
| Chromium VI (hexavalent) (`CrVI`) | ক্রোমিয়াম VI (হেক্সাভ্যালেন্ট) | *Not set* | 51.996 [10] | 18540-29-9 [10] | *Not set* |
| Arsenic (`As`) | আর্সেনিক | 33 [1] | 74.922 [1] | 7440-38-2 [11] | Not known to be essential [12] |
| Mercury (`Hg`) | পারদ | 80 [1] | 200.59 [1] | 7439-97-6 [14] | Not known to be essential [3] |
| Nickel (`Ni`) | নিকেল | 28 [1] | 58.693 [1] | 7440-02-0 [16] | Not known to be essential. The same source lists nickel as probably essential. [3] |
| Copper (`Cu`) | তামা | 29 [1] | 63.546 [1] | 7440-50-8 [17] | Essential [18] |
| Zinc (`Zn`) | দস্তা | 30 [1] | 65.38 [1] | 7440-66-6 [19] | Essential [20] |
| Iron (`Fe`) | লোহা | 26 [1] | 55.845 [1] | 7439-89-6 [21] | Essential [12] |
| Manganese (`Mn`) | ম্যাঙ্গানিজ | 25 [1] | 54.938 [1] | 7439-96-5 [23] | Essential [24] |
| Cobalt (`Co`) | কোবাল্ট | 27 [1] | 58.933 [1] | 7440-48-4 [25] | Essential. Only as part of vitamin B12. [26] |
| Molybdenum (`Mo`) | মলিবডেনাম | 42 [1] | 95.95 [1] | 7439-98-7 [27] | Essential [28] |

For chromium VI the molar mass is that of the chromium ion, so results "as Cr" can be shown in µmol/L.

**Cancer groups of IARC**, always for the exact form and never for "the metal" in general:

| Metal | Forms as IARC names them, group and volumes |
|---|---|
| `Pb` | Lead: **2B** (Volumes 23, Sup 7)<br>Lead compounds, inorganic: **2A** (Volumes Sup 7, 87)<br>Lead compounds, organic: **3** (Volumes 23, Sup 7, 87) [4] |
| `Cd` | Cadmium and cadmium compounds: **1** (Volumes 58, 100C) [4] |
| `Cr` | Chromium, metallic: **3** (Volumes Sup 7, 49)<br>Chromium (III) compounds: **3** (Volume 49) [4] |
| `CrVI` | Chromium (VI) compounds: **1** (Volumes Sup 7, 49, 100C) [4] |
| `As` | Arsenic and inorganic arsenic compounds: **1** (Volumes 23, Sup 7, 100C) [4] |
| `Hg` | Mercury and inorganic mercury compounds: **3** (Volume 58)<br>Methylmercury compounds: **2B** (Volume 58) [4] |
| `Ni` | Nickel, metallic: **2B** (Volumes Sup 7, 49)<br>Nickel compounds: **1** (Volumes Sup 7, 49, 100C) [4] |
| `Cu` | *Not set* |
| `Zn` | *Not set* |
| `Fe` | Ferric oxide: **3** (Volumes 1, Sup 7) [4] |
| `Mn` | *Not set* |
| `Co` | Cobalt metal (without tungsten carbide or other metal alloys): **2A** (Volumes 52, 86, 131)<br>Soluble cobalt(II) salts: **2A** (Volumes 52, 86, 131)<br>Cobalt(II) oxide: **2B** (Volumes 52, 131) [4] |
| `Mo` | Molybdenum trioxide: **2B** (Volume 118) [4] |

**General information, not medical advice:**

| Metal | Natural sources | Industrial sources | Health effects | Source |
|---|---|---|---|---|
| `Pb` | Found in small amounts in the Earth's crust. | Batteries, ammunition, solder and pipes. | Affects the nervous system, the kidneys and blood pressure and can cause anemia. Children are more vulnerable than adults. | [5] |
| `Cd` | In minerals, together with zinc, copper or lead. | Batteries, pigments, plastics and solar panels. | Can damage the kidneys and the lungs and make bones brittle. | [7] |
| `Cr` | In rocks and soil. | Steel, chrome plating, dyes and leather tanning. | Depends on the form: chromium(III) is much less toxic than chromium(VI). | [9] |
| `CrVI` | *Not set* | Chrome plating, dyes, leather tanning and wood preserving. | Irritates the nose and airways and causes skin ulcers. In animals: stomach ulcers and anemia. | [9] |
| `As` | In soil and minerals. | Wood preservatives and pesticides. | Causes skin changes, damages blood vessels and can lead to an abnormal heart rhythm. | [13] |
| `Hg` | Occurs naturally in the environment. | Electronics, lighting, chlorine production and dental fillings. | Affects the nervous system and the kidneys. Methylmercury can harm unborn children. | [15] |
| `Ni` | In groundwater where the rock contains nickel. | Stainless steel, alloys and plated taps. | Can cause allergic reactions of the skin and the airways. | [12] |
| `Cu` | In rocks and soil. | Wiring, plumbing, pesticides and smelting. | High amounts cause vomiting and stomach pain, and over time damage the liver and the kidneys. | [18] |
| `Zn` | In the Earth's crust. | Coatings against rust, batteries, mining and steel production. | High amounts cause stomach cramps, nausea and anemia. Breathing its fumes can cause metal fume fever. | [20] |
| `Fe` | About 5% of the Earth's crust. | Iron pipes and water treatment. | Very high doses are poisonous. In some disorders the body stores too much iron. | [22] |
| `Mn` | In rocks and in food. | Steel production and a petrol additive. | High amounts affect the nervous system (manganism) and irritate the lungs. | [24] |
| `Co` | In rocks and soil. | Alloys, magnets and pigments. | Can damage the lungs, affect the blood and the thyroid and irritate the skin. | [26] |
| `Mo` | In minerals. | Steel, catalysts and mining. | Its dust can cause lung problems. In animals it damages the kidneys and the liver. | [28] |

**Essential** means that the body needs small amounts. High amounts can still be harmful, and the app says so beside the
role. Arsenic is shown as "Metalloid, managed with heavy metals". The Bangla names are common names that were approved by the
project owner; they have no source of their own.

**Sources**

| | Source | Version | Link |
|---|---|---|---|
| [1] | IUPAC/CIAAW, Abridged standard atomic weights | 2024 | <https://ciaaw.org/abridged-atomic-weights.htm> |
| [2] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/5352425> |
| [3] | WHO, Trace elements in human nutrition and health | 1996 | <https://www.who.int/publications/i/item/9241561734> |
| [4] | IARC Monographs, List of Classifications | Volumes 1–143, updated 2026-12-04 | <https://monographs.iarc.who.int/list-of-classifications> |
| [5] | ATSDR, ToxFAQs | 2020 | <https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid=93&toxid=22> |
| [6] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/23973> |
| [7] | ATSDR, ToxFAQs | 2026 | <https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid=47&toxid=15> |
| [8] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/23976> |
| [9] | ATSDR, ToxFAQs | 2016 | <https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid=61&toxid=17> |
| [10] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/29131> |
| [11] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/5359596> |
| [12] | WHO, Guidelines for drinking-water quality, chemical fact sheets | 4th edition with the first, second and third addenda | <https://cdn.who.int/media/docs/default-source/wash-documents/water-safety-and-quality/dwq-guidelines-4/gdwq_4ed_with_third-addenda_chemical-fact-sheets.pdf?sfvrsn=77d972e1_5> |
| [13] | ATSDR, ToxFAQs | 2015 | <https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid=19&toxid=3> |
| [14] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/23931> |
| [15] | ATSDR, ToxFAQs | 2024 | <https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid=113&toxid=24> |
| [16] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/935> |
| [17] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/23978> |
| [18] | ATSDR, ToxFAQs | 2024 | <https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid=205&toxid=37> |
| [19] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/23994> |
| [20] | ATSDR, ToxFAQs | 2014 | <https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid=301&toxid=54> |
| [21] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/23925> |
| [22] | WHO, Iron in Drinking-water | 2003 | <https://cdn.who.int/media/docs/default-source/wash-documents/wash-chemicals/iron-bd.pdf?sfvrsn=8bde1f09_4> |
| [23] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/23930> |
| [24] | ATSDR, ToxFAQs | 2014 | <https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid=101&toxid=23> |
| [25] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/104730> |
| [26] | ATSDR, ToxFAQs | 2024 | <https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid=372&toxid=64> |
| [27] | PubChem, U.S. National Library of Medicine | 2027 | <https://pubchem.ncbi.nlm.nih.gov/compound/23932> |
| [28] | ATSDR, ToxFAQs | 2020 | <https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid=1499&toxid=289> |

PubChem and ATSDR pages have no version number, so the year of the page or of the reading is stored.

### Changing a value

Only a platform Administrator, under **Standard metals**, with a reason and a source with its link. Standard metals are
never deleted. One that is not needed any more can be archived.

## 3. What is not set

| Value | Metals | Why |
|---|---|---|
| IARC group | Copper, zinc, manganese | No entry for them was found in the list of classifications |
| Role | Chromium VI | The source gives a role only for chromium(III) |
| Natural sources | Chromium VI | The source names none for this form |
| Atomic number | Chromium VI | It is a form, not an element, so this does not count as missing |
| Holding time | Chromium VI, until your organization enters a rule | It has to come from your own procedure, with its source |

The filter *Missing data* of the list finds them. To fill one, an Administrator adds the value with its source.

## 4. Forms, such as chromium VI

A form belongs to a metal and has its own limits, holding times, units and results. They are never added to the total and
never used for it. An index run that contains both leaves the form out and says so. A rule or a limit for the
total does not count for the form.

Dissolved and total are fractions of a sample, not forms. They come with the laboratory methods (STEP 22).

## 5. Units

| Sample | Units | Weight |
|---|---|---|
| Groundwater, surface water | mg/L, µg/L, ng/L, µmol/L | |
| Soil, sediment | mg/kg, µg/kg | dry or wet, always stated |

- The stored result never changes. Another unit is only a way to show it, and the reported value stays beside it.
- The server converts, in one place, with exact decimals. To or from µmol/L, 15 significant digits are kept.
- µmol/L needs the molar mass of exactly this metal or form. Without it the unit is not offered.
- Never converted: water to or from soil, dry to or from wet weight. ppm and ppb are refused, because they mean something
  else in each kind of sample.
- Results entered before STEP 22 do not say whether they are for dry or wet weight. They are shown as they were reported.

## 6. Metals of an organization

Under **Metals → Add metal**. Nobody outside the organization sees them.

**Needed:** name, symbol, type, at least one default unit and a reason. An element needs its real symbol and atomic number;
a form needs the metal it belongs to. CAS number and values are optional. A value without a source makes the metal
*Not verified*, and a CAS number is checked with its check digit.

**The same metal twice** is refused: by symbol, name, atomic number or CAS number. The app then shows the one that is there.
For a similar name it asks. If two people add the same metal at the same moment, one of them gets it and the other is told.

| State | Meaning |
|---|---|
| Draft | Proposed by a Researcher or an Analyst. Cannot be chosen until somebody accepts it |
| Active | Can be chosen. *Not verified* until confirmed |
| Archived | Stays in old records, cannot be chosen for anything new. It leaves open lists at once |

**Verified by organization** needs a second person, neither the one who added the metal nor the one who changed it last.
Any later change takes it away. Without a source for each value, nobody can confirm it.

Once a metal is used, its symbol, element and parent are locked, and it can only be archived. A form can have a limit as
soon as the standards can be edited (STEP 27). A pollution index leaves out a metal without its reference
value and names it.

## 7. Favourites, order, units and saved groups

An Owner or Admin of the organization sets favourites, the order of the list and the unit that is shown for each type of
sample. Project Managers save groups of metals to choose several at once. A group belongs to your organization; it is not a list
of an authority.

## 8. Target metals of a project

In the project, tab **Target metals**. Archived metals and drafts cannot be added. The page warns when a metal has no holding
time or no limit for the sample types of the project. Before a metal with samples, results or transfers leaves the list, the
app shows them and asks. Nothing is ever deleted.

## 9. History

Every change keeps the old and new value, source, reason, person and time. Nobody can edit or delete it in the
app. Each result also keeps the version of the metal at the time of its approval (`measurements.metal_version`), and finished analyses and
reports keep their own copy.

## 10. Live updates

| Channel | For |
|---|---|
| `metals.{organization}.{user}` | Everybody who is in the organization at that moment |
| `metals.0.{user}` | The page of the standard metals, outside an organization |

```json
{ "kind": "metal", "id": 40, "type": "archived", "version": 3 }
```

`kind` is `metal`, `settings`, `group`, `targets` (then `id` is the project) or `usage` (counts, limits and rules). There
are no names or values in it; the page asks the API. Messages leave after the data is saved. An older or repeated one changes
nothing. Who may see the record is asked again before each message.

- **Two people edit the same metal:** the second one is told at once, sees both versions and chooses. Nothing is overwritten
  silently.
- **A metal is archived while it is chosen in an open form:** the form says so and keeps everything else.
- **No connection:** the page shows *Offline* or *Reconnecting*, checks every 30 seconds, and loads what it missed.

*Live* means that saved records appear at once. MetalIndex does not read sensors.

## 11. Who may do what

| | Owner, Admin | Project Manager | Researcher, Analyst | Viewer |
|---|:---:|:---:|:---:|:---:|
| See metals, sources and history, export CSV | ✓ | ✓ | ✓ | ✓ |
| Propose a draft | ✓ | ✓ | ✓ | |
| Add, change and accept metals, save groups | ✓ | ✓ | | |
| Confirm, archive, restore | ✓ | | | |
| Favourites, order, display units | ✓ | | | |
| Target metals | of their projects | of their projects | | |

An Owner who is not a member of a project cannot change its target metals, as for everything else in a project. Standard
metals: platform Administrator only. A metal of another organization answers 404, a missing permission 403. The public data page shows
standard metals only.

## 12. API reference

All under `/api/v1`. Inside an organization, with the header `X-Organization-Id`:

| Method | Endpoint | |
|---|---|---|
| GET | `/organization-metals` | `search`, `list` (standard, custom), `type`, `state`, `verified`, `in_use`, `missing`, `favourite` |
| GET | `/organization-metals/options`, `/elements` | For selectors and the form |
| GET | `/organization-metals/compare?ids[]=` | Up to 4 |
| GET | `/organization-metals/export` | CSV of the filtered list with sources |
| POST | `/organization-metals` | The whole metal, `reason`, `state` draft or active, `confirm_similar` |
| GET PUT DELETE | `/organization-metals/{id}` | PUT and DELETE need `version` and `reason`. DELETE only while nothing uses it |
| POST | `/organization-metals/{id}/accept`, `/verify`, `/archive`, `/restore` | `version`, `reason` |
| GET | `/organization-metals/{id}/history`, `/usage` | |
| GET | `/organization-metals/{id}/convert` | `value`, `from`, `to`, `from_basis`, `to_basis` |
| PUT | `/organization-metals/{id}/settings` | `is_favourite`, `display_units`, `version` |
| PUT | `/organization-metals/order` | `ids`, `before` (the order the person saw) |
| GET POST PUT DELETE | `/metal-groups` | |
| GET PUT | `/projects/{id}/target-metals` | `metal_ids`, `version`, `confirm_removal` |

Standard metals, outside an organization:

| Method | Endpoint | Access |
|---|---|---|
| GET | `/metals`, `/metals/{id}` | Public |
| POST PUT | `/metals`, `/metals/{id}` | `metals.manage` |
| POST GET | `/metals/{id}/archive`, `/restore`, `/history`, GET `/metals/form` | `metals.manage` |
| DELETE | `/metals/{id}` | Always refused (403) |
| GET POST | `/live/config`, `/live/auth` | Signed in |

Error codes:

| Code | Meaning |
|---|---|
| `edit_conflict` | Somebody saved in the meantime |
| `metal_exists`, `metal_similar` | It is there already, or one with a similar name; `matches` names them |
| `metal_locked`, `metal_in_use`, `metal_archived`, `metal_state` | Not possible in this state; what uses it is named |
| `metal_unsourced` | A value has no source, so it cannot be confirmed |
| `target_metals_in_use` | Send `confirm_removal` after the person has seen the list |
| `unit_media_mismatch`, `unit_basis_mismatch`, `unit_molar_mass_missing`, `unit_unknown`, `unit_value_invalid` | Cannot be converted |

## 13. Tests and measured times

```bash
cd backend  && php artisan test tests/Unit/Metals tests/Feature/Metals
cd frontend && npx vitest run src/tests/metals.test.jsx
```

**Browser tests** use the installed Chrome with several people at once. They add metals, so give them a **test database**,
never the real one. They need one organization with an Owner, a Project Manager, a Researcher, an Analyst and a Viewer, a
second one with an outsider, and an active project that has the manager, the researcher and the analyst in it, with a result for lead in groundwater in mg/L.

```bash
cd frontend
E2E_URL=http://localhost:4173 E2E_OWNER=... E2E_MANAGER=... E2E_RESEARCHER=... E2E_ANALYST=... E2E_VIEWER=... E2E_OUTSIDER=... E2E_PASSWORD=... node e2e/metals.mjs
node e2e/metals.mjs offline        # only the tests with this word
```

From the answer of the server until another person sees it, without a refresh, on the development computer (Windows 11,
MySQL 8.4 in Docker, one API process):

| | |
|---|---|
| Metal added, in the list | 1.3 s |
| Confirmed, on the profile | 1.2 s |
| Target metal, in the project | 1.5–1.7 s |
| Favourite / display unit | 1.0 s / 1.1 s |
| Archived, in an open form | 0.5 s |
| Changed, in an open edit form | 0.2–0.4 s |
| Up to date again after a lost connection | 1.4–2.4 s |

The goal is 2 seconds, and the tests fail above it.

## 14. Limits

- Limits of custom metals are entered in the standards, which are read-only until STEP 27.
- Dry or wet weight and the fraction of a result are entered from STEP 22 on.
- The public map shows the active standard metals. It works without an account, so it cannot show the metals, favourites or
  order of an organization.
- The form of a spatial analysis uses the shared list and adds the number of results in the project. A metal without results
  is shown but cannot be chosen; an archived metal is shown only if the project has results for it.
- At most 4 metals are compared, 50 are in a project or group, and 5,000 are in an export.

## 15. Upgrading from STEP 17

Three migrations, `2027_01_04_000001` to `000003`. They add 5 tables, columns and two permissions. Nothing is deleted, and the
IDs of metals, limits, rules and results stay.

1. Back up the database and run `php artisan migrate`.
2. Run `php artisan metalindex:install-metals --checked-by=...`. Atomic weights that earlier versions installed are replaced
   by the sourced ones, for example cadmium 112.414 by 112.41. Weights that a person typed stay.
3. Restart the workers and build the frontend again.

What changes:

- `PUT` and `PATCH /metals/{id}` need the whole metal with `version` and `reason`, no longer only single fields, and
  `description` is read-only.
- `DELETE /metals/{id}` is always refused. Archive instead.
- A rule "for all metals" is named "All metals, without forms such as chromium VI", because that is what it always meant.

## 16. Troubleshooting

| Problem | Solution |
|---|---|
| The page says *Checked every 30 seconds* | Set `BROADCAST_CONNECTION=reverb` and the `REVERB_*` values in `.env`, start `reverb:start` and the worker for `live` |
| A metal cannot be chosen | It is a draft or archived. Look at its state in the list |
| µmol/L is missing | The metal has no molar mass yet |
| *You added or changed this metal yourself* | Another Owner or Admin has to confirm it |
| *Holding time not set* for chromium VI | Enter a rule for chromium VI under **Preservation rules**, with its source |
