import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { Loader2, Plus, TriangleAlert, X } from 'lucide-react'
import { useMetalsLive } from '../../hooks/useMetals.js'
import { api } from '../../lib/api.js'
import { differences, flatForm, formOf, mergeForm, metalBody, metalName, metalPath, newValue, unitText } from '../../lib/metals.js'
import { fmtDay, showUnit } from '../../lib/research.js'
import { BTN, BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { Notice, Section } from '../access/ui.jsx'
import { Options, useForm } from '../organization/parts.jsx'
import { LeaveGuard } from '../project/SavedForm.jsx'
import { LINK } from '../research/RecordPage.jsx'
import ConflictDialog from './ConflictDialog.jsx'
import { MetalTile } from './parts.jsx'

const LONG = ['natural_sources', 'industrial_sources', 'health_effects']
const HINTS = {
  cas_number: 'Like 7440-36-0. The last digit has to fit the others.', atomic_weight: 'In g/mol. For a form: its own molar mass. Without it, µmol/L is not offered.', role: 'Only when a source says so.',
  natural_sources: 'Short, at most 500 characters.', industrial_sources: 'Short, at most 500 characters.', health_effects: 'General information, not medical advice. At most 500 characters.',
}

/** One scientific value with its source. */
function ValueFields({ field, row, index, errors, change, remove, options, p }) {
  const error = (part) => errors[`values.${index}.${part}`]
  const name = row.subject ? `${field.label}, ${row.subject}` : field.label
  const input = (part, label, props = {}) => <Field label={label} error={error(part)} className={props.className}><input maxLength={200} {...props.input} aria-label={`${label}: ${name}`} value={row[part]} onChange={(e) => change({ [part]: e.target.value })} className={INPUT} aria-invalid={!!error(part)} /></Field>
  const value = { value: row.value, onChange: (e) => change({ value: e.target.value }), className: INPUT, 'aria-invalid': !!error('value'), 'aria-label': `Value: ${name}` }
  return (
    <div className="grid gap-3 rounded-xl border border-ink/12 p-3.5 sm:grid-cols-2">
      {field.value === 'iarc_group' && input('subject', 'The exact form, as IARC names it', { input: { maxLength: 120 } })}
      <Field label={field.unit ? `Value (${field.unit})` : 'Value'} required error={error('value')} hint={HINTS[field.value]} className={LONG.includes(field.value) ? 'sm:col-span-2' : ''}>
        {field.value === 'role' ? <select {...value}><option value="">Choose</option><Options list={Object.entries(options.roles)} /></select>
          : field.value === 'iarc_group' ? <select {...value}><option value="">Choose</option><Options list={options.iarc_groups.map((g) => [g.value, `Group ${g.value}: ${g.label}`])} /></select>
            : LONG.includes(field.value) ? <textarea rows={3} maxLength={500} {...value} /> : <input maxLength={100} {...value} />}
      </Field>
      {input('note', 'Note', { input: { maxLength: 500 } })}
      {input('source_name', 'Source')}
      {input('source_version', 'Version or year of the source', { input: { maxLength: 100 } })}
      {input('source_url', 'Link to the source', { className: 'sm:col-span-2', input: { type: 'url', maxLength: 500, placeholder: 'https://' } })}
      <div className="flex flex-wrap items-center justify-between gap-2 text-[13px] text-ink sm:col-span-2">
        {row.checked_on ? (
          <label className="flex items-center gap-2"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={row.checked_again} onChange={(e) => change({ checked_again: e.target.checked })} /> I checked it again today (last time {fmtDay(row.checked_on, p)}{row.checked_by && `, ${row.checked_by}`})</label>
        ) : !row.source_name ? <span className="inline-flex items-center gap-1.5 text-[#9a4a06]"><TriangleAlert className="h-4 w-4 shrink-0" aria-hidden="true" /> Without a source it is shown as “Not verified”.</span> : <span className="text-ink/70">Recorded as checked by you today.</span>}
        <button type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} onClick={remove} aria-label={`Remove: ${name}`}><X className="h-4 w-4" aria-hidden="true" /> Remove</button>
      </div>
    </div>
  )
}

/**
 * Add or change a metal. path: '/organization-metals' or '/metals' (standard ones, by a platform administrator).
 * options: what the form offers. elements: the 118 elements. parentField(props): chooses the metal that a form belongs to.
 */
export default function MetalForm({ metal, path, options, elements, parentField, buttons, p, standard = false, onSaved, back }) {
  const types = options.sample_types
  const [base, setBase] = useState(() => ({ version: metal?.version, form: formOf(metal, types) }))
  const [problem, setProblem] = useState(null) // the same metal, or one like it, is there already
  const [newest, setNewest] = useState(null)
  const [news, setNews] = useState(false)
  const button = useRef(buttons[0][0])
  const similar = useRef(false)
  const element = useRef(null)
  const load = async () => (await api.get(`${path}/${metal.id}`)).data.data
  const compare = async () => { setNewest(await load()); setNews(false) }

  const send = async (values) => {
    setProblem(null)
    const body = { ...metalBody(values), ...(metal ? { version: base.version } : { state: button.current }), ...(similar.current ? { confirm_similar: true } : {}) }
    similar.current = false
    try {
      return await (metal ? api.put(`${path}/${metal.id}`, body) : api.post(path, body))
    } catch (err) {
      const { code, data } = err.response?.data ?? {}
      if (code === 'edit_conflict') await compare().catch(() => {})
      if (['metal_exists', 'metal_similar'].includes(code)) setProblem({ code, matches: data?.matches ?? [] })
      throw err
    }
  }
  const form = useForm(base.form, send, (body) => onSaved(body))
  const { values, errors, set, bind } = form
  const top = useRef(null)
  const failed = form.failure || Object.keys(errors).length > 0
  useEffect(() => { if (failed && !form.busy) top.current?.scrollIntoView?.({ block: 'center' }) }, [failed, form.busy])

  // Somebody else saved this metal while it is open here: say so at once, not only when saving. The message has the version; only without one the metal is loaded.
  useMetalsLive(() => {
    if (metal && !form.busy) load().then((now) => now.version > base.version && setNews(true), () => {})
  }, (m) => !!metal && m.kind === 'metal' && (m.id === metal.id || m.id === null), {
    standard,
    handled: (m) => {
      if (m.version === null) return false
      if (!form.busy && m.version > base.version) setNews(true)
      return true
    },
  })

  const apply = (taken) => {
    const theirs = formOf(newest, types)
    Object.entries(mergeForm(values, theirs, taken)).forEach(([key, value]) => set(key, value))
    setBase({ version: newest.version, form: theirs })
    setNewest(null)
  }
  const labels = { symbol: 'Symbol', name: 'Name', name_bn: 'Bangla name', type: 'Type', kind: 'Element or form', parent_id: 'Form of', atomic_number: 'Atomic number', chemical_group: 'Chemical group' }
  const labelOf = (key) => {
    const [kind, name, ...rest] = key.split(':')
    if (kind === 'unit') return `Default unit, ${types.find((t) => t.value === name)?.label.toLowerCase()}`
    return kind === 'value' ? [options.fields.find((f) => f.value === name)?.label, rest.join(':')].filter(Boolean).join(': ') : labels[key]
  }
  const show = (value, key) => {
    if (value === null || value === '') return 'Not set'
    if (key.startsWith('unit:')) return unitText(value)
    if (key.startsWith('value:')) return [value.value, value.note, [value.source_name, value.source_version].filter(Boolean).join(', ') || 'no source', value.source_url].filter(Boolean).map((line) => <span key={line} className="block">{line}</span>)
    return String(value)
  }

  const isForm = values.kind === 'form'
  const locked = !!metal?.locked
  const setRow = (index, patch) => set('values', values.values.map((v, i) => (i === index ? { ...v, ...patch } : v)))
  const choose = (number) => {
    const found = elements.find((x) => String(x.number) === number)
    set('atomic_number', found?.number ?? '')
    set('symbol', found?.symbol ?? '')
    if (found) set('name', found.name)
  }
  const dirty = JSON.stringify(values) !== JSON.stringify(base.form)
  const fields = options.fields.filter((f) => f.value !== 'atomic_number')
  return (
    <form ref={element} onSubmit={form.submit} noValidate className="space-y-5">
      <LeaveGuard dirty={dirty} />
      {news && <div role="status" className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-2.5 text-[13px] text-amber-900"><span>Somebody else changed this metal just now. What you typed is still here.</span><button type="button" className={BTN_GHOST} onClick={() => compare().catch(() => {})}>See the difference</button></div>}
      <div ref={top}>
        <Notice>{form.failure || (Object.keys(errors).length > 0 && 'Not saved. Look at the fields that are marked.')}</Notice>
        {problem?.matches.length > 0 && (
          <div className="mt-2 rounded-xl border border-ink/12 bg-white p-4 text-[13px] text-ink">
            <p className="font-semibold">{problem.code === 'metal_exists' ? 'It is there already:' : 'Is it one of these?'}</p>
            <ul className="mt-2 space-y-1.5">{problem.matches.map((m) => <li key={m.id}>{standard ? <strong>{metalName(m)}</strong> : <Link to={metalPath(m.id)} className={LINK}>{metalName(m)}</Link>}, {m.is_standard ? 'standard metal' : m.state === 'draft' ? 'draft of your organization' : 'metal of your organization'}{problem.code === 'metal_exists' && `. Same ${m.same.join(', ')}`}</li>)}</ul>
            {problem.code === 'metal_similar' && <button type="button" className={`${BTN_GHOST} mt-3`} onClick={() => { similar.current = true; element.current.requestSubmit() }}>No, mine is another metal. Save it</button>}
          </div>
        )}
      </div>

      <Section title="What it is">
        <div className="flex flex-col gap-4 p-4 sm:flex-row sm:p-5">
          <MetalTile large metal={{ type: values.type, symbol: values.symbol || '?', atomic_number: isForm ? null : values.atomic_number, is_form: isForm, atomic_mass: values.values.find((v) => v.field === 'atomic_weight')?.value }} />
          <div className="grid min-w-0 flex-1 gap-3.5 sm:grid-cols-2">
            <fieldset className="sm:col-span-2" disabled={locked}>
              <legend className="mb-1 text-[12.5px] font-semibold text-ink">Is it an element or a form of a metal?</legend>
              <div className="flex flex-wrap gap-x-5 gap-y-1.5 text-[13px] text-ink">
                {[['element', 'An element'], ['form', 'A form of a metal, like chromium VI or methylmercury']].map(([value, label]) => <label key={value} className="flex items-center gap-2"><input type="radio" name="kind" className="h-4 w-4 accent-leaf-600" checked={values.kind === value} onChange={() => { set('kind', value); set('symbol', ''); set('atomic_number', ''); set('parent_id', '') }} /> {label}</label>)}
              </div>
              {locked && <p className="mt-1 text-[12px] text-ink/70">This metal is used already, so its symbol, element and parent stay. If they are wrong, archive it and add the right one.</p>}
            </fieldset>
            {isForm ? (
              <>
                {parentField({ label: 'Form of', required: true, value: values.parent_id, onChange: (value) => set('parent_id', value), error: errors.parent_id, disabled: locked, hint: 'Its limits, holding times and results stay separate from those of the total metal.' })}
                <Field label="Symbol" required error={errors.symbol} hint="Its own, like CrVI or MeHg."><input maxLength={8} {...bind('symbol')} disabled={locked} /></Field>
              </>
            ) : (
              <Field label="Element" required error={errors.atomic_number ?? errors.symbol} className="sm:col-span-2">
                <select value={values.atomic_number} onChange={(e) => choose(e.target.value)} disabled={locked} className={INPUT} aria-invalid={!!(errors.atomic_number ?? errors.symbol)}>
                  <option value="">Choose an element</option>{elements.map((x) => <option key={x.number} value={x.number}>{x.name} ({x.symbol}), {x.number}</option>)}
                </select>
              </Field>
            )}
            <Field label="Name" required error={errors.name}><input maxLength={50} {...bind('name')} /></Field>
            <Field label="Bangla name" error={errors.name_bn}><input lang="bn" maxLength={100} {...bind('name_bn')} /></Field>
            <Field label="Type" required error={errors.type} hint={values.type === 'metalloid' ? 'Shown as “Metalloid, managed with heavy metals”.' : undefined}><select {...bind('type')}><Options list={options.types.map((t) => [t.value, t.label])} /></select></Field>
            <Field label="Chemical group" error={errors.chemical_group}><input maxLength={50} {...bind('chemical_group')} /></Field>
          </div>
        </div>
      </Section>

      <Section title="Default units">
        <div className="p-4 sm:p-5">
          <p className="mb-3 text-[13px] text-ink/75">How results of this metal are normally reported. For soil and sediment, say whether it is for dry or wet weight.</p>
          {errors.default_units && <Notice className="mb-3">{errors.default_units}</Notice>}
          <div className="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            {types.map((t) => {
              const unit = values.default_units[t.value]
              const change = (patch) => set('default_units', { ...values.default_units, [t.value]: { ...unit, ...patch } })
              return (
                <Field key={t.value} label={t.label} error={errors[`default_units.${t.value}.unit`] ?? errors[`default_units.${t.value}.basis`]}>
                  <span className="grid gap-1.5">
                    <select aria-label={`Unit for ${t.label}`} value={unit.unit} onChange={(e) => change({ unit: e.target.value })} className={INPUT}><option value="">Not set</option><Options list={t.units.map((u) => [u, showUnit(u)])} /></select>
                    {!t.water && <select aria-label={`Weight for ${t.label}`} value={unit.basis} onChange={(e) => change({ basis: e.target.value })} className={INPUT}><option value="">Dry or wet?</option><Options list={Object.entries(options.bases)} /></select>}
                  </span>
                </Field>
              )
            })}
          </div>
        </div>
      </Section>

      <Section title="Scientific values">
        <div className="space-y-5 p-4 sm:p-5">
          <p className="text-[13px] text-ink/75">Enter a value only when you have it from a source. What nobody has confirmed stays “Not set”.</p>
          {fields.map((field) => {
            const rows = values.values.map((row, index) => ({ row, index })).filter(({ row }) => row.field === field.value)
            const many = field.value === 'iarc_group'
            return (
              <div key={field.value} className="space-y-2.5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <h3 className="text-[14px] font-semibold text-ink">{field.label}{rows.length === 0 && <span className="ml-2 font-normal text-ink/65">Not set</span>}</h3>
                  {(many || rows.length === 0) && <button type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} aria-label={`Add: ${field.label}`} onClick={() => set('values', [...values.values, newValue(field.value)])}><Plus className="h-4 w-4" aria-hidden="true" /> {many && rows.length ? 'Add another form' : 'Add'}</button>}
                </div>
                {rows.map(({ row, index }) => <ValueFields key={index} field={field} row={row} index={index} errors={errors} options={options} p={p} change={(patch) => setRow(index, patch)} remove={() => set('values', values.values.filter((_, i) => i !== index))} />)}
              </div>
            )
          })}
        </div>
      </Section>

      <Section title="Why">
        <div className="space-y-4 p-4 sm:p-5">
          <Field label="Reason" required error={errors.reason} hint="Kept in the history of the metal, which nobody can change."><textarea rows={2} maxLength={500} {...bind('reason')} /></Field>
          <div className="btn-row">
            {buttons.map(([key, label], i) => <button key={key} type="submit" className={i ? BTN_GHOST : BTN} disabled={form.busy} onClick={() => { button.current = key }}>{form.busy && button.current === key && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} {label}</button>)}
            <Link to={back} className={BTN_GHOST}>Cancel</Link>
          </div>
        </div>
      </Section>
      {newest && <ConflictDialog rows={differences(flatForm(base.form), flatForm(values), flatForm(formOf(newest, types)))} labelOf={labelOf} show={show} onApply={apply} onClose={() => setNewest(null)} />}
    </form>
  )
}
