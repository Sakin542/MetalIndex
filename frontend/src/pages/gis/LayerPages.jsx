import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { Archive, ArchiveRestore, Eye, EyeOff, FileUp, Layers, Loader2, Map as MapIcon, Plus, Send, Trash2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { api, apiError } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { CATEGORIES } from '../../lib/gis.js'
import { Badge, BTN, BTN_DANGER, BTN_GHOST, DataTable, Empty, Field, INPUT, PageHeader, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { FormDialog, useForm } from '../../components/organization/parts.jsx'
import GisMap from '../../components/gis/GisMap.jsx'
import LayerFields, { COLOR, LAYER_FIELDS } from '../../components/gis/LayerForm.jsx'
import { LayerFacts, LayerLegend } from '../../components/gis/LayersPanel.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { toBody } from '../../components/research/fields.jsx'
import { LINK, ProjectFilter } from '../../components/research/RecordPage.jsx'

const HOME = '/dashboard/map-layers'
const ACCEPT = '.geojson,.json,.kml'
const STATUS = { draft: ['Draft', 'yellow'], published: ['Published', 'green'], archived: ['Archived', 'gray'] }
const FILE_HINT = 'GeoJSON or KML with coordinates in WGS 84. Save a Shapefile, KMZ or another coordinate system as GeoJSON in WGS 84 first, for example in QGIS.'
const LayerStatus = ({ value }) => { const [label, tone] = STATUS[value]; return <Badge tone={tone}>{label}</Badge> }
const categoryOf = (layer) => CATEGORIES.find(([key]) => key === layer.category)?.[1]
const reading = (upload) => ['waiting', 'importing'].includes(upload?.status)

function LayerTable({ rows, project, children }) {
  return (
    <DataTable className="layer-cards">
      <thead className="border-b border-ink/8"><tr>{['Name', 'Category', project && 'Project', 'Shapes', 'Source', 'License', 'Date of the data', 'Status', children && 'Change'].filter(Boolean).map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
      <tbody className="divide-y divide-ink/6">
        {rows.map((layer) => (
          <tr key={layer.id}>
            <td className={TD}><Link to={`${HOME}/${layer.id}`} className={LINK}>{layer.name}</Link></td><td className={TD}>{categoryOf(layer)}</td>{project && <td className={TD}>{layer.project?.name}</td>}
            <td className={TD}>{layer.kind === 'raster' ? 'Raster' : layer.features_count?.toLocaleString('en-US') ?? '–'}</td><td className={TD}>{layer.source ?? '–'}</td><td className={TD}>{layer.license ?? '–'}</td><td className={TD}>{layer.data_date ?? '–'}</td>
            <td className={TD}><span className="flex flex-wrap gap-1.5"><LayerStatus value={layer.status} />{reading(layer.upload) && <Badge tone="blue">Reading file</Badge>}{layer.upload?.status === 'failed' && <Badge tone="red">File not usable</Badge>}</span></td>
            {children && <td className={TD}>{children(layer)}</td>}
          </tr>
        ))}
      </tbody>
    </DataTable>
  )
}

/** Platform administrators decide which imported layers everybody sees. */
function SystemLayers({ onChange }) {
  const request = useApi('/system-map-layers')
  const [message, setMessage] = useState(null)
  const [hiding, setHiding] = useState(null)
  const save = async (layer, status) => {
    const { data } = await api.put(`/system-map-layers/${layer.code}`, { status })
    request.mutate((rows) => rows.map((row) => (row.id === layer.id ? data.data : row)))
    setMessage({ ok: true, text: `${layer.name}: ${status === 'published' ? 'shown on all maps' : 'hidden from all maps'}.` })
    setHiding(null)
    onChange()
  }
  return (
    <Section icon={Layers} title="System layers">
      {message && <div className="px-4 pt-3"><Notice ok={message.ok}>{message.text}</Notice></div>}
      <Loadable request={request} empty={<Empty icon={Layers} title="No system layers yet">They are imported on the server with <code>php artisan metalindex:map-import</code>.</Empty>}>
        {(rows) => (
          <LayerTable rows={rows}>
            {(layer) => (layer.status === 'published'
              ? <button type="button" className={`${BTN_GHOST} py-1.5!`} aria-label={`Hide ${layer.name}`} onClick={() => setHiding(layer)}><EyeOff className="h-4 w-4" aria-hidden="true" /> Hide</button>
              : <button type="button" className={`${BTN_GHOST} py-1.5!`} disabled={!layer.version_id} aria-label={`Show ${layer.name}`} onClick={() => save(layer, 'published').catch((err) => setMessage({ ok: false, text: apiError(err).message }))}><Eye className="h-4 w-4" aria-hidden="true" /> Show</button>)}
          </LayerTable>
        )}
      </Loadable>
      {hiding && <ConfirmDialog title={`Hide ${hiding.name}?`} confirmLabel="Hide" consequences={['It disappears from the maps of all organizations, and values that need it say "No data".', 'Its data stays. It can be shown again at any time.']} onConfirm={() => save(hiding, 'archived')} onClose={() => setHiding(null)} />}
    </Section>
  )
}

export function LayersPage() {
  const { user, readOnly } = useWorkspace()
  const [params, setParams] = useListParams({ project_id: '', archived: '' })
  const project = params.project_id
  const request = useApi(project ? `/projects/${project}/map/layers` : '/map/layers', { archived: params.archived })
  const own = { ...request, data: request.data?.filter((l) => !l.is_system) ?? null }
  const system = { ...request, data: request.data?.filter((l) => l.is_system) ?? null }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Layers} title="Map layers" desc="What the maps can show besides the sites, with its source and license.">
        {can(user, 'gis.layers.upload') && !readOnly && <Link to={`${HOME}/new${project ? `?project_id=${project}` : ''}`} className={BTN}><Plus className="h-4 w-4" aria-hidden="true" /> Upload a layer</Link>}
      </PageHeader>
      <Section icon={Layers} title="Layers of projects">
        <div className="filter-row border-b border-ink/8 p-4">
          <ProjectFilter value={project} onChange={(id) => setParams({ project_id: id })} />
          <label className="flex cursor-pointer items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={params.archived === '1'} onChange={(e) => setParams({ archived: e.target.checked ? '1' : '' })} /> Show archived layers</label>
        </div>
        <Loadable request={own} empty={<Empty icon={Layers} title="No layers yet">Upload a file with, for example, the outline of a factory area that your team has mapped.</Empty>}>{(rows) => <LayerTable rows={rows} project />}</Loadable>
      </Section>
      {can(user, 'gis.system_layers.manage') ? <SystemLayers onChange={request.reload} /> : (
        <Section icon={Layers} title="System layers"><Loadable request={system} empty={<Empty icon={Layers} title="No system layers yet">A platform administrator imports them.</Empty>}>{(rows) => <LayerTable rows={rows} />}</Loadable></Section>
      )}
    </div>
  )
}

export function UploadLayer() {
  const navigate = useNavigate()
  const [search] = useSearchParams()
  const [percent, setPercent] = useState(0)
  const form = useForm(
    { project_id: search.get('project_id') ?? '', file: null, ...Object.fromEntries(LAYER_FIELDS.map((key) => [key, ''])) },
    ({ project_id: project, ...values }) => {
      setPercent(0)
      return api.post(`/projects/${project}/map/layers`, toBody(values), { timeout: 600000, onUploadProgress: ({ progress }) => setPercent(Math.round((progress ?? 0) * 100)) })
    },
    (body) => navigate(`${HOME}/${body.data.id}`, { replace: true }),
  )
  const { values, errors, set } = form
  const { meta } = useApi(values.project_id ? `/projects/${values.project_id}/map/layers` : null, {}, values.project_id, { live: false })
  const refused = meta && !meta.can_upload
  const chooseFile = (file) => {
    set('file', file)
    if (file && !values.name) set('name', file.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').slice(0, 150))
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FileUp} title="Upload a layer" desc="First the file is read and checked. Others see the layer after you publish it." />
      <form onSubmit={form.submit} noValidate className="space-y-5">
        <Section icon={FileUp} title="File">
          <div className="grid gap-3.5 p-4 sm:grid-cols-2 sm:px-5">
            <Field label="Project" required error={refused ? 'You cannot upload to this project: it is closed, or you do not work in it.' : errors.project_id}><ProjectFilter value={values.project_id} onChange={(id) => set('project_id', id)} required /></Field>
            <Field label="File" required error={errors.file} hint={meta ? `Up to ${meta.limits.upload_mb} MB and ${meta.limits.shapes.toLocaleString('en-US')} shapes.` : undefined}><input type="file" accept={ACCEPT} className={INPUT} aria-invalid={!!errors.file} onChange={(e) => chooseFile(e.target.files[0] ?? null)} /></Field>
            <p className="text-[12.5px] text-ink/75 sm:col-span-2">{FILE_HINT}</p>
          </div>
        </Section>
        <Section icon={Layers} title="About the data"><div className="p-4 sm:px-5"><LayerFields form={form} /></div></Section>
        <Notice>{form.failure}</Notice>
        <div className="flex flex-wrap items-center gap-2">
          <button type="submit" className={BTN} disabled={form.busy || !values.project_id || !values.file || refused}>{form.busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Upload and check</button>
          <Link to={HOME} className={BTN_GHOST}>Cancel</Link>
          {form.busy && <span role="status" className="text-[13px] text-ink/75">{percent < 100 ? `Uploading, ${percent}%` : 'Reading the file…'}</span>}
        </div>
      </form>
    </div>
  )
}

/** What reading the newest file has found. */
function FileResult({ upload, published }) {
  if (!upload) return null
  const skipped = Object.entries(upload.skipped)
  return (
    <Section icon={FileUp} title="File">
      <div className="space-y-2 p-4 text-[13px] text-ink sm:px-5" role="status">
        <p className="wrap-anywhere"><strong>{upload.file_name}</strong>, version {upload.number}</p>
        {reading(upload) && <><p>The file is being read. You can leave this page.</p><progress max="100" value={upload.progress ?? 0} aria-label="Progress" className="h-2 w-full accent-leaf-600" /></>}
        {upload.status === 'failed' && <Notice>{upload.message}{published && ' The version before it is still shown.'}</Notice>}
        {upload.status === 'ready' && <p>{upload.features_count?.toLocaleString('en-US')} {upload.features_count === 1 ? 'shape' : 'shapes'} can be used.</p>}
        {skipped.length > 0 && <><p>Left out:</p><ul className="list-disc space-y-0.5 pl-5">{skipped.map(([reason, count]) => <li key={reason}>{count.toLocaleString('en-US')}: {reason}</li>)}</ul></>}
      </div>
    </Section>
  )
}

function EditLayer({ layer, onSaved }) {
  const form = useForm(
    { ...Object.fromEntries(LAYER_FIELDS.map((key) => [key, layer[key] ?? ''])), name_field: layer.name_field ?? '', color: layer.style?.color ?? COLOR, min_zoom: String(layer.min_zoom ?? 0) },
    (values) => api.put(`/map/layers/${layer.id}`, { ...toBody(values), version: layer.version }), onSaved,
  )
  const fields = [...new Set([...(layer.upload?.fields ?? []), layer.name_field].filter(Boolean))]
  return (
    <Section icon={Layers} title="About the data">
      <form onSubmit={form.submit} noValidate className="space-y-3.5 p-4 sm:px-5">
        <LayerFields form={form} />
        <div className="grid gap-3.5 sm:grid-cols-3">
          <Field label="Field with the names" error={form.errors.name_field} hint="Shown when somebody clicks a shape."><select {...form.bind('name_field')}><option value="">None</option>{fields.map((f) => <option key={f}>{f}</option>)}</select></Field>
          <Field label="Colour" error={form.errors.color}><input type="color" {...form.bind('color')} className={`${INPUT} h-9.5 p-1!`} /></Field>
          <Field label="Shown from zoom" error={form.errors.min_zoom} hint="0 is the whole Earth, 12 a town."><input type="number" min="0" max="18" {...form.bind('min_zoom')} /></Field>
        </div>
        <Notice>{form.failure}</Notice>
        <button type="submit" className={BTN} disabled={form.busy}>{form.busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Save</button>
      </form>
    </Section>
  )
}

const MISSING = [['source', 'source'], ['license', 'license'], ['attribution', 'credit on the map']]

function Layer({ layer, setLayer }) {
  const navigate = useNavigate()
  const [message, setMessage] = useState(null)
  const [dialog, setDialog] = useState(null)
  const [saves, setSaves] = useState(0) // the form starts again from what was saved, not from every live answer
  const shown = useMemo(() => [{ layer, opacity: 1 }], [layer])
  const done = (body) => { setLayer(body.data); setMessage({ ok: true, text: body.message }); setSaves((n) => n + 1); setDialog(null) }
  const post = (action) => async () => done((await api.post(`/map/layers/${layer.id}/${action}`)).data)
  const missing = MISSING.filter(([key]) => !layer[key]).map(([, label]) => label)
  const draft = layer.status === 'draft'
  const Button = (key, Icon, label, more = {}) => <button type="button" className={more.style ?? BTN_GHOST} disabled={more.disabled} onClick={() => setDialog(key)}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</button>
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Layers} title={layer.name} desc={<span className="flex flex-wrap items-center gap-2">{categoryOf(layer)} <LayerStatus value={layer.status} /></span>}>
        {layer.project && layer.version_id && layer.status !== 'archived' && <Link to={`/dashboard/project-map?project=${layer.project.id}&l=${layer.id}:100`} className={BTN_GHOST}><MapIcon className="h-4 w-4" aria-hidden="true" /> Open on the map</Link>}
        {layer.can.update && layer.status !== 'archived' && Button('file', FileUp, 'Replace file', { disabled: reading(layer.upload) })}
        {draft && layer.can.update && Button('delete', Trash2, 'Delete draft', { style: BTN_DANGER })}
        {layer.status === 'published' && layer.can.archive && Button('archive', Archive, 'Archive')}
        {layer.status === 'archived' && layer.can.archive && Button('restore', ArchiveRestore, 'Restore')}
        {draft && layer.can.update && Button('publish', Send, 'Publish', { style: BTN, disabled: !layer.version_id || reading(layer.upload) || missing.length > 0 })}
      </PageHeader>
      <Notice ok={message?.ok}>{message?.text}</Notice>
      {draft && missing.length > 0 && <Notice>Before it can be published, this layer needs: {missing.join(', ')}.</Notice>}
      <div className="grid gap-5 xl:grid-cols-2">
        <Section icon={MapIcon} title="Preview">
          {layer.version_id ? <div className="relative isolate min-h-96 flex-1"><GisMap key={layer.version_id} start={layer.bounds} layers={shown} scroll={false} label={`Preview of ${layer.name}`} /></div> : <Empty icon={MapIcon} title="Nothing to show yet" />}
          <div className="px-4 py-3 empty:hidden sm:px-5"><LayerLegend layer={layer} /></div>
        </Section>
        <div className="flex min-w-0 flex-col gap-5">
          <FileResult upload={layer.upload} published={!!layer.version_id} />
          <Section icon={Layers} title="Source and license"><div className="px-4 pb-4 pt-2 sm:px-5"><LayerFacts layer={layer} /></div></Section>
        </div>
      </div>
      {layer.can.update && layer.status !== 'archived' && !reading(layer.upload) && <EditLayer key={`${saves} ${layer.upload?.number}`} layer={layer} onSaved={done} />}
      {dialog === 'publish' && <ConfirmDialog title={`Publish ${layer.name}?`} confirmLabel="Publish" consequences={['Everybody in the project sees it on the map.', 'It can be archived later, but no longer be deleted.']} onConfirm={post('publish')} onClose={() => setDialog(null)} />}
      {dialog === 'archive' && <ConfirmDialog title={`Archive ${layer.name}?`} confirmLabel="Archive" consequences={['It disappears from the maps and the surroundings of sites.', 'Nothing is deleted. It can be restored.']} onConfirm={post('archive')} onClose={() => setDialog(null)} />}
      {dialog === 'restore' && <ConfirmDialog title={`Restore ${layer.name}?`} confirmLabel="Restore" consequences={['It is on the maps of the project again.']} onConfirm={post('restore')} onClose={() => setDialog(null)} />}
      {dialog === 'delete' && <ConfirmDialog title={`Delete ${layer.name}?`} confirmLabel="Delete" danger consequences={['The draft and its file are deleted. This cannot be undone.']} onConfirm={async () => { await api.delete(`/map/layers/${layer.id}`); navigate(HOME, { replace: true }) }} onClose={() => setDialog(null)} />}
      {dialog === 'file' && (
        <FormDialog title="Replace the file" submitLabel="Upload and check" initial={{ file: null }} send={(values) => api.post(`/map/layers/${layer.id}/file`, toBody(values), { timeout: 600000 })} onDone={done} onClose={() => setDialog(null)}>
          {(form) => <Field label="File" required error={form.errors.file} hint={`${FILE_HINT} What is shown now stays until the new file has been read without a mistake.`}><input type="file" accept={ACCEPT} className={INPUT} onChange={(e) => form.set('file', e.target.files[0] ?? null)} /></Field>}
        </FormDialog>
      )}
    </div>
  )
}

function OneLayer({ id }) {
  const request = useApi(`/map/layers/${id}`)
  const { mutate } = request
  const busy = reading(request.data?.upload)
  // While a file is read, more often than other pages.
  useEffect(() => {
    if (!busy) return undefined
    const stop = new AbortController()
    const timer = setInterval(() => { api.get(`/map/layers/${id}`, { signal: stop.signal }).then(({ data }) => mutate(() => data.data), () => {}) }, 2000)
    return () => { clearInterval(timer); stop.abort() }
  }, [busy, id, mutate])
  if ([403, 404].includes(request.error?.status)) return <div className="p-4 sm:p-6"><Empty icon={Layers} title="Layer not found">It does not exist, or it belongs to a project you are not a member of. <Link to={HOME} className={LINK}>Open the map layers</Link></Empty></div>
  return <Loadable request={request}>{(layer) => <Layer layer={layer} setLayer={(next) => mutate(() => next)} />}</Loadable>
}

export function LayerPage() {
  const { id } = useParams()
  return <OneLayer key={id} id={id} />
}
