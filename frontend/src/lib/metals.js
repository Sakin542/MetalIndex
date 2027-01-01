// Words and small rules for metals. What a metal is, its values and who may change it come from the API.
import { showUnit } from './research.js'

export const METALS = '/dashboard/metals'
export const metalPath = (id) => `${METALS}/${id}`
export const MAX_COMPARED = 4
export const metalName = (m) => `${m.name} (${m.symbol})`
export const valuesOf = (metal, field) => metal.values.filter((v) => v.field === field)
/** mg/kg, dry weight */
export const unitText = (choice) => (choice?.unit ? `${showUnit(choice.unit)}${choice.basis ? `, ${choice.basis} weight` : ''}` : 'Not set')
/** The name in a list: what is not a verified metal says so. */
export const optionText = (m) => [metalName(m), m.is_standard ? null : m.verified ? 'custom' : 'custom, not verified', m.state === 'archived' ? 'archived' : null].filter(Boolean).join(', ')

const regions = new Intl.DisplayNames(['en'], { type: 'region' })
export const countryOf = (code) => (code ? (/^[A-Z]{2}$/.test(code) ? regions.of(code) : code) : 'International')
export const holdingText = (hours) => (hours === null ? 'Holding time not set' : hours % 24 ? `${hours} hours` : `${hours / 24} ${hours === 24 ? 'day' : 'days'}`)
/** 2 projects, 14 results */
export const countsText = (counts, names) => names.filter(([key]) => counts[key] > 0).map(([key, one, many = `${one}s`]) => `${counts[key]} ${counts[key] === 1 ? one : many}`).join(', ')
export const USES = [['projects', 'project'], ['samples', 'sample'], ['results', 'result']]
export const TARGET_USES = [['samples', 'sample'], ['results', 'result'], ['analyses', 'container taken for analysis', 'containers taken for analysis'], ['transfers', 'transfer']]

const same = (a, b) => JSON.stringify(a ?? null) === JSON.stringify(b ?? null)
/**
 * Two people changed the same thing. base: what this person started from. All three: { key: value }.
 * Returns what differs now. choice: 'mine' or 'theirs' where only one of them changed it, null where somebody has to decide.
 */
export function differences(base, mine, theirs) {
  return [...new Set([...Object.keys(mine), ...Object.keys(theirs)])].filter((key) => !same(mine[key], theirs[key])).map((key) => ({
    key, mine: mine[key] ?? null, theirs: theirs[key] ?? null, choice: same(base[key], mine[key]) ? 'theirs' : same(base[key], theirs[key]) ? 'mine' : null,
  }))
}

// The form of a metal ------------------------------------------------------
const PARTS = ['field', 'subject', 'value', 'note', 'source_name', 'source_url', 'source_version']
export const newValue = (field) => ({ ...Object.fromEntries(PARTS.map((part) => [part, ''])), field, checked_again: false })

/** What the form starts with. types: sample types of the API. Units are a choice of how to report, so a new metal starts with the usual ones. */
export function formOf(metal, types) {
  const units = Object.fromEntries(types.map((t) => [t.value, metal
    ? { unit: metal.default_units[t.value]?.unit ?? '', basis: metal.default_units[t.value]?.basis ?? '' }
    : { unit: t.water ? 'mg/L' : 'mg/kg', basis: t.water ? '' : 'dry' }]))
  if (!metal) return { kind: 'element', symbol: '', name: '', name_bn: '', type: 'metal', parent_id: '', atomic_number: '', chemical_group: '', default_units: units, values: [], reason: '' }
  return {
    kind: metal.is_form ? 'form' : 'element', symbol: metal.symbol, name: metal.name, name_bn: metal.name_bn ?? '', type: metal.type, parent_id: metal.parent?.id ?? '', atomic_number: metal.atomic_number ?? '',
    chemical_group: metal.chemical_group ?? '', default_units: units, reason: '',
    values: metal.values.filter((v) => v.field !== 'atomic_number').map((v) => ({ ...Object.fromEntries(PARTS.map((part) => [part, v[part] ?? ''])), checked_again: false, checked_on: v.checked_on, checked_by: v.checked_by })),
  }
}

const filled = (value) => (value === '' ? null : value)
/** What is sent: always the whole metal. */
export function metalBody(form) {
  const identity = form.kind === 'form' ? { parent_id: filled(form.parent_id) } : { atomic_number: filled(form.atomic_number) }
  return {
    ...identity, ...(form.kind === 'form' ? {} : { parent_id: null }), symbol: form.symbol, name: form.name, name_bn: filled(form.name_bn), type: form.type, chemical_group: filled(form.chemical_group), reason: form.reason,
    default_units: Object.fromEntries(Object.entries(form.default_units).filter(([, u]) => u.unit).map(([type, u]) => [type, { unit: u.unit, basis: filled(u.basis) }])),
    values: form.values.map((v) => ({ ...Object.fromEntries(PARTS.map((part) => [part, filled(v[part])])), ...(v.checked_again ? { checked_again: true } : {}) })),
  }
}

const SIMPLE = ['symbol', 'name', 'name_bn', 'type', 'kind', 'parent_id', 'atomic_number', 'chemical_group']
/** The form as one list of things that can be compared. */
export const flatForm = (form) => ({
  ...Object.fromEntries(SIMPLE.map((key) => [key, String(form[key])])),
  ...Object.fromEntries(Object.entries(form.default_units).map(([type, u]) => [`unit:${type}`, { unit: u.unit, basis: u.basis }])),
  ...Object.fromEntries(form.values.map((v) => [`value:${v.field}:${v.subject}`, Object.fromEntries(PARTS.map((part) => [part, v[part]]))])),
})
/** The form of this person with what they took over from the other one. taken: keys of differences() */
export function mergeForm(mine, theirs, taken) {
  const next = { ...mine, default_units: { ...mine.default_units } }
  for (const key of taken) {
    const [kind, name, ...rest] = key.split(':')
    if (kind === 'unit') next.default_units[name] = theirs.default_units[name]
    else if (kind === 'value') {
      const is = (v) => v.field === name && v.subject === rest.join(':')
      const other = theirs.values.find(is)
      next.values = other ? (next.values.some(is) ? next.values.map((v) => (is(v) ? other : v)) : [...next.values, other]) : next.values.filter((v) => !is(v))
    } else next[key] = theirs[key]
  }
  return next
}
