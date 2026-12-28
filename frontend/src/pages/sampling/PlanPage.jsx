import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Archive, ArchiveRestore, ClipboardList, Download, FilePlus2, GitCompare, Grid3x3, History, Layers, Lock, MapPinPlus, Pencil, Printer } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { fmtDay, fmtNumber, labelOf } from '../../lib/research.js'
import { ENVIRONMENTS, fmtLength, METHODS, PATTERNS, PLANS_HOME, REASONS, SHARES, versionName } from '../../lib/sampling.js'
import { TYPE_GROUPS } from '../../lib/sites.js'
import { BTN, BTN_GHOST, DataTable, Empty, Field, INPUT, PageHeader, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Notice, Pagination, Section } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import ActivityLines from '../../components/project/ActivityLines.jsx'
import { Details } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LINK, Status } from '../../components/research/RecordPage.jsx'
import DensityPanel from '../../components/sampling/Density.jsx'
import PlanMap, { usePlanMap } from '../../components/sampling/PlanMap.jsx'
import Points from '../../components/sampling/Points.jsx'
import VisitPanel from '../../components/sampling/Visits.jsx'
import { WithPlan } from '../../components/sampling/frame.jsx'

const FILES = [['csv', 'Points as CSV'], ['geojson', 'Points as GeoJSON'], ['gpx', 'Points for a GPS device (GPX)'], ['ics', 'Visits for a calendar (iCalendar)'], ['txt', 'Method summary for a paper']]
const SOURCE = { study_area: 'Study area of the project', drawn: 'Drawn on the map', uploaded: 'From a file' }

/** The settings that made the points, in words. */
function settingRows(plan, p) {
  const s = plan.generated?.settings ?? plan.settings
  const spacing = plan.generated?.summary?.spacing ?? s.spacing
  const grid = plan.method === 'grid' || s.placement === 'grid'
  return [
    s.count != null && s.by !== 'spacing' && ['Number of points', fmtNumber(s.count, p)], spacing != null && ['Spacing', fmtLength(spacing, p)], grid && s.pattern && ['Pattern', labelOf(PATTERNS, s.pattern)], grid && s.rotation != null && ['Rotation', `${s.rotation}°`],
    s.share && ['Points shared', labelOf(SHARES, s.share)], s.minimum != null && ['Fewest in a stratum', String(s.minimum)], s.min_distance > 0 && ['Smallest distance', fmtLength(s.min_distance, p)], s.offset > 0 && ['Start after', fmtLength(s.offset, p)],
    s.seed != null && ['Seed', String(s.seed)], plan.generated && ['Algorithm version', plan.generated.algorithm_version],
  ]
}

function Facts({ plan }) {
  const { p } = useWorkspace()
  const method = METHODS.find(([value]) => value === plan.method)
  return (
    <Section icon={ClipboardList} title="About">
      <div className="px-4 pb-4 pt-2 sm:px-5">
        <Details
          rows={[
            ['Project', <Link key="p" to={`/dashboard/projects/${plan.project.id}`} className={LINK}>{plan.project.name}</Link>], ['What is sampled', labelOf(ENVIRONMENTS, plan.sample_environment)], ['Method', method[1]], ['Area', plan.area_source && SOURCE[plan.area_source]],
            ['Target', plan.target_points && `${fmtNumber(plan.target_points, p)} points`], ...settingRows(plan, p), ['Created by', plan.created_by], ['Approved', plan.approved_at && `${fmtDay(plan.approved_at, p)}${plan.approved_by ? `, ${plan.approved_by}` : ''}`],
            ['How it works', `${method[2]} ${method[3]}`, true], ['Objective', plan.objective, true], ['Assumptions', plan.assumptions, true], plan.version_note && ['Why this version', plan.version_note, true],
            plan.exclusions.length > 0 && ['Excluded', plan.exclusions.map((e) => `${e.name} (${labelOf(REASONS, e.reason).toLowerCase()})`).join(', '), true],
          ]}
        />
      </div>
    </Section>
  )
}

function Versions({ plan }) {
  const { p } = useWorkspace()
  const request = useApi(`/sampling-plans/${plan.id}/versions`)
  return (
    <Section icon={Layers} title="Versions">
      <Loadable request={request} empty={<Empty icon={Layers} title="No versions" />}>
        {(rows) => (
          <DataTable>
            <thead className="border-b border-ink/8"><tr>{['Version', 'Status', 'Method', 'Points', 'Created', 'Compare'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
            <tbody className="divide-y divide-ink/6">
              {rows.map((v) => (
                <tr key={v.id}>
                  <td className={TD}>{v.id === plan.id ? <strong>{v.version_number} (this one)</strong> : <Link to={`${PLANS_HOME}/${v.id}`} className={LINK}>{v.version_number}</Link>}{v.version_note && <span className="block text-[12px] text-ink/70 wrap-anywhere">{v.version_note}</span>}</td>
                  <td className={TD}><Status value={v.status} /></td><td className={TD}>{labelOf(METHODS, v.method)}</td><td className={TD}>{v.points}</td><td className={TD}>{fmtDay(v.created_at, p)}</td>
                  <td className={TD}>{v.id !== plan.id && <Link to={`${PLANS_HOME}/compare?a=${v.id}&b=${plan.id}`} className={LINK} aria-label={`Compare with version ${v.version_number}`}>Compare</Link>}</td>
                </tr>
              ))}
            </tbody>
          </DataTable>
        )}
      </Loadable>
    </Section>
  )
}

function PlanHistory({ plan }) {
  const [page, setPage] = useState(1)
  const request = useApi(`/sampling-plans/${plan.id}/history`, { page })
  return (
    <Section icon={History} title="History">
      <Loadable request={request} empty={<Empty icon={History} title="Nothing has happened yet" />}>{(entries) => <ActivityLines entries={entries} changes />}</Loadable>
      {(request.meta?.last_page ?? 1) > 1 && <Pagination meta={request.meta} onPage={setPage} />}
    </Section>
  )
}

/** Accepted points become sampling sites, 250 in one request until none is left. */
function SitesDialog({ plan, onDone, onClose }) {
  const [made, setMade] = useState(0)
  const send = async (values) => {
    let total = 0
    for (;;) {
      const { data } = await api.post(`/sampling-plans/${plan.id}/create-sites`, values, { timeout: 120000 })
      total += data.data.created
      setMade(total)
      if (!data.data.left || !data.data.created) return { data: { message: total ? `${total} sampling ${total === 1 ? 'site' : 'sites'} created.` : data.message } }
    }
  }
  return (
    <FormDialog title="Create sampling sites" submitLabel="Create the sites" initial={{ site_type: '', type_description: '' }} send={send} onDone={onDone} onClose={onClose}>
      {({ values, errors, bind }) => (
        <>
          <p className="text-[13px] text-ink">{plan.without_site} accepted {plan.without_site === 1 ? 'point becomes a sampling site' : 'points become sampling sites'} with the status Planned and a link to this plan. Points that already have a site are left out.</p>
          <Field label="Type of the sites" required error={errors.site_type}>
            <select {...bind('site_type')}><option value="">Choose</option>{TYPE_GROUPS.map(([group, types]) => <optgroup key={group} label={group}><Options list={types} /></optgroup>)}</select>
          </Field>
          {values.site_type === 'other' && <Field label="Describe the type" required error={errors.type_description}><input maxLength={255} {...bind('type_description')} /></Field>}
          {made > 0 && <p role="status" className="text-[13px] text-ink/75">{made} created…</p>}
        </>
      )}
    </FormDialog>
  )
}

function Page({ context }) {
  const { plan, setPlan, reload, summary } = context
  const navigate = useNavigate()
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const [failure, setFailure] = useState('')
  const map = usePlanMap(plan)
  const { can } = plan
  const close = () => setDialog(null)
  const post = (action) => async (values) => {
    const { data } = await api.post(`/sampling-plans/${plan.id}/${action}`, values)
    close()
    setPlan(data.data)
    setMessage(data.message)
  }
  const newVersion = async (values) => {
    const id = await api.post(`/sampling-plans/${plan.id}/versions`, values).then(({ data }) => data.data.id, (err) => {
      if (err.response?.data?.code === 'draft_exists') return err.response.data.data.id
      throw err
    })
    navigate(`${PLANS_HOME}/${id}/edit?step=method`)
  }
  const download = (e) => {
    const format = e.target.value
    e.target.value = ''
    setFailure('')
    downloadFromApi(`/sampling-plans/${plan.id}/export`, { format }, `sampling-plan.${format}`).catch((err) => setFailure(apiError(err).message))
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Grid3x3} title={plan.name} desc={<span className="flex flex-wrap items-center gap-2">Version {plan.version_number} <Status value={plan.status} /></span>}>
        {can.update && <Link to="edit" className={BTN}><Pencil className="h-4 w-4" aria-hidden="true" /> Continue planning</Link>}
        {can.create_sites && plan.without_site > 0 && <button type="button" className={BTN} onClick={() => setDialog('sites')}><MapPinPlus className="h-4 w-4" aria-hidden="true" /> Create {plan.without_site} sites</button>}
        {can.new_version && <button type="button" className={BTN_GHOST} onClick={() => setDialog('version')}><FilePlus2 className="h-4 w-4" aria-hidden="true" /> New version</button>}
        <Link to={`${PLANS_HOME}/compare?a=${plan.id}`} className={BTN_GHOST}><GitCompare className="h-4 w-4" aria-hidden="true" /> Compare</Link>
        <Link to="sheet" className={BTN_GHOST}><Printer className="h-4 w-4" aria-hidden="true" /> Field sheet</Link>
        <span className="btn-cell relative"><Download className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2" aria-hidden="true" /><select aria-label="Download" value="" onChange={download} className={`${INPUT} pl-9! h-full font-semibold`}><option value="" disabled>Download</option><Options list={FILES} /></select></span>
        {can.restore && <button type="button" className={BTN_GHOST} onClick={() => setDialog('restore')}><ArchiveRestore className="h-4 w-4" aria-hidden="true" /> Restore</button>}
        {can.archive && <button type="button" className={BTN_GHOST} onClick={() => setDialog('archive')}><Archive className="h-4 w-4" aria-hidden="true" /> Archive</button>}
      </PageHeader>
      <Notice ok>{message}</Notice>
      <Notice>{failure}</Notice>
      {plan.status !== 'draft' && (
        <p className="flex items-center gap-2 rounded-xl border border-ink/12 bg-white px-4 py-2.5 text-[13px] text-ink">
          <Lock className="h-4 w-4 shrink-0" aria-hidden="true" /> {{ approved: can.new_version ? 'The method, settings and points are locked. Visits can still be changed. To change the points, start a new version.' : 'This plan is approved: its method, settings and points are locked.', superseded: 'A newer version of this plan was approved. This one is kept as it was.', archived: 'This plan is archived: it can be read, but not changed.' }[plan.status]}
        </p>
      )}
      <Section title="Map"><PlanMap request={map} label={`Map of ${plan.name}`} /></Section>
      <div className="grid gap-5 xl:grid-cols-2">
        <Facts plan={plan} />
        {map.data && <DensityPanel plan={plan} density={map.data.density} />}
      </div>
      <VisitPanel path={`/sampling-plans/${plan.id}/visits`} plan={plan} start="list" onChange={reload} />
      <Points plan={{ ...plan, can: { ...can, update: false } }} map={map.data} onChange={reload} />
      <Versions plan={plan} />
      <PlanHistory plan={plan} />
      {dialog === 'archive' && <ConfirmDialog title={`Archive ${versionName(plan)}?`} confirmLabel="Archive" reason="optional" consequences={['It disappears from the list, and its visits from the schedule.', 'Nothing is deleted. A Project Manager can restore it.']} onConfirm={post('archive')} onClose={close} />}
      {dialog === 'restore' && <ConfirmDialog title={`Restore ${versionName(plan)}?`} confirmLabel="Restore" consequences={['It is in the list again.']} onConfirm={post('restore')} onClose={close} />}
      {dialog === 'version' && <ConfirmDialog title="Start a new version?" confirmLabel="Start a new version" reason="required" consequences={['A draft with the same area, zones, settings and points is made. This version is kept.']} onConfirm={newVersion} onClose={close} />}
      {dialog === 'sites' && <SitesDialog plan={plan} onDone={({ message: text }) => { close(); setMessage(text); reload(); map.reload(); summary.reload() }} onClose={() => { close(); reload() }} />}
    </div>
  )
}

export default function PlanPage() {
  return <WithPlan>{(context) => <Page context={context} />}</WithPlan>
}
