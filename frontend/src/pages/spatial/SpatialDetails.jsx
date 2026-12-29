import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { Archive, ArchiveRestore, Camera, ChartScatter, Download, Pencil, Share2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useLive } from '../../hooks/useLive.js'
import { api, apiError } from '../../lib/api.js'
import { humanize } from '../../lib/access.js'
import { fmtNumber, fmtTime, labelOf } from '../../lib/research.js'
import { KIND_OPTIONS, scaleOf, SPATIAL_HOME } from '../../lib/spatial.js'
import { BTN, BTN_GHOST, Field, INPUT, Modal, PageHeader } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, Section } from '../../components/access/ui.jsx'
import { FormDialog } from '../../components/organization/parts.jsx'
import ActivityLines from '../../components/project/ActivityLines.jsx'
import { useWorkspace } from '../../components/research/context.js'
import ExportDialog from '../../components/spatial/ExportDialog.jsx'
import ResultMap, { Facts, Notes, NoResult, StateBar } from '../../components/spatial/frame.jsx'
import ResultPanels, { SitesTable } from '../../components/spatial/panels.jsx'
import { Table } from '../research/AnalysisPage.jsx'

const PROGRESS_MS = 3000
const show = (value) => (value === null || value === undefined || (Array.isArray(value) && !value.length) ? 'none' : typeof value === 'object' ? JSON.stringify(value).replace(/["{}[\]]/g, '').replaceAll(',', ', ').replaceAll(':', ': ') : String(value))
const count = (n, one, more) => `${n} ${n === 1 ? one : more}`

/** What another version changed, and which results caused it. */
function CompareVersions({ analysis, number, unit, onClose }) {
  const { p } = useWorkspace()
  const request = useApi(`/spatial-analyses/${analysis.id}/versions/${number}/compare`, {}, null, { live: false })
  const scale = scaleOf({ unit }, p)
  const NUMBERS = [['sites', 'Sites'], ['min', 'Lowest', 1], ['max', 'Highest', 1], ['mean', 'Mean', 1], ['median', 'Median', 1], ['moran', "Moran's I"], ['significant', 'Significant sites'], ['rmse', 'Root mean square error', 1], ['covered_km2', 'Covered area, km²']]
  return (
    <Modal title={`What changed in version ${number}`} wide onClose={onClose}>
      <Loadable request={request}>
        {(c) => {
          const settings = [...c.filters, ...c.settings, ...c.limit, ...c.layers, ...c.software]
          const sites = [
            ...c.sites_added.map((s) => [s.name, 'New site', '–', scale.text(s.value), s.results.join(', ')]), ...c.sites_removed.map((s) => [s.name, 'Not used any more', scale.text(s.value), '–', '–']),
            ...c.sites_changed.map((s) => [s.name, s.moved ? 'Moved' : 'New value', scale.text(s.old), scale.text(s.new), [...s.results_added.map((id) => `+${id}`), ...s.results_removed.map((id) => `−${id}`)].join(', ') || '–']),
          ]
          return (
            <div className="space-y-5">
              <p className="text-[13.5px] text-ink">Compared with version {c.from}. Reason: {c.reason}.</p>
              <Table heads={['Number', `Version ${c.from}`, `Version ${c.to}`]} rows={NUMBERS.filter(([key]) => c.summary.old[key] !== null || c.summary.new[key] !== null).map(([key, label, value]) => [label, ...['old', 'new'].map((side) => (value ? scale.text(c.summary[side][key]) : fmtNumber(c.summary[side][key], p, 4)))])} />
              {sites.length > 0 ? <Table heads={['Site', 'Change', 'Before', 'After', 'Results (number)']} rows={sites.slice(0, 200)} /> : <p className="text-[13px] text-ink">The sites and values are the same.</p>}
              {sites.length > 200 && <p className="text-[13px] text-ink">The first 200 of {sites.length} changed sites. The CSV export has all sites.</p>}
              {settings.length > 0 && <Table heads={['Setting', 'Before', 'After']} rows={settings.map((r) => [humanize(r.key), show(r.old), show(r.new)])} />}
            </div>
          )
        }}
      </Loadable>
    </Modal>
  )
}

function Versions({ analysis, shown, unit, onShow }) {
  const { p } = useWorkspace()
  const [page, setPage] = useState(1)
  const [open, setOpen] = useState(null)
  const request = useApi(`/spatial-analyses/${analysis.id}/versions`, { page })
  const { reload } = request
  const newest = useRef(analysis.result_version)
  useEffect(() => { if (newest.current !== analysis.result_version) { newest.current = analysis.result_version; reload() } }, [analysis.result_version, reload])
  return (
    <Section title="Versions">
      <Loadable request={{ ...request, loading: false }} empty={<p className="p-4 text-[13px] text-ink">No version yet.</p>}>
        {(rows) => (
          <Table
            heads={['Version', 'Time', 'Reason', 'Sites', 'Results', 'Calculated in', 'Actions']}
            rows={rows.map((v) => [v.number, fmtTime(v.created_at, p), `${v.reason}${v.created_by ? `, ${v.created_by}` : ''}`, v.sites_count, v.results_count, v.duration_ms === null ? '–' : `${fmtNumber(v.duration_ms / 1000, p, 2)} s`, (
              <span key="a" className="flex flex-wrap gap-1.5">
                {v.number === shown ? <span className="px-1 font-semibold">Shown</span> : <button type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} aria-label={`Show version ${v.number}`} onClick={() => onShow(v.number)}>Show</button>}
                {v.number > 1 && <button type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} aria-label={`What changed in version ${v.number}`} onClick={() => setOpen(v.number)}>Changes</button>}
              </span>
            )])}
          />
        )}
      </Loadable>
      <Pagination meta={request.meta?.last_page > 1 ? request.meta : null} onPage={setPage} />
      {open !== null && <CompareVersions analysis={analysis} number={open} unit={unit} onClose={() => setOpen(null)} />}
    </Section>
  )
}

function History({ analysis }) {
  const [open, setOpen] = useState(false)
  const request = useApi(open ? `/spatial-analyses/${analysis.id}/history` : null)
  return (
    <Section title="Activity" action={<button type="button" className={BTN_GHOST} aria-expanded={open} onClick={() => setOpen(!open)}>{open ? 'Hide' : 'Show'}</button>}>
      {open && <Loadable request={request} empty={<p className="p-4 text-[13px] text-ink">Nothing yet.</p>}>{(entries) => <ActivityLines entries={entries} />}</Loadable>}
    </Section>
  )
}

/** The sites whose value, place or presence differs between two results. */
export function changedSites(before, after) {
  const key = (s) => JSON.stringify([s.value, s.below, s.lng, s.lat])
  const old = new Map(before.inputs.map((s) => [s.id, key(s)]))
  const changed = after.inputs.filter((s) => old.get(s.id) !== key(s)).map((s) => s.id)
  const now = new Set(after.inputs.map((s) => s.id))
  return { changed, gone: before.inputs.filter((s) => !now.has(s.id)).length }
}

function Page({ analysis, request }) {
  const { p, user } = useWorkspace()
  const navigate = useNavigate()
  const [pinned, setPinned] = useState(null) // a version that stays while newer ones come
  const [chosen, setChosen] = useState(null)
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState({ ok: true, text: '' })
  const [news, setNews] = useState(null) // { number, reason, changed, gone, scale }
  const [busy, setBusy] = useState(false)
  const map = useRef(null)
  const drawn = useRef(null)
  const last = useRef(null)
  const { reload, mutate } = request
  const path = `/spatial-analyses/${analysis.id}`
  const { state: connection } = useLive(analysis.state === 'snapshot' || analysis.archived_at ? [] : [analysis.project.id], user.id, 'spatial', (event) => { if (event === null || event.id === analysis.id) reload() })

  // A version never changes, so it is loaded once; the shown one stays until the next has arrived.
  const wanted = pinned ?? analysis.result_version
  const result = useApi(wanted ? `${path}/result` : null, { version: wanted }, null, { live: false })
  const version = result.data

  useEffect(() => {
    if (!version) return
    const before = last.current
    last.current = version
    if (before && version.number > before.number && pinned === null) {
      const { changed, gone } = changedSites(before, version)
      const breaks = (v) => JSON.stringify(v.result.breaks ?? v.data.limit?.values ?? null)
      setNews({ number: version.number, reason: version.reason, changed, gone, scale: breaks(before) !== breaks(version) })
      setChosen(null)
    }
  }, [version, pinned])

  const updating = analysis.state === 'updating'
  useEffect(() => {
    if (!updating) return undefined
    const timer = setInterval(async () => {
      if (document.hidden) return
      try {
        const { data } = await api.get(`${path}/status`)
        if (data.data.state === 'updating') mutate((old) => ({ ...old, ...data.data }))
        else reload()
      } catch { /* the page itself says when the connection is gone */ }
    }, PROGRESS_MS)
    return () => clearInterval(timer)
  }, [updating, path, mutate, reload])

  const act = (action, body) => async () => {
    setBusy(true)
    try {
      const { data } = await api.post(`${path}/${action}`, body)
      setMessage({ ok: true, text: data.message })
      reload()
    } catch (err) {
      setMessage({ ok: false, text: apiError(err).message })
    }
    setBusy(false)
  }
  const done = ({ message: text }) => { setDialog(null); setMessage({ ok: true, text }); reload() }
  const { can } = analysis
  const paused = pinned !== null
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ChartScatter} title={analysis.name} desc={`${labelOf(KIND_OPTIONS, analysis.kind)}, ${analysis.project.name}${analysis.source ? `. Snapshot of ${analysis.source.name}` : ''}${analysis.archived_at ? '. Archived' : ''}`}>
        {can.update && <Link to={`${SPATIAL_HOME}/${analysis.id}/edit`} className={BTN_GHOST}><Pencil className="h-4 w-4" aria-hidden="true" /> Change</Link>}
        {can.share && <button type="button" className={BTN_GHOST} onClick={() => setDialog('share')}><Share2 className="h-4 w-4" aria-hidden="true" /> {analysis.is_shared ? 'Stop sharing' : 'Share'}</button>}
        {can.archive && <button type="button" className={BTN_GHOST} onClick={() => setDialog('archive')}>{analysis.archived_at ? <ArchiveRestore className="h-4 w-4" aria-hidden="true" /> : <Archive className="h-4 w-4" aria-hidden="true" />} {analysis.archived_at ? 'Restore' : 'Archive'}</button>}
        {can.snapshot && <button type="button" className={BTN_GHOST} onClick={() => setDialog('snapshot')}><Camera className="h-4 w-4" aria-hidden="true" /> Snapshot</button>}
        {can.export && version && <button type="button" className={BTN} onClick={() => setDialog('export')}><Download className="h-4 w-4" aria-hidden="true" /> Export</button>}
      </PageHeader>
      <StateBar analysis={analysis} connection={connection} shown={version?.number} paused={paused} busy={busy} onPause={() => { setPinned(paused ? null : version.number); setNews(null) }} onRun={act('run')} onCancel={act('cancel')} />
      <Notice ok={message.ok}>{message.text}</Notice>
      {news && !paused && (
        <div role="status" className="flex flex-wrap items-center gap-3 rounded-lg border border-ink/15 bg-white px-3.5 py-2.5 text-[13px] text-ink">
          <span>Updated to version {news.number}: {news.reason}. {count(news.changed.length, 'site', 'sites')} changed{news.gone > 0 && `, ${news.gone} not used any more`}.{news.scale && ' The classes and their colours changed too.'}</span>
          {news.changed.length > 0 && <button type="button" className="font-semibold text-[#0b7a86] underline" onClick={() => setChosen(new Set(news.changed))}>Show them</button>}
          <button type="button" className="ml-auto font-semibold text-[#0b7a86] underline" onClick={() => setNews(null)}>Close</button>
        </div>
      )}
      {result.error && !version && <Notice>{result.error.message}</Notice>}
      {!version ? <Section title="Map">{wanted && !result.error ? <Loadable request={result} /> : <NoResult analysis={analysis} />}</Section> : (
        <>
          <Notes version={version} />
          <Section title="Map">
            <Facts kind={analysis.kind} version={version} p={p} />
            <ResultMap analysis={analysis} version={version} chosen={chosen} onChoose={setChosen} mapRef={map} drawn={drawn} />
          </Section>
          <ResultPanels analysis={analysis} version={version} chosen={chosen} onChoose={setChosen} />
          <SitesTable analysis={analysis} version={version} chosen={chosen} onChoose={setChosen} />
          <Versions analysis={analysis} shown={version.number} unit={version.data.unit} onShow={(number) => { setPinned(number === analysis.result_version ? null : number); setNews(null) }} />
        </>
      )}
      {(can.update || can.archive || analysis.state === 'snapshot') && user.permissions.includes('gis.analyze') && <History analysis={analysis} />}
      {dialog === 'export' && <ExportDialog analysis={analysis} version={version} map={map.current?.leaflet} drawn={drawn.current} onClose={() => setDialog(null)} />}
      {dialog === 'share' && <ConfirmDialog title={analysis.is_shared ? 'Stop sharing?' : 'Share with viewers?'} confirmLabel={analysis.is_shared ? 'Stop sharing' : 'Share'} consequences={[analysis.is_shared ? 'Viewers of the project cannot open this analysis any more.' : 'Viewers of the project can open this analysis and its updates.']} onConfirm={async () => done((await api.post(`${path}/share`, { shared: !analysis.is_shared })).data)} onClose={() => setDialog(null)} />}
      {dialog === 'archive' && <ConfirmDialog title={analysis.archived_at ? 'Restore this analysis?' : 'Archive this analysis?'} danger={!analysis.archived_at} confirmLabel={analysis.archived_at ? 'Restore' : 'Archive'} consequences={[analysis.archived_at ? 'It appears in the lists again. A live analysis is brought up to date.' : 'It disappears from the lists and is not calculated any more. Nothing is deleted.']} onConfirm={async () => done((await api.post(`${path}/${analysis.archived_at ? 'restore' : 'archive'}`)).data)} onClose={() => setDialog(null)} />}
      {dialog === 'snapshot' && (
        <FormDialog title="Save a snapshot" submitLabel="Save" initial={{ name: `${analysis.name}, version ${analysis.result_version}`.slice(0, 150) }} send={(values) => api.post(`${path}/snapshot`, values)} onDone={({ data }) => navigate(`${SPATIAL_HOME}/${data.id}`)} onClose={() => setDialog(null)}>
          {({ bind, errors }) => <><p className="text-[13px] text-ink">A copy of the newest version ({analysis.result_version}). It never changes, for example for a paper or a report.</p><Field label="Name" required error={errors.name}><input maxLength={150} {...bind('name')} className={INPUT} /></Field></>}
        </FormDialog>
      )}
    </div>
  )
}

export default function SpatialDetails() {
  const { id } = useParams()
  const request = useApi(`/spatial-analyses/${id}`, {}, id)
  // A lost connection keeps the last good result; lost access does not.
  if (request.data === null || [403, 404].includes(request.error?.status)) return <div className="p-4 sm:p-6"><Loadable request={request} /></div>
  return <Page key={id} analysis={request.data} request={request} />
}
