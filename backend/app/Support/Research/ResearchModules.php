<?php

namespace App\Support\Research;

use App\Enums;
use App\Models;
use App\Support\CommonRules;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * The research records with the usual list, create, edit and archive endpoints
 * (RecordController). Who may do what: App\Policies\RecordPolicy and LaboratoryPolicy.
 */
final class ResearchModules
{
    /** Also the names in the routes. */
    public const NAMES = [
        'projects', 'sampling-sites', 'samples', 'sample-transfers', 'laboratories', 'instruments', 'analytical-methods', 'measurements',
        'qaqc-records', 'datasets', 'analyses', 'index-results', 'reports', 'research-notes', 'citations', 'tasks',
    ];

    /** Made by a calculation or an upload, not with the ordinary form. */
    public const CREATED_ELSEWHERE = ['datasets', 'analyses', 'index-results', 'reports'];

    /** Never edited: a new calculation makes a new record. */
    public const NOT_EDITABLE = ['sample-transfers', 'analyses', 'index-results'];

    public static function get(string $name): Module
    {
        $text = fn (int $max = 255) => ['nullable', 'string', "max:{$max}"];
        $code = fn (string $model, string $column, ?Model $record) => ['nullable', 'string', 'max:50', 'regex:/^[\pL\pN._\/-]+$/u', TenantRule::unique($model, $column)->ignore($record)];
        $project = ['required', 'integer'];
        $amount = ['nullable', ...CommonRules::concentration()];

        return match ($name) {
            'projects' => new Module(
                Models\Project::class, 'Project', ['manager:id,name'], ['name', 'project_code'], ['status'],
                fn (?Model $r) => [
                    'name' => ['required', 'string', 'max:255'], 'project_code' => $code(Models\Project::class, 'project_code', $r),
                    'description' => ['required', 'string', 'max:5000'], 'objectives' => $text(5000),
                    'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
                    'status' => [Rule::enum(Enums\ProjectStatus::class)],
                ],
                code: ['project_code', 'P'], author: 'project_manager_id',
            ),
            'sampling-sites' => new Module(
                Models\SamplingSite::class, 'Sampling site', ['project:id,name'], ['site_name', 'site_code', 'district', 'city'], ['project_id', 'site_type', 'site_status'],
                fn (?Model $r) => [
                    'project_id' => $project, 'site_name' => ['required', 'string', 'max:255'], 'site_code' => $code(Models\SamplingSite::class, 'site_code', $r),
                    'site_type' => ['required', Rule::enum(Enums\SiteType::class)], 'sampling_environment' => ['required', Rule::enum(Enums\EnvironmentalMedium::class)],
                    'latitude' => ['required', ...CommonRules::latitude()], 'longitude' => ['required', ...CommonRules::longitude()],
                    'elevation' => ['nullable', 'numeric', 'between:-500,9000'], 'address' => $text(), 'city' => $text(100), 'district' => $text(100),
                    'country' => ['required', ...CommonRules::countryCode()], 'description' => $text(5000), 'site_status' => [Rule::enum(Enums\SiteStatus::class)],
                ],
                fixed: ['project_id'], code: ['site_code', 'ST'], author: 'created_by',
            ),
            'samples' => new Module(
                Models\Sample::class, 'Sample', ['project:id,name', 'samplingSite:id,site_name,site_code', 'collector:id,name'],
                ['sample_code', 'sample_description', 'samplingSite.site_name'], ['project_id', 'sampling_site_id', 'sample_type', 'status'],
                fn (?Model $r) => [
                    'project_id' => $project, 'sampling_site_id' => ['required', 'integer'], 'sample_code' => $code(Models\Sample::class, 'sample_code', $r),
                    'sample_type' => ['required', Rule::enum(Enums\SampleType::class)], 'collection_date' => ['required', ...CommonRules::pastDate()],
                    'collection_time' => ['nullable', 'date_format:H:i'], 'sample_description' => $text(5000), 'sample_depth' => ['nullable', 'numeric', 'between:0,100000'],
                    'depth_unit' => ['nullable', 'required_with:sample_depth', Rule::in(['cm', 'm'])], 'sample_temperature' => ['nullable', 'numeric', 'between:-50,150'],
                    'preservation_method' => $text(), 'container_type' => $text(100), 'sample_quantity' => ['nullable', 'numeric', 'between:0,1000000'],
                    'quantity_unit' => ['nullable', 'required_with:sample_quantity', Rule::in(['mL', 'L', 'g', 'kg'])], 'status' => [Rule::enum(Enums\SampleStatus::class)],
                ],
                fixed: ['project_id'], code: ['sample_code', 'S'], author: 'collected_by',
            ),
            'sample-transfers' => new Module(
                Models\SampleTransfer::class, 'Transfer', ['sample:id,sample_code,project_id,status', 'sender:id,name', 'receiver:id,name'],
                ['to_location', 'from_location', 'sample.sample_code'], ['sample_id'],
                fn () => [
                    'sample_id' => ['required', 'integer'], 'from_location' => $text(), 'to_location' => ['required', 'string', 'max:255'],
                    'transfer_date' => ['required', 'date', 'before_or_equal:tomorrow'], 'transfer_condition' => $text(), 'remarks' => $text(5000),
                ],
                author: 'transferred_by',
            ),
            'laboratories' => new Module(
                Models\Laboratory::class, 'Laboratory', [], ['name', 'laboratory_code', 'city'], ['status'],
                fn (?Model $r) => [
                    'name' => ['required', 'string', 'max:255'], 'laboratory_code' => $code(Models\Laboratory::class, 'laboratory_code', $r),
                    'accreditation_number' => $text(100), 'accreditation_body' => $text(150), 'email' => ['nullable', ...CommonRules::email()], 'phone' => $text(40),
                    'address' => $text(), 'city' => $text(100), 'country' => ['required', ...CommonRules::countryCode()], 'status' => [Rule::enum(Enums\RecordStatus::class)],
                ],
                code: ['laboratory_code', 'LAB'],
            ),
            'instruments' => new Module(
                Models\Instrument::class, 'Instrument', ['laboratory:id,name'], ['name', 'instrument_code', 'serial_number'], ['laboratory_id', 'operational_status'],
                fn (?Model $r) => [
                    'laboratory_id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:255'], 'instrument_code' => $code(Models\Instrument::class, 'instrument_code', $r),
                    'instrument_type' => ['required', 'string', 'max:50'], 'manufacturer' => $text(100), 'model' => $text(100), 'serial_number' => $text(100),
                    'calibration_date' => ['nullable', 'date_format:Y-m-d'], 'next_calibration_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:calibration_date'],
                    'operational_status' => [Rule::enum(Enums\InstrumentStatus::class)], 'remarks' => $text(5000),
                ],
                code: ['instrument_code', 'INS'],
            ),
            'analytical-methods' => new Module(
                Models\AnalyticalMethod::class, 'Method', [], ['name', 'method_code', 'technique'], ['status'],
                fn (?Model $r) => [
                    'name' => ['required', 'string', 'max:255'], 'method_code' => $code(Models\AnalyticalMethod::class, 'method_code', $r), 'technique' => ['required', 'string', 'max:100'],
                    'description' => $text(5000), 'reference_standard' => $text(), 'digestion_method' => $text(), 'detection_range' => $text(100),
                    'version' => ['string', 'max:20'], 'status' => [Rule::enum(Enums\RecordStatus::class)],
                ],
                code: ['method_code', 'M'],
            ),
            'measurements' => new Module(
                Models\Measurement::class, 'Result',
                ['sample:id,sample_code,sample_type,project_id,sampling_site_id', 'heavyMetal:id,symbol,name', 'laboratory:id,name', 'analyticalMethod:id,name', 'instrument:id,name', 'analyst:id,name', 'validator:id,name'],
                ['sample.sample_code', 'heavyMetal.symbol', 'heavyMetal.name', 'remarks'], ['sample_id', 'heavy_metal_id', 'laboratory_id', 'measurement_status', 'validation_status'],
                fn () => [
                    'sample_id' => ['required', 'integer'], 'heavy_metal_id' => ['required', 'integer', Rule::exists('heavy_metals', 'id')],
                    'laboratory_id' => ['required', 'integer'], 'instrument_id' => ['nullable', 'integer'], 'analytical_method_id' => ['required', 'integer'],
                    'measured_value' => ['nullable', 'required_without:value_qualifier', ...CommonRules::concentration()],
                    'value_qualifier' => ['nullable', Rule::in(['<LOD'])], 'unit' => ['required', ...CommonRules::concentrationUnit()],
                    'detection_limit' => ['nullable', 'required_with:value_qualifier', ...CommonRules::concentration()], 'quantification_limit' => $amount, 'measurement_uncertainty' => $amount,
                    'measurement_date' => ['required', ...CommonRules::pastDate()], 'replicate_number' => ['integer', 'between:1,100'], 'remarks' => $text(5000),
                ],
                fixed: ['sample_id'], limit: fn (Builder $q, ProjectAccess $a) => $a->seesUnapproved() ? null : $q->where('validation_status', Enums\ValidationStatus::Approved), author: 'analyst_id',
            ),
            'qaqc-records' => new Module(
                Models\QAQCRecord::class, 'QA/QC record', ['sample:id,sample_code,project_id', 'measurement:id,sample_id', 'laboratory:id,name', 'analyst:id,name', 'reviewer:id,name'],
                ['parameter', 'sample.sample_code', 'acceptance_criteria'], ['sample_id', 'laboratory_id', 'record_type', 'result_status'],
                fn () => [
                    'sample_id' => ['required', 'integer'], 'laboratory_id' => ['required', 'integer'], 'record_type' => ['required', Rule::enum(Enums\QaqcRecordType::class)],
                    'parameter' => ['required', 'string', 'max:100'], 'expected_value' => $amount, 'observed_value' => $amount, 'acceptance_criteria' => $text(), 'remarks' => $text(5000),
                ],
                fixed: ['sample_id'], author: 'analyst_id',
            ),
            'datasets' => new Module(
                Models\Dataset::class, 'Dataset', ['project:id,name', 'uploader:id,name'], ['name', 'dataset_code', 'description'], ['project_id', 'status', 'source_type'],
                fn (?Model $r) => [
                    'project_id' => $project, 'name' => ['required', 'string', 'max:255'], 'dataset_code' => $code(Models\Dataset::class, 'dataset_code', $r), 'description' => $text(5000),
                    'source_type' => ['required', Rule::enum(Enums\DatasetSourceType::class)], 'status' => [Rule::in(['draft', 'validated', 'published', 'archived'])],
                ],
                fixed: ['project_id'], code: ['dataset_code', 'D'], author: 'uploaded_by',
                limit: fn (Builder $q, ProjectAccess $a) => $a->seesUnapproved() ? null : $q->whereIn('status', [Enums\DatasetStatus::Validated, Enums\DatasetStatus::Published]),
            ),
            'analyses' => new Module(
                Models\Analysis::class, 'Analysis', ['project:id,name', 'creator:id,name'], ['name', 'analysis_code'], ['project_id', 'analysis_type'],
                fn () => [], code: ['analysis_code', 'A'], author: 'created_by',
            ),
            'index-results' => new Module(
                Models\IndexResult::class, 'Index result', ['pollutionIndex:id,code,name', 'sample:id,sample_code', 'samplingSite:id,site_name', 'analysis:id,name,project_id'],
                ['classification', 'sample.sample_code', 'samplingSite.site_name', 'pollutionIndex.code'], ['analysis_id', 'pollution_index_id', 'sample_id'], fn () => [],
                limit: fn (Builder $q) => $q->where('calculation_status', Enums\CalculationStatus::Completed), // not the runs before the newest
            ),
            'reports' => new Module(
                Models\Report::class, 'Report', ['project:id,name', 'generator:id,name', 'approver:id,name'], ['title', 'report_code'], ['project_id', 'status', 'report_type'],
                fn (?Model $r) => [
                    'project_id' => $project, 'title' => ['required', 'string', 'max:255'], 'report_code' => $code(Models\Report::class, 'report_code', $r),
                    'report_type' => ['required', Rule::enum(Enums\ReportType::class)], 'description' => $text(5000),
                ],
                fixed: ['project_id'], code: ['report_code', 'R'], author: 'generated_by',
                limit: fn (Builder $q, ProjectAccess $a) => $a->seesUnapproved() ? null : $q->whereIn('status', [Enums\ReportStatus::Approved, Enums\ReportStatus::Published]),
            ),
            'research-notes' => new Module(
                Models\ResearchNote::class, 'Note', ['project:id,name', 'author:id,name'], ['title', 'content'], ['project_id', 'note_type'],
                fn () => [
                    'project_id' => $project, 'title' => ['required', 'string', 'max:255'], 'content' => ['required', 'string', 'max:50000'],
                    'note_type' => [Rule::enum(Enums\ResearchNoteType::class)], 'is_private' => ['boolean'],
                ],
                fixed: ['project_id'], author: 'user_id',
            ),
            'citations' => new Module(
                Models\Citation::class, 'Citation', ['project:id,name'], ['title', 'authors', 'journal', 'doi'], ['project_id', 'publication_year'],
                fn () => [
                    'project_id' => $project, 'title' => ['required', 'string', 'max:500'], 'authors' => $text(5000), 'publication_year' => ['nullable', 'integer', 'between:1500,'.(date('Y') + 1)],
                    'journal' => $text(), 'publisher' => $text(), 'doi' => $text(), 'url' => ['nullable', 'url:http,https', 'max:2048'], 'reference_text' => $text(5000),
                ],
                fixed: ['project_id'],
            ),
            'tasks' => new Module(
                Models\ProjectTask::class, 'Task', ['project:id,name', 'assignee:id,name'], ['title', 'description'], ['project_id', 'kind', 'status', 'assigned_to'],
                fn () => [
                    'project_id' => $project, 'kind' => ['required', Rule::in(['task', 'sampling'])], 'title' => ['required', 'string', 'max:255'], 'description' => $text(5000),
                    'assigned_to' => ['nullable', 'integer', TenantRule::memberUser()], 'due_date' => ['nullable', 'date_format:Y-m-d'],
                ],
                fixed: ['project_id', 'kind'], author: 'created_by',
            ),
        };
    }
}
