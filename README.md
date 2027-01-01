<div align="center">

<a href="https://github.com/Sakin542/MetalIndex">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/logo-wordmark-dark.svg">
    <img src="docs/images/logo-wordmark-light.svg" alt="MetalIndex" width="520">
  </picture>
</a>

<h3>Heavy-Metal Pollution Analysis &amp; Environmental Intelligence</h3>

<p>
A full-stack research platform for <strong>heavy-metal monitoring, laboratory data,
pollution indices, GIS, statistics, AI/ML, QA/QC and scientific reporting</strong>,
from the first field sample to a publication-ready report.
</p>

<img src="https://readme-typing-svg.demolab.com?font=Fira+Code&weight=600&size=18&duration=3500&pause=1200&color=4A862C&center=true&vCenter=true&width=820&height=40&lines=Measure+Pollution.+Analyze+Data.+Map+Impact.;HPI+%C2%B7+HEI+%C2%B7+CF+%C2%B7+PLI+%C2%B7+EF+%C2%B7+Igeo+%C2%B7+NPI;From+Field+Sampling+to+Scientific+Intelligence." alt="Measure pollution, analyze data, map impact" />

<br>

![React](https://img.shields.io/badge/React_19-013847?style=for-the-badge&logo=react&logoColor=61DAFB)
![Vite](https://img.shields.io/badge/Vite_6-013847?style=for-the-badge&logo=vite&logoColor=FFD62E)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_4-013847?style=for-the-badge&logo=tailwindcss&logoColor=38BDF8)
![Laravel](https://img.shields.io/badge/Laravel_12-013847?style=for-the-badge&logo=laravel&logoColor=FF2D20)
![Sanctum](https://img.shields.io/badge/Sanctum_Auth-013847?style=for-the-badge&logo=laravel&logoColor=8FD05F)
<br>
![MySQL](https://img.shields.io/badge/MySQL_8.4-4A862C?style=for-the-badge&logo=mysql&logoColor=white)
![Docker](https://img.shields.io/badge/Docker_Compose-4A862C?style=for-the-badge&logo=docker&logoColor=white)
![phpMyAdmin](https://img.shields.io/badge/phpMyAdmin-4A862C?style=for-the-badge&logo=phpmyadmin&logoColor=white)
![Leaflet](https://img.shields.io/badge/Leaflet_GIS-4A862C?style=for-the-badge&logo=leaflet&logoColor=white)
![Python](https://img.shields.io/badge/Python_Analytics-4A862C?style=for-the-badge&logo=python&logoColor=white)
<br>
![Tests](https://img.shields.io/badge/backend_tests-1012_passing-8FD05F?style=flat-square&labelColor=0F3445)
![API](https://img.shields.io/badge/API-v1-19A7D6?style=flat-square&labelColor=0F3445)
![Status](https://img.shields.io/badge/status-active_development-8FD05F?style=flat-square&labelColor=0F3445)
![License](https://img.shields.io/badge/license-MIT-19A7D6?style=flat-square&labelColor=0F3445)

<p>
<a href="#quick-start"><b>Quick Start</b></a> &nbsp;·&nbsp;
<a href="#current-progress"><b>Progress</b></a> &nbsp;·&nbsp;
<a href="#screenshots"><b>Screenshots</b></a> &nbsp;·&nbsp;
<a href="#rest-api"><b>API</b></a> &nbsp;·&nbsp;
<a href="#development-roadmap"><b>Roadmap</b></a> &nbsp;·&nbsp;
<a href="BACKEND.md"><b>Backend Guide</b></a> &nbsp;·&nbsp;
<a href="ACCESS.md"><b>Roles &amp; Permissions</b></a> &nbsp;·&nbsp;
<a href="DATABASE.md"><b>Database</b></a>
</p>

<img src="docs/images/home.png" width="92%" alt="MetalIndex home page"/>

</div>

---

# MetalIndex

**MetalIndex** is a research-oriented **Heavy Metal Pollution Indices Analysis & Environmental Intelligence Platform** designed to collect, manage, validate, analyze, visualize, interpret, and report environmental heavy-metal data.

The platform connects:

* Environmental researchers
* Laboratory analysts
* Field teams
* Research organizations
* Project managers
* Reviewers
* Environmental consultants
* Academic institutions
* Administrators

MetalIndex provides a centralized workflow from:

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0["Collect & Validate"]
        direction LR
        n0["Field Sampling"] --> n1["Sample Management"] --> n2["Laboratory Measurements"] --> n3["Data Validation"]
    end
    subgraph R1["Assess"]
        direction LR
        n4["QA/QC"] --> n5["Environmental Standards"] --> n6["Pollution Indices"] --> n7["Statistical Analysis"]
    end
    subgraph R2["Interpret & Report"]
        direction LR
        n8["GIS / Spatial Analysis"] --> n9["AI / ML Intelligence"] --> n10["Scientific Reporting"]
    end
    R0 --> R1
    R1 --> R2
    class n0 accent
    class n1,n2,n3,n4,n5,n6,n7,n8,n9 box
    class n10 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Current Progress

<div align="center">

| Step | Scope | Status |
| :---: | --- | :---: |
| 01 | Project foundation, repository, documentation | **Done** |
| 02 | React + Vite + Tailwind frontend: home page, dashboard, GIS map, indices, reports (demo data) | **Done** |
| 03 | Laravel 12 REST API foundation: `/api/v1`, JSON envelope, validation, error handling, metals and standards | **Done** |
| 04 | Docker MySQL 8.4 + phpMyAdmin + Mailpit, Sanctum authentication, email verification, password reset, sessions | **Done** |
| 05 | Database foundation: 28 Eloquent models, 31 migrations, roles and permissions, reference seeders ([docs](DATABASE.md)) | **Done** |
| 06 | User and role management: 5 roles, 114 permissions, invitations, role requests, activity log ([docs](ACCESS.md)) | **Done** |
| 07 | Organization management: members, invitations, departments, research teams, settings, 4 organization roles ([docs](ORGANIZATIONS.md)) | **Done** |
| 08 | Multi-tenant isolation of organizations, projects and people ([docs](TENANCY.md)), and the research pages for all five roles: projects, sampling, laboratory, results, QA/QC, indices, statistics, maps, datasets, reports | **Done** |
| 09 | Project management: drafts, status rules, objectives, study area, researchers, timeline, change history, import of browser-saved projects ([docs](PROJECTS.md)) | **Done** |
| 10 | Sampling sites: site IDs, coordinates from typing, map or GPS, depths, photos, notes, CSV and GeoJSON, live pages ([docs](SITES.md)) | **Done** |
| 11 | Sampling planning: grid, random, stratified and line sampling with saved seed, versions and approval, point review, schedule, CSV, GeoJSON, GPX and field sheets ([docs](SAMPLING.md)) | **Done** |
| 12 | Project and organization maps: boundaries, water, roads, industry, farmland, land use and land cover from open data, layer upload, search, site surroundings, export ([docs](MAPS.md)) | **Done** |
| 13 | Advanced spatial analysis with live updates: distribution, heatmaps, hotspots, buffers, distance, interpolation, contours, pollution zones, versions, snapshots, exports ([docs](SPATIAL.md)) | **Done** |
| 14 | Sample management: safe IDs, field record per type, containers, holding times, status workflow and board, live updates, CSV import and export ([docs](SAMPLES.md)) | **Done** |
| 15 | QR and barcode tracking: codes per container, labels, scanning, custody tracking, timeline, check lists, tracking board, live updates ([docs](TRACKING.md)) | **Done** |
| 16 | Field data collection: installable Field Mode for phones that also works offline, GPS, photos, notes, sync without duplicates, field record signature, live field monitor, PDF ([docs](FIELD.md)) | **Done** |
| 17 | Chain of custody: transfers with acceptance and signatures, laboratory receipt, storage, analysis use, sub-samples, disposal, verifiable history, problems, live custody board, PDF ([docs](CUSTODY.md)) | **Done** |
| 18 | Heavy metal management: sourced values, forms such as chromium VI, metals of an organization, units, groups, target metals, history, live updates ([docs](METALS.md)) | **Done** |
| 19 | Laboratory management: profiles, people and authorizations, instruments with calibration and logbook, methods with versions, accreditation scopes, reports and review, capability search, live dashboard ([docs](LABORATORY.md)) | **Done** |
| 20+ | Results, QA/QC, management of standards and indices, AI/ML | Planned |

</div>

What works today:

- Register, verify your email, log in, log out, reset a forgotten password and edit your profile, all against the real API.
- Branded transactional emails in the MetalIndex "Field Report" design, delivered through SMTP (Gmail) or caught locally by Mailpit.
- Five roles with permissions enforced by the API. Administrators invite, suspend and promote users, edit role permissions and read the activity log.
- Your own profile with photo and ORCID iD, role requests, login history and signed-in devices.
- Organizations manage their own members, departments, research teams and settings. A person can belong to several and switch between them.
- Protected dashboard routes; reference data (12 metals, 15 standards with 130 limits) served by the API and editable by administrators.
- A normalised MySQL schema for the whole research workflow (organizations, projects, sites, samples, measurements, QA/QC, standards, indices, datasets, analyses, reports, audit), with scientific history protected against silent changes.
- A public map page (`/map`): street, satellite and terrain maps, the newest satellite photo, division and district borders, main rivers, place search, measuring tools, coordinates and the limits of each metal.
- A public data page (`/data`): limits for drinking water, rivers, farming, soil and sediment from the Bangladesh government, WHO, FAO, India, the USA, the EU, Japan and Canada, results of national surveys, and a link to every source.
- Organizations cannot see, change or count each other's data. Every endpoint has a test that proves it.
- One dashboard per role with charts of samples, results and metals, and all features of the role in the sidebar.
- The way from sample to report: register, hand over, measure, sign off, approve, calculate, map, report. Only approved results are used.
- Projects from draft to archive: objectives with progress, a study area drawn on the map, people with one role each, a timeline, and a history of every change.
- Sampling sites with an ID that is never used twice, checked coordinates, a live map on the dashboard of every role with borders, rivers and the newest satellite photo, planned depths, private photos, notes and a change history.
- Sampling plans that can be repeated exactly: rule-based points on a map, exclusion zones, density and gaps, approval, versions, a visit schedule, and a method summary for a paper.
- Dashboard pages refresh themselves: a change by somebody else appears within about 20 seconds.
- Spatial analyses that follow the approved results by themselves: a newly approved result redraws the open maps and the dashboard map within seconds, without a refresh. Each map names its data, method, limits and uncertainty.
- Samples with an ID that is never used twice, a field record for each type, containers with holding times, and a status history that nobody can edit. Open pages show the change of somebody else within about a second.
- A sampling visit on a phone, with or without internet: position, containers, readings, labels, photos, notes and signature. Nothing is lost or saved twice, and the team follows it live.
- Every handover of a container is confirmed by the person who receives it. The team sees live who has each bottle, and the history shows when an entry was changed.
- One list of metals with the source, version and date of every value. What nobody confirmed is "Not set". Teams add their own metals, a second person confirms them, and everybody sees changes live.
- Tests: 1,276 for the API, 552 for the website, 31 in a real browser, and 30 for the spatial calculations.

---

# Table of Contents

* [Current Progress](#current-progress)
* [Project Overview](#project-overview)
* [Screenshots](#screenshots)
* [Objectives](#objectives)
* [Core Capabilities](#core-capabilities)
* [Heavy Metals](#heavy-metals)
* [Pollution Indices](#pollution-indices)
* [Scientific Methodology](#scientific-methodology)
* [System Workflow](#system-workflow)
* [User Roles](#user-roles)
* [Major Modules](#major-modules)
* [Prerequisites](#prerequisites)
* [Version Requirements](#version-requirements)
* [Quick Start](#quick-start)
* [Terminal Summary](#terminal-summary)
* [Email](#email)
* [Architecture](#architecture)
* [Project Structure](#project-structure)
* [Database Design](#database-design)
* [GIS & Spatial Intelligence](#gis--spatial-intelligence)
* [Statistical Analysis](#statistical-analysis)
* [AI/ML Intelligence](#aiml-intelligence)
* [QA/QC](#qaqc)
* [Dataset Management](#dataset-management)
* [Collaboration](#collaboration)
* [Automated Reporting](#automated-reporting)
* [REST API](#rest-api)
* [Security](#security)
* [Testing](#testing)
* [Performance](#performance)
* [Docker](#docker)
* [CI/CD](#cicd)
* [Monitoring](#monitoring)
* [Production Deployment](#production-deployment)
* [Documentation](#documentation)
* [Development Roadmap](#development-roadmap)
* [Git Workflow](#git-workflow)
* [Contribution Workflow](#contribution-workflow)
* [Map Data](#map-data)
* [License](#license)
* [Project Status](#project-status)
* [Vision](#vision)

---

# Project Overview

Environmental heavy-metal datasets often contain measurements collected from multiple sampling sites, laboratories, instruments, dates, sample types, and analytical methods.

MetalIndex provides a structured ecosystem for transforming those measurements into reproducible environmental intelligence.

### Core Pipeline

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%

flowchart TB
    A["<b>Field Data</b><br/>GPS · Samples · Photos<br/>Metadata · Notes"]
    B["<b>Laboratory Data</b><br/>Concentrations · Units<br/>Methods · Instruments"]
    C["<b>Validation + QA/QC</b><br/>Missing · Duplicate · LOD/LOQ<br/>Blanks · CRM · QC"]
    D["<b>Pollution Indices</b><br/>HPI · HEI · CF · PLI<br/>EF · Igeo · NPI"]
    E["<b>Statistics + Spatial</b><br/>Correlation · PCA · Regression<br/>GIS · Hotspots"]
    F["<b>AI / ML</b><br/>Trends · Anomalies<br/>Patterns · Forecasting"]
    G["<b>Scientific Reports</b><br/>Charts · Maps · Tables<br/>Findings · References"]
    subgraph IN["Input"]
        direction LR
        A --> B --> C
    end
    subgraph AN["Analysis"]
        direction LR
        D --> E --> F
    end
    subgraph OUT["Output"]
        direction LR
        G
    end
    IN --> AN --> OUT
    class A,G accent
    class B,C,D,E,F box
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Screenshots

<div align="center">

<img src="https://readme-typing-svg.demolab.com?font=Fira+Code&weight=600&size=18&duration=3000&pause=900&color=4C9A3F&center=true&vCenter=true&width=700&height=40&lines=Dashboard+%C2%B7+GIS+%C2%B7+Pollution+Indices+%C2%B7+Login" alt="Screenshots"/>

<br><br>

<table>
  <tr>
    <td align="center" width="50%"><img src="docs/images/dashboard.png" alt="Research dashboard"/><br/><b>Research Dashboard</b><br/><sub>Concentrations, indices, sampling map and AI insights</sub></td>
    <td align="center" width="50%"><img src="docs/images/gis.png" alt="GIS and maps"/><br/><b>GIS &amp; Maps</b><br/><sub>Sites coloured by concentration against the reference value</sub></td>
  </tr>
  <tr>
    <td align="center" width="50%"><img src="docs/images/indices.png" alt="Pollution indices"/><br/><b>Pollution Indices</b><br/><sub>HPI, HEI and NPI per sample with editable standards</sub></td>
    <td align="center" width="50%"><img src="docs/images/login.png" alt="Login page"/><br/><b>Sign In</b><br/><sub>Animated leaves and element tiles in the project theme</sub></td>
  </tr>
</table>

</div>

---

# Objectives

MetalIndex aims to:

1. Centralize environmental heavy-metal datasets.
2. Improve laboratory-data management.
3. Standardize data validation workflows.
4. Support transparent pollution-index calculations.
5. Enable GIS-based environmental analysis.
6. Provide advanced statistical analysis.
7. Support AI/ML-assisted environmental intelligence.
8. Track QA/QC procedures.
9. Improve research reproducibility.
10. Generate publication-ready scientific reports.
11. Maintain complete analytical history.
12. Support collaborative environmental research.

---

# Core Capabilities

<div align="center">

| Area            | Capabilities                                                |
| --------------- | ----------------------------------------------------------- |
| Authentication  | Register, Login, Logout, Password Reset, Email Verification |
| Authorization   | RBAC, Permissions, Protected Routes                         |
| Research        | Projects, Teams, Notes, Findings                            |
| Sampling        | Sites, Plans, Samples, GPS, Photos                          |
| Laboratory      | Labs, Analysts, Instruments, Methods                        |
| Measurements    | Concentrations, Units, LOD, LOQ                             |
| QA/QC           | Blanks, Duplicates, CRM, Calibration, QC Charts             |
| Standards       | Environmental Standards, Background Values                  |
| Indices         | HPI, HEI, CF, PLI, EF, Igeo, NPI                            |
| Statistics      | Descriptive + Advanced Statistics                           |
| GIS             | Maps, Heatmaps, Hotspots, Interpolation                     |
| AI/ML           | Anomaly Detection, Trends, Forecasting                      |
| Reporting       | PDF, Excel, CSV, JSON                                       |
| Collaboration   | Teams, Comments, Tasks, Review                              |
| Reproducibility | Versions, Methodology, Parameters, Audit Trail              |
| Integration     | REST API, Webhooks, API Keys                                |
| Infrastructure  | Docker (MySQL, phpMyAdmin, Mailpit); later Redis, Queues, CI/CD |

</div>

---

# Heavy Metals

MetalIndex supports common environmental heavy metals and trace elements.

### Default Metals

<div align="center">

| Symbol | Element |
| :---: | :---: |
| **Pb** | Lead |
| **Cd** | Cadmium |
| **Cr** | Chromium (total) |
| **CrVI** | Chromium VI (hexavalent) |
| **As** | Arsenic |
| **Hg** | Mercury |
| **Ni** | Nickel |
| **Cu** | Copper |
| **Zn** | Zinc |
| **Fe** | Iron |
| **Mn** | Manganese |
| **Co** | Cobalt |
| **Mo** | Molybdenum |

</div>

Each metal has a profile with its CAS number, atomic weight, role, IARC group, sources in nature and industry, limits and
holding times. Every value names its source, link, version and who checked it when. Chromium VI is a form of chromium:
its limits and results are never mixed with the total.

Organizations add metals and forms of their own, with a second person who confirms them. The sources of all values,
units and rules are in **[METALS.md](METALS.md)**.

---

# Pollution Indices

MetalIndex provides a configurable pollution-index engine.

### Supported Indices

<div align="center">

| Abbreviation | Index |
| :---: | :---: |
| **HPI** | Heavy Metal Pollution Index |
| **HEI** | Heavy Metal Evaluation Index |
| **CF** | Contamination Factor |
| **DC** | Degree of Contamination |
| **PLI** | Pollution Load Index |
| **EF** | Enrichment Factor |
| **Igeo** | Geo-accumulation Index |
| **NPI** | Nemerow Pollution Index |

</div>

The system can also support:

```text
Custom Pollution Index
Custom Formula
Custom Weight
Custom Reference Value
Custom Classification Threshold
```

---

# Scientific Methodology

Pollution-index formulas can vary across scientific publications, environmental standards, and research methodologies.

Therefore, MetalIndex does **not** assume that one formula or threshold is universally applicable.

Every calculation can retain:

```text
Index Name
Formula
Formula Version
Reference / Source
Reference Values
Background Values
Weights
Normalization Parameters
Classification Thresholds
Dataset Version
Calculation Timestamp
User
Software Version
```

### Fixed Formula vs MetalIndex

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%

flowchart LR
    subgraph FIXED["Single fixed formula"]
        direction TB
        F1["Measurements"] --> F2["One built-in formula<br/>and threshold"] --> F3["Result with no<br/>method history"]
    end
    subgraph MI["MetalIndex"]
        direction TB
        M1["Measurements"] --> M2["Chosen formula, version,<br/>reference values and weights"] --> M3["Classification with<br/>stated thresholds"] --> M4["Auditable,<br/>reproducible result"]
    end
    FIXED ~~~ MI
    class F1,F2 box
    class F3 warm
    class M1,M2,M3 box
    class M4 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

### Transparent Calculation

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0[" "]
        direction LR
        n0["Result"] --> n1["Input Measurements"] --> n2["Reference Values"] --> n3["Weights"] --> n4["Formula"]
    end
    subgraph R1[" "]
        direction LR
        n5["Classification Threshold"] --> n6["Methodology Version"] --> n7["Timestamp"] --> n8["User"]
    end
    R0 --> R1
    style R0 fill:none,stroke:none
    style R1 fill:none,stroke:none
    class n0 accent
    class n1,n2,n3,n4,n5,n6,n7 box
    class n8 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

This makes calculations auditable and reproducible.

---

# System Workflow

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0["Steps 01–05"]
        direction LR
        n0["Step 01<br/>Organization"] --> n1["Step 02<br/>Research Project"] --> n2["Step 03<br/>Sampling Plan"] --> n3["Step 04<br/>Sampling Sites"] --> n4["Step 05<br/>Sample Registration"]
    end
    subgraph R1["Steps 06–10"]
        direction LR
        n5["Step 06<br/>Chain of Custody"] --> n6["Step 07<br/>Laboratory Analysis"] --> n7["Step 08<br/>Measurement Import"] --> n8["Step 09<br/>Data Validation"] --> n9["Step 10<br/>QA/QC"]
    end
    subgraph R2["Steps 11–15"]
        direction LR
        n10["Step 11<br/>Environmental Standard"] --> n11["Step 12<br/>Pollution Index Calculation"] --> n12["Step 13<br/>Statistical Analysis"] --> n13["Step 14<br/>GIS Analysis"] --> n14["Step 15<br/>AI/ML Analysis"]
    end
    subgraph R3["Steps 16–17"]
        direction LR
        n15["Step 16<br/>Review"] --> n16["Step 17<br/>Scientific Report"]
    end
    R0 --> R1
    R1 --> R2
    R2 --> R3
    class n0 accent
    class n1,n2,n3,n4,n5,n6,n7,n8,n9,n10,n11,n12,n13,n14,n15 box
    class n16 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# User Roles

What each role is for. Which permissions exist and what is available today: **[ACCESS.md](ACCESS.md)**.

### Admin

```text
User Management (available now)
Activity Log and Login History (available now)
System Configuration
Roles & Permissions
Organizations
Standards
Audit Logs
System Monitoring
```

### Researcher

```text
Projects
Sampling
Datasets
Statistics
GIS
Pollution Indices
Reports
Research Notebook
```

### Laboratory Analyst

```text
Samples
Measurements
Laboratory Methods
Instruments
QA/QC
Calibration
Results
```

### Project Manager

```text
Projects
Teams
Tasks
Approvals
Progress
Reports
```

### Viewer

```text
View Authorized Projects
View Dashboards
View Maps
View Reports
```

---

# Major Modules

## 01. Authentication

* Registration
* Login
* Logout
* Password reset
* Email verification
* Session management
* Laravel Sanctum
* Protected API routes
* Role-based access

---

## 02. Organization Management

* Organizations with profile, logo and settings
* Members, invitations by email and 4 organization roles
* Departments with a head
* Research teams with a leader
* Ownership transfer, suspending and archiving
* Data isolation between organizations ([TENANCY.md](TENANCY.md))

The full guide is in **[ORGANIZATIONS.md](ORGANIZATIONS.md)**.

---

## 03. Research Project Management

Each project can contain:

```text
Project Information
Study Area
Objectives
Researchers
Sampling Sites
Sampling Plans
Samples
Datasets
Analyses
Reports
References
Files
Activity History
```

Project details, status, objectives, study area, researchers, timeline and history are in place. See **[PROJECTS.md](PROJECTS.md)**.

---

## 04. Sampling Site Management

Store:

```text
Site ID and field code
Name, type and purpose
Coordinates with source and accuracy
Elevation
Administrative area
Access directions
Pollution sources and land use
Planned depths
Photos
Notes
Change history
```

Coordinates are typed, picked on the map, or taken from the GPS of a phone. Sites come in from a CSV file and go
out as CSV or GeoJSON. See **[SITES.md](SITES.md)**.

---

## 05. Sampling Planning

Support:

* Grid sampling
* Random sampling
* Stratified sampling
* Sampling density
* Sampling schedules
* Sampling targets
* Site assignment
* Field status tracking

Points come from four methods, or are placed by hand:

| Method | Rule |
|---|---|
| Grid | Square: `d²` per point. Triangular: `d² · √3 / 2` per point |
| Random | Every square metre has the same chance; optional minimum distance |
| Stratified | `n · wᵢ / Σw` points per stratum, largest remainder method |
| Line | Every `d` metres along a river or road |

The seed, settings and algorithm version are saved, so the same points can be made again. Formulas, limits and the
schedule: **[SAMPLING.md](SAMPLING.md)**.

---

# GIS & Spatial Intelligence

MetalIndex integrates interactive GIS functionality.

### Mapping

```text
Sampling Sites
Pollution Levels
Heavy Metal Concentrations
Pollution Indices
Administrative Boundaries
Rivers
Lakes
Roads
Industrial Areas
Agricultural Areas
Custom Layers
```

### Spatial Analysis

* Marker clustering
* Heatmaps
* Hotspot detection
* Pollution zones
* Spatial interpolation
* Contour maps
* Buffer analysis
* Distance analysis
* Spatial comparison
* Custom GIS layers

Formulas, assumptions, limits, live updates and measured times are in **[SPATIAL.md](SPATIAL.md)**.

### GIS Workflow

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0[" "]
        direction LR
        n0["Measurements"] --> n1["Geographic Coordinates"] --> n2["Spatial Database"] --> n3["GIS Processing"]
    end
    subgraph R1[" "]
        direction LR
        n4["Interpolation / Hotspots"] --> n5["Pollution Map"] --> n6["Environmental Interpretation"]
    end
    R0 --> R1
    style R0 fill:none,stroke:none
    style R1 fill:none,stroke:none
    class n0 accent
    class n1,n2,n3,n4,n5 box
    class n6 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Sample Management

Each sample can contain:

```text
Sample ID
Project
Sampling Site
Sample Type
Collection Date
Collection Time
Depth
Preservation Method
Collector
Laboratory
Containers
Field Readings
Status and History
Photos
Notes
```

Each container has a tracking code for its QR or barcode label. Labels and scanning: **[TRACKING.md](TRACKING.md)**.
The transfer with acceptance and signatures follows in a later step.

### Sample Types

| Type | Code |
|---|:---:|
| Groundwater | GW |
| Surface Water | SW |
| Soil | SO |
| Sediment | SD |

IDs, fields per type, status rules, holding times, live updates and CSV: **[SAMPLES.md](SAMPLES.md)**.

---

# Chain of Custody

For each container: who had it, where, when and in what condition. A handover counts when the receiver confirms it. How it
works, with setup, rules and API: **[CUSTODY.md](CUSTODY.md)**.

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0[" "]
        direction LR
        n0["Collected"] --> n1["Packaged"] --> n2["Transferred"] --> n3["Received by Laboratory"]
    end
    subgraph R1[" "]
        direction LR
        n4["Analyzed"] --> n5["Stored"] --> n6["Archived / Disposed"]
    end
    R0 --> R1
    style R0 fill:none,stroke:none
    style R1 fill:none,stroke:none
    class n0 accent
    class n1,n2,n3,n4,n5 box
    class n6 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

Track:

```text
Person
Date
Time
Location
Condition
Signature
Comments
```

---

# Laboratory Management

How it works, with setup, roles, sources and API: **[LABORATORY.md](LABORATORY.md)**.

### Laboratory

* Laboratory profiles
* Analysts
* Instruments
* Analytical methods
* Accreditation metadata
* Maintenance
* Calibration

### Instruments

Track:

```text
Instrument ID
Model
Manufacturer
Serial Number
Calibration Date
Maintenance Date
Status
```

---

# Analytical Methods

Store:

```text
Method Name
Method Code
Version
Sample Preparation
Instrument
Detection Limit
Quantification Limit
Reference
Notes
```

---

# Laboratory Data Management

Measurements can contain:

```text
Sample ID
Metal
Concentration
Original Unit
Standardized Unit
LOD
LOQ
Result Qualifier
Analyst
Instrument
Method
Batch
Date
```

---

# Detection Limit Handling

Support:

```text
<LOD
<LOQ
Censored Observation
Not Detected
Not Quantified
```

Treatment rules should be configurable and stored with the analysis.

---

# Data Import Center

Supported formats:

```text
CSV
Excel
JSON
```

Import workflow:

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0[" "]
        direction LR
        n0["Upload"] --> n1["Preview"] --> n2["Column Mapping"] --> n3["Validation"]
    end
    subgraph R1[" "]
        direction LR
        n4["Error Detection"] --> n5["Confirmation"] --> n6["Import"] --> n7["Dataset Version"]
    end
    R0 --> R1
    style R0 fill:none,stroke:none
    style R1 fill:none,stroke:none
    class n0 accent
    class n1,n2,n3,n4,n5,n6 box
    class n7 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

Features:

* Import history
* Duplicate detection
* Validation errors
* Rollback
* Mapping templates
* Error reports

---

# Data Validation

Automatically detect:

```text
Missing Values
Duplicate Records
Negative Concentrations
Invalid Units
Invalid Dates
Invalid Coordinates
Unknown Metals
Unknown Samples
Out-of-range Values
Invalid Reference Values
```

---

# QA/QC

Quality assurance and quality control are central components.

### QC Components

```text
Field Blanks
Laboratory Blanks
Duplicates
Certified Reference Materials
Calibration
Instrument Maintenance
Recovery
Precision
Accuracy
Batch Validation
```

### QC Visualization

```text
QC Charts
Recovery Charts
Precision Charts
Control Charts
Batch Status
QC Alerts
```

---

# Environmental Standards

Create a standards database containing:

```text
Standard Name
Country / Jurisdiction
Sample Type
Metal
Permissible Value
Reference Value
Background Value
Unit
Effective Date
Source
Version
Notes
```

Support:

```text
Water Standards
Soil Standards
Sediment Standards
Groundwater Standards
Custom Standards
```

---

# Exceedance Analysis

Compare measured concentrations against selected standards.

Generate:

```text
Measured Value
Reference Value
Difference
Percentage Exceedance
Site
Metal
Date
Sample Type
```

Analyze exceedance by:

```text
Metal
Site
Project
Season
Year
Sample Type
```

---

# Statistical Analysis

## Descriptive Statistics

```text
Minimum
Maximum
Mean
Median
Standard Deviation
Variance
Coefficient of Variation
Percentiles
Quartiles
Skewness
Kurtosis
```

## Correlation

Support:

```text
Pearson Correlation
Spearman Correlation
Correlation Matrix
```

## Advanced Analysis

```text
Regression
PCA
Factor Analysis
Cluster Analysis
Multivariate Analysis
Similarity Analysis
```

---

# Temporal Analysis

Analyze:

```text
Daily
Weekly
Monthly
Seasonal
Yearly
Long-Term
```

Features:

* Trend detection
* Time-series visualization
* Seasonal comparison
* Change detection
* Forecasting
* Confidence intervals

Forecasts are clearly distinguished from observed measurements.

---

# Anomaly Detection

AI/ML models can identify potentially unusual observations based on configured analytical criteria.

Example flags:

```text
Unusual Concentration
Sudden Increase
Sudden Decrease
Spatial Outlier
Temporal Outlier
Measurement Anomaly
Dataset Anomaly
```

All automated flags should remain reviewable by researchers.

---

# AI/ML Intelligence

MetalIndex includes an optional intelligence layer.

### AI Assistant

Capabilities:

```text
Dataset Summary
Statistical Summary
Trend Explanation
Anomaly Explanation
Chart Suggestions
Natural-Language Data Queries
Finding Extraction
Research Suggestions
```

### Machine Learning

Potential components:

```text
Anomaly Detection
Clustering
Classification
Regression
Forecasting
Pattern Recognition
Dimensionality Reduction
```

AI-generated findings should be presented as analytical assistance rather than unquestioned scientific conclusions.

---

# Uncertainty Analysis

Support:

```text
Measurement Uncertainty
Confidence Intervals
Error Propagation
Uncertainty Visualization
Sensitivity Analysis
```

### Sensitivity Analysis

Evaluate the impact of:

```text
Reference Values
Background Values
Weights
Thresholds
Methodology
Parameters
```

---

# Background Analysis

Compare measurements with selected environmental baselines.

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart LR
    n0["Measured Concentration"] --> n1["Background Value"] --> n2["Difference"] --> n3["Relative Difference"] --> n4["Spatial / Temporal Comparison"]
    class n0 accent
    class n1,n2,n3 box
    class n4 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Scenario Analysis

Researchers can evaluate different assumptions:

```text
Reference Value Scenario
Background Scenario
Weight Scenario
Threshold Scenario
Methodology Scenario
```

Each scenario should remain independently identifiable.

---

# Environmental Risk Assessment

Provide configurable environmental risk indicators using:

```text
Concentration
Reference Values
Sample Type
Exposure Assumptions
Environmental Parameters
```

All assumptions and parameters are stored with the resulting analysis.

---

# Dashboards

## Main Dashboard

Display:

```text
Total Projects
Sampling Sites
Samples
Measurements
Active Analyses
Pollution Alerts
QA/QC Status
Recent Reports
```

## Research Dashboard

```text
Project Progress
Sampling Coverage
Metal Concentrations
Pollution Indices
Statistics
Maps
Trends
```

## Custom Dashboard

Support:

* Drag-and-drop widgets
* Saved layouts
* Filters
* Date ranges
* Project filters
* Metal filters
* Site filters

---

# Visualization

Supported charts:

```text
Bar Chart
Line Chart
Scatter Plot
Histogram
Box Plot
Pie / Donut
Heatmap
Radar Chart
Correlation Matrix
```

GIS visualizations:

```text
Point Map
Heatmap
Choropleth
Pollution Zones
Hotspot Map
Interpolation Surface
```

---

# Comparative Analysis

Compare:

```text
Site vs Site
Metal vs Metal
Project vs Project
Year vs Year
Season vs Season
Sample Type vs Sample Type
Index vs Index
```

---

# Alerts & Notifications

Generate alerts for:

```text
Concentration Exceedance
Index Threshold
Abnormal Trend
QA/QC Failure
New Laboratory Result
Analysis Completion
Report Completion
Review Request
```

Delivery:

```text
In-App
Email
```

---

# Collaboration

Features:

* Project invitations
* Team members
* Comments
* Tasks
* Assignments
* Shared datasets
* Review workflows
* Activity timeline

---

# Review & Approval Workflow

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart LR
    n0["Draft"] --> n1["Submitted"] --> n2["Under Review"] --> n3["Revision Required"] --> n4["Resubmitted"] --> n5["Approved"]
    class n0 accent
    class n1,n2,n3,n4 box
    class n5 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Research Notebook

Researchers can record:

```text
Observations
Notes
Hypotheses
Findings
Interpretations
Attachments
Research Timeline
```

---

# Citation Manager

Store:

```text
Paper Title
Authors
Year
Journal
DOI
URL
Method Reference
Standard Reference
Notes
```

Generate bibliographies for reports.

---

# Dataset Management

Each dataset supports:

```text
Metadata
Versioning
Locking
Duplication
Archive
Restore
Access Control
```

---

# Reproducibility

Every major analysis can store:

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%

flowchart LR
    D1["Dataset Version"] --> OUT
    D2["Methodology Version"] --> OUT
    D3["Formula Version"] --> OUT
    D4["Reference Values"] --> OUT
    D5["Parameters"] --> OUT
    D6["Software Version"] --> OUT
    D7["User"] --> OUT
    D8["Timestamp"] --> OUT
    OUT["Reproducible Analysis"]
    class D1,D2,D3,D4,D5,D6,D7,D8 box
    class OUT accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

This enables reproducible analysis.

---

# Analysis Versioning

Researchers can preserve:

```text
Analysis v1
Analysis v2
Analysis v3
```

Compare changes between versions.

---

# Advanced Search

Search across:

```text
Projects
Sites
Samples
Measurements
Metals
Standards
Analyses
Reports
References
Files
```

Support custom query filters.

---

# Scheduled Analysis

Schedule:

```text
Daily
Weekly
Monthly
```

Or trigger when:

```text
New Dataset Arrives
New Measurements Added
Dataset Approved
```

---

# Automated Reporting

Generate scientific reports containing:

```text
Executive Summary
Study Area
Objectives
Sampling Methodology
Laboratory Methodology
Heavy Metal Concentrations
QA/QC
Environmental Standards
Pollution Indices
Statistical Analysis
Spatial Analysis
Temporal Analysis
Charts
Maps
Findings
Conclusions
References
Appendices
```

---

# Report Templates

Available templates:

```text
Research Report
Laboratory Report
Environmental Assessment
Academic Report
Project Report
Custom Report
```

---

# Export

Supported formats:

```text
PDF
Excel
CSV
JSON
GIS Data
Charts
Tables
```

---

# Publication-Ready Outputs

Generate:

```text
Publication Tables
Publication Charts
High-Resolution Maps
Statistical Tables
Index Comparison Tables
Reference Lists
Appendices
```

---

# REST API

All endpoints live under **`/api/v1`** and answer with one JSON envelope:

```json
{ "success": true, "message": "Login successful.", "data": { "user": { "id": 1, "name": "Ayesha Rahman", "role": "researcher" } } }
```

Errors use the same shape with `"success": false`, a readable `message` and, for validation, per-field `errors`. SQL, file paths and stack traces are never exposed.

### Available now

<div align="center">

| Method | Endpoint | Access |
| --- | --- | --- |
| `GET` | `/health` | Public: API and database status |
| `POST` | `/auth/register` | Public |
| `POST` | `/auth/login` | Public |
| `POST` | `/auth/forgot-password` | Public |
| `POST` | `/auth/reset-password` | Public |
| `GET` | `/auth/email/verify/{id}/{hash}` | Public, signed link |
| `POST` | `/auth/logout` | Signed in |
| `GET` | `/auth/me` | Signed in |
| `PUT` | `/auth/profile` | Signed in |
| `PUT` | `/auth/change-password` | Signed in |
| `POST` | `/auth/email/verification-notification` | Signed in |
| `GET` | `/metals`, `/metals/{id}`, `/standards`, `/standards/{id}` | Public |
| `POST` `PUT` | `/metals`, `/metals/{id}/archive`, `/restore`, `/history` | `metals.manage` |
| `*` | `/organization-metals`, `/metal-groups`, `/projects/{id}/target-metals` | Members of the organization, by role ([METALS.md](METALS.md#12-api-reference)) |
| `POST` | `/auth/invitations/lookup`, `/auth/invitations/accept` | Public, invitation token |
| `*` | `/auth/profile/photo`, `/auth/email`, `/auth/devices`, `/auth/login-history`, `/auth/role-requests` | Signed in, own account |
| `*` | `/users`, `/roles`, `/invitations`, `/role-requests`, `/activity-logs`, `/login-history` | Signed in, verified, with the matching permission |
| `*` | `/organizations`, `/organizations/{id}/members`, `/departments`, `/teams`, `/settings`, `/invitations` | Members of the organization, by organization role ([ORGANIZATIONS.md](ORGANIZATIONS.md)) |
| `*` | `/projects`, `/projects/{id}/objectives`, `/study-area`, `/members`, `/milestones`, `/activity`, `/status`, `/archive`, `/restore`, `/duplicate` | People of the project, by project role ([PROJECTS.md](PROJECTS.md)) |
| `*` | `/sites`, `/projects/{id}/sites`, `/sites/{id}/depths`, `/photos`, `/notes`, `/history` | People of the project, by project role ([SITES.md](SITES.md)) |
| `*` | `/sampling-plans`, `/sampling-plans/{id}/generate`, `/points`, `/approve`, `/versions`, `/create-sites`, `/visits`, `/export`, `/sampling-visits` | People of the project, by project role ([SAMPLING.md](SAMPLING.md)) |
| `*` | `/samples`, `/projects/{id}/samples`, `/visits/{id}/samples`, `/samples/{id}/status`, `/containers`, `/readings`, `/photos`, `/history`, `/samples/import`, `/preservation-rules` | People of the project, by project role ([SAMPLES.md](SAMPLES.md#14-api-reference)) |
| `*` | `/scan/{code}`, `/samples/{id}/timeline`, `/containers/{id}/codes`, `/custody-events`, `/projects/{id}/labels`, `/label-batches`, `/check-lists`, `/tracking-board` | People of the project, by project role ([TRACKING.md](TRACKING.md#14-api-reference)) |
| `*` | `/visits/{id}/offline-package`, `/start`, `/finish`, `/reopen`, `/notes`, `/signatures`, `/validation`, `/field-record`, `/sync/batch`, `/sync/status`, `/sync/photos`, `/projects/{id}/field-monitor` | People of the project, by project role ([FIELD.md](FIELD.md#17-api-reference)) |
| `*` | `/transfers`, `/projects/{id}/transfers`, `/storage-places`, `/disposals`, `/containers/{id}/analysis-use`, `/sub-samples`, `/samples/{id}/custody`, `/projects/{id}/custody-board`, `/me/custody` | People of the project or laboratory, by role and holder ([CUSTODY.md](CUSTODY.md#19-api-reference)) |
| `*` | `/sample-transfers` (read only), `/tasks` | People of the project, with the matching permission |
| `*` | `/laboratories`, `/instruments`, `/analytical-methods`, `/laboratory-methods`, `/method-versions`, `/accreditations`, `/accreditation-bodies`, `/laboratory-reports`, `/laboratory-files`, `/capabilities` | Members of the organization, by role in the laboratory ([LABORATORY.md](LABORATORY.md#14-api-reference)) |
| `*` | `/measurements`, `/qaqc-records` | same as `/tasks` |
| `*` | `/index-runs`, `/index-results`, `/analyses`, `/compare`, `/anomalies`, `/gis` | same |
| `*` | `/spatial-analyses`, `/projects/{id}/spatial-analyses`, `/projects/{id}/spatial-options`, `/broadcasting/config` | People of the project; viewers see what is shared ([SPATIAL.md](SPATIAL.md#10-api-reference)) |
| `*` | `/datasets`, `/reports`, `/research-notes`, `/citations`, `/attachments`, `/papers` | same |

</div>

Requests to organization data also need the header `X-Organization-Id` ([TENANCY.md](TENANCY.md#2-how-a-request-is-isolated)).

The full endpoint reference, status codes and validation rules are in **[BACKEND.md](BACKEND.md)**.

### Integrations

Potential integrations include:

```text
GIS Platforms
Laboratory Systems
Research Platforms
External Data Sources
Notification Services
Storage Systems
```

---

# API Keys & Webhooks

Support:

```text
API Keys
Webhook Events
Integration Tokens
Rate Limits
Access Scopes
```

---

# Architecture

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%

flowchart TB
    B["Web Browser"]
    FE["<b>React + Vite</b><br/>Tailwind CSS<br/>GIS + Charts"]
    API["<b>Laravel REST API</b><br/>Sanctum"]
    DB[("<b>MySQL</b><br/>Database")]
    RD[("<b>Redis</b><br/>Cache / Queue")]
    Q["Queue / Horizon"]
    PY["<b>Python Analytics</b><br/>FastAPI<br/>Pandas / NumPy<br/>SciPy / ML"]
    B --> FE --> API
    API --> DB
    API --> RD --> Q --> PY
    class B,PY accent
    class FE,API,DB,RD,Q box
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Technology Stack

<div align="center">

| Layer            | Technology                           |
| ---------------- | ------------------------------------ |
| Frontend         | React                                |
| Build Tool       | Vite                                 |
| Styling          | Tailwind CSS                         |
| Backend          | Laravel                              |
| API              | REST                                 |
| Authentication   | Laravel Sanctum                      |
| Database         | MySQL                                |
| Cache            | Redis                                |
| Queue            | Laravel Queue                        |
| Queue Monitor    | Laravel Horizon                      |
| GIS              | Leaflet / MapLibre                   |
| Charts           | Recharts / Chart.js                  |
| Statistics       | Python                               |
| Data Science     | Pandas / NumPy / SciPy               |
| ML               | Scikit-learn                         |
| Analytics API    | FastAPI                              |
| Storage          | Local / S3-compatible                |
| Testing          | PHPUnit / Pest / React Testing Tools |
| CI/CD            | GitHub Actions                       |
| Containerization | Docker                               |
| Web Server       | Nginx                                |

</div>

---

# Prerequisites

Before installing MetalIndex, make sure the following are available.

<div align="center">

| Software       |  Minimum | Recommended |
| -------------- | -------: | ----------: |
| Git            |    2.40+ |      Latest |
| Node.js        | 20.x LTS |    22.x LTS |
| npm            |    10.x+ |      Latest |
| PHP            |     8.2+ |        8.3+ |
| Composer       |     2.6+ |      Latest |
| MySQL          |     8.0+ |     8.4 LTS |
| Redis          |     7.0+ |      Latest |
| Python         |    3.10+ | 3.11 / 3.12 |
| pip            |      23+ |      Latest |
| Docker         |      24+ |      Latest |
| Docker Compose |      v2+ |      Latest |

</div>

---

# Version Requirements

## Frontend

Recommended:

```text
Node.js 22 LTS
npm 10+
React
Vite
Tailwind CSS
React Router
Axios
Recharts / Chart.js
Leaflet / MapLibre
```

---

## Backend

```text
PHP 8.2+
Composer 2.6+
Laravel
Laravel Sanctum
Laravel Horizon
```

Required PHP extensions:

```text
BCMath
Ctype
cURL
DOM
Fileinfo
JSON
Mbstring
OpenSSL
PDO
PDO_MySQL
Tokenizer
XML
```

---

## Database

```text
MySQL 8.0+
```

Recommended:

```text
MySQL 8.4 LTS
```

Create:

```sql
CREATE DATABASE metalindex
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
```

---

## Redis

```text
Redis 7.0+
```

Verify:

```bash
redis-cli ping
```

Expected:

```text
PONG
```

---

## Python

```text
Python 3.10+
```

Recommended:

```text
Python 3.11+
```

Packages may include:

```text
Pandas
NumPy
SciPy
Statsmodels
Scikit-learn
FastAPI
Uvicorn
```

---

# Hardware Requirements

### Minimum

<div align="center">

| Resource | Requirement |
| :---: | :---: |
| **CPU** | 4 cores |
| **RAM** | 8 GB |
| **Storage** | 20 GB |

</div>

### Recommended

<div align="center">

| Resource | Requirement |
| :---: | :---: |
| **CPU** | 6–8 cores |
| **RAM** | 16 GB+ |
| **Storage** | 50 GB+ SSD |

</div>

### AI/ML Workloads

<div align="center">

| Resource | Requirement |
| :---: | :---: |
| **CPU** | 8+ cores |
| **RAM** | 16–32 GB+ |
| **GPU** | Optional |

</div>

---

# Operating Systems

Supported development environments:

```text
Windows 10 / 11
Ubuntu 22.04+
Debian 12+
macOS
```

Linux is recommended for production deployment.

---

# Quick Start

Run MetalIndex locally in four steps. Docker runs the database services; Laravel and Vite run on your machine.

<div align="center">

| Service | URL | Login |
| --- | --- | --- |
| React frontend | <http://localhost:5173> | Register an account |
| Laravel API | <http://127.0.0.1:8000/api/v1/health> | |
| phpMyAdmin | <http://127.0.0.1:8080> | `root` / `root123` |
| Mailpit (local inbox) | <http://127.0.0.1:8025> | |
| MySQL 8.4 | `127.0.0.1:3307` | `root` / `root123` |

</div>

> The `root123` password is for local development only. Never use it on a server.

## STEP 01 → Clone the repository

```bash
git clone https://github.com/Sakin542/MetalIndex.git
cd MetalIndex
```

## STEP 02 → Start the Docker services

```bash
cp .env.example .env          # PowerShell: Copy-Item .env.example .env
docker compose up -d          # MySQL 8.4, phpMyAdmin, Mailpit
docker compose ps             # wait until metalindex_mysql is "healthy"
```

The database lives in the `metalindex_mysql_data` volume and survives restarts. A separate `metalindex_testing` database is created for the automated tests.

## STEP 03 → Set up the Laravel backend

```bash
cd backend
composer install
cp .env.example .env          # PowerShell: Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed    # tables + 12 metals and 15 standards with 130 limits
php artisan serve             # http://127.0.0.1:8000
```

`backend/.env.example` is already set up for Docker MySQL:

```env
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=metalindex
DB_USERNAME=root
DB_PASSWORD=root123
```

To make the first administrator, register, open the verification link in the email, then run:

```bash
php artisan metalindex:make-admin you@example.org
```

## STEP 04 → Start the React frontend

In a second terminal:

```bash
cd frontend
npm install
cp .env.example .env          # PowerShell: Copy-Item .env.example .env
npm run dev                   # http://localhost:5173
```

```env
VITE_API_URL=/api/v1
VITE_BACKEND_URL=http://127.0.0.1:8000
```

The Vite dev server forwards `/api` and `/sanctum` to Laravel, so login cookies stay first-party, which Sanctum's cookie authentication requires.

**GPS of a phone:** browsers give the position only on HTTPS or localhost. On a phone that opens
`http://<your computer>:5173`, type the coordinates or use the map ([SITES.md](SITES.md#3-coordinates)).

**Field Mode on a phone:** open `/field`. Offline use needs a build and HTTPS or a USB cable; the steps for Android and iPhone
are in [FIELD.md](FIELD.md#2-testing-on-a-real-phone-https).

**Camera for scanning:** the same rule. Without HTTPS, type the code or use a USB or Bluetooth scanner
([TRACKING.md](TRACKING.md#5-scanning)).

## Email

By default, emails go to **Mailpit** (<http://127.0.0.1:8025>). To deliver to real inboxes through Gmail, set these in `backend/.env` (an [app password](https://myaccount.google.com/apppasswords) is required) and never commit the file:

```env
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=you@gmail.com
MAIL_PASSWORD="your-app-password"
MAIL_FROM_ADDRESS="you@gmail.com"
```

## Terminal summary

<div align="center">

| Terminal | Directory | Command | Runs on |
| :---: | :---: | :---: | :---: |
| 1 | `MetalIndex/` | `docker compose up -d` | `:3307` `:8080` `:8025` |
| 2 | `MetalIndex/backend` | `php artisan serve` | `:8000` |
| 3 | `MetalIndex/frontend` | `npm run dev` | `:5173` |
| 4 | `MetalIndex/backend` | `php artisan queue:work --queue=spatial-fast,default,spatial --sleep=1` | |
| 5 | `MetalIndex/backend` | `php artisan queue:work --queue=live --sleep=0.2` | |
| 6 | `MetalIndex/backend` | `php artisan reverb:start` | `:8090` |
| 7 | `MetalIndex/backend` | `php artisan schedule:work` | |

</div>

Terminal 4 is for spatial analyses, long imports and PDF field records, 5 and 6 are for live updates, and 7 is for reminders and late transfers. Settings: [SAMPLES.md](SAMPLES.md#1-setup). Spatial analyses and labels also need Python: [SPATIAL.md](SPATIAL.md#1-setup), [TRACKING.md](TRACKING.md#1-setup).
Later steps add the Python analytics service (`uvicorn main:app --port 8001`) and Laravel Horizon.

---

# Project Structure

```text
MetalIndex/
│
├── frontend/                     React 19 + Vite 6 + Tailwind CSS 4
│   ├── src/
│   │   ├── components/           Navbar, Logo, dashboard widgets, illustrations
│   │   ├── layouts/              MainLayout, DashboardLayout (protected)
│   │   ├── pages/                Home, MapPage, AuthPage (login, register, reset, verify), dashboard pages
│   │   ├── components/map/       Parts of the map page
│   │   ├── components/access/    Shared parts of user and role management
│   │   ├── components/organization/  Switcher, forms and pickers of organizations
│   │   ├── pages/org/            Organization pages
│   │   ├── tests/                Vitest tests
│   │   ├── lib/api.js            Axios client: cookies, XSRF, 419 retry, 401 handling
│   │   ├── auth.js               Authentication state backed by /api/v1/auth
│   │   └── data/                 Demo data, reference values, countries, map borders and rivers
│   ├── vite.config.js            Dev proxy for /api and /sanctum
│   └── package.json
│
├── backend/                      Laravel 12 REST API
│   ├── app/
│   │   ├── Http/Controllers/Api/V1/   Health, Metal, Standard, Auth/*
│   │   ├── Http/Requests/        Form Request validation
│   │   ├── Http/Resources/       JSON shapes (UserResource, ...)
│   │   ├── Models/               User, Metal, Standard
│   │   ├── Notifications/Auth/   Verification, reset, password-changed emails
│   │   ├── Services/             Business logic (Auth/, metals, standards)
│   │   └── Support/              BrandedEmail, CommonRules, FrontendUrl
│   ├── database/                 Migrations, seeders, factories
│   ├── resources/views/emails/   "Field Report" email templates
│   ├── routes/api/v1.php         Versioned API routes
│   └── tests/                    Feature, unit and infrastructure tests
│
├── docker/mysql/init/            Creates the metalindex_testing database
├── docs/images/                  Logo and screenshots
├── docker-compose.yml            MySQL 8.4, phpMyAdmin, Mailpit
├── .env.example                  Docker Compose settings
├── LICENSE
├── README.md
├── ACCESS.md                     Roles, permissions and user management
├── ORGANIZATIONS.md              Organizations, members, departments and teams
├── PROJECTS.md                   Projects: status, objectives, study area, people, timeline
├── SITES.md                      Sampling sites: coordinates, depths, photos, notes, import
├── SAMPLING.md                   Sampling plans: methods, formulas, limits, schedule, export
├── SAMPLES.md                    Samples: IDs, field record, containers, status, import
├── TRACKING.md                   Codes, labels, scanning, custody events, check lists
├── FIELD.md                      Field Mode on the phone, offline work, sync, signature
├── CUSTODY.md                    Chain of custody: transfers, receipt, storage, disposal, history
├── LABORATORY.md                 Laboratories: people, instruments, methods, accreditation, reports
├── SPATIAL.md                    Spatial analysis: formulas, limits, live updates, setup
├── TENANCY.md                    Isolation of organizations, adding a tenant table
├── BACKEND.md                    Full backend guide and API reference
└── DATABASE.md                   Database schema
```

Planned additions: `analysis-service/` (Python, FastAPI), `.github/workflows/` (CI/CD) and `docs/api/`, `docs/formulas/`.

---

# Database Design

Major entities:

```text
Users
Organizations
Roles
Permissions
Projects
Sampling Sites
Sampling Plans
Samples
Chain of Custody
Laboratories
Analysts
Instruments
Analytical Methods
Heavy Metals
Measurements
Standards
Standard Versions
Pollution Indices
Index Formulas
Index Calculations
Statistical Analyses
GIS Layers
Alerts
Reports
Datasets
Dataset Versions
Research Notes
Citations
Files
Audit Logs
Notifications
```

### Relationship Overview

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0[" "]
        direction LR
        n0["Organization"] --> n1["Projects"] --> n2["Sampling Sites"] --> n3["Samples"] --> n4["Measurements"]
    end
    subgraph R1[" "]
        direction LR
        n5["Heavy Metals"] --> n6["Pollution Calculations"] --> n7["Statistical Analyses"] --> n8["Reports"]
    end
    R0 --> R1
    style R0 fill:none,stroke:none
    style R1 fill:none,stroke:none
    class n0 accent
    class n1,n2,n3,n4,n5,n6,n7 box
    class n8 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Audit Trail

Record:

```text
User
Action
Entity
Entity ID
Old Value
New Value
Timestamp
IP / Session Metadata
```

Examples:

```text
Dataset Created
Measurement Updated
Formula Changed
Standard Updated
Analysis Executed
Report Generated
Project Approved
```

---

# Security

### In place today

<div align="center">

| Area | Implementation |
| --- | --- |
| Authentication | Laravel Sanctum first-party SPA sessions; HttpOnly cookies, nothing in localStorage |
| CSRF | XSRF token on every state-changing request (`419` when missing or stale) |
| Passwords | Bcrypt; 12+ characters with mixed case, a number and a symbol; breached-password check in production |
| Login | Generic error for wrong email or password, timing-safe check, lockout after 5 failures |
| Rate limits | Login, registration, password reset, verification and all API routes |
| Sessions | Database sessions, new ID at login, destroyed at logout, other devices signed out on password change |
| Email links | Signed, expiring verification links; hashed, single-use reset tokens |
| Access control | Permissions checked by the API on every request; status checked on every request; the last active administrator is protected |
| Tracking codes | Random, without content, never give access; same answer for unknown and forbidden; wrong attempts are limited |
| Audit | Append-only activity log and login history; no passwords, tokens or links in it |
| Uploads | Profile photos: JPG, PNG or WebP up to 2 MB, random file name, private storage |
| Mass assignment | Role, status and verification fields can never be set from a request |
| Errors | One JSON error format; no SQL, paths or stack traces outside local debug |
| Configuration | Secrets only in git-ignored `.env` files |

</div>

### Planned

```text
Permission Checks per Research Module
Two-Factor Authentication
HTTPS-only production deployment
```

---

# Performance

Optimization strategies:

```text
Database Indexes
Pagination
Query Optimization
Redis Caching
Background Jobs
Queue Processing
Lazy Loading
API Response Optimization
Storage Optimization
GIS Layer Optimization
```

Large calculations should be processed asynchronously.

---

# Testing

## Backend

```bash
cd backend
php artisan test                                        # SQLite in memory (default)
```

Run the same suite against the Docker MySQL **test** database (never the development one):

```bash
DB_CONNECTION=mysql DB_PORT=3307 DB_DATABASE=metalindex_testing DB_USERNAME=root DB_PASSWORD=root123 php artisan test
```

Check the Docker services themselves (read-only):

```bash
RUN_DOCKER_TESTS=true php artisan test --group=docker
```

<div align="center">

| Suite | Covers |
| --- | --- |
| Registration | Success, duplicate and invalid email, weak or mismatched password, role injection ignored, email sent |
| Login | Success, generic errors, lockout, suspended accounts, verification policy |
| Sessions | Regeneration, logout invalidation, password-change sign-out, cookie flags, CSRF |
| Email verification | Valid, expired, tampered and wrong-address links, resend, branding |
| Password recovery | Valid, invalid, expired, reused and cross-account tokens |
| Protected routes | `401` for guests, `403` for unverified users and non-administrators |
| Access control | Allowed and forbidden actions per role, users, invitations, role requests, suspension, last administrator, CSV safety, upgrade from STEP 05 |
| Organizations | Allowed and forbidden actions per organization role, two organizations, foreign IDs, invitations, last Owner, ownership transfer, departments, teams, settings, read-only state, migration |
| Tenant isolation | Every endpoint with records of another organization and of a hidden project, removed members, suspended organizations, files, cache, jobs, visits, migration of existing data |
| Projects | Every project role, every change of status, read-only projects, codes, edit conflicts, boundaries, dates, last manager, deleting, duplicating, browser import |
| Sampling sites | Site IDs, reading coordinates, warnings, depths, photos and hidden data, notes, roles, read-only projects, import, export, history |
| Tracking | Codes and check character, printed labels read back, linking, custody rules and conflicts, repeated requests, live messages, check lists, timeline, roles, isolation |
| Research | Sampling, results, sign-off and approval, imports, indices, statistics, maps, datasets, reports, notifications |
| API foundation | Health, errors, CORS, metals and standards, transactions, seeders |

</div>

## Frontend

```bash
cd frontend
npm test                      # Vitest + Testing Library (jsdom)
```

The tests run the real app with a simulated API: protected routes, the menu of each role, access
removed during a session, confirmation dialogs, the permission matrix, invitation links, the organization pages, the project pages, the
sampling site pages and the live refresh.

## Scientific Calculation Tests

Verify:

```text
Published Formula
Test Dataset
Expected Result
Actual Result
Tolerance
Regression Result
```

---

# Calculation Verification

Every pollution index should have automated verification.

Example:

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart LR
    n0["Formula"] --> n1["Known Test Dataset"] --> n2["Expected Result"] --> n3["MetalIndex Result"] --> n4["Difference / Tolerance"] --> n5["PASS / FAIL"]
    class n0 accent
    class n1,n2,n3,n4 box
    class n5 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

Test:

```text
HPI
HEI
CF
DC
PLI
EF
Igeo
NPI
Custom Indices
```

---

# API Testing

Test:

```text
Authentication
Authorization
Projects
Sites
Samples
Measurements
Imports
Standards
Indices
Statistics
GIS
Reports
Notifications
```

---

# Development Health Check

Ready now:

- [x] React application on `:5173`
- [x] Laravel API on `:8000`
- [x] MySQL 8.4 in Docker on `:3307`
- [x] phpMyAdmin on `:8080`
- [x] Mailpit on `:8025`
- [x] Authentication end to end

Coming with later steps:

- [ ] Redis cache and queues
- [ ] Python analytics service
- [ ] Queue worker and Horizon
- [ ] CI/CD pipeline

---

# Troubleshooting

## Backend

```bash
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan migrate:status
```

---

## Frontend

If dependencies fail:

```bash
rm -rf node_modules
npm install
npm run dev
```

On Windows PowerShell, use the appropriate directory-removal command for your shell.

---

## Database

Verify:

```text
MySQL is running
Database exists
DB_DATABASE is correct
DB_USERNAME is correct
DB_PASSWORD is correct
DB_HOST is correct
DB_PORT is correct
```

---

## Redis

```bash
redis-cli ping
```

Expected:

```text
PONG
```

---

## Queue

```bash
cd metalindex/backend
php artisan queue:work --queue=spatial-fast,default,spatial --sleep=1
php artisan queue:work --queue=live --sleep=0.2      # in a second terminal
```

The first one runs spatial analyses, imports with more than 200 rows and sampling plans with more than about 1,000
points. The second one only sends live messages, so nothing long makes them wait. Production:
[SPATIAL.md](SPATIAL.md#3-production).

---

## Python

```bash
cd metalindex/analysis-service
python --version
pip install -r requirements.txt
uvicorn main:app --reload --port 8001
```

---

# Monitoring

Monitor:

```text
API Health
Database Health
Redis Health
Queue Health
Storage
Application Logs
Performance
Failed Jobs
```

Laravel Horizon provides queue visibility.

---

# CI/CD

GitHub Actions can automate:

```text
Code Formatting
Linting
Frontend Tests
Backend Tests
API Tests
Calculation Tests
Build
Security Checks
Docker Build
Deployment
```

Example pipeline:

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0[" "]
        direction LR
        n0["Push"] --> n1["Install Dependencies"] --> n2["Lint"] --> n3["Unit Tests"] --> n4["Integration Tests"]
    end
    subgraph R1[" "]
        direction LR
        n5["Calculation Verification"] --> n6["Build"] --> n7["Docker Build"] --> n8["Deploy"]
    end
    R0 --> R1
    style R0 fill:none,stroke:none
    style R1 fill:none,stroke:none
    class n0 accent
    class n1,n2,n3,n4,n5,n6,n7 box
    class n8 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Docker

`docker-compose.yml` runs the local database infrastructure:

<div align="center">

| Service | Container | Port | Purpose |
| --- | --- | --- | --- |
| `mysql` | `metalindex_mysql` | `127.0.0.1:3307` | MySQL 8.4, health-checked, persistent volume |
| `phpmyadmin` | `metalindex_phpmyadmin` | `127.0.0.1:8080` | Database management; waits for MySQL to be healthy |
| `mailpit` | `metalindex_mailpit` | `127.0.0.1:8025` | Catches development emails |

</div>

```bash
docker compose up -d        # start
docker compose ps           # status and health
docker compose logs -f mysql
docker compose down         # stop (data is kept)
```

`docker compose down -v` deletes the database volume. Use it only when you mean to.

Later steps add `backend`, `frontend`, `redis`, `analysis-service`, `queue` and `nginx` containers.

---

# Production Deployment

Recommended environment:

```text
Linux
Nginx
PHP-FPM
MySQL
Redis
Python/FastAPI
Supervisor
Docker
HTTPS
```

Production workflow:

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart LR
    n0["Domain"] --> n1["Nginx"] --> n2["React"] --> n3["Laravel API"] --> n4["MySQL / Redis"] --> n5["Python Analytics"]
    class n0 accent
    class n1,n2,n3,n4 box
    class n5 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Backup & Recovery

Back up:

```text
MySQL Database
Uploaded Files
Research Data
Dataset Versions
Configuration
Reports
```

Recommended:

```text
Daily Database Backup
Weekly Full Backup
Off-Site Backup
Backup Verification
Recovery Testing
```

---

# Documentation

Documentation structure:

```text
docs/
├── api/
├── formulas/
├── database/
├── deployment/
└── user-guide/
```

Guides:

```text
Installation Guide
User Guide
Researcher Guide
Laboratory Guide
Administrator Guide
API Guide
Formula Guide
Database Guide
Deployment Guide
```

---

# Development Roadmap

Green phases are complete; teal phases are next.

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0["Phases 01–05"]
        direction LR
        n0["Phase 01<br/>Project Foundation"] --> n1["Phase 02<br/>React Frontend"] --> n2["Phase 03<br/>Laravel Backend"] --> n3["Phase 04<br/>Authentication"] --> n4["Phase 05<br/>Database"]
    end
    subgraph R1["Phases 06–10"]
        direction LR
        n5["Phase 06<br/>Project Management"] --> n6["Phase 07<br/>Sampling Management"] --> n7["Phase 08<br/>Laboratory Management"] --> n8["Phase 09<br/>Measurement Management"] --> n9["Phase 10<br/>Import & Validation"]
    end
    subgraph R2["Phases 11–15"]
        direction LR
        n10["Phase 11<br/>QA/QC"] --> n11["Phase 12<br/>Standards Database"] --> n12["Phase 13<br/>Pollution Index Engine"] --> n13["Phase 14<br/>Statistical Engine"] --> n14["Phase 15<br/>GIS"]
    end
    subgraph R3["Phases 16–20"]
        direction LR
        n15["Phase 16<br/>AI/ML"] --> n16["Phase 17<br/>Dashboards"] --> n17["Phase 18<br/>Reports"] --> n18["Phase 19<br/>Collaboration"] --> n19["Phase 20<br/>API Integrations"]
    end
    subgraph R4["Phases 21–24"]
        direction LR
        n20["Phase 21<br/>Testing"] --> n21["Phase 22<br/>Docker"] --> n22["Phase 23<br/>CI/CD"] --> n23["Phase 24<br/>Production Deployment"]
    end
    R0 --> R1
    R1 --> R2
    R2 --> R3
    R3 --> R4
    class n0,n1,n2,n3 accent
    class n4,n5,n6,n7,n8,n9,n10,n11,n12,n13,n14,n15,n16,n17,n18,n19,n20,n21,n22,n23 box
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Git Workflow

Recommended branches:

```text
main
develop
feature/*
bugfix/*
hotfix/*
release/*
```

Example:

```bash
git checkout -b feature/pollution-index-engine
```

---

# Commit Convention

Use structured commits:

```text
feat:
fix:
docs:
refactor:
test:
chore:
perf:
security:
```

Examples:

```text
feat: add HPI calculation engine
feat: add GIS pollution heatmap
fix: correct measurement validation
test: add PLI calculation tests
docs: update installation guide
perf: optimize measurement queries
```

---

# Contribution Workflow

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0[" "]
        direction LR
        n0["Fork"] --> n1["Create Branch"] --> n2["Develop"] --> n3["Test"] --> n4["Commit"]
    end
    subgraph R1[" "]
        direction LR
        n5["Push"] --> n6["Pull Request"] --> n7["Review"] --> n8["Merge"]
    end
    R0 --> R1
    style R0 fill:none,stroke:none
    style R1 fill:none,stroke:none
    class n0 accent
    class n1,n2,n3,n4,n5,n6,n7 box
    class n8 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

Before submitting a pull request:

- [x] Tests pass
- [x] Lint passes
- [x] Documentation updated
- [x] Database migrations included
- [x] API changes documented
- [x] Scientific calculations verified

---

# Project Principles

MetalIndex is built around:

```text
Scientific Transparency
Data Integrity
Reproducibility
Traceability
Security
Modularity
Scalability
Accessibility
Research Collaboration
```

---

# Example Research Workflow

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0["Steps 01–04"]
        direction LR
        n0["01 · Create Organization"] --> n1["02 · Create Research Project"] --> n2["03 · Add Sampling Site"] --> n3["04 · Create Sampling Plan"]
    end
    subgraph R1["Steps 05–08"]
        direction LR
        n4["05 · Register Samples"] --> n5["06 · Add Laboratory Results"] --> n6["07 · Validate Data"] --> n7["08 · Review QA/QC"]
    end
    subgraph R2["Steps 09–12"]
        direction LR
        n8["09 · Select Environmental Standard"] --> n9["10 · Calculate HPI / HEI / CF / PLI / EF / Igeo"] --> n10["11 · Run Statistical Analysis"] --> n11["12 · Visualize GIS Results"]
    end
    subgraph R3["Steps 13–16"]
        direction LR
        n12["13 · Analyze Temporal Trends"] --> n13["14 · Review AI/ML Insights"] --> n14["15 · Review / Approve"] --> n15["16 · Generate Scientific Report"]
    end
    R0 --> R1
    R1 --> R2
    R2 --> R3
    class n0 accent
    class n1,n2,n3,n4,n5,n6,n7,n8,n9,n10,n11,n12,n13,n14 box
    class n15 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Example Analysis Lifecycle

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0[" "]
        direction LR
        n0["Dataset"] --> n1["Version 1"] --> n2["Validation"] --> n3["QA/QC"] --> n4["Analysis"]
    end
    subgraph R1[" "]
        direction LR
        n5["Result"] --> n6["Research Review"] --> n7["Analysis Version 2"] --> n8["Comparison"] --> n9["Approved Result"]
    end
    R0 --> R1
    style R0 fill:none,stroke:none
    style R1 fill:none,stroke:none
    class n0 accent
    class n1,n2,n3,n4,n5,n6,n7,n8 box
    class n9 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Data Reproducibility Model

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%

flowchart LR
    D1["Dataset Version"] --> OUT
    D2["Methodology Version"] --> OUT
    D3["Formula Version"] --> OUT
    D4["Reference Values"] --> OUT
    D5["Parameters"] --> OUT
    D6["Software Version"] --> OUT
    D7["User"] --> OUT
    D8["Timestamp"] --> OUT
    OUT["Reproducible Analysis"]
    class D1,D2,D3,D4,D5,D6,D7,D8 box
    class OUT accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

---

# Project Status

<div align="center">

| | |
| --- | --- |
| Project type | Environmental research platform |
| Domain | Heavy-metal pollution, environmental data science, GIS, laboratory management |
| Architecture | React SPA + Laravel REST API + Python analytics microservice (planned) |
| Completed | STEP 01 to STEP 17 (see [Current Progress](#current-progress)) |
| Next | STEP 18 |
| Development | Active |

</div>

---

# Future Expansion

Potential future capabilities:

```text
IoT Environmental Sensors
Real-Time Monitoring
Satellite Data
Remote Sensing
Drone Data
Advanced Spatial Modeling
Automated Literature Analysis
Research Recommendation Engine
Digital Laboratory Integration
Native Mobile Applications
Advanced Environmental Risk Modeling
Open Research Data Portal
```

---

# Vision

MetalIndex aims to provide a complete digital environment for transforming environmental measurements into **transparent, reproducible, spatially aware, statistically supported scientific intelligence**.

```mermaid
%%{init: {'theme':'base','themeVariables':{'primaryColor':'#013847','primaryTextColor':'#ffffff','primaryBorderColor':'#8fd05f','lineColor':'#4c9a3f','secondaryColor':'#0a2c39','tertiaryColor':'#eef6e6','clusterBkg':'#eef6e6','clusterBorder':'#4c9a3f','titleColor':'#0f3445','edgeLabelBackground':'#fefdf3','fontFamily':'Trebuchet MS, Verdana, sans-serif','fontSize':'15px'}}}%%
flowchart TB
    subgraph R0[" "]
        direction LR
        n0["Measure"] --> n1["Validate"] --> n2["Analyze"] --> n3["Map"]
    end
    subgraph R1[" "]
        direction LR
        n4["Interpret"] --> n5["Review"] --> n6["Report"]
    end
    R0 --> R1
    style R0 fill:none,stroke:none
    style R1 fill:none,stroke:none
    class n0 accent
    class n1,n2,n3,n4,n5 box
    class n6 accent
    classDef box fill:#013847,stroke:#8fd05f,stroke-width:1.5px,color:#ffffff
    classDef accent fill:#4a862c,stroke:#cfe8b8,stroke-width:1.5px,color:#ffffff
    classDef warm fill:#b8471d,stroke:#f6c3a8,stroke-width:1.5px,color:#ffffff
```

### The Goal

> **Measure Pollution. Analyze Data. Map Impact. Build Scientific Intelligence.**

---

# Map Data

The maps use open data and free online services. Their credits open with the
ⓘ button on each map; the licences require them, so keep that button. The layers of the project and organization maps, their import and their limits are in [MAPS.md](MAPS.md).

| Data | Source | Licence |
|---|---|---|
| Street map, rivers, place search | [OpenStreetMap](https://www.openstreetmap.org/copyright) (tiles, Nominatim) | ODbL |
| Terrain | [OpenTopoMap](https://opentopomap.org) | CC-BY-SA |
| Satellite images | Esri World Imagery | Esri terms of use |
| Latest satellite photos | [NASA GIBS](https://www.earthdata.nasa.gov/engage/open-data-services-software/earthdata-developer-portal/gibs-api), HLS from Landsat and Copernicus Sentinel-2 | Free and open; credit is shown |
| Division and district borders | [geoBoundaries](https://www.geoboundaries.org), BBS, OCHA | CC BY 3.0 IGO |
| Boundaries of the project maps | [OCHA and BBS on HDX](https://data.humdata.org/dataset/cod-ab-bgd) | CC BY 3.0 IGO |
| Water, roads, railways, industry, farmland, land use, places | [Geofabrik extract of OpenStreetMap](https://download.geofabrik.de/asia/bangladesh.html) | ODbL 1.0 |
| Land cover 2021 | [ESA WorldCover](https://esa-worldcover.org/) | CC BY 4.0 |
| River network with flow, catchments | [HydroSHEDS](https://www.hydrosheds.org/) (HydroRIVERS, HydroBASINS) | HydroSHEDS License Agreement; terms and notice in [MAPS.md](MAPS.md#2-data-sources) |
| List of divisions, districts and upazilas (2020) | [geoBoundaries BGD ADM3](https://data.humdata.org/dataset/administrative-boundaries-of-bangladesh-as-of-2015), BBS, OCHA ROAP | CC BY 3.0 IGO |

Borders and rivers are stored in `frontend/src/data/geo/` and simplified for display, so they are not
exact enough for legal or survey work. Rivers that have no name in OpenStreetMap, such as the
Shitalakshya, are missing from the river layer. The free tile and search servers are meant for light
use: a busy production site needs its own map provider.

# License

MetalIndex is released under the [MIT License](LICENSE). Copyright (c) 2026 Sakin542.

The example photos in `frontend/src/assets/site-types/` are not covered by it. They keep their own Creative
Commons licenses; authors, licenses and sources are in `credits.json` there and on the page `/photo-credits`.
The photos were resized and their metadata was removed.

---

# Acknowledgements

MetalIndex builds upon the broader open-source ecosystem for:

```text
React
Vite
Tailwind CSS
Laravel
Laravel Sanctum
MySQL
phpMyAdmin
Mailpit
Redis
Python
Pandas
NumPy
SciPy
Scikit-learn
FastAPI
Leaflet
MapLibre
Docker
GitHub Actions
```

---

<div align="center">

<img src="docs/images/logo-mark.svg" width="72" alt="MetalIndex logo"/>

<img src="https://capsule-render.vercel.app/api?type=waving&color=0:19A7D6,50:4A862C,100:013847&height=140&section=footer&animation=twinkling" width="100%"/>

<br>

<img src="https://readme-typing-svg.demolab.com?font=Orbitron&weight=800&size=32&duration=2200&pause=900&color=4C9A3F&center=true&vCenter=true&width=850&height=65&lines=METALINDEX;MEASURE+POLLUTION.;ANALYZE+DATA.;MAP+IMPACT.;BUILD+SCIENTIFIC+INTELLIGENCE." alt="Animated MetalIndex Footer" />

<br>

<img src="https://readme-typing-svg.demolab.com?font=Fira+Code&weight=500&size=16&duration=3000&pause=800&color=19A7D6&center=true&vCenter=true&width=900&height=40&lines=Heavy+Metal+Monitoring+%E2%80%A2+Pollution+Indices+%E2%80%A2+GIS;Statistics+%E2%80%A2+AI%2FML+%E2%80%A2+QA%2FQC+%E2%80%A2+Scientific+Reporting;Environmental+Data+%E2%86%92+Scientific+Intelligence" alt="Animated MetalIndex Features" />

<br><br>

`One Platform` · `One Dataset` · `One Transparent Analytical Workflow`

<br><br>

**Environmental Data → Scientific Intelligence**

</div>
