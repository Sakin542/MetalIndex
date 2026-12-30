import { useMemo, useState } from 'react'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { ArrowLeft, ArrowRight, Check, CheckCheck, Grid3x3, MapPin } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { labelOf } from '../../lib/research.js'
import { QC_KINDS } from '../../lib/samples.js'
import { ENVIRONMENTS, METHODS, PLANS_HOME, versionName } from '../../lib/sampling.js'
import { BTN, BTN_GHOST, Field, INPUT, PageHeader } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Notice, Section } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import SavedForm from '../../components/project/SavedForm.jsx'
import { Details, RecordSelect, toBody } from '../../components/research/fields.jsx'
import DensityPanel from '../../components/sampling/Density.jsx'
import DrawField from '../../components/sampling/DrawField.jsx'
import Generate from '../../components/sampling/Generate.jsx'
import PlanMap, { shapesOf, usePlanMap } from '../../components/sampling/PlanMap.jsx'
import Points from '../../components/sampling/Points.jsx'
import SettingsForm from '../../components/sampling/Settings.jsx'
import VisitPanel from '../../components/sampling/Visits.jsx'
import Zones from '../../components/sampling/Zones.jsx'
import { WithPlan } from '../../components/sampling/frame.jsx'

const STEPS = [['details', 'Details'], ['area', 'Area'], ['method', 'Method'], ['settings', 'Settings'], ['preview', 'Preview'], ['points', 'Review points'], ['schedule', 'Schedule'], ['approve', 'Approve']]
const SAVE = [['next', 'Save and continue'], ['save', 'Save']]
const SAVED = { state: { saved: true } } // see LeaveGuard

function StepNav({ open, plan }) {
  const done = plan && {
    details: true, area: !!(plan.area || plan.line), method: true, settings: plan.method === 'manual' || !!(plan.generated || plan.settings.count || plan.settings.spacing), preview: plan.points > 0 && !plan.outdated, points: plan.points > 0 && plan.undecided === 0, schedule: plan.visits > 0,
  }
  return (
    <nav aria-label="Steps">
      <ol className="grid grid-cols-2 gap-2 sm:grid-cols-4 2xl:grid-cols-8">
        {STEPS.map(([key, label], i) => {
          const here = key === open
          const style = `flex h-full items-center gap-2 rounded-lg border px-3 py-2 text-[13px] font-semibold ${here ? 'border-leaf-600 bg-mint text-leaf-700' : 'border-ink/12 bg-white text-ink/75'}`
          const content = <><span className="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-ink/8 text-[11.5px] tabular-nums">{done?.[key] && !here ? <Check className="h-3.5 w-3.5" aria-label="done" /> : i + 1}</span>{label}</>
          return <li key={key}>{plan ? <Link to={`?step=${key}`} aria-current={here ? 'step' : undefined} className={`${style} hover:bg-mint`}>{content}</Link> : <span aria-current={here ? 'step' : undefined} className={style}>{content}</span>}</li>
        })}
      </ol>
    </nav>
  )
}

const PHOTOS = [['site_overview', 'Site overview'], ['sampling_point', 'Sampling point'], ['sample', 'Sample and container'], ['label', 'Label'], ['equipment', 'Equipment']]
/** What each visit has to bring back. The review of a visit in Field Mode asks for it. value: { qc: { kind: number }, photos: [category] } */
function FieldNeeds({ value, onChange, errors }) {
  const { qc = {}, photos = [] } = value ?? {}
  const problem = Object.entries(errors).find(([key]) => key.startsWith('field_requirements'))?.[1]
  return (
    <fieldset className="space-y-3 rounded-xl border border-ink/12 p-4 sm:col-span-2">
      <legend className="px-1 text-[13px] font-semibold text-ink">Required in each visit</legend>
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {QC_KINDS.slice(1).map(([kind, label]) => <Field key={kind} label={`${label}s`}><input type="number" min="0" max="100" className={INPUT} value={qc[kind] ?? ''} onChange={(e) => onChange({ photos, qc: { ...qc, [kind]: e.target.value === '' ? null : Number(e.target.value) } })} /></Field>)}
      </div>
      <div role="group" aria-label="Required photos" className="flex flex-wrap gap-x-5 gap-y-2 text-[13px] text-ink">
        <span className="font-semibold">Photos:</span>
        {PHOTOS.map(([category, label]) => <label key={category} className="flex items-center gap-2"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={photos.includes(category)} onChange={(e) => onChange({ qc, photos: e.target.checked ? [...photos, category] : photos.filter((c) => c !== category) })} /> {label}</label>)}
      </div>
      {problem && <p role="alert" className="text-[12.5px] text-red-600">{problem}</p>}
    </fieldset>
  )
}

function DetailsFields({ values, errors, bind, set, projects }) {
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      {projects && (
        <div className="sm:col-span-2">
          <RecordSelect label="Project" required path="/projects" params={{ status: '' }} name={(x) => `${x.name} (${x.project_code})`} only={(x) => x.can.add_sites} value={values.project_id} current={projects.current} onChange={(id) => set('project_id', id)} error={errors.project_id} empty="Only projects that are not on hold, completed or archived can get a plan." />
        </div>
      )}
      <Field label="Name" required error={errors.name} hint="For example: Topsoil around the battery plant."><input maxLength={255} {...bind('name')} /></Field>
      <Field label="What is sampled" required error={errors.sample_environment}><select {...bind('sample_environment')}><option value="">Choose</option><Options list={ENVIRONMENTS} /></select></Field>
      <Field label="Objective" error={errors.objective} hint="The question that the samples must answer." className="sm:col-span-2"><textarea rows={3} maxLength={5000} {...bind('objective')} /></Field>
      <Field label="Assumptions" error={errors.assumptions} hint="What you take for granted, for example: the wind blows from the south." className="sm:col-span-2"><textarea rows={3} maxLength={5000} {...bind('assumptions')} /></Field>
      <Field label="Target number of points" error={errors.target_points} hint="Optional, at most 5,000. For example what the budget allows."><input type="number" min="1" max="5000" {...bind('target_points')} /></Field>
      <FieldNeeds value={values.field_requirements} errors={errors} onChange={(needs) => set('field_requirements', needs)} />
    </div>
  )
}
const detailsOf = (plan) => ({ ...Object.fromEntries(['name', 'sample_environment', 'objective', 'assumptions', 'target_points'].map((key) => [key, plan?.[key] ?? ''])), field_requirements: { qc: {}, photos: [], ...plan?.field_requirements } })

function AreaForm({ plan, form }) {
  const project = useApi(`/projects/${plan.project.id}`, {}, null, { live: false })
  const study = project.data?.study_area?.boundary
  const around = useMemo(() => shapesOf({ exclusions: plan.exclusions }), [plan.exclusions])
  return (
    <SavedForm initial={{ area: plan.area, area_source: plan.area_source }} send={(values) => api.put(`/sampling-plans/${plan.id}`, { ...values, version: plan.version }, { timeout: 60000 })} {...form}>
      {({ values, errors, set }) => (
        <DrawField legend="Area where samples can be taken" value={values.area} around={around} error={errors.area} onChange={(area, source) => { set('area', area); set('area_source', area ? source : null) }}>
          <button type="button" className={BTN_GHOST} disabled={!study} onClick={() => { set('area', study); set('area_source', 'study_area') }}><MapPin className="h-4 w-4" aria-hidden="true" /> {study || project.loading ? 'Use the study area of the project' : 'The project has no study area'}</button>
        </DrawField>
      )}
    </SavedForm>
  )
}

function MethodForm({ plan, form }) {
  const [ask, setAsk] = useState(null) // { method, text, resolve }
  const save = (method, more = {}) => api.put(`/sampling-plans/${plan.id}`, { method, version: plan.version, ...more })
  const send = ({ method }) => save(method).catch((err) => {
    if (err.response?.data?.code !== 'points_removed') throw err
    return new Promise((resolve, reject) => { setAsk({ method, text: err.response.data.message, resolve, stop: () => reject(err) }) })
  })
  return (
    <>
      <SavedForm initial={{ method: plan.method }} send={send} {...form}>
        {({ values, errors, set }) => (
          <fieldset>
            <legend className="sr-only">Method</legend>
            <div className="grid gap-3 md:grid-cols-2">
              {METHODS.map(([value, label, what, when]) => (
                <label key={value} className={`flex cursor-pointer gap-3 rounded-xl border p-4 has-focus-visible:ring-4 has-focus-visible:ring-leaf-500/30 ${values.method === value ? 'border-leaf-600 bg-mint' : 'border-ink/12 bg-white hover:bg-mint/50'}`}>
                  <input type="radio" name="method" className="mt-1 h-4 w-4 shrink-0 accent-leaf-600" checked={values.method === value} onChange={() => set('method', value)} />
                  <span className="text-[13px] text-ink"><strong className="block text-[14px]">{label}</strong>{what} {when}</span>
                </label>
              ))}
            </div>
            {errors.method && <p role="alert" className="mt-2 text-[12.5px] text-red-600">{errors.method}</p>}
          </fieldset>
        )}
      </SavedForm>
      {ask && <ConfirmDialog title="Change the method?" danger confirmLabel="Change the method" consequences={[ask.text]} onConfirm={async () => { ask.resolve(await save(ask.method, { remove_points: true })); setAsk(null) }} onClose={() => { ask.stop(); setAsk(null) }} />}
    </>
  )
}

function Approval({ plan, map, onApproved }) {
  const [asking, setAsking] = useState(false)
  const used = map.data?.points.filter((x) => ['suggested', 'accepted'].includes(x.status)) ?? []
  const near = used.filter((x) => x.near_site && !x.has_site).length
  const missing = [
    plan.points === 0 && ['points', 'The plan has no points.'], plan.outdated && ['preview', 'The area, zones or settings changed after the points were made. Generate them again.'],
    plan.undecided > 0 && ['points', `${plan.undecided} ${plan.undecided === 1 ? 'point has' : 'points have'} no decision yet.`],
  ].filter(Boolean)
  const notes = [
    used.length > 0 && !used.some((x) => x.is_background) && ['points', 'No background or control location is marked.'], near > 0 && ['points', `${near} ${near === 1 ? 'point is' : 'points are'} close to an existing sampling site. You can use that site instead.`],
    plan.visits === 0 && ['schedule', 'No visit is planned. Visits can still be planned after approval.'], !plan.objective && ['details', 'The objective is empty.'],
  ].filter(Boolean)
  const list = (rows, color) => <ul className={`list-disc space-y-1 rounded-xl py-3 pl-8 pr-4 text-[13px] text-ink ${color}`}>{rows.map(([step, text]) => <li key={text}>{text} <Link to={`?step=${step}`} className="font-semibold underline">Open</Link></li>)}</ul>
  return (
    <div className="space-y-4">
      <Details rows={[['Plan', versionName(plan)], ['Method', labelOf(METHODS, plan.method)], ['Accepted points', String(plan.points - plan.undecided)], ['Visits', String(plan.visits)], ['Objective', plan.objective, true]]} />
      {missing.length > 0 && <><p className="text-[13.5px] text-ink">Before the plan can be approved:</p>{list(missing, 'bg-[#fdf6d8]')}</>}
      {notes.length > 0 && <><p className="text-[13.5px] text-ink">Worth a look:</p>{list(notes, 'bg-mint/70')}</>}
      {plan.can.approve ? <button type="button" className={BTN} disabled={missing.length > 0} onClick={() => setAsking(true)}><CheckCheck className="h-4 w-4" aria-hidden="true" /> Approve the plan</button> : <p className="text-[13.5px] text-ink">A Project Manager approves the plan.</p>}
      {asking && (
        <ConfirmDialog
          title={`Approve ${versionName(plan)}?`} confirmLabel="Approve" consequences={['The method, settings and points are locked. To change them later, start a new version.', plan.version_number > 1 && 'The version that is approved now becomes Superseded.', 'The accepted points can then become sampling sites.']}
          onConfirm={async () => onApproved((await api.post(`/sampling-plans/${plan.id}/approve`, { version: plan.version })).data)} onClose={() => setAsking(false)}
        />
      )}
    </div>
  )
}

function Builder({ context }) {
  const { plan, setPlan, reload } = context
  const [query] = useSearchParams()
  const navigate = useNavigate()
  const [round, setRound] = useState(0) // a saved form starts again from what was saved
  const [message, setMessage] = useState('')
  const map = usePlanMap(plan)
  const at = Math.max(0, STEPS.findIndex(([key]) => key === query.get('step')))
  const [step, title] = STEPS[at]
  const home = `${PLANS_HOME}/${plan.id}`
  if (!plan.can.update) return <Navigate to={home} replace state={SAVED.state} />

  const changed = (next) => { setPlan(next); map.reload() }
  const refresh = () => { reload(); map.reload() }
  const next = STEPS[at + 1]?.[0]
  const onSaved = ({ data, message: text }, button) => {
    changed(data)
    setRound((n) => n + 1)
    setMessage(button === 'next' ? '' : text)
    if (button === 'next') navigate(`?step=${next}`, SAVED)
  }
  const form = { buttons: SAVE, onSaved, onReload: () => { refresh(); setRound((n) => n + 1) } }
  const panel = (content) => <Section title={title}><div className="p-4 sm:px-5">{content}</div></Section>
  const onward = next && <Link to={`?step=${next}`} className={BTN}>Continue <ArrowRight className="h-4 w-4" aria-hidden="true" /></Link>
  const mapPanel = <Section title="Map"><PlanMap request={map} label={`Map of ${plan.name}`} /></Section>
  const content = {
    details: () => panel(<SavedForm initial={detailsOf(plan)} send={(values) => api.put(`/sampling-plans/${plan.id}`, { ...toBody(values), version: plan.version })} {...form}>{(state) => <DetailsFields {...state} />}</SavedForm>),
    area: () => <><Zones kind="exclusions" plan={plan} onSaved={changed} />{panel(<AreaForm plan={plan} form={form} />)}</>,
    method: () => panel(<MethodForm plan={plan} form={form} />),
    settings: () => <>{plan.method === 'stratified' && <Zones kind="strata" plan={plan} onSaved={changed} />}{panel(<SettingsForm plan={plan} {...form} />)}</>,
    preview: () => (
      <>
        {panel(plan.method === 'manual' ? <p className="text-[13.5px] text-ink">In a manual plan nothing is generated. Add the points in the next step.</p> : <Generate plan={plan} onChange={changed} onReload={refresh} />)}
        {mapPanel}
        {map.data && <DensityPanel plan={plan} density={map.data.density} />}
        {onward}
      </>
    ),
    points: () => <><Points plan={plan} map={map.data} onChange={refresh} />{mapPanel}{map.data && <DensityPanel plan={plan} density={map.data.density} />}{onward}</>,
    schedule: () => <><VisitPanel path={`/sampling-plans/${plan.id}/visits`} plan={plan} start="list" onChange={reload} />{onward}</>,
    approve: () => panel(<Approval plan={plan} map={map} onApproved={({ data }) => { setPlan(data); navigate(home, SAVED) }} />),
  }[step]
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Grid3x3} title={plan.name} desc={`${plan.project.name}, version ${plan.version_number}, draft. You can stop at any step and come back.`}>
        {at > 0 && <Link to={`?step=${STEPS[at - 1][0]}`} className={BTN_GHOST}><ArrowLeft className="h-4 w-4" aria-hidden="true" /> Back</Link>}
        <Link to={home} className={BTN_GHOST}>Close</Link>
      </PageHeader>
      <StepNav open={step} plan={plan} />
      <Notice ok>{message}</Notice>
      <div key={`${step}-${round}`} className="space-y-5">{content()}</div>
    </div>
  )
}

export function EditPlan() {
  return <WithPlan live={false}>{(context) => <Builder context={context} />}</WithPlan>
}

export function NewPlan() {
  const [query] = useSearchParams()
  const id = query.get('project_id')
  const navigate = useNavigate()
  const request = useApi(id ? `/projects/${id}` : null, {}, null, { live: false })
  if (id && request.loading) return <p role="status" className="p-6 text-[13px] text-ink/70">Loading…</p>
  const current = request.data?.can.add_sites ? request.data : null
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Grid3x3} title="New sampling plan" desc="The plan is saved as a draft. Nothing becomes a sampling site before it is approved." />
      <StepNav open="details" />
      <Section title="Details">
        <div className="p-4 sm:px-5">
          <SavedForm
            initial={{ project_id: current?.id ?? null, ...detailsOf(null) }} buttons={[['next', 'Save and continue']]} onCancel={() => navigate(PLANS_HOME)}
            send={({ project_id: project, ...values }) => (project ? api.post(`/projects/${project}/sampling-plans`, { ...toBody(values), method: 'grid' }) : Promise.reject({ response: { status: 422, data: { errors: { project_id: ['Choose the project.'] } } } }))}
            onSaved={({ data }) => navigate(`${PLANS_HOME}/${data.id}/edit?step=area`, { ...SAVED, replace: true })}
          >
            {(state) => <DetailsFields {...state} projects={{ current }} />}
          </SavedForm>
        </div>
      </Section>
    </div>
  )
}
