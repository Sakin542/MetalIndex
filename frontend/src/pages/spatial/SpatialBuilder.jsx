import { useEffect, useRef, useState } from 'react'
import { Link, Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { ArrowLeft, ArrowRight, ChartScatter, Database, Loader2, Play } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useMetalsLive } from '../../hooks/useMetals.js'
import { api, apiError } from '../../lib/api.js'
import { fmtNumber } from '../../lib/research.js'
import { KINDS, SPATIAL_HOME } from '../../lib/spatial.js'
import { BTN, BTN_GHOST, Empty, Field, INPUT, PageHeader } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { LeaveGuard } from '../../components/project/SavedForm.jsx'
import { ProjectFilter } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { CheckPanel, DataFields, KindFields, SettingsFields, useCheck } from '../../components/spatial/fields.jsx'

const STEPS = [['data', 'Data'], ['method', 'Method'], ['settings', 'Settings'], ['check', 'Check'], ['result', 'Result']]
const FILTERS = { environment: null, metal_id: null, index_id: null, index_metal: null, depth_from: null, depth_to: null, from: null, to: null, months: [], plan_id: null, method_id: null, status: 'approved', site_value: 'latest', below_limit: 'half', accepted: [], excluded: [] }
const SAVED = { state: { saved: true } } // see LeaveGuard

function StepNav({ open, reachable, onOpen }) {
  return (
    <nav aria-label="Steps">
      <ol className="grid grid-cols-2 gap-2 sm:grid-cols-5">
        {STEPS.map(([key, label], i) => (
          <li key={key}>
            <button
              type="button" disabled={!reachable.includes(key)} aria-current={key === open ? 'step' : undefined} onClick={() => onOpen(key)}
              className={`flex h-full w-full items-center gap-2 rounded-lg border px-3 py-2 text-left text-[13px] font-semibold ${key === open ? 'border-leaf-600 bg-mint text-leaf-700' : 'border-ink/12 bg-white text-ink/75 enabled:hover:bg-mint'}`}
            ><span className="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-ink/8 text-[11.5px] tabular-nums">{i + 1}</span>{label}</button>
          </li>
        ))}
      </ol>
    </nav>
  )
}

/** start: { id, version, name, kind, filters, settings } of a saved analysis, or null for a new one. */
function Builder({ projectId, start, options, onEnvironment }) {
  const { p } = useWorkspace()
  const navigate = useNavigate()
  const [step, setStep] = useState('data')
  const [values, setValues] = useState(() => ({ name: start?.name ?? '', kind: start?.kind ?? null, filters: { ...FILTERS, ...start?.filters }, settings: start?.settings ?? null }))
  const [errors, setErrors] = useState({})
  const [failure, setFailure] = useState('')
  const [busy, setBusy] = useState(false)
  const [dirty, setDirty] = useState(false)
  const names = useRef({})
  const { name, kind, filters, settings } = values
  const check = useCheck(projectId, kind, filters, step === 'settings' || step === 'check')
  // Also sites that are left out later keep their name.
  for (const s of check.result?.sites ?? []) names.current[s.id] = s.name

  const change = (patch) => { setValues((v) => ({ ...v, ...patch })); setErrors({}); setFailure(''); setDirty(true) }
  const setFilters = (patch) => {
    change({ filters: { ...filters, ...patch } })
    if ('environment' in patch || 'metal_id' in patch) onEnvironment({ environment: 'environment' in patch ? patch.environment : filters.environment, metal_id: 'metal_id' in patch ? patch.metal_id : filters.metal_id })
  }
  const surface = !!options.environments.find((x) => x.value === filters.environment)?.surface
  const setKind = (next) => {
    const { defaults } = options.kinds.find((x) => x.value === next)
    // Only layers that exist, and no estimate where there can be none.
    const known = options.layers.map((x) => x.key)
    change({ kind: next, settings: { ...defaults, ...(defaults.targets ? { targets: defaults.targets.filter((t) => known.includes(t)) } : {}), ...(next === 'zones' && !surface ? { surface: false } : {}), ...(next === 'buffers' && !known.includes(defaults.around) ? { around: 'drawn' } : {}) } })
  }
  const setSettings = (patch) => change({ settings: { ...settings, ...patch } })

  const hasData = !!filters.environment && !!(filters.metal_id || filters.index_id)
  const reachable = ['data', ...(hasData ? ['method'] : []), ...(hasData && settings ? ['settings', 'check'] : [])]
  const at = STEPS.findIndex(([key]) => key === step)
  const next = STEPS[at + 1]?.[0]
  const agreed = check.result?.mixes.every((m) => filters.accepted.includes(m.code))
  const ready = step === 'check' && name.trim() && check.result?.enough && agreed && !check.busy && !busy

  const save = async () => {
    setBusy(true)
    setFailure('')
    try {
      const body = { name: name.trim(), filters, settings }
      const { data } = start ? await api.put(`/spatial-analyses/${start.id}`, { ...body, version: start.version }) : await api.post(`/projects/${projectId}/spatial-analyses`, { ...body, kind })
      navigate(`${SPATIAL_HOME}/${data.data.id}`, { ...SAVED, replace: true })
    } catch (err) {
      const { message, errors: fields } = apiError(err)
      const keys = Object.keys(fields)
      setErrors(fields)
      setFailure(message)
      setBusy(false)
      if (keys.some((k) => k.startsWith('filters'))) setStep('data')
      else if (keys.some((k) => k.startsWith('settings'))) setStep('settings')
    }
  }
  const content = {
    data: () => (options.environments.length === 0
      ? <Empty icon={Database} title="This project has no results yet">A map needs results that were approved in the laboratory. <Link to="/dashboard/measurements" className="font-semibold underline">Open measurements</Link></Empty>
      : <DataFields filters={filters} set={setFilters} options={options} errors={errors} />),
    method: () => <KindFields kind={kind} onChange={setKind} surface={surface} fixed={!!start} />,
    settings: () => <><p className="text-[13px] text-ink">{KINDS[kind][1]}</p><SettingsFields key={kind} kind={kind} settings={settings} set={setSettings} options={options} filters={filters} suggested={check.result?.suggested} errors={errors} names={names.current} /></>,
    check: () => (
      <>
        <CheckPanel check={check} filters={filters} set={setFilters} names={names.current} />
        <Field label="Name of the analysis" required error={errors.name} className="max-w-xl"><input maxLength={150} value={name} onChange={(e) => change({ name: e.target.value })} className={INPUT} /></Field>
        <p className="text-[13px] text-ink/75">The analysis is live: it is calculated again when its results, sites, map layers or limits change. At most {fmtNumber(options.limits_of_use.points, p)} sites and {fmtNumber(options.limits_of_use.cells, p)} cells.</p>
      </>
    ),
  }[step]
  return (
    <>
      <LeaveGuard dirty={dirty && !busy} />
      <StepNav open={step} reachable={reachable} onOpen={setStep} />
      <Notice>{failure}</Notice>
      <Section key={step} title={STEPS[at][1]}>
        <div className="space-y-5 p-4 sm:px-5">{content()}</div>
        <div className="btn-row border-t border-ink/8 p-4 sm:px-5">
          {step === 'check'
            ? <button type="button" className={BTN} disabled={!ready} onClick={save}>{busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Play className="h-4 w-4" aria-hidden="true" />} {start ? 'Save and calculate' : 'Calculate'}</button>
            : <button type="button" className={BTN} disabled={!reachable.includes(next)} onClick={() => setStep(next)}>Continue <ArrowRight className="h-4 w-4" aria-hidden="true" /></button>}
          {at > 0 && <button type="button" className={BTN_GHOST} onClick={() => setStep(STEPS[at - 1][0])}><ArrowLeft className="h-4 w-4" aria-hidden="true" /> Back</button>}
        </div>
      </Section>
    </>
  )
}

/** The options depend on the environment and the metal, and follow new results, so they are asked for again; the form stays. */
function WithOptions({ projectId, start }) {
  const [about, setAbout] = useState({ environment: start?.filters.environment ?? null, metal_id: start?.filters.metal_id ?? null })
  const request = useApi(`/projects/${projectId}/spatial-options`, about)
  useMetalsLive(request.refresh, ({ kind, type }) => kind === 'usage' && ['results', 'limits', 'bulk'].includes(type))
  return <Loadable request={{ ...request, loading: false }}>{(options) => <div className="space-y-5"><Builder projectId={projectId} start={start} options={options} onEnvironment={setAbout} /></div>}</Loadable>
}

export function NewSpatial() {
  const [query, setQuery] = useSearchParams()
  const id = query.get('project_id') ?? ''
  const list = useApi('/projects', { per_page: 100 })
  const only = list.data?.length === 1 ? String(list.data[0].id) : null
  useEffect(() => { if (!id && only) setQuery({ project_id: only }, { replace: true }) }, [id, only, setQuery])
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ChartScatter} title="New spatial analysis" desc="Choose the data and the method, check what will be used, then calculate."><Link to={SPATIAL_HOME} className={BTN_GHOST}>Close</Link></PageHeader>
      <div className="max-w-md"><Field label="Project" required><ProjectFilter required value={id} onChange={(next) => setQuery(next ? { project_id: next } : {})} /></Field></div>
      {id && <WithOptions key={id} projectId={id} start={null} />}
    </div>
  )
}

export function EditSpatial() {
  const { id } = useParams()
  const request = useApi(`/spatial-analyses/${id}`, {}, id, { live: false })
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ChartScatter} title={request.data?.name ?? 'Edit the analysis'} desc="A change makes a new version. The versions before stay."><Link to={`${SPATIAL_HOME}/${id}`} className={BTN_GHOST}>Close</Link></PageHeader>
      <Loadable request={request}>{(analysis) => (analysis.can.update ? <WithOptions projectId={analysis.project.id} start={analysis} /> : <Navigate to={`${SPATIAL_HOME}/${id}`} replace />)}</Loadable>
    </div>
  )
}
