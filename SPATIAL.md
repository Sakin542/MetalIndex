# Spatial analysis

Where metals are high, how they spread, and how certain the picture is. Every map names its data, method and
limits, and a live map follows the approved results by itself.

The methods here are statistics. They do not predict, and they do not say where a pollution comes from.

Related: [MAPS.md](MAPS.md) (map layers), [SITES.md](SITES.md) (sampling sites), [ACCESS.md](ACCESS.md) (platform
roles), [TENANCY.md](TENANCY.md) (how data is kept apart), [DATABASE.md](DATABASE.md) (tables).

**Contents**

1. [Setup](#1-setup)
2. [Settings](#2-settings)
3. [Production](#3-production)
4. [Choosing the data](#4-choosing-the-data)
5. [Methods and formulas](#5-methods-and-formulas)
6. [Live updates](#6-live-updates)
7. [Versions and snapshots](#7-versions-and-snapshots)
8. [Export](#8-export)
9. [Who may do what](#9-who-may-do-what)
10. [API reference](#10-api-reference)
11. [Security and privacy](#11-security-and-privacy)
12. [Limits and assumptions](#12-limits-and-assumptions)
13. [Tests](#13-tests)
14. [Troubleshooting](#14-troubleshooting)

---

## 1. Setup

You need Python 3.11 or newer (tested with 3.14) next to PHP. Back up the database before the migration.

```bash
cd backend
composer install
php artisan migrate

# Python calculation engine, in an environment of its own
cd spatial
python -m venv .venv
.venv/bin/python -m pip install -r requirements.txt      # Windows: .venv\Scripts\python.exe -m pip install -r requirements.txt

cd ../../frontend
npm install
```

In `backend/.env` set `BROADCAST_CONNECTION=reverb`, `QUEUE_CONNECTION=database` and the `REVERB_` values of
[chapter 2](#2-settings). Make up the ID, key and secret yourself; they are not an account anywhere.

Then keep these running, each in its own terminal, besides the API and the frontend:

| Command (in `backend/`) | Purpose |
|---|---|
| `php artisan reverb:start` | WebSocket server, port 8090. Port 8080 belongs to phpMyAdmin |
| `php artisan queue:work --queue=live --sleep=0.2` | Live messages about samples ([SAMPLES.md](SAMPLES.md#2-live-updates)) |
| `php artisan queue:work --queue=spatial-fast,default,spatial --sleep=1` | Calculations. Start it twice: a long surface then does not delay a quick map |
| `php artisan schedule:work` | Starts calculations again that were lost, for example after a restart |

Restart the queue workers after every change of the code or of `.env`.

Without the WebSocket server the pages ask every 30 seconds. Without a queue worker nothing is calculated.
Buffers and distances to roads, rivers or industry need the imported layers of [MAPS.md](MAPS.md#1-setup) and MySQL.

## 2. Settings

| Key (`backend/.env`) | Default | Meaning |
|---|---|---|
| `BROADCAST_CONNECTION` | `log` | `reverb` switches live messages on |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | empty | Your own random values. The secret stays on the server |
| `REVERB_SERVER_HOST`, `REVERB_SERVER_PORT` | `127.0.0.1`, `8090` | Where the WebSocket server listens |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | `127.0.0.1`, `8090`, `http` | Where Laravel sends messages to |
| `REVERB_PUBLIC_HOST`, `REVERB_PUBLIC_PORT`, `REVERB_PUBLIC_SCHEME` | `localhost`, `8090`, `http` | What browsers connect to |
| `CORS_ALLOWED_ORIGINS` | the Vite addresses | The WebSocket server accepts only pages of these hosts |
| `SPATIAL_PYTHON` | empty | Path of Python. Empty: `backend/spatial/.venv` |
| `SPATIAL_MAX_SECONDS` | `75` | Longest calculation. Keep it below the `retry_after` of the queue (90) |
| `SPATIAL_MAX_MEMORY_MB` | `2048` | Memory of one calculation |
| `SPATIAL_MAX_POINTS`, `SPATIAL_MAX_CELLS` | `10000`, `40000` | Sites and grid cells of one analysis |
| `SPATIAL_MAX_SHAPES` | `20000` | Shapes read from one map layer |
| `SPATIAL_OPEN_JOBS` | `20` | Calculations of one organization that may wait or run before nobody can start another one by hand |
| `SPATIAL_LEAST_SITES` | `10` | Hotspots and interpolation need so many sites |
| `SPATIAL_VERSIONS_KEPT` | `20` | Versions of a live analysis that are kept |
| `SPATIAL_DEBOUNCE_SECONDS` | `1` | Changes within this time become one calculation |

| Key (`frontend/.env`) | Meaning |
|---|---|
| `VITE_LIVE_URL` | WebSocket address for the content security policy of the built page, for example `wss://live.example.org` |

## 3. Production

The WebSocket server listens only on its own computer. The web server passes connections on and adds HTTPS:

```nginx
server {
    listen 443 ssl;
    server_name live.example.org;
    # ssl_certificate ...

    location /app {
        proxy_pass http://127.0.0.1:8090;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $host;
        proxy_read_timeout 120s;
    }
}
```

Only `/app` is passed on. `/apps` is for messages of Laravel and stays closed to the outside.

```env
REVERB_PUBLIC_HOST=live.example.org
REVERB_PUBLIC_PORT=443
REVERB_PUBLIC_SCHEME=https
```

Keep the programs running with Supervisor:

```ini
[program:metalindex-reverb]
command=php /var/www/metalindex/backend/artisan reverb:start
user=www-data
autostart=true
autorestart=true

[program:metalindex-live]
command=php /var/www/metalindex/backend/artisan queue:work --queue=live --sleep=0.2 --max-time=3600
user=www-data
autostart=true
autorestart=true

[program:metalindex-queue]
command=php /var/www/metalindex/backend/artisan queue:work --queue=spatial-fast,default,spatial --sleep=1 --max-time=3600
process_name=%(program_name)s_%(process_num)02d
numprocs=2
user=www-data
autostart=true
autorestart=true
stopwaitsecs=100
```

On each deploy run `php artisan queue:restart` and `php artisan reverb:restart`. The scheduler needs the cron entry of
[BACKEND.md](BACKEND.md#scheduler).

## 4. Choosing the data

- **Only approved results** are used. People who may see unapproved results can make a preliminary analysis; it says
  *Preliminary* on the page and in every export, and cannot be shared.
- **One environment.** Groundwater, surface water, soil, sediment and the others never mix.
- **Mixes that need agreement:** water results without a note whether they are dissolved or total, different depths,
  analytical methods, seasons, or reference values of an index. The agreement is saved with the analysis.
- **Units** are converted by the code of the whole application. What cannot be converted is left out, and the check
  page says how many results that are.
- **Several results at one site:** replicates of a sample are averaged first. Then the latest sampling day, or the mean,
  median or highest of the samples. For surfaces, sites at the same coordinates are combined.
- **Below the detection limit:** half of the limit (default), the limit divided by √2, or the limit. These sites stay
  marked on the map. A share of 50 % or more brings a warning.
- **Outliers** are shown and stay. A site can be left out by hand only with a reason, which is saved and exported.
- **Limits** come from a standard, from the published classes of an index, or are your own with a reason and a source.
- **Seasons:** winter (December to February), pre-monsoon (March to May), monsoon (June to September), post-monsoon
  (October, November), as the Bangladesh Meteorological Department uses them.

## 5. Methods and formulas

Distances and areas are in metres, in a Lambert azimuthal equal-area projection on WGS 84 around the sites. Areas are
exact; lengths are right within 0.1 % up to 500 km from the centre. Below, *n* is the number of sites, *x* a value,
*z = x − mean*, and *w<sub>ij</sub>* is 1 for neighbours and 0 otherwise.

### Spatial distribution

Classes: equal intervals, quantiles, natural breaks (Fisher's exact optimum, known as Jenks) or limits. A value at the
end of a class belongs to the lower class. Outliers in the box plot lie more than 1.5 × (Q3 − Q1) outside of Q1 or Q3.

**Global Moran's I**, with row-standardised weights:

```text
I = (n / Σij wij) · (Σij wij zi zj) / (Σi zi²)        expected: −1 / (n − 1)
```

z and the two-sided p-value come from the variance under randomisation (Cliff and Ord 1981). A positive I means that
near sites have similar values.

### Heatmap

Quartic kernel with radius *r*: `density = Σ (3 / (π r²)) · (1 − d²/r²)²` for sites with `d < r`, per km², either counting
sites or weighted by the values. It shows where samples were taken or add up. It is no concentration map.

### Hotspots

**Getis-Ord Gi\*** (Ord and Getis 1995), the site itself included in *W<sub>i</sub>*, *S* the standard deviation:

```text
Gi* = (Σj wij xj − mean · Wi) / (S · √((n · Wi − Wi²) / (n − 1)))
```

**Local Moran's I** (Anselin 1995): `Ii = (n − 1) / n · zi · (mean of z of the neighbours)`, with z divided by the standard
deviation. It also names single high sites among low ones, and the reverse.

Pseudo p-values come from conditional permutations: the value of a site stays, the others are drawn at random. They are
two-sided, `p = 2 · (min(number larger, number smaller) + 1) / (permutations + 1)`. The correction for many tests is the
false discovery rate (Benjamini and Hochberg 1995), on by default. The page shows the numbers before and after it.

A hotspot is a place where high values lie together. It does not say that a limit is exceeded.

### Buffers

Rings around sites, a drawn shape, or the shapes of a layer, measured from the edge of the shape. *Merged*: each site
counts once, for its nearest shape. *Separate*: a site can count for several shapes (up to 200). Sites inside and outside
are compared with the Mann-Whitney U test, two-sided, from 3 sites in each group. Land use is given in km² and percent.

### Distance

Straight line from each site to the nearest shape of a layer, up to the search distance, and Spearman's rank correlation
with the values from 5 sites on. A relation between distance and concentration does not prove a source.

### Interpolation

Only for groundwater and soil. Values in a river, canal or lake belong to that water; an estimate would spread them over
the land.

**Inverse distance weighting:** `estimate = Σ xi · di^−p / Σ di^−p` over the nearest sites, power *p* = 2 by default.

**Ordinary kriging** with the nearest sites. Variogram model with nugget *c0*, sill *c0 + c* and range *a*:

```text
spherical     γ(h) = c0 + c · (1.5 h/a − 0.5 (h/a)³) for h ≤ a, then c0 + c
exponential   γ(h) = c0 + c · (1 − exp(−3 h/a))
gaussian      γ(h) = c0 + c · (1 − exp(−h² / (4a/7)²))
```

It is fitted by least squares (PyKrige) or set by hand. More than 1,500 sites are fitted with 1,500 of them, drawn with
the saved seed. The standard error is shown as its own map, and with a limit the chance to be above it, assuming normal
errors.

**Logarithm:** optional, for values above 0. Kriging is transformed back without bias (Cressie 1993, 3.2.40), so the map
shows the mean. IDW shows the weighted geometric mean.

**Where nothing is estimated:** outside the study area, outside the outline of the outermost sites (unless extrapolation
is switched on), and farther from a site than the chosen distance (default: 3 × the median distance between nearest sites).
Estimates below 0 are shown as 0, with a note.

**Cell size:** half of the mean spacing of the sites (Hengl 2006), rounded.

**Validation:** leave-one-out for both methods. Each site is estimated from the others; the page shows the mean error,
the mean absolute error, the root mean square error and both methods side by side. The variogram is that of all sites.

### Contours

Lines of equal value of the surface, at round steps, a fixed interval or the limits. Smoothing is off by default and
named on the map when it is on.

### Pollution zones

Classes of the surface between the limits, with area, share, sites inside, how many of them agree with the measurement,
and the districts and upazilas they touch. *Uncertain* cells: with kriging, one standard error leads into another zone; with
IDW, the cell is farther from a site than the median spacing. Without a surface, the measured sites are only sorted into classes.

Zones are estimated research results, not an official declaration.

### References

- Anselin, L. (1995). Local indicators of spatial association – LISA. *Geographical Analysis* 27(2).
- Benjamini, Y., Hochberg, Y. (1995). Controlling the false discovery rate. *Journal of the Royal Statistical Society B* 57(1).
- Cliff, A. D., Ord, J. K. (1981). *Spatial Processes: Models and Applications*. Pion.
- Cressie, N. (1993). *Statistics for Spatial Data*. Wiley.
- Hengl, T. (2006). Finding the right pixel size. *Computers & Geosciences* 32(9).
- Ord, J. K., Getis, A. (1995). Local spatial autocorrelation statistics. *Geographical Analysis* 27(4).
- Snyder, J. P. (1987). *Map Projections: A Working Manual*. USGS Professional Paper 1395.

## 6. Live updates

```text
change saved → transaction committed → analyses marked outdated → job queued → result calculated
→ new version saved → people told → map redrawn
```

- A new version is calculated when a result, sample or site it uses changes, or its study area, map layer or limit.
  Other analyses are left alone.
- Many changes together, such as an import, become one calculation. One analysis is calculated once at a time, and an
  older calculation cannot overwrite a newer one.
- The last good result stays on the page until the next one is complete. A failed calculation says why.
- The dashboard of everyone with `gis.view` shows the newest live analysis that they may open, or another one they choose. It follows new results too.
- After a lost connection the page loads the newest result. Without a WebSocket it asks every 30 seconds.
- Analyses of projects on hold, completed or archived wait until the project is active again.

| State | Meaning |
|---|---|
| Live | The map shows all approved results |
| Updating | A new result is being calculated |
| Outdated | Data changed and no calculation is running |
| Failed | The last calculation did not work; the last good result is shown |
| Offline | The page has no connection |
| Snapshot | Never changes |

*Live* means live from the approved results in the database. There are no sensors.

**Measured times.** Development computer (Windows 11, MySQL in Docker, two queue workers, `php artisan serve`), made-up
data, eight analyses of one project updated together. Seconds from the saved approval to the saved result:

| | 1,000 sites | 10,000 sites |
|---|---:|---:|
| Distribution | 1.9 | 1.3 |
| Heatmap | 2.3 | 2.8 |
| Distance | 3.0 | 3.2 |
| Buffers | 3.4 | 4.3 |
| Hotspots | 4.1 | 5.0 |
| Interpolation (kriging) | 4.4 | 7.0 |
| Contours | 5.1 | 7.0 |
| Pollution zones | 5.8 | 9.2 |

One run each, so take them as an order of size. Another computer gives other times.

## 7. Versions and snapshots

Every calculation makes a version with its data, settings, seed, software versions and reason. The same data, settings
and seed give the same result. Two versions can be compared: numbers, sites, results and settings.

The newest 20 versions are kept (`SPATIAL_VERSIONS_KEPT`). An exported version is never deleted.

A **snapshot** is a copy of one version under its own name. It never changes. Take one for a paper or a report.

## 8. Export

| Format | Content |
|---|---|
| PNG, print or PDF | The map with title, legend, scale, north arrow, method, dates, sources and warnings |
| CSV of the sites | Every site with value, class and result; a header with the method |
| CSV of the areas | Rings or zones |
| GeoJSON | Sites, lines and areas, WGS 84 |
| GeoTIFF | Estimate, standard error, distance and chance as bands, with projection |
| Method text | Paragraph for the methods section of a paper |

Text that a spreadsheet would read as a formula is defused in the CSV files. Every export is written to the activity log.

## 9. Who may do what

| | Project Manager | Researcher | Laboratory Analyst | Viewer |
|---|:---:|:---:|:---:|:---:|
| Open analyses | ✓ | ✓ | ✓ | shared, approved only |
| Make an analysis, snapshot, export | ✓ | ✓ | | |
| Change and run | ✓ | own | | |
| Preliminary analysis | ✓ | ✓ | | |
| Share, archive, restore | ✓ | | | |

Administrators may do everything a Project Manager may. People outside the project get 404, members without the
permission 403. Closed projects are read-only. The permissions are `gis.view`, `gis.analyze` and `gis.export`.

## 10. API reference

All paths start with `/api/v1` and need a login and `X-Organization-Id`.

| Method | Path | Description |
|---|---|---|
| GET | `/spatial-analyses`, `/projects/{id}/spatial-analyses` | List. `project_id`, `search`, `kind`, `mode`, `archived`, `page` |
| GET | `/projects/{id}/spatial-options` | Metals, indices, limits, layers, plans and methods to choose from |
| POST | `/projects/{id}/spatial-analyses/check` | Counts, warnings and suggested settings. Saves nothing |
| POST | `/projects/{id}/spatial-analyses` | Create: `name`, `kind`, `filters`, `settings` |
| GET PUT | `/spatial-analyses/{id}` | Open; change with `version`. An old `version` is refused |
| GET | `/spatial-analyses/{id}/status` | State, progress and version number |
| GET | `/spatial-analyses/{id}/result?version=` | One result, by default the newest |
| GET | `/spatial-analyses/{id}/versions`, `/versions/{number}/compare` | Versions, and what one changed |
| GET | `/spatial-analyses/{id}/history` | Activity |
| POST | `/spatial-analyses/{id}/run`, `/cancel` | Calculate again, stop |
| POST | `/spatial-analyses/{id}/snapshot` | `name` |
| POST | `/spatial-analyses/{id}/share`, `/archive`, `/restore` | `shared` for the first |
| GET | `/spatial-analyses/{id}/export?format=` | `csv`, `areas`, `geojson`, `geotiff`, `text` |
| POST | `/spatial-analyses/{id}/export` | Records that a `png` or `pdf` was made; returns the text for it |
| GET | `/broadcasting/config` | What the browser connects to |
| POST | `/broadcasting/auth` | Signs a channel |

`kind`: `distribution`, `heatmap`, `hotspots`, `buffers`, `distance`, `interpolation`, `contours`, `zones`.

A long calculation answers 202 with the address of its status. 409: somebody else changed the analysis. 422: the
question cannot be answered with these data, with the reason. 429: too many calculations are waiting.

**Live messages:** channel `private-project.{organization}.{project}.{user}`, event `spatial.changed`, content: ID, version
number, status and whether it is outdated.

## 11. Security and privacy

- Messages carry no values, names or coordinates. The page then asks the API, which checks the permission again.
- A channel belongs to one person in one project. It is signed only for that person, and messages go only to people
  who may open the analysis at that moment. Who leaves a project gets no more messages.
- Browsers can only listen. The WebSocket server accepts pages of the configured hosts only.
- Python gets its data on the standard input. It opens no port, database or address, and has limits for time and memory.
- No coordinates go to an outside service, except that the street and satellite maps load the pictures of the place shown.

## 12. Limits and assumptions

- A sample says whether its water was filtered, but an analysis does not separate dissolved and total metal yet. Every
  water analysis asks for agreement.
- Approved results are locked. There is no way yet to correct or withdraw one.
- Blanks and field duplicates are left out. The filter for a plan uses the sites that were made from it.
- There is no groundwater standard in the reference data. Use your own limit with a reason and source.
- Distances are straight lines, not along a river. Population within a buffer is not available.
- Study areas cannot be used for more than their outline: kriging and IDW do not know rivers, faults or aquifers.
- Kriging assumes the same mean and spread everywhere near a site. Check the variogram and the validation.
- Reports do not link to an analysis. Take a snapshot and name it in the report.

## 13. Tests

```bash
cd backend
php artisan test tests/Feature/Spatial        # SpatialLayersTest needs MySQL
cd spatial && .venv/bin/python -m unittest discover -s tests
cd ../../frontend && npx vitest run src/tests/spatial.test.jsx
```

The Python tests compare Moran's I, Gi\*, local Moran's I and kriging with the published packages esda, libpysal and
PyKrige (`backend/spatial/tests/reference.json`).

## 14. Troubleshooting

| Problem | Reason |
|---|---|
| *Waiting to be calculated* does not end | No queue worker, or one without the queues `spatial-fast` and `spatial` |
| *Checked every 30 seconds* | `php artisan reverb:start` is not running, or `BROADCAST_CONNECTION` is not `reverb` |
| The built page never connects | `VITE_LIVE_URL` was not set when it was built, or the host is missing in `CORS_ALLOWED_ORIGINS` |
| Port 8080 is in use | That is phpMyAdmin. Reverb uses 8090 here |
| *Something went wrong during the calculation* | Often the Python environment is missing: [chapter 1](#1-setup). The reason is in `storage/logs/laravel.log` |
| Kriging: *no stable solution* | Sites very close to each other. Raise the nugget or use IDW |
