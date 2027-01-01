# MetalIndex Database

The relational foundation of MetalIndex: the 31 tables of STEP 05, the 3 access tables of STEP 06, the 5 organization tables of STEP 07 and 3 tables of STEP 08, on **MySQL 8.4** (InnoDB,
`utf8mb4_unicode_ci`), managed with Laravel migrations and Eloquent models.

| | |
|---|---|
| Engine | MySQL 8.4 in Docker (`metalindex_mysql`, host port 3307) |
| Development database | `metalindex` |
| Test database | `metalindex_testing` (automated tests only) |
| Tests also run on | SQLite in memory (default `php artisan test`) |
| Browse | phpMyAdmin at <http://127.0.0.1:8080> |

Contents:

1. [Architecture](#1-architecture)
2. [Entity-relationship diagrams](#2-entity-relationship-diagrams)
3. [Model catalogue](#3-model-catalogue)
4. [Table catalogue](#4-table-catalogue)
5. [Relationships](#5-relationships)
6. [Foreign-key strategy](#6-foreign-key-strategy)
7. [Indexing strategy](#7-indexing-strategy)
8. [Scientific data integrity](#8-scientific-data-integrity)
9. [Migrations](#9-migrations)
10. [Seeders](#10-seeders)
11. [Testing](#11-testing)

---

## 1. Architecture

The schema is normalised to third normal form and grouped into nine areas:

| Area | Tables |
|---|---|
| Identity and access | `users`, `roles`, `permissions`, `role_user`, `permission_role`, `user_invitations`, `role_requests`, `login_histories`, `user_preferences` |
| Organizations and projects | `organizations`, `organization_members`, `departments`, `teams`, `team_members`, `organization_settings`, `support_accesses`, `projects`, `project_user`, `project_objectives`, `project_study_areas`, `project_milestones`, `project_tasks` |
| Sampling | `sampling_sites`, `site_depths`, `site_notes`, `samples`, `sample_containers`, `sample_readings`, `sample_status_changes`, `sample_counters`, `sample_imports`, `preservation_rules` |
| Custody | `sample_transfers`, `sample_transfer_items`, `custody_seals`, `storage_places`, `temperature_entries`, `analysis_uses`, `disposals`, `custody_problems`, `custody_exports` |
| Tracking | `tracking_codes`, `label_batches`, `label_batch_codes`, `custody_events`, `check_lists`, `check_list_items` |
| Laboratory | `laboratories`, `laboratory_members`, `laboratory_authorizations`, `instruments`, `instrument_logs`, `instrument_calibrations`, `calibration_permits`, `analytical_methods`, `method_analytes`, `laboratory_methods`, `laboratory_method_versions`, `method_version_instruments`, `method_performances`, `accreditation_bodies`, `accreditations`, `accreditation_scope_lines`, `accreditation_checks`, `laboratory_reports`, `laboratory_report_items`, `laboratory_report_checks`, `laboratory_report_messages`, `laboratory_state_changes`, `laboratory_reminders`, `measurements`, `qaqc_records` |
| Reference data | `heavy_metals`, `metal_values`, `metal_versions`, `organization_metals`, `metal_groups`, `metal_group_items`, `standards`, `standard_limits`, `pollution_indices` |
| Analysis | `datasets`, `dataset_versions`, `analyses`, `analysis_versions`, `index_results` |
| Research and reporting | `research_notes`, `citations`, `reports`, `attachments` |
| Audit and messaging | `activity_logs`, `notifications` |

Laravel's own tables (`sessions`, `password_reset_tokens`, `cache`, `jobs`, ...) are unchanged.

Design principles:

- **Every row of an organization has `organization_id`.** Foreign keys on (`organization_id`, parent)
  refuse links across organizations. How to add a table: [TENANCY.md](TENANCY.md#3-add-a-table-safely).
- **Measurements are separate from reference data.** A measurement says what the laboratory
  reported. Standards say what a value is compared against. Neither is copied into the other.
- **History is preserved.** Measurements, index results, QA/QC evidence, custody transfers,
  dataset/analysis versions and audit logs are protected against silent change (see section 8).
- **Controlled values are `VARCHAR` + PHP enums** (`app/Enums`), not MySQL `ENUM`. New
  values need no schema change; validation uses `Rule::enum()`.
- **Decimals, never floats**, for every scientific number; Eloquent returns them as strings.
- **JSON only for genuinely flexible data**: calculation metadata, analysis parameters and
  snapshots, dataset metadata, applicable sample types, audit old/new values, notification data.

---

## 2. Entity-relationship diagrams

Split into four views for readability. `||--o{` = one to many, `}o--o{` = many to many.

### 2.1 Identity, organizations and projects

```mermaid
erDiagram
    ORGANIZATIONS ||--o{ USERS : "last worked in (organization_id)"
    ORGANIZATIONS ||--o{ ORGANIZATION_MEMBERS : has
    USERS ||--o{ ORGANIZATION_MEMBERS : "belongs to"
    ORGANIZATIONS ||--o{ DEPARTMENTS : has
    ORGANIZATIONS ||--o{ TEAMS : has
    ORGANIZATIONS ||--o{ ORGANIZATION_SETTINGS : has
    DEPARTMENTS |o--o{ ORGANIZATION_MEMBERS : "main department"
    DEPARTMENTS |o--o{ TEAMS : contains
    TEAMS ||--o{ TEAM_MEMBERS : has
    ORGANIZATION_MEMBERS ||--o{ TEAM_MEMBERS : joins
    ORGANIZATIONS ||--o{ PROJECTS : owns
    ORGANIZATIONS ||--o{ LABORATORIES : operates
    USERS }o--o{ ROLES : role_user
    ROLES }o--o{ PERMISSIONS : permission_role
    USERS ||--o{ PROJECTS : "manages (project_manager_id)"
    USERS }o--o{ PROJECTS : "project_user (member_role)"

    USERS {
        bigint id PK
        string email UK
        bigint organization_id FK "nullable"
        string affiliation "self-reported"
        char country "ISO 3166-1, nullable"
        string status
        datetime deleted_at "soft delete"
    }
    ROLES {
        bigint id PK
        string slug UK
    }
    PERMISSIONS {
        bigint id PK
        string slug UK "module.action"
        string module
    }
    ORGANIZATION_MEMBERS {
        bigint id PK
        bigint organization_id FK "unique with user_id"
        bigint user_id FK
        bigint department_id FK "nullable"
        string role "owner, admin, department_head, member"
        string status "active, suspended, left, removed"
    }
    DEPARTMENTS {
        bigint id PK
        string code "unique per organization"
        bigint head_user_id FK "nullable"
    }
    TEAMS {
        bigint id PK
        bigint department_id FK "nullable"
        string research_focus
    }
    TEAM_MEMBERS {
        bigint team_id FK "unique with member"
        bigint organization_member_id FK
        string role "leader, member"
    }
    ORGANIZATION_SETTINGS {
        bigint organization_id FK "unique with key"
        string key
    }
    ORGANIZATIONS {
        bigint id PK
        string code UK
        string slug UK
        string organization_type
        char country
    }
    PROJECTS {
        bigint id PK
        bigint organization_id FK
        bigint project_manager_id FK
        string project_code "unique per organization"
        string status
    }
```

### 2.2 Sampling and laboratory

```mermaid
erDiagram
    PROJECTS ||--o{ PROJECT_OBJECTIVES : has
    PROJECTS ||--o| PROJECT_STUDY_AREAS : has
    PROJECTS ||--o{ PROJECT_MILESTONES : has
    PROJECTS ||--o{ SAMPLING_SITES : contains
    PROJECTS ||--o{ SAMPLES : contains
    SAMPLING_SITES ||--o{ SITE_DEPTHS : "planned depths"
    SAMPLING_SITES ||--o{ SITE_NOTES : has
    SAMPLING_SITES ||--o{ SAMPLES : "collected at (same project)"
    SAMPLE_TRANSFERS ||--o{ SAMPLE_TRANSFER_ITEMS : contains
    SAMPLE_CONTAINERS ||--o{ SAMPLE_TRANSFER_ITEMS : "sent in"
    SAMPLE_CONTAINERS ||--o{ SAMPLE_CONTAINERS : "sub-samples"
    STORAGE_PLACES ||--o{ SAMPLE_CONTAINERS : holds
    SAMPLES ||--o{ SAMPLE_CONTAINERS : "kept in"
    SAMPLE_CONTAINERS ||--o{ TRACKING_CODES : "one in use"
    SAMPLE_CONTAINERS ||--o{ CUSTODY_EVENTS : "who had it"
    LABEL_BATCHES ||--o{ LABEL_BATCH_CODES : prints
    TRACKING_CODES ||--o{ LABEL_BATCH_CODES : "printed in"
    CHECK_LISTS ||--o{ CHECK_LIST_ITEMS : has
    SAMPLES ||--o{ SAMPLE_READINGS : "measured in the field"
    SAMPLES ||--o{ SAMPLE_STATUS_CHANGES : history
    SAMPLES |o--o{ SAMPLES : "field duplicate of"
    SAMPLES ||--o{ MEASUREMENTS : analysed
    HEAVY_METALS ||--o{ MEASUREMENTS : "measured metal"
    LABORATORIES ||--o{ MEASUREMENTS : performed
    LABORATORIES ||--o{ INSTRUMENTS : owns
    INSTRUMENTS |o--o{ MEASUREMENTS : "used (optional)"
    ANALYTICAL_METHODS ||--o{ MEASUREMENTS : method
    USERS ||--o{ MEASUREMENTS : "analyst / validator"
    MEASUREMENTS |o--o{ QAQC_RECORDS : evidence
    SAMPLES |o--o{ QAQC_RECORDS : evidence
    LABORATORIES ||--o{ QAQC_RECORDS : records

    SAMPLING_SITES {
        bigint id PK
        bigint project_id FK
        string site_code "unique per project"
        decimal latitude "10,7"
        decimal longitude "10,7"
        point location "MySQL, generated, SRID 4326"
        string sampling_environment
    }
    SAMPLES {
        bigint id PK
        bigint project_id FK
        bigint sampling_site_id FK "composite with project_id"
        string sample_code "unique per organization, never reused"
        string sample_type
        string qc_kind "only normal ones are environmental"
        string status
        datetime collected_at "UTC"
        int version
    }
    MEASUREMENTS {
        bigint id PK
        bigint sample_id FK
        bigint heavy_metal_id FK
        decimal measured_value "20,10, NULL if not quantified"
        string value_qualifier "e.g. LOD"
        string unit "as reported"
        decimal detection_limit
        decimal quantification_limit
        string validation_status
    }
```

### 2.3 Reference data and pollution indices

```mermaid
erDiagram
    STANDARDS ||--o{ STANDARD_LIMITS : "publishes"
    HEAVY_METALS ||--o{ STANDARD_LIMITS : "limit for"
    HEAVY_METALS |o--o{ HEAVY_METALS : "form of"
    POLLUTION_INDICES ||--o{ INDEX_RESULTS : "definition used"
    ANALYSES ||--o{ INDEX_RESULTS : produced
    SAMPLING_SITES |o--o{ INDEX_RESULTS : "site-level"
    SAMPLES |o--o{ INDEX_RESULTS : "sample-level"

    HEAVY_METALS {
        bigint id PK
        bigint organization_id FK
        bigint parent_id FK
        string symbol
        string name
        decimal atomic_mass
        string state
        int version
    }
    STANDARDS {
        bigint id PK
        string name
        string issuing_authority
        string standard_type
        text reference_document
        string version
    }
    STANDARD_LIMITS {
        bigint id PK
        bigint standard_id FK
        bigint heavy_metal_id FK
        string environmental_medium
        string sample_type "nullable"
        decimal limit_value "20,10"
        string unit
        text source_reference
    }
    POLLUTION_INDICES {
        bigint id PK
        string code "unique with version"
        string version
        text formula_description
        text methodology_reference
    }
    INDEX_RESULTS {
        bigint id PK
        bigint analysis_id FK
        bigint pollution_index_id FK
        decimal result_value "24,10"
        string methodology_version
        json calculation_metadata
        string calculation_status
    }
```

### 2.4 Datasets, analyses, research and audit

```mermaid
erDiagram
    PROJECTS ||--o{ DATASETS : has
    DATASETS ||--o{ DATASET_VERSIONS : "immutable versions"
    PROJECTS ||--o{ ANALYSES : has
    DATASETS |o--o{ ANALYSES : input
    ANALYSES ||--o{ ANALYSIS_VERSIONS : "immutable versions"
    PROJECTS ||--o{ REPORTS : has
    ANALYSES |o--o{ REPORTS : "reported in"
    PROJECTS ||--o{ RESEARCH_NOTES : has
    RESEARCH_NOTES |o--o{ CITATIONS : cites
    PROJECTS |o--o{ CITATIONS : cites
    USERS ||--o{ ATTACHMENTS : uploads
    USERS |o--o{ ACTIVITY_LOGS : performed
    USERS ||--o{ NOTIFICATIONS : receives

    DATASET_VERSIONS {
        bigint id PK
        bigint dataset_id FK
        int version_number "unique per dataset"
        string file_path UK
        string checksum "SHA-256"
    }
    ANALYSIS_VERSIONS {
        bigint id PK
        bigint analysis_id FK
        int version_number "unique per analysis"
        json parameters
        json input_snapshot
        json output_snapshot
    }
    ATTACHMENTS {
        bigint id PK
        string attachable_type "polymorphic"
        bigint attachable_id
        string file_path UK
        bigint file_size
    }
    ACTIVITY_LOGS {
        bigint id PK
        string subject_type "polymorphic"
        bigint subject_id
        json old_values
        json new_values
        datetime created_at
    }
```

---

## 3. Model catalogue

All models are in `app/Models`. SoftDeletes = archived instead of deleted. Protected = see
section 8.

| Model | Table | SoftDeletes | Protected | Key relationships |
|---|---|:---:|:---:|---|
| User | users | yes | | organization, roles, projects, managedProjects, measurements (as analyst), researchNotes, activityLogs, attachments, notifications |
| Role | roles | | | users, permissions |
| Permission | permissions | | | roles |
| Organization | organizations | yes | | members, departments, teams, settings, invitations, projects, laboratories, activityLogs |
| OrganizationMember | organization_members | | kept after leaving | organization, user, department, teams |
| Department | departments | | archived, not deleted | organization, head, members, teams |
| Team | teams | | archived, not deleted | organization, department, members (team_members), leaders |
| OrganizationSetting | organization_settings | | | organization |
| Project | projects | yes | | organization, manager, members, samplingSites, samples, reports, datasets, analyses, researchNotes, citations, attachments |
| SamplingSite | sampling_sites | archived by status | | project, creator, depths, notes, photos, cover, samples, indexResults |
| SiteDepth | site_depths | | | samplingSite |
| SiteNote | site_notes | | | samplingSite, author |
| Sample | samples | yes | | project, samplingSite, visit, collector, original, duplicates, containers, readings, statusChanges, photos, measurements, qaqcRecords, transfers, indexResults |
| SampleContainer | sample_containers | yes | | sample, holder, place, parent, openTransfer, code, codes, custodyEvents, seals |
| TrackingCode | tracking_codes | | never deleted | container, creator, linker, replacer, batches |
| LabelBatch | label_batches | | | codes, reprints, creator |
| CustodyEvent | custody_events | | append-only | container, user, previousHolder |
| CheckList | check_lists | | | items, creator |
| SampleReading | sample_readings | | | sample |
| SampleStatusChange | sample_status_changes | | append-only | sample |
| SampleCounter | sample_counters | | | |
| SampleImport | sample_imports | | | project |
| PreservationRule | preservation_rules | | | heavyMetal |
| SavedFilter | saved_filters | | | |
| Measurement | measurements | | after approval | sample, heavyMetal, laboratory, instrument, analyticalMethod, analyst, validator, qaqcRecords |
| HeavyMetal | heavy_metals | yes | | parent, forms, values, versions, standardLimits, measurements |
| MetalValue | metal_values | | | heavyMetal |
| MetalVersion | metal_versions | | append-only | creator |
| OrganizationMetal | organization_metals | | | |
| MetalGroup | metal_groups | | | items, creator |
| Standard | standards | | | limits |
| StandardLimit | standard_limits | | | standard, heavyMetal |
| PollutionIndex | pollution_indices | | | indexResults |
| IndexResult | index_results | | yes (status only) | analysis, pollutionIndex, samplingSite, sample, calculator |
| Laboratory | laboratories | yes | | organization, members, instruments, measurements, qaqcRecords |
| LaboratoryMember | laboratory_members | | | laboratory, user |
| Instrument | instruments | | | laboratory, measurements |
| AnalyticalMethod | analytical_methods | | | measurements |
| QAQCRecord | qaqc_records | | after review | sample, measurement, laboratory, analyst, reviewer |
| SampleTransfer | sample_transfers | | never deleted | items, sender, toUser, toLaboratory, toPlace, signatures, temperatures |
| SampleTransferItem | sample_transfer_items | | | container, counter, decider |
| StoragePlace | storage_places | | never deleted | parent, responsible |
| TemperatureEntry | temperature_entries | | append-only | user |
| CustodySeal | custody_seals | | | container |
| AnalysisUse | analysis_uses | | | container, taker |
| Disposal | disposals | | never deleted | container, requester |
| CustodyProblem | custody_problems | | never deleted | container, sample, explainer |
| CustodyExport | custody_exports | | | |
| Report | reports | yes | | project, analysis, generator, reviewer, approver, attachments |
| Notification | notifications | | | Laravel database notification (notifiable) |
| ActivityLog | activity_logs | | append-only | user, organization, project, subject (polymorphic) |
| Dataset | datasets | yes | | project, uploader, versions, analyses |
| DatasetVersion | dataset_versions | | append-only | dataset, creator |
| Analysis | analyses | | | project, dataset, creator, versions, indexResults, reports |
| AnalysisVersion | analysis_versions | | append-only | analysis, creator |
| ResearchNote | research_notes | yes | | project, author, citations, attachments |
| Citation | citations | | | project, researchNote |
| Attachment | attachments | | | user, project, attachable (polymorphic) |

Useful scopes: `Project::active()`, `HeavyMetal::active()`, `PollutionIndex::active()`,
`Measurement::approved()`, `SamplingSite::withinBounds(s, w, n, e)`,
`ResearchNote::visibleTo($user)`, `User::withRole('reviewer')`.

User helpers: `roleSlugs()`, `hasRole(...)`, `primaryRole()`, `assignRole()`,
`hasPermission('samples.review')`, `isAdmin()`.

---

## 4. Table catalogue

Columns are summarised; the migrations in `database/migrations/2026_12_24_*` are the source of
truth and carry column comments. Since STEP 08 all tables from `project_user` to `attachments` below also
have `organization_id`. It is required, or empty for shared records in `heavy_metals`, `analytical_methods`,
`standards`, `standard_limits` and `pollution_indices`.

| Table | Purpose | Notable columns and constraints |
|---|---|---|
| users | Accounts | `email` unique; `organization_id` → organizations (the one last worked in; memberships are in `organization_members`); `affiliation` (self-reported, from registration); `country` CHAR(2) nullable; `profile_photo_path`, `research_field`, `orcid`; `pending_email` until a new address is confirmed; status reason, end date, time and administrator; soft deletes |
| roles | Roles | `slug` unique. Five roles are in use; the STEP 05 roles `super_admin` and `reviewer` stay in the table but are no longer assigned or shown |
| permissions | Abilities | `slug` unique (`module.action`); `module` indexed |
| user_invitations | Invitations | hash of the token only; one open invitation per email and scope (unique `open_email`, `open_scope`; scope = organization, or 0 for the platform); `organization_id`, `organization_role`, `department_id` for organizations |
| role_requests | Requests for a higher role | one open request per user |
| login_histories | Sign-in attempts | deleted after 12 months (`AUTH_LOGIN_HISTORY_MONTHS`) |
| role_user, permission_role | Pivots | unique (role, user) / (permission, role); cascade with their parents |
| organizations | Organizations | `code` and `slug` unique; `organization_type`; `status` (active, suspended, archived); `logo_path`; soft deletes |
| organization_members | Memberships | unique (`organization_id`, `user_id`); `role`; `status`; `joined_at`, `ended_at` |
| departments | Departments | unique (`organization_id`, `code`); `head_user_id` → users; `status` |
| teams | Research teams | `department_id` nullable; `research_focus`; `status` |
| team_members | People in teams | unique (`team_id`, `organization_member_id`); `role` leader or member |
| organization_settings | Settings | unique (`organization_id`, `key`); only values that were changed are stored |
| projects | Projects | unique (`organization_id`, `project_code`); `project_manager_id` → users; `status`, `status_before_archive`; JSON `environments`, `target_metals`, `keywords`; `version`; unique (`organization_id`, `import_key`) |
| project_user | Team | unique (`project_id`, `user_id`); `member_role`, `responsibility`, `joined_at` |
| project_objectives | Objectives | `position`, `owner_id` → users, `status`, `target_date`, `success_measure`, `version` |
| project_study_areas | Study area | unique (`organization_id`, `project_id`); `boundary` GeoJSON, `area_km2`, `version` |
| project_milestones | Timeline | `category`, `start_date`, `due_date`, `owner_id` → users, `status`, `version`; overdue is not stored |
| project_tasks | Tasks and planned samplings | `kind`, `assigned_to`, `due_date`, `status` |
| user_preferences | Display settings of a person | unique `user_id`; NULL = setting of the organization; `muted_notifications` JSON |
| support_accesses | Visits of platform Administrators | `reason`, `started_at`, `expires_at`, `ended_at`; never deleted |
| laboratories | Laboratories | unique (`organization_id`, `laboratory_code`); `status`, `version`; soft deletes. The old accreditation fields stay; certificates are in `accreditations`. See STEP 19 in [section 9](#9-migrations) |
| sampling_sites | Sites | unique (`organization_id`, `site_code`); DECIMAL(10,7) lat/lng; MySQL: generated `location` POINT SRID 4326 + SPATIAL index + CHECK on coordinate ranges. `details` JSON holds the fields of the type; `version` refuses old edits; `import_key` stops double imports. Numbers come from `projects.last_site_number`, which only goes up |
| site_depths | Planned depths | typed value and `unit`, and DECIMAL metres; composite FK (`organization_id`, `sampling_site_id`) |
| site_notes | Notes of a site | `category`, `is_pinned`, `edited_at`; composite FK (`organization_id`, `sampling_site_id`) |
| samples | Samples | unique (`organization_id`, `sample_code`); composite FK (`project_id`, `sampling_site_id`) → sampling_sites (`project_id`, `id`); unique `request_key`, `prepared_key` and `import_key` stop double saving; `version` refuses old edits. See STEP 14 in [section 9](#9-migrations) |
| heavy_metals | Metals | `organization_id` empty for a standard metal; `symbol`, `name`, `atomic_number` unique per organization through the generated `organization_scope` (0 for standard metals, because MySQL allows any number of NULLs in a unique index); `parent_id` for a form; `state`, `version`. See STEP 18 in [section 9](#9-migrations) |
| analytical_methods | Published methods | unique (`method_code`, `version`); `organization_id` empty for the shared ones; source and who checked it; `applicable_sample_types` JSON |
| instruments | Instruments | unique (`organization_id`, `instrument_code`) and (`organization_id`, `laboratory_id`, `manufacturer`, `serial_number`); calibration dates and intervals; `version` |
| measurements | Results | DECIMAL(20,10) value, LOD, LOQ, uncertainty; `value_qualifier`; explicit `unit`; validation trail |
| standards | Standard documents | unique (`issuing_authority`, `name`, `version`); `reference_document` |
| standard_limits | Values per metal | unique (`standard_id`, `heavy_metal_id`, `environmental_medium`, `sample_type`); DECIMAL(20,10) |
| pollution_indices | Index catalogue | unique (`code`, `version`); formula text and reference |
| datasets | Datasets | unique (`organization_id`, `dataset_code`); `metadata` JSON; soft deletes |
| dataset_versions | Dataset history | unique (`dataset_id`, `version_number`); `file_path` unique; SHA-256 `checksum` |
| analyses | Analyses | unique (`organization_id`, `analysis_code`); `analysis_parameters` JSON |
| analysis_versions | Analysis history | unique (`analysis_id`, `version_number`); parameter, input and output snapshots |
| index_results | Index values | DECIMAL(24,10) `result_value`; `methodology_version`; `calculation_metadata` JSON |
| qaqc_records | QA/QC | record type, expected/observed values, acceptance criteria, review trail |
| sample_transfers | Custody | unique (`organization_id`, `number`); type, state, sender, receiver, times, transport; rows from before STEP 17 have a `sample_id` instead of items |
| reports | Reports | unique (`organization_id`, `report_code`); review and approval trail; soft deletes |
| research_notes | Notebook | `is_private`; `note_type`; soft deletes |
| citations | References | unique (`project_id`, `doi`); DOI normalised to lower case without resolver prefix |
| attachments | File metadata | `file_path` unique; polymorphic `attachable`; contents stay on Laravel Storage |
| activity_logs | Audit trail | polymorphic `subject`; old/new values JSON; `created_at` only |
| notifications | In-app messages | Laravel schema: UUID id, `notifiable` morph, `data` JSON, `read_at` |

### Spec mapping notes

- **Notification**: the requested `user_id`, `title` and `message` map onto Laravel's
  notification schema: `notifiable_type`/`notifiable_id` (the user) and `data.title` /
  `data.message`. This keeps `$user->notify()` working.
- **users.affiliation**: STEP 04 already collects an organization name at registration. It is
  kept as the self-reported `affiliation`, separate from the verified `organization_id`.
- **measurements.value_qualifier** (added): records `<LOD`, `<LOQ` and similar flags, so a value
  that was not quantified is stored as NULL plus a qualifier, never as zero.
- **datasets.metadata** (added): JSON for column mappings and import options.

---

## 5. Relationships

| Parent | Child | Cardinality | FK | Notes |
|---|---|---|---|---|
| Organization | User | many to many | organization_members | role and status on the membership |
| Organization | User | 1 to many | users.organization_id | optional; the organization last worked in |
| Organization | Department, Team | 1 to many | organization_id | |
| Team | OrganizationMember | many to many | team_members | |
| Organization | Project, Laboratory | 1 to many | organization_id | |
| User | Role | many to many | role_user | one platform role per user since STEP 06, enforced by the application |
| Role | Permission | many to many | permission_role | |
| User | Project | many to many | project_user | with `member_role` |
| User | Project (as manager) | 1 to many | projects.project_manager_id | |
| Project | SamplingSite, Sample, Dataset, Analysis, Report, ResearchNote | 1 to many | project_id | |
| SamplingSite | Sample | 1 to many | (project_id, sampling_site_id) | composite: same project enforced |
| Sample | Measurement, QAQCRecord, SampleTransfer, IndexResult | 1 to many | sample_id | |
| HeavyMetal | Measurement, StandardLimit | 1 to many | heavy_metal_id | |
| Laboratory | Instrument, Measurement, QAQCRecord | 1 to many | laboratory_id | |
| Instrument, AnalyticalMethod | Measurement | 1 to many | instrument_id (optional), analytical_method_id | |
| Measurement | QAQCRecord | 1 to many | measurement_id | optional |
| Standard | StandardLimit | 1 to many | standard_id | |
| PollutionIndex, Analysis | IndexResult | 1 to many | pollution_index_id, analysis_id | |
| Dataset | DatasetVersion, Analysis | 1 to many | dataset_id | |
| Analysis | AnalysisVersion, Report | 1 to many | analysis_id | |
| ResearchNote | Citation | 1 to many | research_note_id | optional |
| any | Attachment | polymorphic | attachable_type/id | |
| any | ActivityLog | polymorphic | subject_type/id | |
| User | Notification | polymorphic | notifiable_type/id | |

Polymorphic columns store short aliases (`project`, `sample`, `report`, ...) registered in
`AppServiceProvider::configureMorphMap()`, so renaming a PHP class never orphans rows.

---

## 6. Foreign-key strategy

| Rule | Where | Why |
|---|---|---|
| `RESTRICT` on delete | every domain foreign key | A parent cannot disappear while scientific records reference it |
| `CASCADE` on delete | `role_user`, `permission_role`, `project_user` only | Pivot rows mean nothing without both ends |
| Soft deletes | users, organizations, projects, laboratories, sampling sites, samples, datasets, reports, research notes | Archive instead of delete; RESTRICT keys stay satisfied |
| Composite FK | samples → sampling_sites (`project_id`, `id`) | A sample cannot point at a site of another project |
| Composite FK | every link between two tables of an organization (`organization_id`, `id`) | A record cannot point at a record of another organization |
| No cascades | measurements, index results, QA/QC, transfers, versions, audit logs | Never removed as a side effect |

The API turns a blocked delete into a `409 Conflict` with a readable message.

---

## 7. Indexing strategy

Composite indexes follow the leftmost-prefix rule: equality columns first, then range or sort
columns. A unique key doubles as the index for its leading columns, so no separate index
repeats it. MySQL adds an index for every foreign key that no other index starts with.

| Query | Index |
|---|---|
| Projects of an organization, by code | unique (`organization_id`, `project_code`) |
| Projects by status and start date | (`status`, `start_date`) |
| Projects of an organization by status or dates | (`organization_id`, `status`), (`organization_id`, `start_date`, `end_date`) |
| Milestones of a project by due date | (`organization_id`, `project_id`, `due_date`) |
| Sites of an organization, by code | unique (`organization_id`, `site_code`) |
| Sites in a map bounding box | (`latitude`, `longitude`); MySQL also SPATIAL (`location`) |
| Samples of a site over time | (`sampling_site_id`, `collection_date`) |
| Samples by date or status | (`collection_date`), (`status`) |
| Samples of a project by status, type, time or field ID | (`organization_id`, `project_id`, …) with `status`, `sample_type`, `collected_at` or `field_code` |
| Samples whose holding time ends | (`organization_id`, `holding_ends_at`) |
| Measurements of a sample per metal | (`sample_id`, `heavy_metal_id`) |
| Measurements of a metal over time | (`heavy_metal_id`, `measurement_date`) |
| Measurements per laboratory over time | (`laboratory_id`, `measurement_date`) |
| Validation queue | (`validation_status`, `measurement_date`) |
| Limits of a metal per medium | (`heavy_metal_id`, `environmental_medium`) |
| Results of an analysis per index | (`analysis_id`, `pollution_index_id`) |
| Results per methodology version | (`pollution_index_id`, `methodology_version`) |
| Site or sample result history | (`sampling_site_id`, `calculated_at`), (`sample_id`, `calculated_at`) |
| A user's activity | (`user_id`, `created_at`); recent activity (`created_at`); (`module`, `action`) |
| A user's unread notifications | (`notifiable_type`, `notifiable_id`, `read_at`) |
| Custody history of a sample | (`sample_id`, `transfer_date`) |

Check a query plan in phpMyAdmin (SQL tab) with `EXPLAIN SELECT ...`. Warning signs are
`type: ALL`, `Using filesort` and `Using temporary` on large tables.

---

## 8. Scientific data integrity

| Rule | Implementation |
|---|---|
| Values are stored exactly as reported | `measured_value` DECIMAL(20,10); `unit` required; no conversion on write; decimals returned as strings |
| Missing is not zero | `measured_value` is NULL when not quantified, with `value_qualifier` (`<LOD`, `<LOQ`) and the limits stored alongside |
| Units are explicit | every value column has a unit next to it (measurements, standard limits, index results) |
| Reference data is versioned and sourced | standards carry authority, document, year and version; every seeded limit has a `source_reference` |
| Methodologies are versioned | pollution indices unique on (`code`, `version`); results store `methodology_version` and `calculation_metadata` |
| Results are not overwritten | a new calculation adds an `index_results` row; the old one can only become `superseded` |
| Approved measurements are frozen | after `validation_status = approved`, only `remarks` can change; deletion is refused |
| Reviewed QA/QC evidence is frozen | after `reviewed_at` is set, only the review fields can change |
| Custody is append-only | a custody event is never changed; a correction is a new event. Each has a SHA-256 fingerprint of itself and the one before ([CUSTODY.md](CUSTODY.md#10-history-and-check-history)) |
| Versions and audit logs are append-only | no update or delete through the application |
| Coordinates are valid | MySQL CHECK: latitude -90..90, longitude -180..180 |

Protection is enforced by the `ProtectsScientificHistory` model trait and surfaces as
`ImmutableRecordException`, which the API renders as `409 Conflict`.

**Limitation:** model events do not fire for mass query-builder updates such as
`Measurement::where(...)->update([...])`. Application code must change these tables through
model instances. Database triggers can add a second line of defence in a later hardening step.

---

## 9. Migrations

STEP 05 adds 31 migrations (`2026_12_24_000001` to `000031`). The STEP 03 and STEP 04 tables
held data, so they are **altered, not recreated**:

| Migration | Data handling |
|---|---|
| 000002 | `users.organization` renamed to `affiliation`; `organization_id`, `profile_photo_path`, soft deletes added; empty `country` becomes NULL |
| 000003 | creates `roles` and inserts the 7 system roles |
| 000007 | copies each `users.role` into `role_user`, then drops the column |
| 000012 | renames `metals` to `heavy_metals` (same IDs), `atomic_weight` to `atomic_mass`, adds `chemical_group`, `description`, `is_active` |
| 000017 | splits the old `standards` rows into `standards` (one per source document) and `standard_limits` (one per value), keeping every value, unit and source |
| 000031 | creates `notifications` only if it does not exist |

STEP 06 adds 6 migrations (`2026_12_25_000001` to `000006`). They only add columns and tables, and
give every existing user exactly one of the five roles (see [ACCESS.md](ACCESS.md) and
[Upgrading from STEP 05](BACKEND.md#upgrading-from-step-05)). Rolling back `000006` does not restore
the previous roles; they are recorded in the activity log.

STEP 07 adds 7 migrations (`2026_12_25_000007` to `000013`): organization codes and logos, the 5
organization tables, organization invitations, and the conversion of `users.organization_id` into
memberships with the role Member. No Owner is guessed (see
[ORGANIZATIONS.md](ORGANIZATIONS.md#11-upgrading-from-step-06)).

STEP 08 adds 7 migrations (`2026_12_25_000014` to `000020`). They work in stages, so no data is lost:

| Migration | Data handling |
|---|---|
| 000014 | stops on duplicate codes; adds an empty `organization_id` to 22 tables |
| 000015 | fills it from the parent record; rows without any link go to an archived organization `UNASSIGNED`, and the activity log says how many |
| 000016 | checks everything, then makes the column required and adds the composite foreign keys, unique codes per organization and indexes that start with `organization_id` |
| 000017 | `user_preferences` |
| 000018 | `support_accesses` |
| 000019 | keeps the platform-wide lists of people for Administrators only; every removal is logged |
| 000020 | `project_tasks` and muted notifications |

STEP 09 adds 2 migrations (`2026_12_26_000001` and `000002`): the tables for objectives, study areas and
milestones, and the new columns of `projects`. *planning* becomes *draft*, the text with the objectives becomes
the first objective, and soft-deleted projects become *archived*
([PROJECTS.md](PROJECTS.md#12-upgrading-from-step-08)).

STEP 10 adds 2 migrations (`2026_12_27_000001` and `000002`): the new columns of `sampling_sites`, the tables
`site_depths` and `site_notes`, photo columns of `attachments`, and the site permissions of Project Managers.
What happens to existing sites is in [SITES.md](SITES.md#15-upgrading-from-step-09).

STEP 11 adds 2 migrations (`2026_12_28_000001` and `000002`): 6 tables and 2 permissions. No existing record is
changed ([SAMPLING.md](SAMPLING.md#18-upgrading-from-step-10)).

| Table | Content |
|---|---|
| `sampling_plans` | Method, settings, area, line, target, status and version. `root_plan_id` connects the versions |
| `sampling_plan_zones` | Strata and exclusion zones |
| `sampling_plan_runs` | Every generation: complete input, algorithm version, progress and result |
| `sampling_plan_points` | Points with their first coordinates, decision, reason and the site made from them |
| `sampling_visits` | Visits to the field and their status |
| `sampling_visit_members` | The team of a visit |

STEP 12 adds 2 migrations (`2026_12_29_000001` and `000002`): 4 tables and 3 permissions. No existing record is changed. The
shapes need MySQL 8 ([MAPS.md](MAPS.md)).

| Table | Content |
|---|---|
| `map_layers` | Name, category, source, license, credit, style and status. Without an organization: a layer of the platform |
| `map_layer_versions` | Every import or upload with its file, counts and errors |
| `map_features` | The shapes: original geometry with SRID 4326 and spatial index, name, class and code |
| `map_views` | Saved views |

STEP 13 adds 2 migrations (`2026_12_30_000001` and `000002`): 2 tables, and `gis.analyze` and `gis.export` for Project
Managers. No existing record is changed ([SPATIAL.md](SPATIAL.md)).

| Table | Content |
|---|---|
| `spatial_analyses` | Method, data filters, settings, seed, state and progress. `mode` is live or snapshot; `source_id` names the analysis of a snapshot |
| `spatial_analysis_versions` | Every result with its data, settings, software versions and reason. Never changed |

STEP 14 adds 4 migrations (`2026_12_31_000001` to `000004`): new columns of `samples`, two of `measurements`, 7 tables, and
the sample permissions of Project Managers, and chromium VI beside total chromium. Nothing is deleted. *in_transit* becomes *sent_to_laboratory*, *analyzed* and
*archived* become *completed*, and the first line of the status history names the old status
([SAMPLES.md](SAMPLES.md#18-upgrading-from-step-13)).

| Table | Content |
|---|---|
| `sample_counters` | The last number of each ID format. It only goes up |
| `sample_status_changes` | From, to, time, person and reason. Never changed or deleted |
| `sample_containers` | Containers and their preservation. Each has a tracking code since STEP 15 |
| `sample_readings` | pH, temperature and other field readings |
| `preservation_rules` | Container, preservation and holding time by type and metal, with source and version |
| `sample_imports` | CSV files that run in the background, with progress |
| `saved_filters` | Own filters of a list |

STEP 15 adds 2 migrations (`2027_01_01_000001` and `000002`): 6 tables, new columns of `sample_containers` and the tracking
permissions. Nothing is deleted ([TRACKING.md](TRACKING.md#19-upgrading-from-step-14)).

| Table | Content |
|---|---|
| `tracking_codes` | Code (unique on the platform), container and status. `active_container_id` is unique, so a container has one code in use |
| `label_batches`, `label_batch_codes` | Label files and pre-printed batches: settings, progress, who and when, printed again |
| `custody_events` | Who recorded what, where and when. Never changed; `corrects_id` links a correction |
| `check_lists`, `check_list_items` | Batch lists and check lists; each container once per list |
| `sample_containers` | New: holder, last location, condition and event, taken from the newest custody event. Removed containers stay hidden |

STEP 16 adds 2 migrations (`2027_01_02_000001` and `000002`): 7 tables, two permissions, and new columns. Nothing is deleted
or changed ([FIELD.md](FIELD.md#22-upgrading-from-step-15)).

| Table | Content |
|---|---|
| `field_devices` | One browser of one person, its last sync, and whether it is blocked |
| `field_sessions` | A visit prepared on a device: when, last sync, and what waited then |
| `field_visit_sites` | Each site of a visit: not started, in progress, done or skipped with a reason |
| `field_notes` | Notes, corrections and comments. A correction names the note it corrects |
| `field_signatures` | Role, name, account, both times, fingerprint, signed text and the private picture. Never deleted |
| `field_sync_records` | One row per key that a phone sent, with the answer. It stops duplicates and keeps held records |
| `field_validation_results` | Open problems of a visit, with the reason that was given |
| `sampling_visits`, `sampling_plans` | New: start, pause, finish, lock, revision, PDF; what each visit needs |
| `samples`, `sample_containers`, `sampling_sites`, `custody_events`, `attachments` | New: UUID of the phone; source, altitude and time of a position; proposal; category, source and capture time of a photo |

STEP 17 adds 2 migrations (`2027_01_03_000001` and `000002`): 9 tables, two permissions, and new columns. Nothing is deleted
([CUSTODY.md](CUSTODY.md#23-upgrading-from-step-16)).

| Table | Content |
|---|---|
| `sample_transfer_items` | One container of a transfer: cooler, checks and result. `open_container_id` is unique, so a container is in one open transfer |
| `laboratory_members` | Who works in which laboratory |
| `storage_places` | Tree of places with code, responsible person, capacity and temperature range |
| `temperature_entries` | Typed temperatures of a place, or of a cooler on arrival, with the range at that moment |
| `custody_seals` | Seals; a number is unique in the organization |
| `analysis_uses` | Taken for analysis, metals, amount used and left, returned or used up |
| `disposals` | Request, decision by another person, record |
| `custody_problems` | Problems that were found, open or explained |
| `custody_exports` | PDF files and their progress |
| `sample_transfers`, `sample_containers`, `custody_events`, `laboratories`, `field_signatures`, `check_lists` | New columns: states, people, places and times; where a container is now; from and to, seal, fingerprints; temperature range and number format; signature of a transfer; stock check of a place |

STEP 18 adds 3 migrations (`2027_01_04_000001` to `000003`): 5 tables, two permissions, and new columns. Nothing is deleted
and every ID stays ([METALS.md](METALS.md#15-upgrading-from-step-17)).

| Table | Content |
|---|---|
| `metal_values` | One scientific value with unit, note, source, link, version, date and who checked it. Unique per metal, field and subject (the exact form of an IARC group) |
| `metal_versions` | Old and new value of every change, reason, person and time. Never changed or deleted |
| `organization_metals` | Favourite, place in the order and display units of an organization |
| `metal_groups`, `metal_group_items` | Saved groups |
| `heavy_metals`, `measurements` | New columns: organization, parent, type, state, confirmation, default units and version; the version of the metal a result was reported with (`metal_version`) |

STEP 19 adds 2 migrations (`2027_01_05_000001` and `000002`): 19 tables, new columns, and `laboratories.view` for the Viewer. Nothing is
deleted and every ID stays ([LABORATORY.md](LABORATORY.md#17-upgrading-from-step-18)).

| Table | Content |
|---|---|
| `laboratory_authorizations` | Who may use which method, for which samples and work, from when until when, approved by whom |
| `instrument_logs` | Logbook. An entry is never changed; a correction names the entry it corrects |
| `instrument_calibrations`, `calibration_permits` | Calibration and maintenance; one allowed use with late calibration |
| `method_analytes` | Metals in the list of a published method |
| `laboratory_methods`, `laboratory_method_versions`, `method_version_instruments` | Methods of a laboratory. An approved version is locked |
| `method_performances` | Limits, range, recovery, precision and uncertainty, as the laboratory entered them |
| `accreditation_bodies`, `accreditations`, `accreditation_scope_lines`, `accreditation_checks` | Certificates, what they cover, and what people saw on the official page |
| `laboratory_reports`, `laboratory_report_items`, `laboratory_report_checks`, `laboratory_report_messages` | Reports as documents, their containers, completeness check, questions and answers. `reports` holds the research reports |
| `laboratory_state_changes` | Changes of state of laboratories, method versions and reports |
| `laboratory_reminders` | One row for each reminder that was sent, so it is sent once |
| `laboratories`, `laboratory_members`, `instruments`, `analytical_methods` | New columns: profile, contacts, state and version; role, dates and people without an account; intervals, room and responsible person; source, kind, technique and organization |
| `analysis_uses`, `tracking_codes`, `attachments` | New columns: instrument, method version, authorization and permit of an analysis; code of an instrument; purpose and virus scan of a file |

Every migration has a `down()`. The full rollback restores the STEP 04 shape and data.

```bash
cd backend
php artisan migrate:status     # what has run
php artisan migrate            # apply new migrations
php artisan migrate:status
```

Never run `migrate:fresh` or `db:wipe` against `metalindex`: they delete all data. Back up
first when in doubt:

```bash
docker exec metalindex_mysql sh -c 'mysqldump -uroot -proot123 --single-transaction metalindex' > metalindex-backup.sql
```

---

## 10. Seeders

```bash
php artisan db:seed
```

| Seeder | Inserts | Key |
|---|---|---|
| RoleSeeder | The five platform roles | `slug` |
| PermissionSeeder | 114 permissions, and new permissions for their default roles | `slug`; changes by administrators are kept |
| HeavyMetalSeeder | The 12 standard metals and chromium VI, every value with its source ([METALS.md](METALS.md#2-standard-metals-and-their-sources)) | `symbol` among the standard metals; what a person changed is kept |
| PollutionIndexSeeder | HPI, HEI, CF, PLI, EF, Igeo, Nemerow, Custom: formula text and original reference, version 1.0 | `code` + `version` |
| AnalyticalMethodSeeder | Eleven published methods of the U.S. EPA with their sources ([LABORATORY.md](LABORATORY.md#published-methods)) | `method_code` among the shared methods; what a person changed is kept |
| ReferenceStandardSeeder | WHO drinking-water guideline values (7) and Turekian & Wedepohl (1961) average shale background (12) | authority + document; limit scope |

All seeders are idempotent. They create no users, projects, samples or measurements, and no
classification thresholds. The index references are the commonly cited original sources; the
research team should verify them against the editions they follow.

Re-running PermissionSeeder adds permissions that are new and never overwrites what an administrator
changed. The defaults live in `app/Support/Access/PermissionCatalogue.php`; the Roles & Permissions
page can reset a role to them.

---

## 11. Testing

```bash
php artisan test                         # SQLite in memory
```

Against the Docker MySQL **test** database (covers spatial columns and CHECK constraints):

```bash
DB_CONNECTION=mysql DB_PORT=3307 DB_DATABASE=metalindex_testing DB_USERNAME=root DB_PASSWORD=root123 php artisan test
```

| Suite | Covers |
|---|---|
| `Feature/Database/SchemaTest` | all tables exist, renamed STEP 03 tables, users columns, system roles, unique pivots and versions, DOI uniqueness, soft deletes, spatial point and coordinate checks (MySQL) |
| `Feature/Database/RelationshipsTest` | every relationship group from the spec, both directions, including pivots and polymorphic relations |
| `Feature/Database/DatabaseIntegrityTest` | invalid foreign keys rejected, RESTRICT deletes, composite sample/site key, per-parent unique codes, 409 mapping |
| `Feature/Database/ScientificHistoryTest` | exact decimals and units, NULL not zero, approval freezing, append-only versions/logs/transfers, superseded results |
| `Feature/Database/SeederTest` | idempotency, catalogues, no fabricated data, role mapping |
| `Feature/Api/V1/MetalApiTest`, `StandardApiTest` | the reference-data API on the new tables |
| `Feature/Tenancy/ExistingDataMigrationTest` | the STEP 08 migrations with existing records: filled, unlinked, duplicate codes |
| `Feature/Tenancy/TenancyGuardTest` | every table with `organization_id` has the trait, an index and the composite keys |
| `Feature/Auth/*` | STEP 04 authentication, now with role_user |
