<div align="center">

# METALINDEX

### Heavy Metal Pollution Analysis & Environmental Intelligence Platform

**Measure Pollution. Analyze Data. Map Impact.**

A full-stack environmental research platform for **heavy-metal monitoring, laboratory data management, pollution indices, GIS analysis, statistics, AI/ML, QA/QC, and scientific reporting.**

<br>

![React](https://img.shields.io/badge/Frontend-React-61DAFB?style=for-the-badge\&logo=react\&logoColor=black)
![Laravel](https://img.shields.io/badge/Backend-Laravel-FF2D20?style=for-the-badge\&logo=laravel\&logoColor=white)
![MySQL](https://img.shields.io/badge/Database-MySQL-4479A1?style=for-the-badge\&logo=mysql\&logoColor=white)
![Python](https://img.shields.io/badge/Analytics-Python-3776AB?style=for-the-badge\&logo=python\&logoColor=white)

![Redis](https://img.shields.io/badge/Cache-Redis-DC382D?style=for-the-badge\&logo=redis\&logoColor=white)
![GIS](https://img.shields.io/badge/GIS-Leaflet-199900?style=for-the-badge\&logo=leaflet\&logoColor=white)
![Docker](https://img.shields.io/badge/DevOps-Docker-2496ED?style=for-the-badge\&logo=docker\&logoColor=white)
![GitHub Actions](https://img.shields.io/badge/CI/CD-GitHub_Actions-2088FF?style=for-the-badge\&logo=githubactions\&logoColor=white)

</div>

---

# Table of Contents

* [About MetalIndex](#about-metalindex)
* [Why MetalIndex](#why-metalindex)
* [Problem Statement](#problem-statement)
* [Objectives](#objectives)
* [Platform Highlights](#platform-highlights)
* [Key Features](#key-features)
* [Heavy Metals](#heavy-metals)
* [Pollution Indices](#pollution-indices)
* [Calculation Engine](#calculation-engine)
* [Laboratory Management](#laboratory-management)
* [QA/QC](#qaqc)
* [Sampling and Field Data](#sampling-and-field-data)
* [GIS and Spatial Intelligence](#gis-and-spatial-intelligence)
* [Statistical Analysis](#statistical-analysis)
* [Temporal Analysis](#temporal-analysis)
* [AI and Machine Learning](#ai-and-machine-learning)
* [Environmental Risk Assessment](#environmental-risk-assessment)
* [Dashboards](#dashboards)
* [Research Collaboration](#research-collaboration)
* [Scientific Reproducibility](#scientific-reproducibility)
* [Reports and Exports](#reports-and-exports)
* [Alerts and Notifications](#alerts-and-notifications)
* [User Roles](#user-roles)
* [Technology Stack](#technology-stack)
* [System Architecture](#system-architecture)
* [Project Structure](#project-structure)
* [Core Modules](#core-modules)
* [Database Design](#database-design)
* [API Architecture](#api-architecture)
* [Installation](#installation)
* [Environment Configuration](#environment-configuration)
* [Running the Project](#running-the-project)
* [Testing](#testing)
* [Calculation Verification](#calculation-verification)
* [Security](#security)
* [Performance and Scalability](#performance-and-scalability)
* [CI/CD](#cicd)
* [Docker](#docker)
* [Monitoring](#monitoring)
* [Deployment](#deployment)
* [Documentation](#documentation)
* [Future Roadmap](#future-roadmap)
* [Contributing](#contributing)
* [Git Branch Strategy](#git-branch-strategy)
* [Commit Convention](#commit-convention)
* [License](#license)
* [Project Status](#project-status)
* [Vision](#vision)

---

# About MetalIndex

**MetalIndex** is a research-oriented environmental intelligence platform designed to manage the complete lifecycle of heavy-metal pollution data.

From **field sampling** to **laboratory analysis**, from **raw measurements** to **pollution indices**, and from **GIS visualization** to **scientific reporting**, MetalIndex brings the complete workflow into one integrated platform.

```text
┌───────────────────────────────────────────────────────────┐
│                        METALINDEX                          │
├───────────────────────────────────────────────────────────┤
│                                                           │
│  FIELD DATA                                               │
│      │                                                    │
│      ▼                                                    │
│  SAMPLE MANAGEMENT                                        │
│      │                                                    │
│      ▼                                                    │
│  LABORATORY ANALYSIS                                      │
│      │                                                    │
│      ▼                                                    │
│  QA/QC VALIDATION                                         │
│      │                                                    │
│      ▼                                                    │
│  DATA STANDARDIZATION                                     │
│      │                                                    │
│      ├──────────────┐                                     │
│      ▼              ▼                                     │
│  POLLUTION        STATISTICS                              │
│  INDICES              │                                   │
│      │                ▼                                   │
│      └──────────► GIS / SPATIAL ANALYSIS                 │
│                       │                                   │
│                       ▼                                   │
│                  AI / ML ANALYSIS                         │
│                       │                                   │
│                       ▼                                   │
│                 SCIENTIFIC REPORTS                        │
│                                                           │
└───────────────────────────────────────────────────────────┘
```

---

# Why MetalIndex?

Environmental pollution research often involves multiple disconnected tools:

```text
Field Notes
    +
Excel Sheets
    +
Laboratory Software
    +
Statistical Software
    +
GIS Software
    +
Manual Calculations
    +
Report Documents
```

MetalIndex brings these workflows together:

```text
Field
  ↓
Laboratory
  ↓
QA/QC
  ↓
Data
  ↓
Indices
  ↓
Statistics
  ↓
GIS
  ↓
AI
  ↓
Reports
```

### Core Principles

| Principle     | Description                                         |
| ------------- | --------------------------------------------------- |
| Scientific    | Designed around environmental research workflows    |
| Transparent   | Calculation inputs and methodology remain traceable |
| Reproducible  | Dataset and methodology versions are preserved      |
| Modular       | Each subsystem can evolve independently             |
| Scalable      | Designed for large environmental datasets           |
| Visual        | Pollution patterns are easier to explore            |
| Collaborative | Supports teams, reviewers, and organizations        |

---

# Problem Statement

Heavy-metal pollution studies can generate significant amounts of field, laboratory, geographic, and statistical information.

Common challenges include:

* Manual data entry
* Spreadsheet dependency
* Inconsistent measurement units
* Missing metadata
* Duplicate records
* Difficult sample tracking
* QA/QC management challenges
* Manual pollution-index calculations
* Formula inconsistencies
* Difficult threshold management
* Limited GIS integration
* Difficult temporal comparison
* Fragmented datasets
* Limited reproducibility
* Time-consuming report preparation

MetalIndex provides a unified environment for managing these workflows.

---

# Objectives

MetalIndex aims to:

* Digitize environmental sampling.
* Manage laboratory measurements.
* Track environmental samples.
* Automate pollution-index calculations.
* Standardize units and measurements.
* Maintain QA/QC records.
* Provide transparent calculations.
* Support statistical analysis.
* Provide GIS-based pollution visualization.
* Analyze temporal trends.
* Detect anomalies.
* Provide AI-assisted environmental analysis.
* Support environmental risk assessment.
* Generate scientific reports.
* Improve research collaboration.
* Preserve reproducibility.

---

# Platform Highlights

<div align="center">

| Module        | Capability                                           |
| ------------- | ---------------------------------------------------- |
| Sampling      | Field sites, samples, GPS, metadata                  |
| Laboratory    | Methods, analysts, instruments, measurements         |
| QA/QC         | Blanks, duplicates, recovery, calibration            |
| Pollution     | HPI, HEI, CF, PLI, EF, Igeo and more                 |
| Statistics    | Correlation, regression, PCA, clustering             |
| GIS           | Maps, heatmaps, hotspots, spatial analysis           |
| AI/ML         | Anomaly detection, forecasting, intelligent analysis |
| Reports       | Scientific reports, tables, charts, maps             |
| Collaboration | Teams, reviews, notes, versioning                    |
| Security      | RBAC, audit logs, validation, access control         |

</div>

---

# Key Features

## Authentication

* Registration
* Login
* Logout
* Password reset
* Email verification
* Protected routes
* Session management
* Role-based access
* User profiles

## Research Projects

* Project creation
* Research objectives
* Study-area definition
* Research teams
* Sampling periods
* Dataset management
* Analysis management
* Report management
* Project status

## Sample Management

* Sample registration
* Sample IDs
* Sample types
* Collection date/time
* Sampling depth
* Preservation information
* Sample status
* Laboratory status
* QR/barcode tracking

## Data Import

Supported formats:

```text
CSV
Excel
JSON
```

Features:

* Column mapping
* Preview
* Validation
* Duplicate detection
* Error reporting
* Import history
* Rollback
* Dataset versioning

---

# Sampling and Field Data

MetalIndex can manage:

### Sampling Sites

* Site ID
* Site name
* Latitude
* Longitude
* Elevation
* Land-use type
* Site description
* Nearby industries
* Nearby roads
* Nearby rivers
* Nearby agricultural areas
* Site photographs
* Field observations

### Sampling Plans

* Random sampling
* Systematic sampling
* Stratified sampling
* Grid sampling
* Transects
* Sampling schedules
* Sampling density
* Target sample count

### Field Collection

```text
Sampling Plan
      ↓
Sampling Site
      ↓
Sample Collection
      ↓
GPS Capture
      ↓
Photo / Notes
      ↓
Sample Registration
      ↓
Chain of Custody
```

---

# Heavy Metals

MetalIndex supports commonly analyzed metals and elements including:

| Element    | Symbol |
| ---------- | ------ |
| Lead       | Pb     |
| Cadmium    | Cd     |
| Chromium   | Cr     |
| Arsenic    | As     |
| Mercury    | Hg     |
| Nickel     | Ni     |
| Copper     | Cu     |
| Zinc       | Zn     |
| Iron       | Fe     |
| Manganese  | Mn     |
| Cobalt     | Co     |
| Molybdenum | Mo     |

The system can also support custom elements and additional environmental parameters.

---

# Pollution Indices

MetalIndex can provide a configurable pollution-index engine.

### Supported Indices

| Index  | Name                         |
| ------ | ---------------------------- |
| HPI    | Heavy Metal Pollution Index  |
| HEI    | Heavy Metal Evaluation Index |
| CF     | Contamination Factor         |
| DC     | Degree of Contamination      |
| PLI    | Pollution Load Index         |
| EF     | Enrichment Factor            |
| Igeo   | Geo-accumulation Index       |
| NPI    | Nemerow Pollution Index      |
| Custom | Configurable Research Index  |

Methodology-specific formulas, reference values, weights, and thresholds should be stored with the calculation configuration.

---

# Calculation Engine

The calculation engine is one of the core components of MetalIndex.

```text
┌─────────────────────┐
│ Raw Measurements    │
└──────────┬──────────┘
           ↓
┌─────────────────────┐
│ Unit Standardization│
└──────────┬──────────┘
           ↓
┌─────────────────────┐
│ Reference Values    │
└──────────┬──────────┘
           ↓
┌─────────────────────┐
│ Formula + Parameters│
└──────────┬──────────┘
           ↓
┌─────────────────────┐
│ Index Calculation   │
└──────────┬──────────┘
           ↓
┌─────────────────────┐
│ Classification      │
└──────────┬──────────┘
           ↓
┌─────────────────────┐
│ Visualization       │
└─────────────────────┘
```

---

# Calculation Transparency

Every calculation should be traceable.

```text
Final Result
     │
     ├── Input Measurements
     ├── Reference Values
     ├── Background Values
     ├── Weights
     ├── Formula
     ├── Parameters
     ├── Thresholds
     ├── Methodology Version
     ├── Dataset Version
     ├── User
     └── Timestamp
```

This provides an auditable calculation history.

---

# Scientific Methodology Versioning

Different studies may use different:

* Reference values
* Background values
* Weights
* Thresholds
* Normalization methods
* Formula variants
* Classification systems

MetalIndex therefore stores methodology configuration with each analysis.

```text
Methodology
     ↓
Version
     ↓
Formula
     ↓
Parameters
     ↓
Reference Source
     ↓
Calculation
```

---

# Pollution Classification

Classification thresholds can be configured according to the selected methodology.

```text
Calculated Index
       ↓
Threshold Evaluation
       ↓
Pollution Category
       ↓
Map / Chart
       ↓
Alert
```

Classification rules should remain linked to their methodology and source.

---

# Exceedance Analysis

Compare measured concentrations against selected reference values.

Calculate:

* Exceedance amount
* Exceedance percentage
* Number of exceedances
* Exceedance frequency
* Metal-level exceedance
* Site-level exceedance
* Period-level exceedance

```text
Measured Value
      +
Reference Value
      ↓
Comparison Engine
      ↓
Exceedance Result
      ↓
Visualization
```

---

# Laboratory Management

## Laboratory Profiles

Store:

* Laboratory name
* Address
* Contact details
* Accreditation information
* Available analytical methods
* Instruments
* Analysts
* Laboratory status

## Analysts

* Analyst profiles
* Qualifications
* Assigned methods
* Analysis history
* Laboratory role

## Instruments

* Instrument name
* Type
* Manufacturer
* Model
* Serial number
* Calibration status
* Maintenance history

---

# Analytical Methods

Each method can include:

* Method name
* Method code
* Version
* Instrument
* Sample preparation
* Digestion method
* Detection technique
* LOD
* LOQ
* Units
* Reference publication
* Standard method

---

# QA/QC

Quality assurance and quality control are essential components of environmental laboratory workflows.

## QA/QC Records

Support:

* Field blanks
* Laboratory blanks
* Duplicates
* Replicates
* Certified reference materials
* Recovery
* Precision
* Accuracy
* Calibration
* Instrument checks

## QC Workflow

```text
Laboratory Result
       ↓
QC Validation
       ↓
┌──────┴──────┐
↓             ↓
PASS          FAIL
↓             ↓
Approved      Review
```

## Quality Flags

Possible flags:

```text
VALID
WARNING
REVIEW
FAILED
BELOW_LOD
BELOW_LOQ
MISSING
```

---

# Detection Limit Management

MetalIndex can preserve censored laboratory observations:

```text
<LOD
<LOQ
Detected
Not Detected
```

Researchers can select an appropriate treatment strategy for statistical analysis while preserving the original laboratory information.

---

# Unit Standardization

Supported units can include:

```text
mg/L
µg/L
mg/kg
µg/kg
```

The system preserves both original and standardized measurements.

```text
Original Value
      ↓
Original Unit
      ↓
Conversion
      ↓
Standardized Value
      ↓
Standardized Unit
```

---

# Environmental Standards Database

MetalIndex can maintain versioned environmental reference data.

Examples include:

* Water standards
* Soil standards
* Sediment standards
* Groundwater standards
* Background concentrations
* National standards
* International references
* Custom project references

Each standard can store:

* Metal
* Sample type
* Value
* Unit
* Source
* Version
* Effective date
* Reference document

---

# GIS and Spatial Intelligence

MetalIndex transforms environmental measurements into geographic intelligence.

### GIS Features

* Sampling-site maps
* Pollution maps
* Metal concentration maps
* Index maps
* Heatmaps
* Hotspots
* Administrative boundaries
* Rivers
* Lakes
* Roads
* Industrial areas
* Agricultural areas
* Custom GIS layers

---

# Spatial Analysis

## Pollution Heatmaps

Visualize concentration or pollution-index intensity across sampling areas.

## Hotspot Detection

Identify locations with elevated measurements or index values using configurable analytical methods.

## Spatial Interpolation

Support configurable interpolation methods where appropriate for the dataset and research design.

## Buffer Analysis

Analyze relationships around:

* Industrial areas
* Roads
* Rivers
* Agricultural land
* Settlements

## Spatial Comparison

Compare:

```text
Site vs Site
Zone vs Zone
Season vs Season
Year vs Year
Metal vs Metal
Index vs Index
```

---

# Statistical Analysis

## Descriptive Statistics

Calculate:

* Minimum
* Maximum
* Mean
* Median
* Standard deviation
* Variance
* Coefficient of variation
* Percentiles
* Quartiles
* Skewness
* Kurtosis

---

# Advanced Statistics

MetalIndex can integrate Python-based analytical services for:

* Pearson correlation
* Spearman correlation
* Regression
* PCA
* Factor analysis
* Cluster analysis
* Multivariate analysis
* Similarity analysis

---

# Correlation Analysis

Analyze relationships between heavy metals.

Example:

```text
Pb ─────────────┐
                │
Cd ─────────────┤
                ├── Correlation Matrix
Cr ─────────────┤
                │
Zn ─────────────┘
```

Outputs can include:

* Correlation matrix
* Scatter plots
* Heatmaps
* Significant relationships

Statistical relationships should be interpreted within the study design and supporting evidence.

---

# Temporal Analysis

Analyze pollution over:

* Daily periods
* Weekly periods
* Monthly periods
* Seasonal periods
* Yearly periods
* Long-term monitoring periods

### Temporal Workflow

```text
Historical Data
      ↓
Data Cleaning
      ↓
Time-Series Analysis
      ↓
Trend Detection
      ↓
Seasonal Analysis
      ↓
Forecasting
      ↓
Visualization
```

---

# Trend Analysis

Identify:

* Increasing patterns
* Decreasing patterns
* Stable periods
* Seasonal variation
* Abrupt changes
* Potential anomalies

Observed data and model-generated forecasts are kept distinct.

---

# Forecasting

Optional forecasting services can support:

* Time-series forecasting
* Seasonal forecasting
* Site-level forecasting
* Metal-level forecasting
* Confidence intervals

```text
Historical Measurements
          ↓
Feature Preparation
          ↓
Forecast Model
          ↓
Predicted Values
          ↓
Confidence Interval
          ↓
Forecast Visualization
```

---

# AI and Machine Learning

MetalIndex can integrate AI/ML capabilities for:

* Dataset summarization
* Anomaly detection
* Trend detection
* Forecasting
* Site clustering
* Pattern analysis
* Natural-language data queries
* Chart recommendations
* Research assistance

---

# AI Analysis Assistant

Researchers can ask questions such as:

```text
Which sites have the highest Pb concentration?

Which metals show strong correlations?

Which measurements exceed the selected reference values?

What seasonal pattern appears in this dataset?

Which sites have unusual measurements?

What changed between two sampling periods?
```

The assistant can return analysis based on the selected dataset and methodology.

---

# Anomaly Detection

Potential anomalies can be detected using configurable statistical or machine-learning methods.

Possible outputs:

* Anomaly score
* Flag
* Related measurements
* Detection method
* Review status
* Explanation

```text
Measurement
     ↓
Anomaly Model
     ↓
Anomaly Score
     ↓
Researcher Review
```

---

# Environmental Risk Assessment

MetalIndex can support configurable environmental risk and exposure calculations.

Potential inputs:

* Concentration
* Reference values
* Sample type
* Exposure assumptions
* Environmental pathway
* Population assumptions
* Selected methodology

Every assessment should preserve the assumptions and methodology used.

---

# Scenario and Sensitivity Analysis

Researchers can examine how results change when parameters change.

```text
Parameter
    ↓
Modify Value
    ↓
Recalculate
    ↓
Compare
    ↓
Sensitivity Result
```

Potential variables:

* Reference values
* Background values
* Weights
* Thresholds
* Exposure assumptions
* Methodology parameters

---

# Dashboards

## Research Dashboard

```text
┌────────────────┬────────────────┬────────────────┐
│ Projects       │ Sampling Sites │ Samples        │
│      24        │      156       │      1,284     │
├────────────────┼────────────────┼────────────────┤
│ Measurements   │ Metals         │ Exceedances    │
│     8,420      │       12       │       342      │
└────────────────┴────────────────┴────────────────┘
```

Dashboard components can include:

* KPI cards
* Pollution charts
* Sampling maps
* Trend charts
* QA/QC status
* Exceedance statistics
* Recent activity

---

# Custom Dashboard Builder

Users can configure:

* KPI widgets
* Charts
* Tables
* Maps
* Filters
* Date ranges
* Metals
* Sampling sites
* Pollution indices

---

# Data Visualization

Supported visualizations include:

* Bar charts
* Line charts
* Scatter plots
* Histograms
* Box plots
* Heatmaps
* Radar charts
* Correlation matrices
* GIS maps
* Trend graphs
* Comparison charts

---

# Research Collaboration

Researchers can collaborate through:

* Project invitations
* Team management
* Comments
* Tasks
* Shared datasets
* Research notes
* Reports
* Reviews
* Activity history

---

# Research Notebook

Researchers can maintain:

* Field observations
* Laboratory notes
* Hypotheses
* Analysis notes
* Findings
* Attachments
* Research timeline

---

# Review and Approval

```text
Draft
  ↓
Submitted
  ↓
Under Review
  ↓
Revision Required
  ↓
Resubmitted
  ↓
Approved
```

This workflow can be applied to datasets, analyses, and reports.

---

# Scientific Reproducibility

MetalIndex preserves the context required to reproduce an analysis.

```text
┌───────────────────────────┐
│ Dataset Version           │
├───────────────────────────┤
│ Methodology Version       │
├───────────────────────────┤
│ Formula                   │
├───────────────────────────┤
│ Parameters                │
├───────────────────────────┤
│ Reference Values          │
├───────────────────────────┤
│ Software Version          │
├───────────────────────────┤
│ User + Timestamp          │
└───────────────────────────┘
```

---

# Dataset Versioning

Features:

* Dataset versions
* Change history
* Dataset locking
* Dataset duplication
* Archive
* Restore
* Metadata
* Data dictionary

---

# Scientific Citation Manager

Store:

* Paper title
* Authors
* DOI
* Journal
* Year
* Publisher
* Reference URL
* Methodology references
* Standards references

---

# Reports and Exports

## Automated Reports

Reports can include:

* Executive summary
* Study area
* Research objectives
* Sampling methodology
* Laboratory methodology
* QA/QC
* Concentration results
* Environmental standards
* Pollution indices
* Statistical analysis
* GIS analysis
* Temporal analysis
* Findings
* Conclusions
* References
* Appendices

---

# Report Builder

Users can select:

```text
Metrics
    +
Date Range
    +
Sampling Sites
    +
Metals
    +
Indices
    +
Charts
    +
Tables
    +
Maps
```

Output:

```text
Scientific Report
```

---

# Export Formats

Support:

* PDF
* Excel
* CSV
* JSON
* GIS data
* Charts
* Tables

---

# Publication-Ready Outputs

Generate:

* Statistical tables
* Pollution-index tables
* Correlation matrices
* High-resolution charts
* GIS maps
* Dataset summaries
* Bibliographies
* Methodology summaries

---

# Alerts and Notifications

Possible alerts:

* Concentration exceedance
* Pollution-index threshold
* QA/QC failure
* Abnormal trend
* Data-quality issue
* New laboratory result
* Dataset approval
* Report review request

Notification channels:

* In-app
* Email
* Optional external integrations

---

# User Roles

| Role               | Responsibilities                      |
| ------------------ | ------------------------------------- |
| Administrator      | System and user management            |
| Researcher         | Projects, sampling, analysis, reports |
| Laboratory Analyst | Laboratory measurements and QA/QC     |
| Project Manager    | Project coordination and monitoring   |
| Reviewer           | Dataset and analysis review           |
| Viewer             | Read-only access                      |

---

# Technology Stack

## Frontend

| Technology          | Purpose            |
| ------------------- | ------------------ |
| React               | UI                 |
| Vite                | Build tooling      |
| Tailwind CSS        | Styling            |
| React Router        | Routing            |
| Axios               | API communication  |
| Recharts / Chart.js | Data visualization |
| Leaflet / MapLibre  | GIS                |

## Backend

| Technology      | Purpose                   |
| --------------- | ------------------------- |
| Laravel         | Backend framework         |
| PHP             | Backend language          |
| Laravel Sanctum | Authentication            |
| REST API        | Application communication |
| Laravel Queue   | Background processing     |
| Laravel Horizon | Queue monitoring          |

## Data and Analytics

| Technology   | Purpose              |
| ------------ | -------------------- |
| MySQL        | Primary database     |
| Redis        | Cache and queue      |
| Python       | Scientific analysis  |
| Pandas       | Data processing      |
| NumPy        | Numerical computing  |
| SciPy        | Scientific computing |
| Statsmodels  | Statistical modeling |
| Scikit-learn | Machine learning     |

## DevOps

| Technology     | Purpose             |
| -------------- | ------------------- |
| Git            | Version control     |
| GitHub         | Repository          |
| GitHub Actions | CI/CD               |
| Docker         | Containerization    |
| Docker Compose | Local orchestration |
| Nginx          | Web server          |

---

# System Architecture

```text
                         ┌──────────────────────┐
                         │      METALINDEX      │
                         └──────────┬───────────┘
                                    │
             ┌──────────────────────┼──────────────────────┐
             │                      │                      │
             ▼                      ▼                      ▼
      ┌─────────────┐       ┌─────────────┐       ┌─────────────┐
      │ Researchers │       │ Laboratories│       │    Admin    │
      └──────┬──────┘       └──────┬──────┘       └──────┬──────┘
             │                     │                     │
             └─────────────────────┼─────────────────────┘
                                   ▼
                         ┌──────────────────┐
                         │   Laravel API    │
                         └────────┬─────────┘
                                  │
             ┌────────────────────┼────────────────────┐
             │                    │                    │
             ▼                    ▼                    ▼
      ┌─────────────┐      ┌─────────────┐      ┌─────────────┐
      │    MySQL    │      │    Redis    │      │  ML / API   │
      └─────────────┘      └──────┬──────┘      └──────┬──────┘
                                  │                    │
                                  ▼                    ▼
                           Queue / Horizon      Python Analytics
                                                       │
                           ┌───────────────────────────┤
                           │                           │
                           ▼                           ▼
                    ┌─────────────┐            ┌─────────────┐
                    │     GIS     │            │ Statistics  │
                    └──────┬──────┘            └──────┬──────┘
                           │                           │
                           └────────────┬──────────────┘
                                        ▼
                                ┌──────────────┐
                                │   React UI   │
                                └──────┬───────┘
                                       ▼
                                ┌──────────────┐
                                │  Dashboards  │
                                └──────────────┘
```

---

# Project Structure

```text
metalindex/
│
├── frontend/
│   ├── src/
│   │   ├── components/
│   │   ├── pages/
│   │   ├── layouts/
│   │   ├── routes/
│   │   ├── services/
│   │   ├── hooks/
│   │   ├── context/
│   │   ├── api/
│   │   ├── utils/
│   │   └── assets/
│   ├── public/
│   ├── package.json
│   └── vite.config.js
│
├── backend/
│   ├── app/
│   │   ├── Models/
│   │   ├── Http/
│   │   ├── Services/
│   │   ├── Repositories/
│   │   ├── Jobs/
│   │   ├── Notifications/
│   │   ├── Policies/
│   │   └── Rules/
│   ├── database/
│   │   ├── migrations/
│   │   ├── seeders/
│   │   └── factories/
│   ├── routes/
│   │   └── api.php
│   ├── config/
│   ├── storage/
│   └── tests/
│
├── analysis-service/
│   ├── app/
│   ├── models/
│   ├── services/
│   ├── analysis/
│   ├── notebooks/
│   ├── requirements.txt
│   └── main.py
│
├── docs/
│   ├── architecture/
│   ├── api/
│   ├── formulas/
│   ├── database/
│   ├── deployment/
│   └── user-guide/
│
├── tests/
│   ├── frontend/
│   ├── backend/
│   ├── formulas/
│   ├── statistics/
│   └── gis/
│
├── docker/
│
├── .github/
│   └── workflows/
│
├── docker-compose.yml
├── .gitignore
├── LICENSE
└── README.md
```

---

# Core Modules

```text
Authentication
User Management
Organization Management
Research Projects
Sampling Sites
Sampling Plans
Sample Management
Chain of Custody
Laboratory Management
Analytical Methods
Heavy Metals
Measurements
Standards Database
QA/QC
Pollution Indices
Exceedance Analysis
Statistical Analysis
Temporal Analysis
GIS
Spatial Analysis
AI / ML
Risk Assessment
Scenario Analysis
Dashboards
Alerts
Reports
Research Notebook
Citation Management
Dataset Management
Version Control
Audit Logs
Notifications
Administration
```

---

# Database Design

Major entities include:

```text
users
roles
permissions
organizations
departments
projects
project_members

sampling_sites
sampling_plans
samples
sample_types
chain_of_custody

laboratories
analysts
instruments
instrument_calibrations
analytical_methods

heavy_metals
measurements
measurement_quality_flags

standards
standard_versions

pollution_indices
index_formulas
index_calculations
index_results
classification_thresholds
exceedance_results

statistical_analyses
statistical_results
temporal_analyses

gis_layers
gis_features
spatial_analyses

alerts
notifications

datasets
dataset_versions
data_dictionary

research_notes
citations

reports
report_templates

files
analysis_versions
audit_logs
```

---

# API Architecture

API versioning:

```text
/api/v1
/api/v2
```

## Authentication

```text
POST   /api/v1/auth/register
POST   /api/v1/auth/login
POST   /api/v1/auth/logout
GET    /api/v1/auth/me
POST   /api/v1/auth/forgot-password
POST   /api/v1/auth/reset-password
```

## Projects

```text
GET    /api/v1/projects
POST   /api/v1/projects
GET    /api/v1/projects/{id}
PUT    /api/v1/projects/{id}
DELETE /api/v1/projects/{id}
```

## Samples

```text
GET    /api/v1/samples
POST   /api/v1/samples
GET    /api/v1/samples/{id}
PUT    /api/v1/samples/{id}
```

## Measurements

```text
GET    /api/v1/measurements
POST   /api/v1/measurements
GET    /api/v1/measurements/{id}
PUT    /api/v1/measurements/{id}
```

## Pollution Indices

```text
GET    /api/v1/indices
POST   /api/v1/indices/calculate
POST   /api/v1/indices/recalculate
GET    /api/v1/indices/results
GET    /api/v1/indices/results/{id}
```

## Statistics

```text
POST   /api/v1/statistics/descriptive
POST   /api/v1/statistics/correlation
POST   /api/v1/statistics/regression
POST   /api/v1/statistics/pca
POST   /api/v1/statistics/clustering
```

## GIS

```text
GET    /api/v1/gis/sites
GET    /api/v1/gis/layers
GET    /api/v1/gis/hotspots
GET    /api/v1/gis/heatmap
GET    /api/v1/gis/pollution-zones
```

## AI / ML

```text
POST   /api/v1/ml/analyze
POST   /api/v1/ml/detect-anomaly
POST   /api/v1/ml/forecast
POST   /api/v1/ml/suggest-charts
POST   /api/v1/ml/summarize-dataset
```

---

# Installation

## Clone Repository

```bash
git clone https://github.com/your-username/metalindex.git
cd metalindex
```

---

# Frontend Setup

```bash
cd frontend
npm install
npm run dev
```

---

# Backend Setup

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

---

# Python Analysis Service

```bash
cd analysis-service
python -m venv venv
```

### Windows

```bash
venv\Scripts\activate
```

### Linux / macOS

```bash
source venv/bin/activate
```

Install dependencies:

```bash
pip install -r requirements.txt
```

Start service:

```bash
uvicorn main:app --reload --port 8001
```

---

# Environment Configuration

## Frontend

```env
VITE_API_URL=http://localhost:8000/api/v1
```

## Laravel

```env
APP_NAME=MetalIndex
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=metalindex
DB_USERNAME=root
DB_PASSWORD=

CACHE_STORE=redis
QUEUE_CONNECTION=redis

REDIS_HOST=127.0.0.1
REDIS_PORT=6379

ML_SERVICE_URL=http://127.0.0.1:8001
```

Never commit production credentials, API keys, tokens, or secrets.

---

# Running the Project

Start Laravel:

```bash
php artisan serve
```

Start React:

```bash
npm run dev
```

Start Redis:

```bash
redis-server
```

Start Queue:

```bash
php artisan queue:work
```

Start Horizon:

```bash
php artisan horizon
```

Start Python service:

```bash
uvicorn main:app --reload --port 8001
```

---

# Testing

## Backend

```bash
php artisan test
```

## Frontend

```bash
npm test
```

## Python

```bash
pytest
```

Test areas:

* Authentication
* Authorization
* Projects
* Sampling
* Samples
* Laboratory
* Measurements
* QA/QC
* Data import
* Unit conversion
* Pollution indices
* Formula calculations
* Classification
* Statistics
* GIS
* Temporal analysis
* AI/ML
* Reports
* API
* Security
* Performance

---

# Calculation Verification

Scientific formulas require dedicated verification.

```text
Published Methodology
        ↓
Reference Dataset
        ↓
Independent Calculation
        ↓
MetalIndex Engine
        ↓
Result Comparison
        ↓
Automated Test
```

Verification should cover:

* Formula correctness
* Reference values
* Unit conversion
* Weight calculations
* Boundary conditions
* Missing values
* Detection limits
* Classification thresholds
* Regression tests

---

# Security

MetalIndex should implement:

* Laravel Sanctum
* Role-based authorization
* Permission checks
* Password hashing
* Input validation
* SQL injection protection
* XSS protection
* CSRF protection
* Rate limiting
* Secure file uploads
* File validation
* Audit logging
* HTTPS
* Environment-variable protection

---

# Performance and Scalability

Performance strategies include:

* Redis caching
* Database indexing
* Pagination
* Lazy loading
* Queue processing
* Batch analysis
* Laravel Horizon
* GIS query optimization
* Image compression
* API optimization
* Background ML processing
* Analysis-service separation

---

# CI/CD

```text
                 Git Push
                    │
                    ▼
          ┌──────────────────┐
          │ GitHub Actions    │
          └────────┬─────────┘
                   ▼
          ┌──────────────────┐
          │ Automated Tests  │
          └────────┬─────────┘
                   ▼
          ┌──────────────────┐
          │ Quality Checks   │
          └────────┬─────────┘
                   ▼
          ┌──────────────────┐
          │ Frontend Build   │
          └────────┬─────────┘
                   ▼
          ┌──────────────────┐
          │ Backend Tests    │
          └────────┬─────────┘
                   ▼
          ┌──────────────────┐
          │ Python / ML Tests│
          └────────┬─────────┘
                   ▼
          ┌──────────────────┐
          │ Formula Tests    │
          └────────┬─────────┘
                   ▼
          ┌──────────────────┐
          │ Security Checks  │
          └────────┬─────────┘
                   ▼
          ┌──────────────────┐
          │ Docker Build     │
          └────────┬─────────┘
                   ▼
              Deployment
```

---

# Docker

Possible services:

```text
frontend
backend
mysql
redis
nginx
analysis-service
queue-worker
horizon
```

Example architecture:

```text
Docker Compose
      │
      ├── React
      ├── Laravel
      ├── MySQL
      ├── Redis
      ├── Python ML
      ├── Queue Worker
      ├── Horizon
      └── Nginx
```

---

# Monitoring

Monitor:

* Server health
* API response time
* Database performance
* Redis performance
* Queue status
* Horizon workers
* ML service
* Failed jobs
* Storage
* Application errors
* Dataset processing time
* Analysis processing time

---

# Audit Trail

Track important changes:

```text
User
 ↓
Action
 ↓
Resource
 ↓
Old Value
 ↓
New Value
 ↓
Timestamp
 ↓
Audit Log
```

Examples:

* Measurement changes
* Dataset changes
* Formula changes
* Reference-value changes
* Permission changes
* Report generation
* Analysis updates

---

# Deployment

Production architecture:

```text
                 Internet
                    │
                    ▼
              ┌───────────┐
              │   Nginx   │
              └─────┬─────┘
                    │
        ┌───────────┴───────────┐
        ▼                       ▼
┌──────────────┐        ┌──────────────┐
│ React        │        │ Laravel API  │
│ Frontend     │        │              │
└──────────────┘        └──────┬───────┘
                               │
                ┌──────────────┼──────────────┐
                ▼              ▼              ▼
             MySQL          Redis       Python ML
                               │              │
                               ▼              ▼
                           Horizon        Analytics
```

Production infrastructure should include:

* HTTPS
* Secure environment variables
* Database backups
* File backups
* Redis
* Queue workers
* Monitoring
* Error logging
* Automated deployment
* Domain configuration
* Disaster recovery procedures

---

# Backup and Disaster Recovery

Backup components:

* Database
* Uploaded datasets
* Reports
* Research files
* Configuration
* Analysis metadata

Recommended processes:

```text
Scheduled Backup
       ↓
Backup Verification
       ↓
Secure Storage
       ↓
Recovery Testing
       ↓
Restoration Procedure
```

---

# Documentation

Documentation structure:

```text
docs/
│
├── architecture/
├── api/
├── formulas/
├── database/
├── deployment/
└── user-guide/
```

Documentation should cover:

* Installation
* Configuration
* User guide
* Researcher guide
* Laboratory guide
* Administrator guide
* API
* Database
* Formula definitions
* GIS
* Statistics
* AI/ML
* Deployment

---

# Future Roadmap

## Phase 1 — Core Platform

* Authentication
* User management
* Projects
* Sampling sites
* Samples
* Measurements
* Basic dashboards

## Phase 2 — Scientific Engine

* Pollution indices
* Standards database
* Calculation transparency
* QA/QC
* Statistical analysis
* Data import

## Phase 3 — Spatial Intelligence

* GIS maps
* Heatmaps
* Hotspots
* Spatial analysis
* Pollution zones

## Phase 4 — AI / ML

* Anomaly detection
* Forecasting
* Dataset summarization
* Intelligent analysis assistant
* Pattern analysis

## Phase 5 — Advanced Research

* Scenario analysis
* Sensitivity analysis
* Risk assessment
* Advanced reproducibility
* Publication-ready outputs

## Phase 6 — Ecosystem

* Mobile field application
* IoT sensor integration
* Remote sensing
* Environmental data APIs
* Institutional integrations
* Open environmental data portal

---

# Contributing

Contributions are welcome.

Create a feature branch:

```bash
git checkout -b feature/your-feature
```

Make your changes:

```bash
git add .
git commit -m "feat: add pollution analysis module"
```

Push:

```bash
git push origin feature/your-feature
```

Then create a Pull Request.

---

# Git Branch Strategy

```text
main
  │
  └── develop
       │
       ├── feature/authentication
       ├── feature/projects
       ├── feature/sampling
       ├── feature/laboratory
       ├── feature/measurements
       ├── feature/qaqc
       ├── feature/pollution-indices
       ├── feature/statistics
       ├── feature/gis
       ├── feature/temporal-analysis
       ├── feature/ai
       ├── feature/ml
       ├── feature/reports
       ├── feature/notifications
       └── feature/admin
```

---

# Commit Convention

```text
feat:     New feature
fix:      Bug fix
docs:     Documentation
style:    Formatting
refactor: Code restructuring
test:     Testing
perf:     Performance
chore:    Maintenance
```

Examples:

```bash
git commit -m "feat: add heavy metal measurement module"

git commit -m "feat: implement pollution index engine"

git commit -m "feat: add GIS pollution heatmap"

git commit -m "feat: add QA/QC management"

git commit -m "feat: add statistical analysis service"

git commit -m "feat: add temporal pollution analysis"

git commit -m "feat: add AI dataset assistant"

git commit -m "feat: add environmental reporting"

git commit -m "fix: resolve measurement validation issue"

git commit -m "docs: update MetalIndex README"
```

---

# License

This project is intended for:

* Educational purposes
* Environmental research
* Scientific data analysis
* Software development
* Environmental monitoring

Add an appropriate open-source license if the project will be distributed publicly.

---

# Project Status

<div align="center">

| Component        | Status                     |
| ---------------- | -------------------------- |
| Project          | MetalIndex                 |
| Category         | Environmental Intelligence |
| Domain           | Heavy Metal Pollution      |
| Frontend         | React + Vite               |
| Backend          | Laravel                    |
| Database         | MySQL                      |
| Authentication   | Laravel Sanctum            |
| Cache            | Redis                      |
| Queue            | Laravel Horizon            |
| Analytics        | Python                     |
| Statistics       | SciPy / Statsmodels        |
| Machine Learning | Scikit-learn               |
| GIS              | Leaflet / MapLibre         |
| Maps             | OpenStreetMap              |
| API              | REST                       |
| DevOps           | Docker                     |
| CI/CD            | GitHub Actions             |
| Hardware         | Not Required               |
| Status           | In Development             |

</div>

---

# Vision

MetalIndex aims to create a unified digital environment where environmental researchers can move from **raw environmental measurements to structured scientific intelligence**.

```text
┌─────────────────────────────────────────────┐
│                METALINDEX                   │
├─────────────────────────────────────────────┤
│                                             │
│  FIELD SAMPLING                             │
│       ↓                                     │
│  LABORATORY DATA                            │
│       ↓                                     │
│  QA/QC                                      │
│       ↓                                     │
│  DATA STANDARDIZATION                       │
│       ↓                                     │
│  POLLUTION INDICES                          │
│       ↓                                     │
│  STATISTICS                                 │
│       ↓                                     │
│  GIS / SPATIAL ANALYSIS                     │
│       ↓                                     │
│  TEMPORAL ANALYSIS                          │
│       ↓                                     │
│  AI / MACHINE LEARNING                      │
│       ↓                                     │
│  ENVIRONMENTAL INTERPRETATION               │
│       ↓                                     │
│  SCIENTIFIC REPORTING                       │
│                                             │
└─────────────────────────────────────────────┘
```

### The Goal

**One platform. One dataset. One transparent analytical workflow.**

MetalIndex is designed to help transform fragmented environmental measurements into **organized, traceable, reproducible, visual, and research-ready information**.

---

<div align="center">

## MetalIndex

### Measure Pollution. Analyze Data. Map Impact.

**Heavy Metal Monitoring · Pollution Indices · GIS · Statistics · AI/ML · QA/QC · Scientific Reporting**

</div>
