import { useEffect, useRef, useState } from 'react'
import { Link, Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { ArrowLeft, ArrowRight, Check, Copy, Loader2, TestTube, TestTubeDiagonal } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { readDraft, writeDraft } from '../../lib/drafts.js'
import { labelOf } from '../../lib/research.js'
import { blankSample, copyOf, filledReadings, mergeSample, missingOf, needsReason, nextOf, sampleBody, sampleValues, write } from '../../lib/sampleForm.js'
import { nameOf, newKey, QC_KINDS, READINGS, REFERENCES, SAMPLES_HOME, typeName, withUnit } from '../../lib/samples.js'
import { BTN, BTN_GHOST, Field, PageHeader } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { useForm } from '../../components/organization/parts.jsx'
import { LeaveGuard } from '../../components/project/SavedForm.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { Details, RecordSelect } from '../../components/research/fields.jsx'
import Attach from '../../components/site/Attach.jsx'
import { PhotoQueue, usePhotoQueue } from '../../components/site/PhotoQueue.jsx'
import { Warnings } from '../../components/site/SiteLocation.jsx'
import { CollectionFields, ContainerList, DepthFields, readingErrors, ReadingFields, SiteTypeFields } from '../../components/samples/fields.jsx'
import { WithSample } from '../../components/samples/frame.jsx'
import { LiveState, useSampleOptions, useSamplesLive } from '../../components/samples/parts.jsx'

const SAVED = { state: { saved: true } } // see LeaveGuard
const PHOTOS = { max: 10, owner: 'sample' }
const STEPS = [['type', 'Site and type'], ['collection', 'Collection'], ['depth', 'Depth'], ['containers', 'Containers and preservation'], ['readings', 'Readings'], ['photos', 'Photos'], ['review', 'Review']]
const FIELDS = {
  type: ['sampling_site_id', 'sampling_visit_id', 'sample_type', 'field_code', 'qc_kind', 'original_sample_id', 'details', 'is_filtered', 'filtered_where', 'filter_pore_um'],
  depth: ['depth_top', 'depth_bottom', 'depth_unit', 'depth_reference'], containers: ['containers'], readings: ['readings'], review: ['reason'],
}
const stepOf = (field) => Object.keys(FIELDS).find((step) => FIELDS[step].includes(field.split('.')[0])) ?? 'collection'

const NAMES = {
  sampling_site_id: 'Site', sampling_visit_id: 'Visit', sample_type: 'Type', field_code: 'Field ID', qc_kind: 'QC kind', original_sample_id: 'Duplicate of', is_filtered: 'Filtered', filter_pore_um: 'Pore size', collected_by: 'Collector', collected_timezone: 'Time zone',
  collection_date: 'Date', collection_time: 'Time', depth_top: 'Top depth', depth_bottom: 'Bottom depth', depth_reference: 'Depth measured from', gps_accuracy: 'Accuracy', composite_parts: 'Sub-samples', composite_count: 'Number of sub-samples',
}
const nameOfField = (path, options) => {
  const [key, name] = path.split('.')
  if (key === 'details') return options.types.flatMap((t) => t.fields).find((f) => f.key === name)?.label ?? nameOf(name)
  return key === 'readings' ? labelOf(READINGS, name) : NAMES[key] ?? nameOf(key)
}
const personOf = (id, options) => options.members.find((m) => String(m.id) === String(id))?.name
/** A value of the form in words. */
function wordsOf(path, value, options) {
  const key = path.split('.')[0]
  if (value === '' || value === null || value === undefined || value?.length === 0) return 'empty'
  if (key === 'readings') return value.value === '' ? 'empty' : [withUnit(value.value, value.unit), value.instrument, value.measured_at.replace('T', ' ')].filter(Boolean).join(', ')
  if (key === 'team') return value.map((id) => personOf(id, options) ?? id).join(', ')
  const found = {
    sampling_site_id: () => options.sites.find((s) => String(s.id) === value)?.site_name, sampling_visit_id: () => options.visits.find((v) => String(v.id) === value)?.plan, collected_by: () => personOf(value, options), sample_type: () => typeName(value),
    qc_kind: () => labelOf(QC_KINDS, value), depth_reference: () => labelOf(REFERENCES, value), original_sample_id: () => options.originals.find((o) => String(o.id) === value)?.sample_code, details: () => nameOf(value), time_unknown: () => (value ? 'yes' : 'no'),
  }[key]?.()
  return found ?? String(value)
}

/** Checks what was typed with the API, a moment after the person stops. Nothing is saved. */
function useCheck(projectId, body, sampleId) {
  const text = JSON.stringify(body)
  const [result, setResult] = useState({ errors: {}, warnings: [] })
  const ask = useRef(null)
  ask.current = async () => {
    try {
      const { data } = await api.post(`/projects/${projectId}/samples/check`, { ...JSON.parse(text), ...(sampleId ? { sample_id: sampleId } : {}) })
      const { errors, warnings } = data.data
      return { errors: Object.fromEntries(Object.entries(errors).map(([key, [message]]) => [key, message])), warnings }
    } catch (err) {
      // Without an answer nothing is held back: the save checks everything again.
      return { errors: err.response?.status === 422 ? apiError(err).errors : {}, warnings: [] }
    }
  }
  useEffect(() => {
    if (!projectId || !body.sample_type || !body.sampling_site_id) return undefined
    let current = true
    const timer = setTimeout(() => ask.current().then((next) => current && setResult(next)), 700)
    return () => { current = false; clearTimeout(timer) }
  }, [projectId, text, sampleId]) // eslint-disable-line react-hooks/exhaustive-deps
  return { ...result, now: () => ask.current().then((next) => { setResult(next); return next }) }
}

function StepNav({ steps, at, problems, onOpen }) {
  return (
    <nav aria-label="Steps">
      <ol className="grid grid-cols-2 gap-2 sm:grid-cols-4 2xl:grid-cols-7">
        {steps.map(([key, label], i) => (
          <li key={key}>
            <button type="button" aria-current={i === at ? 'step' : undefined} onClick={() => onOpen(i)} className={`flex h-full w-full items-center gap-2 rounded-lg border px-3 py-2 text-left text-[13px] font-semibold ${i === at ? 'border-leaf-600 bg-mint text-leaf-700' : 'border-ink/12 bg-white text-ink/75 hover:bg-mint'}`}>
              <span className={`grid h-5 w-5 shrink-0 place-items-center rounded-full text-[11.5px] tabular-nums ${problems.includes(key) ? 'bg-red-100 text-red-700' : 'bg-ink/8'}`}>{problems.includes(key) ? <span aria-label="needs a look">!</span> : i < at ? <Check className="h-3.5 w-3.5" aria-label="done" /> : i + 1}</span>{label}
            </button>
          </li>
        ))}
      </ol>
    </nav>
  )
}

/** What somebody else saved while this form was open. */
function Changes({ news, options, onChoose, onClose }) {
  const { taken, conflicts } = news
  if (!taken.length && !conflicts.length) return null
  return (
    <section role="status" aria-label="Changes of somebody else" className="space-y-3 rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-3 text-[13px] text-amber-900">
      <p className="font-semibold">Somebody else changed this sample while you were typing.</p>
      {taken.length > 0 && <p>Updated here, because you had not changed it: {taken.map((path) => nameOfField(path, options)).join(', ')}.</p>}
      {conflicts.map(({ path, mine, theirs }) => (
        <div key={path} className="grid items-center gap-2 border-t border-amber-300/50 pt-3 sm:grid-cols-[10rem_1fr_1fr]">
          <strong>{nameOfField(path, options)}</strong>
          <button type="button" className={`${BTN_GHOST} wrap-anywhere`} onClick={() => onChoose(path, mine)}>Keep mine: {wordsOf(path, mine, options)}</button>
          <button type="button" className={`${BTN_GHOST} wrap-anywhere`} onClick={() => onChoose(path, theirs)}>Use theirs: {wordsOf(path, theirs, options)}</button>
        </div>
      ))}
      {conflicts.length === 0 && <button type="button" className={BTN_GHOST} onClick={onClose}>Close</button>}
    </section>
  )
}

function Review({ values, options, project, problems, warnings, onOpen, photos, saved }) {
  const planned = values.status === 'planned'
  const words = (key) => (values[key] === '' ? null : wordsOf(key, values[key], options))
  const depth = values.depth_top === '' ? null : `${values.depth_top}${values.depth_bottom === '' ? '' : `–${values.depth_bottom}`} ${values.depth_unit} ${values.depth_reference && labelOf(REFERENCES, values.depth_reference).toLowerCase()}`
  return (
    <div className="space-y-4">
      {problems.length > 0 && (
        <ul role="alert" className="space-y-1 rounded-xl bg-red-50 px-4 py-3 text-[13px] text-red-700">
          {problems.map(([key, message]) => <li key={key}>{message} {stepOf(key) !== 'review' && <button type="button" className="font-semibold underline" onClick={() => onOpen(stepOf(key))}>Go to {STEPS.find(([step]) => step === stepOf(key))[1]}</button>}</li>)}
        </ul>
      )}
      <Warnings rows={warnings.map((w) => w.message)} />
      <Details
        rows={[
          ['Project', project.name], ['Site', words('sampling_site_id')], ['Type', words('sample_type')], ['QC kind', words('qc_kind')], ['Field ID', values.field_code], ['Visit', words('sampling_visit_id')],
          planned ? ['Planned for', [values.planned_date, values.planned_time].filter(Boolean).join(' ')] : ['Collected', [values.collection_date, values.time_unknown ? 'time unknown' : values.collection_time, values.collected_timezone.replaceAll('_', ' ')].filter(Boolean).join(', ')],
          ['Collector', words('collected_by')], ['Depth', depth],
          ...(planned ? [] : [['Containers', [...(saved ? [`${saved} saved`] : []), ...values.containers.map((c) => [nameOf(c.type || 'no type'), c.amount && `${c.amount} ${c.unit}`, c.preservation_method && nameOf(c.preservation_method).toLowerCase()].filter(Boolean).join(', '))].join('\n')],
            ['Readings', filledReadings(values.readings).map((key) => `${labelOf(READINGS, key)} ${withUnit(values.readings[key].value, values.readings[key].unit)}`).join('\n')], photos !== null && ['Photos', String(photos)]]),
        ]}
      />
    </div>
  )
}

/** The steps of a new or a saved sample. sample: null for a new one. start: { values, base, version, step, key } */
function Form({ project, options, sample = null, start, draftKey, onSaved, onCancel }) {
  const { user, org, readOnly } = useWorkspace()
  const queue = usePhotoQueue('samples')
  const [base, setBase] = useState(start.base ?? null)
  const [version, setVersion] = useState(start.version ?? null)
  const [news, setNews] = useState(start.news ?? { taken: [], conflicts: [] })
  const [seen, setSeen] = useState([])
  const [step, setStep] = useState(start.step ?? 'type')
  const [lost, setLost] = useState(null) // fields that a new type would remove
  const [requestKey] = useState(start.key ?? newKey)
  const [saving, setSaving] = useState(false)
  const button = useRef('save')
  const top = useRef(null)
  const done = useRef(false)

  const typeOf = (values) => options.types.find((t) => t.value === values.sample_type)
  const send = (values, confirmed = false) => {
    const body = { ...sampleBody(values, typeOf(values), base), ...(confirmed ? { confirm_details: true } : {}) }
    if (!sample) return api.post(`/projects/${project.id}/samples`, { ...body, request_key: requestKey })
    if (sample.status !== 'planned') delete body.status
    return api.put(`/samples/${sample.id}`, { ...body, version }).catch(async (err) => {
      const { code, data } = err.response?.data ?? {}
      if (code === 'details_removed') setLost(data.fields)
      if (code === 'edit_conflict') await follow()
      throw err
    })
  }
  const saved = (body) => {
    done.current = true
    writeDraft(null, user.id, org.id, draftKey)
    onSaved(body.data, { button: button.current, values: form.values, queue })
  }
  const form = useForm(start.values, send, saved)
  const { values, set } = form
  const latest = useRef(null)
  latest.current = { values, base, version }

  /** Loads the newest version and puts it together with what was typed. */
  async function follow() {
    const { data } = await api.get(`/samples/${sample.id}`)
    const now = latest.current
    if (data.data.version === now.version) return
    const theirs = sampleValues(data.data)
    const merged = mergeSample(now.base, now.values, theirs)
    Object.keys(merged.values).forEach((key) => { if (merged.values[key] !== now.values[key]) set(key, merged.values[key]) })
    setBase(theirs)
    setVersion(data.data.version)
    setNews((n) => ({ taken: [...new Set([...n.taken, ...merged.taken])], conflicts: [...n.conflicts.filter((c) => !merged.conflicts.some((m) => m.path === c.path)), ...merged.conflicts] }))
  }
  const live = useSamplesLive(project.id, () => { if (sample && !form.busy && !done.current) follow().catch(() => {}) }, (message, calm) => { if (sample && (!message?.id || message.id === sample.id)) calm() })

  // Kept on this device while typing. Photos are not part of it.
  const changed = JSON.stringify(values) !== JSON.stringify(base ?? start.empty)
  useEffect(() => {
    if (done.current) return undefined
    const timer = setTimeout(() => { if (!done.current) writeDraft(changed ? { project: { id: project.id, name: project.name, project_code: project.project_code }, values, base, version, step, key: requestKey, at: Date.now() } : null, user.id, org.id, draftKey) }, 400)
    return () => clearTimeout(timer)
  }, [values, step, base, version]) // eslint-disable-line react-hooks/exhaustive-deps

  const planned = values.status === 'planned'
  const type = typeOf(values)
  const containers = sample?.containers.length ?? 0
  const steps = STEPS.filter(([key]) => (key === 'photos' ? !sample && !planned : key === 'readings' ? type?.water && !planned : key === 'containers' ? !planned : true))
  const at = Math.max(0, steps.findIndex(([key]) => key === step))
  const here = steps[at][0]
  const check = useCheck(project.id, sampleBody(values, type, base), sample?.id)
  const reason = needsReason(values, base)
  const wasTaken = sample && sample.status !== 'planned'
  const missing = missingOf(values, type, containers)
  // Only a step that somebody has left says what is wrong with it.
  const found = { ...check.errors, ...(wasTaken ? {} : missing) }
  const shown = { ...Object.fromEntries(Object.entries(found).filter(([key]) => seen.includes(stepOf(key)) || here === 'review')), ...form.errors }
  const state = { ...form, errors: shown }
  const problems = Object.entries(shown).filter(([key]) => !Object.keys(shown).some((other) => other.startsWith(`${key}.`)))
  const warnings = check.warnings.filter((w) => here === 'review' || stepOf(w.field) === here)

  const open = (key) => {
    setSeen((all) => [...new Set([...all, here])])
    setStep(key)
    top.current?.scrollIntoView?.({ block: 'start' })
  }
  const forward = async () => {
    setSaving(true)
    const { errors } = await check.now()
    setSaving(false)
    setSeen((all) => [...new Set([...all, here])])
    if (Object.keys({ ...errors, ...(wasTaken ? {} : missing) }).some((key) => stepOf(key) === here)) return
    open(steps[at + 1][0])
  }
  const save = (which) => (e) => {
    button.current = which
    if (news.conflicts.length) return top.current?.scrollIntoView?.({ block: 'start' })
    return form.submit(e)
  }
  const onSubmit = (e) => {
    if (here === 'review') return save('save')(e)
    e.preventDefault()
    return forward()
  }
  // The API refused something: go to where it is.
  useEffect(() => {
    if (form.busy) return
    const first = steps.find(([key]) => Object.keys(form.errors).some((field) => stepOf(field) === key))
    if (first && first[0] !== 'review') setStep(first[0])
    if (first || form.failure) top.current?.scrollIntoView?.({ block: 'start' })
  }, [form.busy]) // eslint-disable-line react-hooks/exhaustive-deps

  const content = {
    type: () => <SiteTypeFields form={state} options={options} sample={sample} original={sample?.sample_type} />,
    collection: () => <CollectionFields form={state} options={options} choosesStatus={!wasTaken} />,
    depth: () => <DepthFields form={state} options={options} />,
    containers: () => <ContainerList form={state} options={options} saved={containers} warnings={warnings} />,
    readings: () => <ReadingFields values={values.readings} onChange={(next) => set('readings', next)} errors={readingErrors(values.readings, shown)} options={options} />,
    photos: () => <PhotoQueue {...PHOTOS} queue={queue} busy={form.busy} />,
    review: () => <Review values={values} options={options} project={project} problems={problems} warnings={warnings} onOpen={open} photos={sample ? null : queue.items.length} saved={containers} />,
  }[here]
  const busy = form.busy || saving || readOnly
  return (
    <form ref={top} onSubmit={onSubmit} noValidate className="field-form scroll-mt-20 space-y-4">
      <LeaveGuard dirty={queue.waiting && !done.current} />
      {sample && <LiveState live={live} />}
      <StepNav steps={steps} at={at} problems={[...new Set(problems.map(([key]) => stepOf(key)))]} onOpen={(i) => open(steps[i][0])} />
      <Notice>{form.failure}</Notice>
      <Changes
        news={news} options={options} onClose={() => setNews({ taken: [], conflicts: [] })}
        onChoose={(path, value) => { set(path.split('.')[0], write(values, path, value)[path.split('.')[0]]); setNews((n) => ({ ...n, conflicts: n.conflicts.filter((c) => c.path !== path) })) }}
      />
      <Section title={steps[at][1]}>
        <div className="space-y-4 p-4 sm:px-5">
          {here !== 'review' && <Warnings rows={warnings.map((w) => w.message)} />}
          {content()}
          {(reason || shown.reason) && <Field label="Why does this change?" required error={shown.reason} hint="The old values stay in the history."><textarea rows={2} maxLength={500} {...form.bind('reason')} /></Field>}
        </div>
      </Section>
      <div className="btn-row">
        {here === 'review' ? (
          <>
            <button type="submit" className={BTN} disabled={busy}>{form.busy && button.current === 'save' && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} {sample ? 'Save changes' : 'Save sample'}</button>
            {!sample && <button type="button" className={BTN_GHOST} disabled={busy} onClick={save('again')}>Save and add another</button>}
          </>
        ) : (
          <button type="submit" className={BTN} disabled={busy}>Next <ArrowRight className="h-4 w-4" aria-hidden="true" /></button>
        )}
        {at > 0 && <button type="button" className={BTN_GHOST} disabled={form.busy} onClick={() => open(steps[at - 1][0])}><ArrowLeft className="h-4 w-4" aria-hidden="true" /> Back</button>}
        {sample && here !== 'review' && <button type="button" className={BTN_GHOST} disabled={busy} onClick={save('save')}>Save changes</button>}
        <button type="button" className={BTN_GHOST} disabled={form.busy} onClick={onCancel}>Close</button>
      </div>
      {!sample && <p className="text-[12.5px] text-ink/70">What you type stays on this device until you save or sign out. Photos do not.</p>}
      {lost && (
        <ConfirmDialog
          title="Change the type?" danger confirmLabel="Change the type" consequences={['These fields do not apply to the new type and are removed. The history keeps them:', ...lost.map((key) => (key === 'is_filtered' ? 'Filtered' : key === 'readings' ? 'Field readings' : nameOfField(`details.${key}`, options)))]}
          onConfirm={async () => { const { data } = await send(values, true); setLost(null); saved(data) }} onClose={() => setLost(null)}
        />
      )}
    </form>
  )
}

function DraftNotice({ draft, onDrop }) {
  const { p } = useWorkspace()
  return (
    <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-ink/15 bg-white px-4 py-3 text-[13px] text-ink">
      <span>This is what you typed on {new Date(draft.at).toLocaleString('en-GB', { timeZone: p.timezone, dateStyle: 'medium', timeStyle: 'short' })} and did not save.</span>
      <button type="button" className={BTN_GHOST} onClick={onDrop}>Start again without it</button>
    </div>
  )
}

/** Loads the choices of a project. */
function WithOptions({ project, children }) {
  const request = useSampleOptions(project.id)
  return <Loadable request={request}>{(options) => children(options)}</Loadable>
}

const NEW = 'sample-new'

export function NewSample() {
  const { user, org, summary } = useWorkspace()
  const [query] = useSearchParams()
  const navigate = useNavigate()
  const id = query.get('project_id')
  const wanted = useApi(id ? `/projects/${id}` : null, {}, null, { live: false })
  const [draft, setDraft] = useState(() => { const kept = readDraft(user.id, org.id, NEW); return kept && (!id || String(kept.project.id) === id) ? kept : null })
  const [chosen, setChosen] = useState(null)
  const [next, setNext] = useState({ round: 0, values: null, sample: null })
  const [attached, setAttached] = useState(null) // saved, its photos are on their way
  const [failure, setFailure] = useState('')
  const project = chosen ?? draft?.project ?? (wanted.data?.can.add_sites ? wanted.data : null)

  // The project may be known only from the draft.
  const forget = () => {
    setChosen(project)
    setDraft(null)
  }
  const finish = ({ sample, button, values }) => {
    setAttached(null)
    if (button !== 'again') return navigate(`${SAMPLES_HOME}/${sample.id}`, { ...SAVED, replace: true })
    forget()
    return setNext((n) => ({ round: n.round + 1, values: nextOf(values), sample }))
  }
  const onSaved = (sample, { button, values, queue }) => {
    summary.reload()
    const result = { sample, button, values, queue }
    if (values.status !== 'planned' && queue.items.length) setAttached(result)
    else finish(result)
  }
  const drop = () => {
    writeDraft(null, user.id, org.id, NEW)
    forget()
    setNext((n) => ({ round: n.round + 1, values: null, sample: null }))
  }
  const copy = async () => {
    setFailure('')
    try {
      const { data } = await api.get('/samples', { params: { project_id: project.id, collected_by: user.id, sort: 'created_at', direction: 'desc', per_page: 1 } })
      if (!data.data.length) return setFailure('You have no sample in this project yet that could be copied.')
      const { data: found } = await api.get(`/samples/${data.data[0].id}`)
      forget()
      return setNext((n) => ({ round: n.round + 1, values: copyOf(found.data, org.preferences.timezone), copied: found.data.sample_code }))
    } catch (err) {
      return setFailure(apiError(err).message)
    }
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={TestTubeDiagonal} title="New sample" desc={project ? `${project.name} (${project.project_code})` : 'First choose the project.'}>
        {project && !attached && <button type="button" className={BTN_GHOST} onClick={copy}><Copy className="h-4 w-4" aria-hidden="true" /> Copy previous sample</button>}
      </PageHeader>
      <Notice>{failure}</Notice>
      {next.sample && !attached && <Notice ok>Sample {next.sample.sample_code} is saved. <Link to={`${SAMPLES_HOME}/${next.sample.id}`} className="font-semibold underline">Open it</Link></Notice>}
      {next.copied && <Notice ok>{`Copied from ${next.copied}, without its field ID, times, position, readings and photos.`}</Notice>}
      {wanted.data && !wanted.data.can.add_sites && <Notice>Samples cannot be added to {wanted.data.name}. Choose another project.</Notice>}
      {attached ? (
        <Attach id={attached.sample.id} message={`Sample ${attached.sample.sample_code} is saved. Its photos are being added.`} queue={attached.queue} queueProps={PHOTOS} onDone={() => finish(attached)} />
      ) : id && wanted.loading ? <p role="status" className="py-10 text-center text-[13px] text-ink/70">Loading the project…</p> : (
        <>
          {draft && <DraftNotice draft={draft} onDrop={drop} />}
          {!draft && !next.values && (
            <RecordSelect
              label="Project" required path={can(user, 'projects.view') ? '/projects' : null} name={(x) => `${x.name} (${x.project_code})`} only={(x) => x.can.add_sites} value={project?.id ?? ''} current={project}
              onChange={(_, row) => setChosen(row)} empty="You can add samples to projects where you are a Project Manager or Researcher, while they are a draft or active."
            />
          )}
          {project && (
            <WithOptions key={`${project.id}-${next.round}`} project={project}>
              {(options) => {
                const empty = { ...blankSample(options.timezone, options.members.some((m) => m.id === user.id) ? user.id : ''), sampling_site_id: query.get('site_id') ?? '', sampling_visit_id: query.get('visit_id') ?? '' }
                const start = draft ? { ...draft, empty } : { values: next.values ?? empty, empty }
                return options.can_create ? <Form project={project} options={options} start={start} draftKey={NEW} onSaved={onSaved} onCancel={() => navigate(SAMPLES_HOME)} /> : <Notice>You cannot add samples to this project.</Notice>
              }}
            </WithOptions>
          )}
        </>
      )}
    </div>
  )
}

function Edit({ sample }) {
  const { user, org, summary } = useWorkspace()
  const [query] = useSearchParams()
  const navigate = useNavigate()
  const home = `${SAMPLES_HOME}/${sample.id}`
  const name = `sample-${sample.id}`
  const [draft, setDraft] = useState(() => readDraft(user.id, org.id, name))
  const [start, setStart] = useState(() => {
    const now = sampleValues(sample)
    if (!draft) return { values: { ...now, ...(query.get('collect') && sample.status === 'planned' ? { status: 'collected', collected_by: now.collected_by || String(user.id), collected_timezone: now.collected_timezone || org.preferences.timezone } : {}) }, base: now, version: sample.version }
    // Typed before somebody else saved: the same question as for a form that is open.
    const { values, taken, conflicts } = mergeSample(draft.base, draft.values, now)
    return { values, news: { taken, conflicts }, step: draft.step, base: now, version: sample.version }
  })
  if (!sample.can.update) return <Navigate to={home} replace />
  const drop = () => {
    writeDraft(null, user.id, org.id, name)
    setDraft(null)
    setStart({ values: sampleValues(sample), base: sampleValues(sample), version: sample.version })
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={TestTube} title={`Edit ${sample.sample_code}`} desc="The sample ID never changes. Containers and photos are changed on the page of the sample." />
      {draft && <DraftNotice draft={draft} onDrop={drop} />}
      <WithOptions project={sample.project}>
        {(options) => <Form key={draft ? 'draft' : 'saved'} project={sample.project} options={options} sample={sample} start={start} draftKey={name} onSaved={() => { summary.reload(); navigate(home, { ...SAVED, replace: true }) }} onCancel={() => navigate(home)} />}
      </WithOptions>
    </div>
  )
}

/** Not live: the form starts from this version and follows the changes itself. */
export function EditSample() {
  const { id } = useParams()
  return <WithSample key={id} live={false}>{(context) => <Edit {...context} />}</WithSample>
}
