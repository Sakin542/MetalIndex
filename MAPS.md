# Maps and layers

The project map and the organization map show sampling sites together with boundaries, rivers, lakes, roads,
industry, farmland and land use. Every layer names its source, date and license.

The map is context. An industrial area next to a site does not prove where a pollution comes from, and the marks
show no pollution level.

Related: [SITES.md](SITES.md) (sampling sites), [SAMPLING.md](SAMPLING.md) (sampling plans),
[ACCESS.md](ACCESS.md) (platform roles), [TENANCY.md](TENANCY.md) (how data is kept apart),
[DATABASE.md](DATABASE.md) (tables).

**Contents**

1. [Setup](#1-setup)
2. [Data sources](#2-data-sources)
3. [Layers](#3-layers)
4. [Settings](#4-settings)
5. [Using the map](#5-using-the-map)
6. [Uploading a layer](#6-uploading-a-layer)
7. [Site surroundings](#7-site-surroundings)
8. [How it is calculated](#8-how-it-is-calculated)
9. [Who may do what](#9-who-may-do-what)
10. [API reference](#10-api-reference)
11. [Security and privacy](#11-security-and-privacy)
12. [Limits](#12-limits)
13. [Tests](#13-tests)

---

## 1. Setup

MySQL 8.4 is required. The maps do not work on SQLite.

```bash
cd backend
php artisan migrate

# Download the source files, about 1.1 GB. Each can run alone.
php artisan metalindex:map-download admin
php artisan metalindex:map-download unions
php artisan metalindex:map-download osm
php artisan metalindex:map-download landcover

# Read the HydroSHEDS license agreement first (chapter 2): downloading means accepting it.
php artisan metalindex:map-download hydrorivers
php artisan metalindex:map-download hydrobasins

# Import all layers, about 8 minutes. Or name some: metalindex:map-import roads railways
php artisan metalindex:map-import
```

The files go to `backend/storage/app/private/map-data/` (about 1.8 GB unpacked) and the shapes to MySQL (about 1 GB).
Neither belongs in Git; the folder is ignored.

**Importing again.** A layer whose files did not change is skipped; `--force` imports it anyway. A new import becomes a new
version. It replaces the working one only when it is complete, so a failed import changes nothing on the maps.
Shapes that cannot be used are counted and reported.

**New data.** `metalindex:map-download osm --force`, then `metalindex:map-import`. OpenStreetMap changes daily; the date of
the data on each layer is the date of its file.

Uploaded files larger than 2 MB are read by the queue: keep `php artisan queue:work` running.

## 2. Data sources

| Source | Layers | License | Date | Download |
|---|---|---|---|---|
| [OCHA and BBS on HDX](https://data.humdata.org/dataset/cod-ab-bgd) | Country, divisions, districts, upazilas | CC BY 3.0 IGO | June 2025 | GeoJSON |
| [geoBoundaries](https://www.geoboundaries.org/) (from BBS and OCHA) | Unions | CC BY 3.0 IGO | 2020 | GeoJSON |
| [OpenStreetMap by Geofabrik](https://download.geofabrik.de/asia/bangladesh.html) | Water, roads, railways, industry, farmland, land use, protected areas, places | ODbL 1.0 | Date of the file | Shapefile |
| [ESA WorldCover 2021, v200](https://esa-worldcover.org/) | Land cover | CC BY 4.0 | 2021 | GeoTIFF, 10 m |
| [HydroRIVERS 1.0](https://www.hydrosheds.org/products/hydrorivers) | River network with flow | [HydroSHEDS License Agreement](https://data.hydrosheds.org/file/technical-documentation/HydroSHEDS_TechDoc_v1_4.pdf) | 2019 | Shapefile, Asia |
| [HydroBASINS 1.c](https://www.hydrosheds.org/products/hydrobasins) | Catchments, levels 6 and 8 | the same | 2014 | Shapefile, Asia |

- The licenses require the credits. They open with the ⓘ button on every map, and they are printed on every exported picture. Keep the button.
- **ODbL has share-alike.** A picture of the map needs only the credit. A *database* made from the OpenStreetMap layers and
  given to others must be shared under the ODbL.
- Nothing is drawn or guessed by MetalIndex.

**HydroSHEDS (HydroRIVERS and HydroBASINS).** Use is free, also commercially, under a license agreement that is stricter than an
open license. Read it before you distribute MetalIndex. In short: the data may be passed on only as a part of a product, never by itself;
users it is distributed to need terms that protect it as well as the agreement does; records of them are kept for two years; claims
over the use are covered by the licensee; WWF can end the license. Do not add a download of these shapes. To run without them, do not
download the two sources, or hide the layers. The agreement requires this notice:

> This product MetalIndex incorporates data from the HydroSHEDS version 1 database which is © World Wildlife Fund, Inc. (2006-2022) and
> has been used herein under license. WWF has not evaluated the data as altered and incorporated within MetalIndex, and therefore gives no
> warranty regarding its accuracy, completeness, currency or suitability for any particular purpose. Portions of the HydroSHEDS v1 database
> incorporate data which are the intellectual property rights of © USGS (2006-2008), NASA (2000-2005), ESRI (1992-1998), CIAT (2004-2006),
> UNEP-WCMC (1993), WWF (2004), Commonwealth of Australia (2007), and Her Royal Majesty and the British Crown and are used under license.
> The HydroSHEDS v1 database and more information are available at https://www.hydrosheds.org.

Citation: Lehner, B., Grill, G. (2013): Global river hydrography and network routing: baseline data and new approaches to study the
world's large river systems. *Hydrological Processes*, 27(15): 2171–2186.

**Without an open source, and therefore not shown:** the type of industry, single factories, crop types, and Bangla names of
administrative areas. Bangla names of rivers and places appear where OpenStreetMap has them.

## 3. Layers

| Code | Layer | Shapes | From zoom | Good to know |
|---|---|---:|---:|---|
| `admin_country` | Country | 1 | 0 | For orientation, not for legal boundaries |
| `admin_division` | Divisions | 8 | 4 | Official codes |
| `admin_district` | Districts | 64 | 6 | Official codes |
| `admin_upazila` | Upazilas | 507 | 8 | Official codes |
| `admin_union` | Unions | 5,160 | 10 | State of 2020; no official codes. The upazila was found from the position |
| `waterways` | Rivers and canals | 41,391 | 7 | Lines, and surfaces of wide rivers |
| `water_bodies` | Lakes, ponds and wetlands | 410,129 | 7 | Lakes and ponds have one class in the source |
| `roads` | Roads | 601,333 | 6 | Major roads first |
| `railways` | Railways | 2,893 | 7 | |
| `industrial` | Industrial areas | 3,536 | 8 | The source does not say which industry |
| `farmland` | Farmland | 20,353 | 8 | Only a small part is mapped; no crops |
| `land_use` | Land use | 90,892 | 8 | Large parts of the country are missing |
| `land_cover` | Land cover 2021 | raster | 5 | Seen by satellite, 76.7 % right. *Not* land use |
| `protected_areas` | Protected areas | 61 | 6 | Not an official list |
| `places` | Towns and villages | 5,427 | 6 | |
| `hydro_rivers` | River network with flow | 58,911 | 6 | Calculated from a height model. Flow is an estimate. Not used for the surroundings of a site |
| `catchments_large` | Large catchments | 70 | 5 | HydroBASINS level 6 |
| `catchments` | Catchments | 550 | 7 | HydroBASINS level 8. In flat land the borders can be some kilometres off |

Numbers: files of June 2025, 2020 and 27 December 2026; HydroSHEDS with the land around Bangladesh. The source class of every shape is kept; land use is also mapped to a
common list. Land cover uses its own colors, because the red of the original legend for built-up land looks like a warning.

## 4. Settings

`backend/.env`

| Variable | Default | Meaning |
|---|---|---|
| `MAP_DATA_PATH` | `storage/app/private/map-data` | Folder of the source files |
| `MAP_SEARCH_PROVIDER` | `nominatim` | Empty: no search outside |
| `MAP_SEARCH_URL` | public Nominatim | Address of the search service |
| `MAP_SEARCH_USER_AGENT` | `MetalIndex/1.0` | **Set this in production** to the name and contact address of your installation; the public service asks for it |
| `MAP_SEARCH_COUNTRIES` | `bd` | Countries of the results |
| `MAP_SEARCH_TIMEOUT` | `6` | Seconds |
| `MAP_SEARCH_CACHE_DAYS` | `30` | How long an answer is kept |
| `MAP_SEARCH_PAUSE_MS` | `1100` | Time between two requests of the whole application |
| `MAP_RATE_LIMIT` | `600` | Map requests per person and minute |
| `MAP_UPLOAD_MAX_MB` | `20` | Also raise `upload_max_filesize` and `post_max_size` of PHP |

`frontend/.env`, read when the frontend is built

| Variable | Meaning |
|---|---|
| `VITE_MAP_STREET_URL`, `VITE_MAP_SATELLITE_URL` | Tile address with `{z}`, `{x}` and `{y}`. Only public `https` addresses are used |
| `VITE_MAP_STREET_CREDIT`, `VITE_MAP_SATELLITE_CREDIT` | Credit of the provider. Without it the address is ignored |
| `VITE_MAP_STREET_MAX_ZOOM`, `VITE_MAP_SATELLITE_MAX_ZOOM` | Deepest zoom of the provider |
| `VITE_MAP_STREET_EXPORT`, `VITE_MAP_SATELLITE_EXPORT` | `true` when the provider allows its map in exported pictures |

Without settings the street map comes from OpenStreetMap, and the project and organization maps have no satellite button.
The [tile policy](https://operations.osmfoundation.org/policies/tiles/) of OpenStreetMap allows light use only: a busy site needs its
own provider. A key in a tile address is visible to everybody who opens the page. Restrict it to your domain at the provider.

## 5. Using the map

**Analysis → Project map** or **Organization map**; also the **Map** button of a project.

| Panel | What it does |
|---|---|
| Sites | List and map move together. Click a row to find its mark and a mark to find its row. Grouping on or off |
| Filters | Project, type, status, date, administrative area, drawn area |
| Layers | On or off, opacity, order, legend, zoom to layer, source and license. Study areas and plan points |
| Measure | Distance, area and circle, in metric units |
| Views | Save what the map shows, for yourself or for the project |
| Export | PNG, print or PDF, and the sites as CSV or GeoJSON |

- The **shape** and letter of a mark give the type of the site, its **color** and outline the status. Suggested points of plans are small crosses.
- The number on a group is the number of sites you may see there. A click zooms in; sites at the same place spread out.
- Position, layers and filters are in the address, so the page can be sent to somebody. The link gives no access.
- **Search** finds sites, projects, administrative areas and coordinates (`23.8103, 90.4125` or `23°48'37"N 90°24'45"E`) as you
  type. When latitude and longitude look swapped, it says so. Places outside are searched only when you press Enter or *Search OpenStreetMap*.
- The map loads new data every 20 seconds and when you come back to the window.

## 6. Uploading a layer

**Map layers → Upload a layer.** The file is checked, you see a preview, add source, license and credit, and publish it.
Only then does the project see it. A published layer can be archived and restored, but not deleted.

| | |
|---|---|
| Formats | GeoJSON and KML |
| Coordinates | WGS 84. A file in another system is refused, never guessed |
| Size | 20 MB, 50,000 shapes, 2 million points |
| Checked | Closed and valid outlines, coordinate limits, type of the shapes |

**Shapefile and KMZ are not accepted.** No maintained PHP library reads Shapefiles safely, and a home-made reader for files of
strangers is a risk. Save the file as GeoJSON in WGS 84, for example in QGIS: *Export → Save Features As*.

## 7. Site surroundings

The page of a site shows its administrative area, land use and land cover, and the distance to the nearest river, canal, lake, road,
industrial area and farmland, with everything inside 500 m, 1 km or 5 km. Source and date stand beside each value.

| Answer | Meaning |
|---|---|
| No data | No layer covers this place. Nobody knows |
| Not mapped here, or none | A layer covers the place and has nothing there |

Distances are straight lines. They are measured again when the site moves or a layer gets a new version.

## 8. How it is calculated

- Everything is stored in WGS 84 (SRID 4326) with a spatial index. GeoJSON has longitude first; a test compares MySQL directly.
- Distances and areas of shapes are measured by MySQL on the WGS 84 ellipsoid, in metres. Measuring on the map uses a sphere:
  up to 0.5 % different.
- Shapes are simplified for display only. Distances and surroundings use the original shapes.
- One answer holds at most 4,000 shapes or 2,000 single marks. The map says when something was cut off or needs a closer zoom.
- The result is only as exact as the source: OpenStreetMap is drawn by volunteers, often with an error of several metres.

## 9. Who may do what

| | Administrator | Project Manager | Researcher | Analyst | Viewer |
|---|:---:|:---:|:---:|:---:|:---:|
| See the maps | ✓ | ✓ | ✓ | ✓ | ✓ |
| Save own views | ✓ | ✓ | ✓ | ✓ | ✓ |
| Share a view with the project | ✓ | ✓ | | | |
| Upload a layer, edit the own one | ✓ | ✓ | ✓ | | |
| Edit and archive every layer of the project | ✓ | ✓ | | | |
| Show or hide system layers | ✓ | | | | |

Everybody sees only the projects they are a member of. Another project answers 404, a missing permission 403. Projects on hold,
completed or archived are read-only; their map stays open.

## 10. API reference

All paths start with `/api/v1` and need a login and `X-Organization-Id`, except `map/places` (public) and `system-map-layers` (administrators, without an organization).

| Method | Path | Description |
|---|---|---|
| GET | `/projects/{id}/map/sites`, `/map/sites` | Marks and groups. `bbox=west,south,east,north`, `zoom`, `group` and the filters of the list of sites |
| GET | `/projects/{id}/map/extent`, `/map/extent` | Number of sites and the box around them |
| GET | `/projects/{id}/map/overlays`, `/map/overlays` | Study areas, plan points, strata, exclusion zones |
| GET | `/projects/{id}/map/layers`, `/map/layers` | Layers the person may see |
| POST | `/projects/{id}/map/layers` | Upload: `file`, `name`, `category`, source and license |
| GET PUT DELETE | `/map/layers/{id}` | Open, change, delete a draft |
| GET | `/map/layers/{id}/features` | Shapes in `bbox` for `zoom` |
| GET | `/map/layers/{id}/tiles/{z}/{x}/{y}` | Picture of a raster layer |
| POST | `/map/layers/{id}/file` | Replace the file: a new version |
| POST | `/map/layers/{id}/publish`, `/archive`, `/restore` | Change the status |
| GET | `/map/search?q=` | Sites, projects, areas and coordinates |
| GET | `/map/places?q=` | Places of the outside service |
| GET | `/map/areas`, `/map/areas/{level}:{code}` | Administrative areas, and one outline |
| GET | `/sites/{id}/surroundings?radius=` | 500, 1000 or 5000 metres |
| GET POST PUT DELETE | `/map/views` | Saved views |
| POST | `/map/exports` | Records that a picture was made |
| GET | `/sites/export?format=csv` or `geojson` | Sites with the filters of the map |
| GET PUT | `/system-map-layers` | Show or hide a system layer |

## 11. Security and privacy

- **What leaves the server:** only the text of a place search, after Enter, through Laravel. Never site names, project names or people.
  The browser asks the map provider for tiles, so the provider sees which part of the map is open and the IP address.
- The current location is asked only on a click, stays in the browser and is not recorded. Search texts are not in the activity log.
- Recorded: imports, uploads, changes, archiving, shared views and exports.
- KML with a document type definition is refused; nothing outside the file is loaded. Texts from files are shown as text.
- Uploaded originals are private. Private shapes and marks are never kept in a shared cache.
- CSV cells that could be read as a formula are made harmless; negative coordinates stay numbers.
- The built page has a Content Security Policy that names the map servers. `frame-ancestors` does not work there; send it from the web
  server: `Content-Security-Policy: frame-ancestors 'none'`.

## 12. Limits

- OpenStreetMap, ESA and OCHA data have gaps. Nothing on the map is not proof that nothing is there.
- Unions and districts come from different years, so their borders do not fit exactly.
- The public Nominatim answers one request per second for the whole application.
- A picture contains the background only when its provider allows it.
- Heat maps, interpolation and hotspots are not part of these maps.

## 13. Tests

The map tests need MySQL and use the database `metalindex_testing`. Run them in one process at a time.

```bash
cd backend && php artisan test tests/Feature/Map tests/Unit/Map
cd frontend && npx vitest run src/tests/gis.test.jsx
```

The tests use small made-up shapes, marked as test data, and never call the place search service.

Measured with 10,000 test sites on a development computer: groups of the whole country 36 ms, zoom 14 31 ms, 2,000 single marks 124 ms.
Surroundings with the real layers: 0.4 to 2 seconds the first time, then from the cache.
