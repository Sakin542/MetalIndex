import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { Atom, BookOpen, FlaskConical, GitBranch, History, Pencil, Ruler, Scale, Snowflake, TriangleAlert, Workflow } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useMetalsLive } from '../../hooks/useMetals.js'
import { api, apiError } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { countryOf, countsText, differences, holdingText, METALS, metalName, unitText, USES } from '../../lib/metals.js'
import { fmtDay, fmtNumber, labelOf, PROJECT_STATUS, SAMPLE_TYPES, showUnit } from '../../lib/research.js'
import { nameOf } from '../../lib/samples.js'
import { BTN, BTN_GHOST, Empty, Field, INPUT, PageHeader, PANEL, Table } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { Details } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState } from '../../components/samples/parts.jsx'
import ConflictDialog from '../../components/metals/ConflictDialog.jsx'
import { Bangla, ESSENTIAL_NOTE, MetalLink, MetalMarks, MetalTile, Values } from '../../components/metals/parts.jsx'
import { Favourite, MetalActions, MetalHistory } from './frame.jsx'

const TYPES = ['groundwater', 'surface_water', 'soil', 'sediment']
const medium = (type) => labelOf(SAMPLE_TYPES, type)

/** How the organization shows results. What a laboratory reported is never changed. */
function Units({ metal, manages, onSaved }) {
  const [state, setState] = useState({ busy: null, message: '', ok: true })
  const [conflict, setConflict] = useState(null)
  const save = async (units, version, type) => {
    setState({ busy: type, message: '', ok: true })
    try {
      const { data } = await api.put(`/organization-metals/${metal.id}/settings`, { display_units: units, version })
      setState({ busy: null, message: data.message, ok: true })
      onSaved(data.data)
    } catch (err) {
      setState({ busy: null, message: apiError(err).message, ok: false })
      if (err.response?.data?.code !== 'edit_conflict') return
      const now = (await api.get(`/organization-metals/${metal.id}`)).data.data.settings
      setConflict({ now, mine: units, rows: differences(metal.settings.display_units, units, now.display_units) })
    }
  }
  const change = (type, unit) => {
    const { [type]: _old, ...rest } = metal.settings.display_units
    save(unit ? { ...rest, [type]: unit } : rest, metal.settings.version, type)
  }
  return (
    <div className="p-4 sm:p-5">
      <Notice ok={state.ok} className="mb-3">{state.message}</Notice>
      <Table
        heads={['Sample type', 'Default unit of the metal', 'Shown in your organization']}
        rows={TYPES.map((type) => {
          const own = metal.display_units[type]
          return [type, [
            medium(type), unitText(metal.default_units[type]),
            manages ? (
              <span key="u" className="flex flex-wrap items-center gap-2">
                <select aria-label={`Unit to show for ${medium(type).toLowerCase()}`} value={metal.settings.display_units[type] ?? ''} disabled={state.busy === type} onChange={(e) => change(type, e.target.value)} className={`${INPUT} w-auto!`}>
                  <option value="">{own.from === 'organization_metal' ? 'As for all metals' : `As for all metals (${showUnit(own.unit)})`}</option><Options list={own.offered.map((u) => [u, showUnit(u)])} />
                </select>
                {own.basis && `${own.basis} weight`}
              </span>
            ) : unitText(own),
          ]]
        })}
      />
      <p className="mt-3 max-w-[75ch] text-[12.5px] text-ink/70">This only changes how results are shown. The value and unit that the laboratory reported stay stored. {metal.atomic_mass ? 'µmol/L is calculated with the molar mass above.' : 'µmol/L is not offered, because the molar mass is not set.'}</p>
      {conflict && <ConflictDialog rows={conflict.rows} labelOf={medium} show={(unit) => (unit ? showUnit(unit) : 'As for all metals')} onClose={() => { setConflict(null); onSaved() }} onApply={(taken) => { const units = Object.fromEntries(Object.entries({ ...conflict.mine, ...Object.fromEntries(taken.map((type) => [type, conflict.now.display_units[type]])) }).filter(([, unit]) => unit)); setConflict(null); save(units, conflict.now.version) }} />}
    </div>
  )
}

/** One value in another unit, calculated by the server. Water and soil, dry and wet are never turned into each other. */
function Converter({ metal }) {
  const { p } = useWorkspace()
  const [v, setV] = useState({ type: 'groundwater', value: '', from: 'mg/L', to: 'ug/L' })
  const [result, setResult] = useState({})
  const units = metal.display_units[v.type].offered
  const basis = metal.display_units[v.type].basis
  const set = (patch) => { setV((old) => ({ ...old, ...patch })); setResult({}) }
  const convert = async (e) => {
    e.preventDefault()
    try {
      const both = basis ? { from_basis: basis, to_basis: basis } : {}
      setResult((await api.get(`/organization-metals/${metal.id}/convert`, { params: { value: v.value.trim(), from: v.from, to: v.to, ...both } })).data.data)
    } catch (err) {
      setResult({ error: apiError(err).message })
    }
  }
  const unit = (key, label) => <Field label={label}><select value={v[key]} onChange={(e) => set({ [key]: e.target.value })} className={INPUT}><Options list={units.map((u) => [u, showUnit(u)])} /></select></Field>
  return (
    <form onSubmit={convert} className="border-t border-ink/8 p-4 sm:p-5">
      <h3 className="text-[14px] font-semibold text-ink">Convert a value</h3>
      <div className="mt-2.5 grid items-end gap-3 sm:grid-cols-5">
        <Field label="Sample type"><select value={v.type} onChange={(e) => { const next = metal.display_units[e.target.value].offered; set({ type: e.target.value, from: next[0], to: next[1] }) }} className={INPUT}><Options list={TYPES.map((t) => [t, medium(t)])} /></select></Field>
        <Field label="Value"><input inputMode="decimal" value={v.value} onChange={(e) => set({ value: e.target.value })} className={INPUT} /></Field>
        {unit('from', 'From')}{unit('to', 'To')}
        <button type="submit" className={BTN_GHOST} disabled={!v.value.trim()}>Convert</button>
      </div>
      <p role="status" className="mt-2.5 min-h-5 text-[13.5px] text-ink">
        {result.error ? <span className="text-red-700">{result.error}</span> : result.value !== undefined && <><strong className="tabular-nums">{result.value} {showUnit(result.unit)}</strong>{basis && `, ${basis} weight`}{result.molar_mass && ` with ${result.molar_mass.value} g/mol (${result.molar_mass.source_name ?? 'no source'}${result.molar_mass.checked_on ? `, checked ${fmtDay(result.molar_mass.checked_on, p)}` : ''})`}</>}
      </p>
    </form>
  )
}

/** The reference of a limit is one text with the address at its end. */
function Reference({ text }) {
  const url = text.match(/https?:\/\/\S+/)?.[0]
  const words = text.replace(url ?? '', '').trim()
  return url ? <a href={url} target="_blank" rel="noreferrer" className={LINK}>{words || url}<span className="sr-only"> (opens in a new tab)</span></a> : words
}

const limitOf = (l, p) => `${l.limit_value !== null ? fmtNumber(l.limit_value, p) : [l.minimum_value, l.maximum_value].map((v) => fmtNumber(v, p)).join(' to ')} ${showUnit(l.unit)}`
export function Limits({ limits, p }) {
  if (!limits.length) return <Empty icon={Ruler} title="No limit stored">MetalIndex has no limit for this metal. It does not use the limit of another metal or form instead.</Empty>
  const rows = [...limits].sort((a, b) => countryOf(a.standard.country).localeCompare(countryOf(b.standard.country)) || a.environmental_medium.localeCompare(b.environmental_medium))
  return (
    <div className="p-4 sm:p-5">
      <Table
        free heads={['Country', 'Sample type', 'Value', 'Standard', 'Source']}
        rows={rows.map((l) => [l.id, [
          countryOf(l.standard.country), <span key="t">{l.sample_type ? medium(l.sample_type) : l.environmental_medium_label}{l.exposure_basis && <span className="block text-[12px] text-ink/70">{l.exposure_basis}</span>}</span>, <strong key="v" className="tabular-nums">{limitOf(l, p)}</strong>,
          <span key="s">{l.standard.name}<span className="block text-[12px] text-ink/70">{l.standard.issuing_authority}</span></span>, l.source_reference ? <Reference key="r" text={l.source_reference} /> : <span key="n" className="text-ink/65">See the standard</span>,
        ]])}
      />
      <p className="mt-3 text-[12.5px] text-ink/70">Every limit, with its document, is on the page <Link to="/dashboard/standards" className={LINK}>Standards</Link>.</p>
    </div>
  )
}

function Rules({ rules, metal }) {
  const own = rules.filter((r) => r.heavy_metal_id === metal.id)
  return (
    <div className="p-4 sm:p-5">
      {!own.some((r) => r.holding_hours !== null) && <p className="mb-3 flex items-start gap-2 text-[13px] font-semibold text-[#9a4a06]"><TriangleAlert className="mt-px h-4 w-4 shrink-0" aria-hidden="true" /> {metal.is_form ? 'Holding time not set for this form. The rules of the total metal do not apply to it.' : 'There is no holding time for this metal alone.'}{rules.some((r) => r.heavy_metal_id === null) && ' The rules for all metals apply.'}</p>}
      {rules.length > 0 && (
        <Table
          heads={['Sample type', 'For', 'Holding time', 'Preservation', 'Source']}
          rows={rules.map((r) => [r.id, [
            medium(r.sample_type), r.heavy_metal_id === null ? 'All metals, not forms' : r.metal, holdingText(r.holding_hours),
            [r.preservation_method && nameOf(r.preservation_method), r.preservation_chemical, r.max_ph !== null && `pH ${r.max_ph} at most`, r.max_temperature !== null && `${r.max_temperature} °C at most`].filter(Boolean).join(', '),
            r.source_url ? <a key="s" href={r.source_url} target="_blank" rel="noreferrer" className={LINK}>{r.source}</a> : r.source,
          ]])}
        />
      )}
      <p className="mt-3 text-[12.5px]"><Link to="/dashboard/preservation-rules" className={LINK}>Open the preservation rules</Link></p>
    </div>
  )
}

function Profile({ metal: m, request, usage }) {
  const { p, user } = useWorkspace()
  const navigate = useNavigate()
  const [result, setResult] = useState({ ok: true, message: '' })
  const saved = (next) => { if (next) request.mutate(() => next); request.refresh(); usage.refresh() }
  const manages = usage.manages
  const standard = m.is_standard
  const reference = (usage.data?.limits ?? []).length > 0
  return (
    <>
      <section className={`${PANEL} flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:p-5`} aria-label="Identity">
        <MetalTile metal={m} large />
        <div className="min-w-0 flex-1 space-y-2">
          <Bangla className="block text-[20px] text-ink">{m.name_bn}</Bangla>
          <p className="text-[14px] text-ink">{m.type_label}{m.chemical_group && `, ${m.chemical_group}`}</p>
          <MetalMarks metal={m} />
          {m.verified?.by && <p className="text-[12.5px] text-ink/70">Confirmed by {m.verified.by}, {fmtDay(m.verified.at, p)}</p>}
        </div>
        <div className="flex flex-wrap items-center gap-2 print:hidden">
          <Favourite metal={m} manages={manages} onDone={({ data }) => saved(data)} onFail={(err) => { setResult({ ok: false, message: apiError(err).message }); request.refresh() }} />
          {m.can.update && <Link to="edit" className={BTN}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</Link>}
          <MetalActions metal={m} onDone={({ message, data }, name) => { if (name === 'delete') return navigate(METALS); setResult({ ok: true, message }); saved(data) }} />
        </div>
      </section>
      <Notice ok={result.ok}>{result.message}</Notice>
      {m.state === 'draft' && <p role="status" className="rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-2.5 text-[13px] text-amber-900">This is a draft. Nobody can choose it until a Project Manager or an administrator of your organization accepts it.</p>}
      {m.state === 'active' && m.verified === false && <p role="status" className="rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-2.5 text-[13px] text-amber-900">Nobody has confirmed this metal yet. An administrator of your organization who did not write it can compare the values with their sources and confirm it.</p>}
      {m.is_form && m.parent && <p className="flex items-start gap-2 rounded-xl border border-ink/12 bg-white px-4 py-2.5 text-[13px] text-ink"><GitBranch className="mt-px h-4 w-4 shrink-0 text-ink/60" aria-hidden="true" /> <span>This is a form of <MetalLink metal={m.parent} />. Its limits, holding times and results are its own. They are never added to those of the total metal.</span></p>}

      <div className="grid gap-5 xl:grid-cols-2">
        <Section icon={Atom} title="Identity">
          <div className="px-4 pb-3 sm:px-5">
            <Details className="sm:grid-cols-1!" rows={[
              ['Name', m.name], ['Bangla name', <Bangla key="b">{m.name_bn}</Bangla>], ['Symbol', m.symbol], !m.is_form && ['Atomic number', <Values key="n" metal={m} field="atomic_number" p={p} />], ['CAS number', <Values key="c" metal={m} field="cas_number" p={p} />],
              [m.is_form ? 'Molar mass' : 'Atomic weight', <Values key="w" metal={m} field="atomic_weight" unit="g/mol" p={p} />], ['Type', m.type_label],
              !m.is_form && ['Forms', m.forms?.length ? <span key="f" className="flex flex-wrap gap-x-3">{m.forms.map((f) => <MetalLink key={f.id} metal={f} />)}</span> : 'None stored'],
            ]} />
          </div>
        </Section>
        <Section icon={BookOpen} title="Effects and sources">
          <div className="px-4 pb-3 sm:px-5">
            <p className="pt-3 text-[12.5px] font-semibold text-ink">General information, not medical advice.</p>
            <Details className="sm:grid-cols-1!" rows={[
              ['Role', <span key="r" className="block space-y-1.5"><Values metal={m} field="role" p={p} /><span className="block rounded-lg bg-[#fdf6d8] px-2.5 py-1.5 text-[12.5px]">{ESSENTIAL_NOTE}</span></span>],
              ['Health effects', <Values key="h" metal={m} field="health_effects" p={p} />], ['Natural sources', <Values key="n" metal={m} field="natural_sources" p={p} />], ['Industrial sources', <Values key="i" metal={m} field="industrial_sources" p={p} />],
              ['IARC group', <span key="g" className="block space-y-1.5"><Values metal={m} field="iarc_group" p={p} /><span className="block text-[12.5px] text-ink/70">Each group is only about the form that is named with it.</span></span>],
            ]} />
          </div>
        </Section>
      </div>

      <Section icon={Ruler} title="Limits by country and sample type"><Loadable request={usage}>{(u) => <Limits limits={u.limits} p={p} />}</Loadable></Section>
      <Section icon={Snowflake} title="Holding times and preservation"><Loadable request={usage}>{(u) => <Rules rules={u.rules} metal={m} />}</Loadable></Section>
      <Section icon={Scale} title="Units"><Units metal={m} manages={manages} onSaved={saved} /><Converter key={JSON.stringify(m.display_units)} metal={m} /></Section>
      <Section icon={Workflow} title="Where it is used">
        <Loadable request={usage}>
          {(u) => (
            <div className="space-y-3 p-4 text-[13px] text-ink sm:p-5">
              <p>{countsText(u.counts, USES) || 'Nothing uses this metal yet.'} {u.counts.results > 0 && can(user, 'measurements.view') && <Link to={`/dashboard/measurements?search=${encodeURIComponent(m.symbol)}`} className={LINK}>Open the results</Link>} <span className="text-ink/70">Only what you may see is counted.</span></p>
              {u.projects.length > 0 && <Table heads={['Project', 'Code', 'Status']} rows={u.projects.map((x) => [x.id, [<Link key="p" to={`/dashboard/projects/${x.id}/target-metals`} className={LINK}>{x.name}</Link>, x.project_code, labelOf(PROJECT_STATUS, x.status)]])} />}
              {!reference && <p className="flex items-start gap-2"><FlaskConical className="mt-px h-4 w-4 shrink-0 text-ink/60" aria-hidden="true" /> Pollution indices leave this metal out: no reference value is stored for it. They name it in their result.</p>}
            </div>
          )}
        </Loadable>
      </Section>
      <Section icon={History} title="History"><MetalHistory url={`/organization-metals/${m.id}/history`} version={m.version} p={p} /></Section>
      {standard && <p className="text-[12.5px] text-ink/70">Standard metals are the same for everybody. Only a platform administrator changes their values, always with a source and a reason.</p>}
    </>
  )
}

export function MetalNotFound() {
  return (
    <div className="p-4 sm:p-6">
      <section className={`${PANEL} mx-auto max-w-lg px-6 py-12 text-center`} role="alert">
        <Atom className="mx-auto h-8 w-8 text-ink/45" aria-hidden="true" />
        <h1 className="mt-4 font-display text-[24px] font-bold text-ink">Metal not found</h1>
        <p className="mt-2 text-[14px] text-ink/70">It does not exist in this organization, or it was deleted.</p>
        <Link to={METALS} className={`${BTN} mt-6`}>Open all metals</Link>
      </section>
    </div>
  )
}

export default function MetalPage() {
  const { id } = useParams()
  const { org, readOnly } = useWorkspace()
  const request = useApi(`/organization-metals/${id}`, {}, id)
  const usage = useApi(`/organization-metals/${id}/usage`, {}, id)
  const refresh = () => { request.refresh(); usage.refresh() }
  const live = useMetalsLive(refresh, (m) => m.kind !== 'group' && (m.kind === 'targets' || m.id === null || String(m.id) === id))
  if (request.error?.status === 404) return <MetalNotFound />
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Atom} title={request.data ? metalName(request.data) : 'Metal'} desc={<LiveState live={live} />}><Link to={METALS} className={BTN_GHOST}>All metals</Link><Link to={`${METALS}/compare?ids=${id}`} className={BTN_GHOST}>Compare</Link></PageHeader>
      <Loadable request={request}>{(m) => <div className="space-y-5"><Profile metal={m} request={request} usage={{ ...usage, manages: !readOnly && org.permissions.includes('settings.manage') }} /></div>}</Loadable>
    </div>
  )
}
