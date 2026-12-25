// What each list of research records shows and asks for. The API has the same rules
// (backend: App\Support\Research\ResearchModules) and decides on every request.
import {
  BadgeCheck, ClipboardList, Database, Download, FileUp, Flag, FlaskConical, FolderKanban, Gauge, MapPin, Microscope, NotebookPen, PackageCheck, PenLine, Quote, Ruler, ShieldCheck, TestTube, Truck,
} from 'lucide-react'
import { api } from '../../lib/api.js'
import { downloadFromApi } from '../../components/access/ui.jsx'
import { ICON_BTN, today } from '../../components/dashboard/ui.jsx'
import { amount } from '../../components/research/fields.jsx'
import { PROJECT, Status } from '../../components/research/RecordPage.jsx'
import * as R from '../../lib/research.js'

const text = (key, label, extra) => ({ key, label, ...extra })
const area = (key, label, extra) => ({ key, label, type: 'textarea', ...extra })
const number = (key, label, extra) => ({ key, label, type: 'number', ...extra })
const date = (key, label, extra) => ({ key, label, type: 'date', ...extra })
const choice = (key, label, options, extra) => ({ key, label, type: 'select', options, ...extra })
const code = (key, prefix) => ({ key, label: 'Code', hint: `Leave empty for the next number, e.g. ${prefix}-0001.` })
const record = (key, label, path, name, relation, extra = {}) => ({ key, label, type: 'record', record: { path: () => path, name, relation, ...extra.record }, ...Object.fromEntries(Object.entries(extra).filter(([k]) => k !== 'record')) })
const filter = (key, all, options) => ({ key, all, options })
const coordinates = (s) => `${s.latitude}, ${s.longitude}`
const ACTIVE = { params: () => ({ status: 'active' }) }

export const PROJECTS = {
  path: 'projects', icon: FolderKanban, title: 'Projects', one: 'project', desc: 'Research projects you belong to. Sites, samples, results and reports are part of a project.', empty: 'Start with a project: everything else belongs to one.',
  name: (r) => r.name, href: (r) => `/dashboard/projects/${r.id}`, after: (r) => `/dashboard/projects/${r.id}`,
  columns: [['Name', (r) => r.name], ['Code', (r) => r.project_code], ['Manager', (r) => r.manager?.name], ['Start', (r, p) => R.fmtDay(r.start_date, p)], ['End', (r, p) => R.fmtDay(r.end_date, p)], ['Status', (r) => <Status value={r.status} />]],
  filters: [filter('status', 'All statuses', R.PROJECT_STATUS)],
  fields: [
    text('name', 'Name', { required: true }), code('project_code', 'P'), area('description', 'Description', { required: true }), area('objectives', 'Objectives'),
    date('start_date', 'Start', { required: true }), date('end_date', 'End'), choice('status', 'Status', R.PROJECT_STATUS, { initial: 'planning' }),
  ],
}

export const SITES = {
  path: 'sampling-sites', icon: MapPin, title: 'Sampling sites', one: 'sampling site', desc: 'Places where samples are taken.', empty: 'Add the first place where you take samples.', project: true, attach: 'sampling_site',
  name: (r) => r.site_name,
  columns: [['Name', (r) => r.site_name], ['Code', (r) => r.site_code], ['Project', (r) => r.project?.name], ['Type', (r) => R.labelOf(R.SITE_TYPES, r.site_type)], ['District', (r) => r.district ?? r.city], ['Position', coordinates], ['Status', (r) => <Status value={r.site_status} />]],
  filters: [filter('site_type', 'All types', R.SITE_TYPES), filter('site_status', 'All statuses', R.SITE_STATUS)],
  preset: ({ org }) => ({ country: org.country }),
  fields: [
    PROJECT, text('site_name', 'Name', { required: true }), code('site_code', 'ST'), choice('site_type', 'Type', R.SITE_TYPES, { required: true }), choice('sampling_environment', 'What is sampled', R.ENVIRONMENTS, { required: true }),
    { key: 'coordinates', type: 'coordinates' }, number('elevation', 'Elevation (m)'), text('address', 'Address'), text('city', 'City'), text('district', 'District'), { key: 'country', label: 'Country', type: 'country', required: true },
    choice('site_status', 'Status', R.SITE_STATUS, { initial: 'active' }), area('description', 'Notes'),
  ],
  details: (r) => [
    ['Project', r.project?.name], ['Code', r.site_code], ['Type', R.labelOf(R.SITE_TYPES, r.site_type)], ['Sampled', R.labelOf(R.ENVIRONMENTS, r.sampling_environment)], ['Position', coordinates(r)], ['Elevation', amount(r.elevation, 'm')],
    ['Address', [r.address, r.city, r.district, r.country].filter(Boolean).join(', ')], ['Status', <Status key="s" value={r.site_status} />], ['Notes', r.description, true],
  ],
}

const SITE_OF_PROJECT = {
  key: 'sampling_site_id', label: 'Sampling site', type: 'record', required: true,
  record: { path: (v) => (v.project_id ? '/sampling-sites' : null), params: (v) => ({ project_id: v.project_id }), name: (s) => `${s.site_name} (${s.site_code})`, relation: 'sampling_site', empty: 'Choose a project with a sampling site first.' },
}

export const SAMPLES = {
  path: 'samples', icon: TestTube, title: 'Samples', one: 'sample', newLabel: 'Register sample', submitLabel: 'Register', desc: 'Collected samples and where they are now.', empty: 'Register a sample after it was collected.', project: true, attach: 'sample',
  name: (r) => r.sample_code,
  columns: [['Code', (r) => r.sample_code], ['Project', (r) => r.project?.name], ['Site', (r) => r.sampling_site?.site_name], ['Type', (r) => R.labelOf(R.SAMPLE_TYPES, r.sample_type)], ['Collected', (r, p) => R.fmtDay(r.collection_date, p)], ['By', (r) => r.collector?.name], ['Status', (r) => <Status value={r.status} />]],
  filters: [filter('sample_type', 'All types', R.SAMPLE_TYPES), filter('status', 'All statuses', R.SAMPLE_STATUS)],
  import: { path: '/samples/import', permission: 'field_data.import', title: 'Import field data', columns: ['site_code', 'sample_code', 'sample_type', 'collection_date'], example: 'ST-0001,,surface_water,2026-01-31' },
  fields: [
    PROJECT, { ...SITE_OF_PROJECT, when: (r) => !r }, code('sample_code', 'S'), choice('sample_type', 'Type', R.SAMPLE_TYPES, { required: true }), date('collection_date', 'Collected on', { required: true, max: today() }), { key: 'collection_time', label: 'Time', type: 'time' },
    number('sample_depth', 'Depth'), choice('depth_unit', 'Unit of depth', [['cm', 'cm'], ['m', 'm']]), number('sample_quantity', 'Amount'), choice('quantity_unit', 'Unit of amount', [['mL', 'mL'], ['L', 'L'], ['g', 'g'], ['kg', 'kg']]),
    number('sample_temperature', 'Temperature (°C)'), text('container_type', 'Container'), text('preservation_method', 'Preservation'), choice('status', 'Status', R.SAMPLE_STATUS, { initial: 'collected', onlyEdit: true }), area('sample_description', 'Notes'),
  ],
  details: (r, { p }) => [
    ['Project', r.project?.name], ['Site', r.sampling_site && `${r.sampling_site.site_name} (${r.sampling_site.site_code})`], ['Type', R.labelOf(R.SAMPLE_TYPES, r.sample_type)], ['Status', <Status key="s" value={r.status} />],
    ['Collected', `${R.fmtDay(r.collection_date, p)}${r.collection_time ? `, ${r.collection_time.slice(0, 5)}` : ''}`], ['Collected by', r.collector?.name], ['Depth', amount(r.sample_depth, r.depth_unit, p)], ['Amount', amount(r.sample_quantity, r.quantity_unit, p)],
    ['Temperature', amount(r.sample_temperature, '°C', p)], ['Container', r.container_type], ['Preservation', r.preservation_method], ['At the laboratory', r.received_at_lab_at && R.fmtTime(r.received_at_lab_at, p)], ['Notes', r.sample_description, true],
  ],
  more: (r, { p }) => (
    <section aria-label="Chain of custody" className="mt-5">
      <h3 className="font-display text-[15px] font-semibold text-ink">Chain of custody</h3>
      {r.transfers.length === 0 ? <p className="py-3 text-[13px] text-ink/60">Not handed over yet.</p> : (
        <ol className="mt-1 divide-y divide-ink/8 text-[13px] text-ink">
          {r.transfers.map((t) => (
            <li key={t.id} className="py-2">
              {R.fmtDay(t.transfer_date, p)}: {t.from_location ? `${t.from_location} to ` : 'to '}<strong>{t.to_location}</strong>, by {t.sender?.name ?? 'unknown'}
              <span className="block text-ink/65">{t.receiver ? `Received by ${t.receiver.name}. Condition: ${t.sample_condition}` : 'Not received yet'}</span>
            </li>
          ))}
        </ol>
      )}
    </section>
  ),
}

const SAMPLE = record('sample_id', 'Sample', '/samples', (s) => `${s.sample_code} · ${s.sampling_site?.site_name ?? ''}`, 'sample', { required: true, fixed: true, record: { empty: 'Samples are registered on the page Samples.' } })

export const TRANSFERS = {
  path: 'sample-transfers', icon: Truck, title: 'Transfers', one: 'transfer', newLabel: 'Record transfer', desc: '', empty: 'Record a transfer when a sample changes hands.', project: true,
  name: (r) => r.sample?.sample_code,
  columns: [['Sample', (r) => r.sample?.sample_code], ['From', (r) => r.from_location], ['To', (r) => r.to_location], ['Date', (r, p) => R.fmtDay(r.transfer_date, p)], ['Handed over by', (r) => r.sender?.name], ['Received by', (r) => r.receiver?.name], ['Condition', (r) => r.sample_condition ?? r.transfer_condition]],
  fields: [SAMPLE, date('transfer_date', 'Date', { required: true, initial: today() }), text('from_location', 'From'), text('to_location', 'To', { required: true }), text('transfer_condition', 'Condition', { hint: 'e.g. cooled at 4 °C, sealed' }), area('remarks', 'Notes')],
  steps: [{
    key: 'receive', label: 'Receive', icon: PackageCheck, can: 'receive', title: (r) => `Receive ${r.sample?.sample_code}`, submitLabel: 'Save',
    fields: [choice('accepted', 'Decision', [['1', 'Accept'], ['0', 'Reject']], { required: true, initial: '1' }), text('sample_condition', 'Condition on arrival', { required: true, hint: 'When a sample is rejected, its collector gets this text.' }), area('remarks', 'Notes')],
    send: (r, v) => api.post(`/sample-transfers/${r.id}/receive`, { ...v, accepted: v.accepted === '1' }),
  }],
}

export const LABORATORIES = {
  path: 'laboratories', icon: Microscope, title: 'Laboratories', one: 'laboratory', empty: 'Add the laboratory that analyses your samples.', name: (r) => r.name,
  columns: [['Name', (r) => r.name], ['Code', (r) => r.laboratory_code], ['City', (r) => r.city], ['Country', (r) => r.country], ['Accreditation', (r) => r.accreditation_number], ['Status', (r) => <Status value={r.status} />]],
  filters: [filter('status', 'All statuses', R.RECORD_STATUS)], preset: ({ org }) => ({ country: org.country }),
  fields: [
    text('name', 'Name', { required: true }), code('laboratory_code', 'LAB'), text('accreditation_number', 'Accreditation number'), text('accreditation_body', 'Accredited by'), text('email', 'Email', { type: 'email' }), text('phone', 'Phone'),
    text('address', 'Address'), text('city', 'City'), { key: 'country', label: 'Country', type: 'country', required: true }, choice('status', 'Status', R.RECORD_STATUS, { initial: 'active' }),
  ],
  details: (r) => [['Code', r.laboratory_code], ['Status', <Status key="s" value={r.status} />], ['Accreditation', [r.accreditation_number, r.accreditation_body].filter(Boolean).join(', ')], ['Email', r.email], ['Phone', r.phone], ['Address', [r.address, r.city, r.country].filter(Boolean).join(', ')]],
}
const LABORATORY = record('laboratory_id', 'Laboratory', '/laboratories', (l) => l.name, 'laboratory', { required: true, record: { ...ACTIVE, empty: 'Laboratories are added on the page Laboratories.' } })

export const INSTRUMENTS = {
  path: 'instruments', icon: Gauge, title: 'Instruments', one: 'instrument', empty: 'Add the instruments used for measurements.', name: (r) => r.name,
  columns: [
    ['Name', (r) => r.name], ['Code', (r) => r.instrument_code], ['Type', (r) => r.instrument_type], ['Laboratory', (r) => r.laboratory?.name], ['Calibrated', (r, p) => R.fmtDay(r.calibration_date, p)],
    ['Next calibration', (r, p) => (r.next_calibration_date && r.next_calibration_date < today() ? <span className="font-semibold text-red-700">{R.fmtDay(r.next_calibration_date, p)} (overdue)</span> : R.fmtDay(r.next_calibration_date, p))], ['Status', (r) => <Status value={r.operational_status} />],
  ],
  filters: [filter('operational_status', 'All statuses', R.INSTRUMENT_STATUS)],
  fields: [
    LABORATORY, text('name', 'Name', { required: true }), code('instrument_code', 'INS'), text('instrument_type', 'Type', { required: true, hint: 'e.g. ICP-MS, AAS, XRF' }), text('manufacturer', 'Manufacturer'), text('model', 'Model'), text('serial_number', 'Serial number'),
    choice('operational_status', 'Status', R.INSTRUMENT_STATUS, { initial: 'operational' }), date('calibration_date', 'Calibrated on'), date('next_calibration_date', 'Next calibration'), area('remarks', 'Notes on maintenance'),
  ],
  details: (r, { p }) => [['Laboratory', r.laboratory?.name], ['Code', r.instrument_code], ['Type', r.instrument_type], ['Model', [r.manufacturer, r.model].filter(Boolean).join(' ')], ['Serial number', r.serial_number], ['Status', <Status key="s" value={r.operational_status} />], ['Calibrated', R.fmtDay(r.calibration_date, p)], ['Next calibration', R.fmtDay(r.next_calibration_date, p)], ['Notes', r.remarks, true]],
}

export const METHODS = {
  path: 'analytical-methods', icon: Ruler, title: 'Methods', one: 'method', empty: 'Add the analytical methods of your laboratories.', name: (r) => r.name,
  columns: [['Name', (r) => r.name], ['Code', (r) => r.method_code], ['Technique', (r) => r.technique], ['Reference', (r) => r.reference_standard], ['Version', (r) => r.version], ['Status', (r) => <Status value={r.status} />]],
  filters: [filter('status', 'All statuses', R.RECORD_STATUS)],
  fields: [
    text('name', 'Name', { required: true }), code('method_code', 'M'), text('technique', 'Technique', { required: true, hint: 'e.g. ICP-MS' }), text('reference_standard', 'Reference', { hint: 'e.g. EPA 200.8' }), text('digestion_method', 'Digestion'), text('detection_range', 'Detection range'),
    text('version', 'Version', { initial: '1.0' }), choice('status', 'Status', R.RECORD_STATUS, { initial: 'active' }), area('description', 'Description'),
  ],
  details: (r) => [['Code', r.method_code], ['Technique', r.technique], ['Reference', r.reference_standard], ['Digestion', r.digestion_method], ['Detection range', r.detection_range], ['Version', r.version], ['Description', r.description, true]],
}

const BELOW = (v) => v.value_qualifier === '<LOD'
export const REVIEW_STEP = {
  key: 'review', label: 'Review', icon: BadgeCheck, can: 'approve', title: (r) => `Review ${r.heavy_metal?.symbol} in ${r.sample?.sample_code}`, submitLabel: 'Save review',
  fields: [
    choice('decision', 'Decision', [['approved', 'Approve: may be used in research'], ['flagged', 'Flag: measure again'], ['rejected', 'Reject']], { required: true, initial: 'approved' }),
    area('reason', 'Reason', { required: true, show: (v) => v.decision !== 'approved', hint: 'The analyst gets this text.' }),
  ],
  send: (r, v) => api.post(`/measurements/${r.id}/review`, v),
}
export const MEASUREMENTS = {
  path: 'measurements', icon: FlaskConical, title: 'Measurements', one: 'result', newLabel: 'Enter result', desc: 'Laboratory results. An analyst signs off, a project manager approves; calculations use approved results only.', empty: 'Enter the first laboratory result.', project: true, attach: 'measurement',
  name: (r) => `${r.heavy_metal?.symbol} in ${r.sample?.sample_code}`,
  columns: [
    ['Sample', (r) => r.sample?.sample_code], ['Metal', (r) => `${r.heavy_metal?.name} (${r.heavy_metal?.symbol})`], ['Result', (r, p) => <span className="whitespace-nowrap tabular-nums">{R.fmtResult(r, p)}</span>], ['Laboratory', (r) => r.laboratory?.name], ['Measured', (r, p) => R.fmtDay(r.measurement_date, p)],
    ['Signed off', (r) => (r.measurement_status === 'pending' ? 'Not yet' : 'Yes')], ['Review', (r) => <Status value={r.validation_status} />],
  ],
  filters: [filter('validation_status', 'All reviews', R.REVIEW_STATUS), filter('measurement_status', 'Signed off or not', [['pending', 'Not signed off'], ['completed', 'Signed off']])],
  import: { path: '/measurements/import', permission: 'measurements.import', title: 'Import results', columns: ['sample_code', 'metal', 'value', 'unit', 'detection_limit', 'date', 'laboratory_code', 'method_code'], example: 'S-0001,Pb,0.012,mg/L,0.001,2026-01-31,LAB-0001,M-0001' },
  preset: ({ p }) => ({ unit: p.water_unit }),
  clean: (v) => (BELOW(v) ? { ...v, measured_value: '' } : v),
  fields: [
    { ...SAMPLE, record: { ...SAMPLE.record, pick: (s, set) => ['soil', 'sediment'].includes(s.sample_type) && set('unit', 'mg/kg') } },
    record('heavy_metal_id', 'Metal', '/metals', (m) => `${m.name} (${m.symbol})`, 'heavy_metal', { required: true }), LABORATORY, record('analytical_method_id', 'Method', '/analytical-methods', (m) => m.name, 'analytical_method', { required: true, record: { ...ACTIVE, empty: 'Methods are added on the page Laboratories.' } }),
    { key: 'instrument_id', label: 'Instrument', type: 'record', record: { path: (v) => (v.laboratory_id ? '/instruments' : null), params: (v) => ({ laboratory_id: v.laboratory_id }), name: (i) => i.name, relation: 'instrument', empty: 'Choose a laboratory first.' } },
    choice('value_qualifier', 'Kind of result', [['', 'Measured value'], ['<LOD', 'Below the detection limit']], { initial: undefined, plain: true }),
    number('measured_value', 'Value', { required: true, show: (v) => !BELOW(v) }), choice('unit', 'Unit', R.UNITS, { required: true }), number('detection_limit', 'Detection limit'), number('quantification_limit', 'Quantification limit'),
    number('measurement_uncertainty', 'Uncertainty'), date('measurement_date', 'Measured on', { required: true, max: today() }), number('replicate_number', 'Replicate', { initial: 1 }), area('remarks', 'Notes'),
    area('reason', 'Reason for the correction', { required: true, when: (r) => !!r && r.measurement_status !== 'pending', hint: 'This result is signed off. The correction is recorded and has to be reviewed again.' }),
  ],
  details: (r, { p }) => [
    ['Sample', r.sample?.sample_code], ['Metal', r.heavy_metal?.name], ['Result', R.fmtResult(r, p)], ['Uncertainty', amount(r.measurement_uncertainty, R.showUnit(r.unit), p)], ['Detection limit', amount(r.detection_limit, R.showUnit(r.unit), p)], ['Quantification limit', amount(r.quantification_limit, R.showUnit(r.unit), p)],
    ['Laboratory', r.laboratory?.name], ['Instrument', r.instrument?.name], ['Method', r.analytical_method?.name], ['Measured', R.fmtDay(r.measurement_date, p)], ['Analyst', r.analyst?.name], ['Replicate', r.replicate_number], ['Review', <Status key="s" value={r.validation_status} />], ['Reviewed by', r.validator?.name], ['Notes', r.remarks, true],
  ],
  steps: [
    { key: 'sign-off', label: 'Sign off', icon: PenLine, can: 'sign_off', title: (r) => `Sign off ${r.heavy_metal?.symbol} in ${r.sample?.sample_code}`, text: ['You confirm that this result is right.', 'Afterwards it can only be corrected with a reason.'], send: (r) => api.post(`/measurements/${r.id}/sign-off`) },
    REVIEW_STEP,
    // A laboratory may flag, but not approve.
    { ...REVIEW_STEP, key: 'flag', label: 'Flag', icon: Flag, can: (r) => r.can?.flag && !r.can.approve, title: (r) => `Flag ${r.heavy_metal?.symbol} in ${r.sample?.sample_code}`, submitLabel: 'Flag result', fields: [area('reason', 'What looks wrong?', { required: true })], send: (r, v) => api.post(`/measurements/${r.id}/review`, { ...v, decision: 'flagged' }) },
  ],
}

export const QAQC = {
  path: 'qaqc-records', icon: ShieldCheck, title: 'QA/QC', one: 'QA/QC record', desc: 'Blanks, duplicates, reference materials and recovery checks.', empty: 'Record the first quality check.', project: true, attach: 'qaqc_record',
  name: (r) => r.parameter,
  columns: [['Check', (r) => R.labelOf(R.QAQC_TYPES, r.record_type)], ['Parameter', (r) => r.parameter], ['Sample', (r) => r.sample?.sample_code], ['Laboratory', (r) => r.laboratory?.name], ['Expected', (r, p) => R.fmtNumber(r.expected_value, p)], ['Observed', (r, p) => R.fmtNumber(r.observed_value, p)], ['Result', (r) => <Status value={r.result_status} />]],
  filters: [filter('record_type', 'All checks', R.QAQC_TYPES), filter('result_status', 'All results', R.QAQC_STATUS)],
  fields: [SAMPLE, LABORATORY, choice('record_type', 'Check', R.QAQC_TYPES, { required: true }), text('parameter', 'Parameter', { required: true, hint: 'e.g. Pb recovery' }), number('expected_value', 'Expected value'), number('observed_value', 'Observed value'), text('acceptance_criteria', 'Acceptance criteria', { hint: 'e.g. 80 to 120 %' }), area('remarks', 'Notes')],
  details: (r, { p }) => [
    ['Check', R.labelOf(R.QAQC_TYPES, r.record_type)], ['Parameter', r.parameter], ['Sample', r.sample?.sample_code], ['Laboratory', r.laboratory?.name], ['Expected', R.fmtNumber(r.expected_value, p)], ['Observed', R.fmtNumber(r.observed_value, p)], ['Criteria', r.acceptance_criteria], ['Result', <Status key="s" value={r.result_status} />],
    ['Analyst', r.analyst?.name], ['Reviewed by', r.reviewer?.name], ['Corrective action', r.corrective_action, true], ['Notes', r.remarks, true],
  ],
  steps: [{
    key: 'review', label: 'Review', icon: BadgeCheck, can: 'review', title: (r) => `Review ${r.parameter}`, submitLabel: 'Save review',
    fields: [choice('result_status', 'Result', R.QAQC_STATUS.slice(1), { required: true, initial: 'pass' }), area('corrective_action', 'Corrective action', { required: (v) => v.result_status === 'fail' })],
    send: (r, v) => api.post(`/qaqc-records/${r.id}/review`, v),
  }],
}

const getDataset = (r, version) => downloadFromApi(`/datasets/${r.id}/download`, { version }, `${r.dataset_code}.csv`)
const DATA_FILE = { key: 'file', label: 'File', type: 'file', required: true, accept: '.csv,.txt,.xlsx,.xls', hint: 'CSV, text or Excel' }
export const DATASETS = {
  path: 'datasets', icon: Database, title: 'Datasets', one: 'dataset', newLabel: 'Upload dataset', submitLabel: 'Upload', desc: 'Data files with their versions. Everybody in the project can read validated and published ones.', empty: 'Upload the first data file.', project: true, name: (r) => r.name,
  columns: [['Name', (r) => r.name], ['Code', (r) => r.dataset_code], ['Project', (r) => r.project?.name], ['Source', (r) => R.labelOf(R.SOURCE_TYPES, r.source_type)], ['Rows', (r, p) => R.fmtNumber(r.record_count, p)], ['Uploaded by', (r) => r.uploader?.name], ['Status', (r) => <Status value={r.status} />]],
  filters: [filter('source_type', 'All sources', R.SOURCE_TYPES), filter('status', 'All statuses', R.DATASET_STATUS)],
  fields: [PROJECT, text('name', 'Name', { required: true }), code('dataset_code', 'D'), choice('source_type', 'Source', R.SOURCE_TYPES, { required: true, initial: 'upload' }), { ...DATA_FILE, onlyNew: true }, choice('status', 'Status', R.DATASET_STATUS, { initial: 'draft', onlyEdit: true }), area('description', 'Description')],
  details: (r) => [['Project', r.project?.name], ['Code', r.dataset_code], ['Source', R.labelOf(R.SOURCE_TYPES, r.source_type)], ['Status', <Status key="s" value={r.status} />], ['Description', r.description, true]],
  more: (r, { p }) => (
    <section aria-label="Versions" className="mt-5">
      <h3 className="font-display text-[15px] font-semibold text-ink">Versions</h3>
      <ul className="mt-1 divide-y divide-ink/8 text-[13px] text-ink">
        {r.versions.toReversed().map((v) => (
          <li key={v.id} className="flex items-center gap-2 py-2">
            <span className="min-w-0 flex-1 wrap-anywhere"><strong>Version {v.version_number}</strong>: {v.change_summary}<span className="block text-ink/60">{R.fmtTime(v.created_at, p)}{v.creator ? ` · ${v.creator.name}` : ''}{v.record_count == null ? '' : ` · ${R.fmtNumber(v.record_count, p)} rows`}</span></span>
            {r.can.download && <button type="button" className={ICON_BTN} aria-label={`Download version ${v.version_number}`} onClick={() => getDataset(r, v.version_number)}><Download className="h-4 w-4" aria-hidden="true" /></button>}
          </li>
        ))}
      </ul>
    </section>
  ),
  steps: [
    { key: 'download', label: 'Download', icon: Download, can: 'download', title: (r) => `Download ${r.name}`, now: (r) => getDataset(r) },
    { key: 'version', label: 'New version', icon: FileUp, can: 'add_version', title: (r) => `New version of ${r.name}`, submitLabel: 'Upload', fields: [DATA_FILE, area('change_summary', 'What changed?', { required: true })], send: (r, v) => api.post(`/datasets/${r.id}/versions`, v, { timeout: 120000 }) },
  ],
}

export const NOTES = {
  path: 'research-notes', icon: NotebookPen, title: 'Research notes', one: 'note', newLabel: 'Write note', desc: 'Observations, ideas and decisions of your projects.', empty: 'Write down what you saw or decided.', project: true, attach: 'research_note', name: (r) => r.title,
  columns: [['Title', (r) => r.title], ['Kind', (r) => R.labelOf(R.NOTE_TYPES, r.note_type)], ['Project', (r) => r.project?.name], ['Author', (r) => r.author?.name], ['Seen by', (r) => (r.is_private ? 'Only you' : 'Project')], ['Written', (r, p) => R.fmtTime(r.created_at, p)]],
  filters: [filter('note_type', 'All kinds', R.NOTE_TYPES)],
  fields: [PROJECT, choice('note_type', 'Kind', R.NOTE_TYPES, { initial: 'observation' }), text('title', 'Title', { required: true, wide: true }), area('content', 'Text', { required: true, rows: 10 }), { key: 'is_private', label: 'Private: only I can read it', type: 'checkbox', wide: true }],
  details: (r, { p }) => [['Project', r.project?.name], ['Author', r.author?.name], ['Kind', R.labelOf(R.NOTE_TYPES, r.note_type)], ['Written', R.fmtTime(r.created_at, p)], ['Title', r.title, true], ['Text', r.content, true]],
}

export const CITATIONS = {
  path: 'citations', icon: Quote, title: 'Citations', one: 'citation', newLabel: 'Add citation', desc: 'Sources of your projects. They are listed at the end of new reports.', empty: 'Add a source, or save one from the paper search.', project: true, name: (r) => r.title,
  columns: [['Title', (r) => r.title], ['Authors', (r) => r.authors], ['Year', (r) => r.publication_year], ['Journal', (r) => r.journal], ['DOI', (r) => r.doi && <a href={`https://doi.org/${encodeURI(r.doi)}`} target="_blank" rel="noopener noreferrer" className="text-[#0b7a86] underline wrap-anywhere">{r.doi}</a>], ['Project', (r) => r.project?.name]],
  fields: [PROJECT, text('title', 'Title', { required: true, wide: true }), text('authors', 'Authors', { wide: true }), number('publication_year', 'Year'), text('journal', 'Journal'), text('publisher', 'Publisher'), text('doi', 'DOI', { hint: 'e.g. 10.1000/xyz123' }), text('url', 'Web address', { type: 'url', hint: 'Starts with https://' }), area('reference_text', 'Reference as text')],
  details: (r) => [['Project', r.project?.name], ['Year', r.publication_year], ['Title', r.title, true], ['Authors', r.authors, true], ['Journal', r.journal], ['Publisher', r.publisher], ['DOI', r.doi], ['Web address', r.url], ['Reference', r.reference_text, true]],
}

export const TASKS = {
  path: 'tasks', icon: ClipboardList, title: 'Tasks', one: 'task', desc: 'Work and planned sampling with a person and a date.', empty: 'Plan the first piece of work.', project: true, name: (r) => r.title,
  columns: [
    ['Title', (r) => r.title], ['Kind', (r) => R.labelOf(R.TASK_KINDS, r.kind)], ['Project', (r) => r.project?.name], ['Assigned to', (r) => r.assignee?.name],
    ['Due', (r, p) => (r.status === 'open' && r.due_date && r.due_date < today() ? <span className="font-semibold text-red-700">{R.fmtDay(r.due_date, p)} (late)</span> : R.fmtDay(r.due_date, p))], ['Status', (r) => <Status value={r.status} />],
  ],
  filters: [filter('mine', 'Everybody', [['1', 'Only mine']]), filter('kind', 'All kinds', R.TASK_KINDS), filter('status', 'All statuses', [['open', 'Open'], ['done', 'Done']])],
  fields: [
    PROJECT, choice('kind', 'Kind', R.TASK_KINDS, { required: true, fixed: true, initial: 'task' }), text('title', 'Title', { required: true, wide: true }),
    { key: 'assigned_to', label: 'Assigned to', type: 'record', record: { path: (v) => (v.project_id ? `/projects/${v.project_id}/members` : null), name: (m) => m.name, relation: 'assignee', empty: 'Choose a project first.' } },
    date('due_date', 'Due'), area('description', 'Description'),
  ],
  details: (r, { p }) => [['Project', r.project?.name], ['Kind', R.labelOf(R.TASK_KINDS, r.kind)], ['Assigned to', r.assignee?.name], ['Due', R.fmtDay(r.due_date, p)], ['Title', r.title, true], ['Description', r.description, true]],
  steps: [{ key: 'done', label: 'Done', icon: BadgeCheck, can: 'complete', title: (r) => `Mark "${r.title}" as done`, now: (r) => api.post(`/tasks/${r.id}/done`) }],
}
