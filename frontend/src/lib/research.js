// Labels of research data, and how numbers, dates and units are shown. Values stay as the
// API sends them (water mg/L, soil and sediment mg/kg); only the display follows the preferences.
import { orgDate } from './organizations.js'
import { humanize } from './access.js'

/** value -> [label, badge tone] */
export const STATUS = {
  active: ['Active', 'green'], on_hold: ['On hold', 'yellow'], completed: ['Completed', 'blue'], archived: ['Archived', 'gray'],
  inactive: ['Inactive', 'gray'],
  collected: ['Collected', 'green'], stored: ['Stored', 'blue'], sent_to_laboratory: ['Sent to laboratory', 'yellow'], received: ['Received', 'blue'], in_analysis: ['In analysis', 'purple'], rejected: ['Rejected', 'red'],
  lost: ['Lost', 'red'], damaged: ['Damaged', 'orange'], disposed: ['Disposed', 'gray'],
  operational: ['Operational', 'green'], maintenance: ['Maintenance', 'orange'], calibration: ['Calibration', 'yellow'], out_of_service: ['Out of service', 'red'], retired: ['Retired', 'gray'],
  pending: ['Pending', 'yellow'], approved: ['Approved', 'green'], flagged: ['Flagged', 'orange'], pass: ['Pass', 'green'], warning: ['Warning', 'orange'], fail: ['Fail', 'red'],
  draft: ['Draft', 'gray'], processing: ['Processing', 'yellow'], validated: ['Validated', 'blue'], published: ['Published', 'green'], in_review: ['In review', 'purple'],
  superseded: ['Superseded', 'gray'], suggested: ['Suggested', 'blue'], accepted: ['Accepted', 'green'], replaced: ['Replaced', 'gray'], missed: ['Missed', 'orange'],
  open: ['Open', 'yellow'], done: ['Done', 'green'],
  skipped: ['Skipped', 'orange'], proposed: ['Proposed', 'yellow'],
  not_started: ['Not started', 'gray'], in_progress: ['In progress', 'blue'], achieved: ['Achieved', 'green'], dropped: ['Dropped', 'gray'], planned: ['Planned', 'gray'], cancelled: ['Cancelled', 'gray'], overdue: ['Overdue', 'red'],
}

const named = (values, labels = {}) => values.split(' ').map((v) => [v, labels[v] ?? STATUS[v]?.[0] ?? humanize(v)])
export const PROJECT_STATUS = named('draft active on_hold completed archived')
export const SAMPLE_TYPES = named('drinking_water surface_water groundwater wastewater soil sediment other')
export const SAMPLE_STATUS = named('planned collected stored sent_to_laboratory received in_analysis completed rejected lost damaged cancelled disposed')
export const INSTRUMENT_STATUS = named('operational maintenance calibration out_of_service retired')
export const RECORD_STATUS = named('active inactive archived')
export const REVIEW_STATUS = named('pending approved flagged rejected')
export const QAQC_TYPES = named('blank duplicate certified_reference_material spike_recovery calibration_check laboratory_control_sample other')
export const QAQC_STATUS = named('pending pass warning fail')
export const SOURCE_TYPES = named('upload laboratory field import research derived')
export const DATASET_STATUS = named('draft validated published archived')
export const REPORT_TYPES = named('research_report pollution_assessment laboratory_report gis_report project_report qaqc_report', { gis_report: 'GIS report', qaqc_report: 'QA/QC report' })
export const REPORT_STATUS = named('draft in_review approved published archived')
export const NOTE_TYPES = named('observation hypothesis methodology meeting documentation other')
export const TASK_KINDS = [['task', 'Task'], ['sampling', 'Planned sampling']]
export const ANALYSIS_TYPES = [['descriptive_statistics', 'Statistics'], ['correlation', 'Correlation'], ['trend', 'Trend'], ['spatial', 'Spatial analysis'], ['regression', 'Prediction'], ['pollution_index', 'Pollution indices']]
export const MEDIA = [['water', 'Water'], ['solid', 'Soil and sediment']]
export const GROUPS = [['none', 'All together'], ['site', 'Sampling site'], ['project', 'Project'], ['sample_type', 'Sample type'], ['month', 'Month'], ['year', 'Year']]
export const UNITS = [['mg/L', 'mg/L'], ['ug/L', 'µg/L'], ['ng/L', 'ng/L'], ['mg/kg', 'mg/kg'], ['ug/kg', 'µg/kg'], ['ug/g', 'µg/g']]

export const labelOf = (list, value) => list.find(([v]) => v === value)?.[1] ?? humanize(value)
export const showUnit = (unit) => String(unit ?? '').replace(/^u/, 'µ')

const LOCALE = { comma_dot: 'en-US', dot_comma: 'de-DE', space_dot: 'en-US', south_asian: 'en-IN' }

/** digits: significant digits of a calculated value; without it the number is shown as it was entered. */
export function fmtNumber(value, preferences = {}, digits) {
  if (value === null || value === undefined || value === '') return '–'
  const format = preferences.number_format ?? 'comma_dot'
  const text = new Intl.NumberFormat(LOCALE[format] ?? 'en-US', digits ? { maximumSignificantDigits: digits } : { maximumFractionDigits: 10 }).format(Number(value))
  return format === 'space_dot' ? text.replaceAll(',', '\u00a0') : text
}

/** [factor, unit] for a calculated concentration in the preferred unit. */
export function preferredUnit(unit, preferences = {}) {
  const wanted = unit === 'mg/L' ? preferences.water_unit : unit === 'mg/kg' ? preferences.soil_sediment_unit : unit
  return ['ug/L', 'ug/kg'].includes(wanted) ? [1000, showUnit(wanted)] : [1, showUnit(unit)]
}

export function fmtConcentration(value, unit, preferences, withUnit = true) {
  if (value === null || value === undefined) return '–'
  const [factor, shown] = preferredUnit(unit, preferences)
  return `${fmtNumber(value * factor, preferences, 4)}${withUnit ? ` ${shown}` : ''}`
}

/** Dates without a time belong to no time zone. */
export const fmtDay = (value, preferences) => (value ? orgDate(`${value.slice(0, 10)}T00:00:00Z`, { ...preferences, timezone: 'UTC' }) : '–')
export const fmtTime = (value, preferences) => orgDate(value, preferences, true)
export const fmtSize = (bytes) => (bytes < 1024 ? `${bytes} B` : bytes < 1048576 ? `${Math.round(bytes / 1024)} KB` : bytes < 1073741824 ? `${(bytes / 1048576).toFixed(1)} MB` : `${(bytes / 1073741824).toFixed(1)} GB`)

/** One laboratory result as it was entered. */
/** The result in the unit the organization wants to see, converted by the API. null: as it was reported. */
export const fmtShown = ({ shown_as: shown }, preferences) => (shown ? `${shown.below_limit ? '< ' : ''}${fmtNumber(shown.value, preferences)} ${showUnit(shown.unit)}` : null)
export const fmtResult = (m, preferences) =>
  m.value_qualifier ? `< ${fmtNumber(m.detection_limit, preferences)} ${showUnit(m.unit)}` : `${fmtNumber(m.measured_value, preferences)} ${showUnit(m.unit)}`
