import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { AlertTriangle, ArrowLeft, Camera, Check, CircleSlash, ClipboardList, Download, FileText, Hourglass, MapPin, MessageSquare, NotebookPen, PenLine, RotateCcw, Smartphone, Star, TestTube, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { humanize } from '../../lib/access.js'
import { api, apiError } from '../../lib/api.js'
import { fmtDay, fmtNumber, fmtTime, labelOf } from '../../lib/research.js'
import { newKey, QC_KINDS, SAMPLES_HOME, typeName } from '../../lib/samples.js'
import { versionName } from '../../lib/sampling.js'
import { BTN, BTN_GHOST, Empty, Field, Modal, PageHeader } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { count, FIELD_HOME, GPS, Level, Phones, ROLES, Table, Times, useFieldData } from '../../components/field/desk.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import { Details } from '../../components/research/fields.jsx'
import { LINK, Status } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState, SampleStatus } from '../../components/samples/parts.jsx'
import { SitePicture } from '../../components/site/SitePhotos.jsx'

const CATEGORIES = { sample: 'Sample and container' }
const SMALL = `${BTN_GHOST} whitespace-nowrap`
const place = (row, p) => (row.latitude === null ? null : `${row.latitude.toFixed(6)}, ${row.longitude.toFixed(6)}${row.gps_accuracy === null ? '' : `, accurate to ${fmtNumber(row.gps_accuracy, p)} m`}`)

/** What a rule or a note is about, with a link where there is a page. */
function About({ row, record }) {
  const sample = record.samples.find((s) => s.id === row.sample_id)
  if (sample) return <Link to={`${SAMPLES_HOME}/${sample.id}`} className={LINK}>{sample.sample_code}</Link>
  return record.sites.find((s) => s.id === row.site_id)?.site_name ?? 'The visit'
}

function Problems({ record }) {
  const rows = [...record.problems].sort((a, b) => ['error', 'warning', 'info'].indexOf(a.level) - ['error', 'warning', 'info'].indexOf(b.level))
  if (!rows.length) return <Empty icon={Check} title="No problem found">The entries follow the rules of the organization.</Empty>
  return <Table heads={['Level', 'About', 'Problem', 'Reason given']} rows={rows.map((r) => [r.id, [<Level key="l" value={r.level} />, <About key="a" row={r} record={record} />, r.message, r.reason ?? (r.level === 'warning' ? 'No reason yet' : null)]])} />
}

function Sites({ record, onDecide }) {
  const { p } = useWorkspace()
  if (!record.sites.length) return <Empty icon={MapPin} title="No sites in this visit" />
  return (
    <Table
      heads={['Site', 'Progress', 'Last change', 'Planned depth', 'Proposal']}
      rows={record.sites.map((s) => [s.id, [
        <span key="n"><Link to={`/dashboard/sampling-sites/${s.id}`} className={LINK}>{s.site_name}</Link><span className="block text-ink/75">{s.site_code}</span></span>,
        <span key="p"><Status value={s.progress.status} />{s.progress.reason && <span className="mt-1 block">{s.progress.reason}</span>}</span>,
        s.progress.changed_at && <span key="c">{fmtTime(s.progress.changed_at, p)}<span className="block text-ink/75">{s.progress.by}</span></span>,
        s.planned_depths || null,
        s.proposed && (
          <span key="o" className="block space-y-2">
            <span className="block">{s.proposed.reason}</span>
            {s.proposed.decided_at ? <span className="block text-ink/75">{s.proposed.approved ? 'Approved' : 'Not approved'} {fmtTime(s.proposed.decided_at, p)}{s.proposed.decision_reason && `: ${s.proposed.decision_reason}`}</span>
              : record.visit.can_manage ? <span className="btn-row"><button type="button" className={SMALL} onClick={() => onDecide(s, true)}><Check className="h-4 w-4" aria-hidden="true" /> Approve</button><button type="button" className={SMALL} onClick={() => onDecide(s, false)}><X className="h-4 w-4" aria-hidden="true" /> Refuse</button></span>
                : <strong className="block">Waits for approval</strong>}
          </span>
        ),
      ]])}
    />
  )
}

function Samples({ record }) {
  const { p } = useWorkspace()
  if (!record.samples.length) return <Empty icon={TestTube} title="No samples yet">They appear when a phone sends them.</Empty>
  return (
    <Table
      heads={['Sample', 'Type', 'Site', 'Collected', 'Position', 'Containers', 'Readings', 'Status']}
      rows={record.samples.map((s) => [s.id, [
        <span key="i"><Link to={`${SAMPLES_HOME}/${s.id}`} className={LINK}>{s.sample_code}</Link>{s.field_code && <span className="block text-ink/75">Field ID {s.field_code}</span>}</span>,
        <span key="t">{typeName(s.sample_type)}{s.qc_kind !== 'normal' && <span className="block">{labelOf(QC_KINDS, s.qc_kind)}</span>}{s.unplanned_reason && <span className="block text-ink/75">Not planned: {s.unplanned_reason}</span>}</span>,
        s.sampling_site?.site_name, s.status === 'planned' ? null : <span key="w"><Times at={s.collected_at} received={s.received_at} /><span className="block text-ink/75">{s.collector?.name}</span></span>,
        s.latitude === null ? null : <span key="g" className="tabular-nums">{place(s, p)}<span className="block text-ink/75">{GPS[s.gps_source] ?? 'Source not recorded'}{s.site_distance_m !== null && `, ${fmtNumber(s.site_distance_m, p)} m from the site`}</span></span>,
        String(s.containers.length), String(s.readings.length), <SampleStatus key="s" value={s.status} />,
      ]])}
    />
  )
}

const MARK = { important: ['Important', Star], problem: ['Problem', AlertTriangle] }
function Notes({ record, onComment, onClose }) {
  const { user } = useWorkspace()
  const notes = record.notes.filter((n) => n.kind === 'note').sort((a, b) => (b.mark === 'problem' && !b.closed_at) - (a.mark === 'problem' && !a.closed_at) || b.written_at.localeCompare(a.written_at))
  if (!notes.length) return <Empty icon={NotebookPen} title="No notes" />
  return (
    <ul className="divide-y divide-ink/6">
      {notes.map((n) => {
        const [label, Icon] = MARK[n.mark] ?? []
        return (
          <li key={n.uuid} className="space-y-1.5 px-4 py-3 text-[13px] text-ink sm:px-5">
            <p className="flex flex-wrap items-center gap-x-3 gap-y-1">{Icon && <strong className="inline-flex items-center gap-1.5"><Icon className="h-4 w-4" aria-hidden="true" /> {label}</strong>}{n.closed_at && <Level value="solved" />}<About row={n} record={record} /></p>
            {n.body && <p className="whitespace-pre-wrap wrap-anywhere">{n.body}</p>}
            {Object.entries(n.choices).map(([key, list]) => <p key={key}><span className="text-ink/70">{humanize(key)}:</span> {list.map(humanize).join(', ')}</p>)}
            <p className="text-ink/75">{n.user.name}, <Times at={n.written_at} received={n.received_at} /></p>
            {record.notes.filter((c) => c.parent === n.uuid).map((c) => <div key={c.uuid} className="border-l-2 border-ink/20 pl-3"><p className="whitespace-pre-wrap wrap-anywhere"><strong>{c.kind === 'correction' ? 'Correction' : 'Comment'}:</strong> {c.body}</p><p className="text-ink/75">{c.user.name}, <Times at={c.written_at} received={c.received_at} /></p></div>)}
            {n.mark === 'problem' && (record.visit.can_manage || (record.visit.can_collect && n.user.id === user.id)) && (
              <div className="btn-row pt-1">
                {record.visit.can_manage && <button type="button" className={SMALL} onClick={() => onComment(n)}><MessageSquare className="h-4 w-4" aria-hidden="true" /> Comment</button>}
                <button type="button" className={SMALL} onClick={() => onClose(n)}>{n.closed_at ? <RotateCcw className="h-4 w-4" aria-hidden="true" /> : <Check className="h-4 w-4" aria-hidden="true" />} {n.closed_at ? 'Open again' : 'Mark as solved'}</button>
              </div>
            )}
          </li>
        )
      })}
    </ul>
  )
}

function Photos({ record, onOpen }) {
  const { p } = useWorkspace()
  if (!record.photos.length) return <Empty icon={Camera} title="No photos" />
  return (
    <ul className="grid auto-rows-fr gap-4 p-4 sm:grid-cols-2 sm:px-5 xl:grid-cols-4">
      {record.photos.map((photo) => {
        const name = CATEGORIES[photo.category] ?? humanize(photo.category)
        return (
          <li key={photo.id} className="flex min-w-0 flex-col overflow-hidden rounded-xl border border-ink/12 text-[13px] text-ink">
            <button type="button" className="block focus-visible:-outline-offset-2" aria-label={`Open the photo: ${photo.caption || name}`} onClick={() => onOpen(photo)}><SitePicture url={`/visits/${record.visit.id}/photos/${photo.id}/image?size=thumb`} alt="" className="h-40 w-full object-cover" /></button>
            <span className="flex flex-1 flex-col gap-0.5 p-3 wrap-anywhere">
              <strong>{name}</strong>{photo.caption && <span>{photo.caption}</span>}<About row={photo} record={record} />
              <span className="text-ink/75"><Times at={photo.captured_at} received={photo.received_at} /></span>
              <span className="text-ink/75">{photo.user.name}, {photo.source === 'camera' ? 'taken in the app' : 'from the gallery'}</span>
              {photo.latitude !== null && <span className="text-ink/75 tabular-nums">{place(photo, p)}</span>}
            </span>
          </li>
        )
      })}
    </ul>
  )
}

function Signatures({ record, onOpen }) {
  if (!record.signatures.length) return <Empty icon={PenLine} title="Not signed yet">The collector signs the finished visit in Field Mode.</Empty>
  return (
    <ul className="divide-y divide-ink/6">
      {record.signatures.map((s) => (
        <li key={s.id} className="space-y-1 px-4 py-3 text-[13px] text-ink sm:px-5">
          <p className="flex flex-wrap items-center justify-between gap-2"><strong className="wrap-anywhere">{s.printed_name}, {ROLES[s.role].toLowerCase()}</strong><span>{s.status === 'valid' ? 'Valid' : `Replaced, version ${s.revision}`}</span></p>
          <p>{s.verified ? `Signed with the account of ${s.user.name}` : 'Not verified by login'}, {s.method === 'typed' ? 'name typed' : 'signed by hand'}</p>
          <p className="text-ink/75"><Times at={s.signed_at} received={s.received_at} /></p>
          <p className="font-mono text-[11.5px] text-ink/75 wrap-anywhere">SHA-256 {s.fingerprint}</p>
          {s.has_image && record.can_export && <button type="button" className={SMALL} onClick={() => onOpen(s)}>Show the signature</button>}
        </li>
      ))}
    </ul>
  )
}

/** What tells a person which record it is. The rest is on the page of the sample once it is added. */
const TOLD = { field_code: 'Field ID', sample_type: 'Type', collection_date: 'Taken on', collection_time: 'at', site_name: 'Site', status: 'Status', to: 'New status', body: 'Text', mark: 'Mark', category: 'Photo of', caption: 'Caption', code: 'Label', type: 'Event', location: 'Place', printed_name: 'Name', reason: 'Reason' }
const show = (values) => Object.entries(TOLD).filter(([key]) => values[key]).map(([key, label]) => `${label} ${['sample_type', 'status', 'to', 'mark', 'category', 'type'].includes(key) ? humanize(values[key]).toLowerCase() : values[key]}`).join(', ')

/** Work that came after the project was closed or the person lost access. */
function Held({ rows, canDecide, onDecide }) {
  const [chosen, setChosen] = useState([])
  const ids = chosen.filter((id) => rows.some((r) => r.id === id))
  const all = ids.length === rows.length
  const toggle = (id) => setChosen(ids.includes(id) ? ids.filter((x) => x !== id) : [...ids, id])
  return (
    <>
      <p className="px-4 pt-3 text-[13px] text-ink sm:px-5">These records are safe on the server, but not part of the project. The project was closed, or the person had no access any more, when they arrived.</p>
      <Table
        heads={['Choose', 'Record', 'Person', 'Written', 'Why it waits']}
        rows={rows.map((r) => [r.id, [
          <input key="c" type="checkbox" className="h-5 w-5 accent-leaf-600" aria-label={`Choose record ${r.id}`} disabled={!canDecide} checked={ids.includes(r.id)} onChange={() => toggle(r.id)} />,
          <span key="k"><strong>{humanize(r.kind)}</strong><span className="block text-ink/75">{show(r.values)}</span></span>, r.user.name, <Times key="t" at={r.recorded_at} received={r.received_at} />, r.message,
        ]])}
      />
      {canDecide ? (
        <div className="btn-row border-t border-ink/8 px-4 py-3 sm:px-5">
          <button type="button" className={BTN_GHOST} onClick={() => setChosen(all ? [] : rows.map((r) => r.id))}>{all ? 'Choose none' : `Choose all ${rows.length}`}</button>
          <button type="button" className={BTN} disabled={!ids.length} onClick={() => onDecide(ids, true)}><Check className="h-4 w-4" aria-hidden="true" /> Add {ids.length || ''} to the project</button>
          <button type="button" className={BTN_GHOST} disabled={!ids.length} onClick={() => onDecide(ids, false)}><X className="h-4 w-4" aria-hidden="true" /> Do not add</button>
        </div>
      ) : <p className="border-t border-ink/8 px-4 py-3 text-[13px] text-ink sm:px-5">A Project Manager can decide when the project is active again.</p>}
    </>
  )
}

function RefuseSite({ visit, site, taken, onDone, onClose }) {
  const sites = useApi('/sites/points', { project_id: visit.project.id }, null, { live: false })
  return (
    <FormDialog title={`Refuse ${site.site_name}?`} submitLabel="Refuse the site" initial={{ reason: '', replace_with: '' }} onDone={onDone} onClose={onClose} send={(values) => api.post(`/visits/${visit.id}/sites/${site.id}/decision`, { approve: false, reason: values.reason, replace_with: values.replace_with || null })}>
      {({ errors, bind }) => (
        <>
          <p className="text-[13px] text-ink">The site is archived. The person who proposed it gets your reason.</p>
          <Field label="Reason" required error={errors.reason}><textarea rows={3} maxLength={500} {...bind('reason')} /></Field>
          {taken > 0 && <Field label={`Site for its ${count(taken, 'sample')}`} required error={errors.replace_with}><select {...bind('replace_with')}><option value="">Choose</option><Options list={(sites.data ?? []).filter((s) => s.id !== site.id).map((s) => [s.id, `${s.site_name} (${s.site_code})`])} /></select></Field>}
        </>
      )}
    </FormDialog>
  )
}

const PDF = { queued: 'The PDF is being made…', running: 'The PDF is being made…', failed: 'The PDF could not be made. Try again.' }

function Page({ record, live, refresh }) {
  const { p } = useWorkspace()
  const [dialog, setDialog] = useState(null)
  const [result, setResult] = useState({ ok: true, message: '' })
  const { visit } = record
  const home = `/visits/${visit.id}`
  const close = () => setDialog(null)
  const done = ({ message }) => { close(); setResult({ ok: true, message }); refresh() }
  const run = (request) => request.then(({ data }) => done(data)).catch((err) => setResult({ ok: false, message: apiError(err).message }))
  const busy = ['queued', 'running'].includes(visit.record_pdf_status)
  const title = `${fmtDay(visit.start_date, p)}${visit.end_date === visit.start_date ? '' : ` – ${fmtDay(visit.end_date, p)}`}`
  const at = (iso) => iso && fmtTime(iso, p)
  const decided = ({ data }) => {
    const left = data.data.filter((r) => r.status !== 'accepted' && r.status !== 'refused')
    close()
    setResult(left.length ? { ok: false, message: `${count(left.length, 'record')} could not be added: ${left[0].message}` } : { ok: true, message: data.message })
    refresh()
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ClipboardList} title={`Visit of ${title}`} desc={<span className="flex flex-wrap items-center gap-x-4 gap-y-1"><Status value={visit.status} /><Link to={`/dashboard/sampling-plans/${visit.plan.id}`} className={LINK}>{versionName(visit.plan)}</Link><span>{visit.project.name}</span></span>}>
        {visit.can_collect && <Link to={`/field/visits/${visit.id}`} className={BTN}><Smartphone className="h-4 w-4" aria-hidden="true" /> Field Mode</Link>}
        {record.can_export && <button type="button" className={BTN_GHOST} disabled={busy} onClick={() => run(api.post(`${home}/field-record/pdf`))}><FileText className="h-4 w-4" aria-hidden="true" /> {busy ? 'Making the PDF…' : 'Make PDF'}</button>}
        {record.can_export && visit.record_pdf_status === 'completed' && <button type="button" className={BTN_GHOST} onClick={() => downloadFromApi(`${home}/field-record/pdf`, {}, 'field-record.pdf').catch((err) => setResult({ ok: false, message: apiError(err).message }))}><Download className="h-4 w-4" aria-hidden="true" /> Download PDF</button>}
        {visit.can_manage && visit.finished_at && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'reopen' })}><RotateCcw className="h-4 w-4" aria-hidden="true" /> Reopen</button>}
        <Link to={record.monitors ? `${FIELD_HOME}?project_id=${visit.project.id}` : '/dashboard/schedule'} className={BTN_GHOST}><ArrowLeft className="h-4 w-4" aria-hidden="true" /> {record.monitors ? 'Field monitor' : 'Schedule'}</Link>
      </PageHeader>
      <LiveState live={live} />
      <Notice ok={result.ok}>{result.message}</Notice>
      {PDF[visit.record_pdf_status] && record.can_export && <p role="status" className="text-[13px] text-ink">{PDF[visit.record_pdf_status]}</p>}
      <Section icon={ClipboardList} title="Visit">
        <div className="p-4 sm:px-5">
          <Details
            rows={[
              ['Started', at(visit.started_at)], ['Finished', at(visit.finished_at)], visit.paused_at && ['Paused', at(visit.paused_at)], ['Signed and locked', at(visit.locked_at)], ['Team', visit.team.map((m) => (m.is_leader ? `${m.name} (leader)` : m.name)).join(', ')], ['Equipment', visit.equipment.join(', ')],
              ['Version of the record', String(visit.revision)], visit.reopened_at && ['Reopened', `${at(visit.reopened_at)}: ${visit.reopen_reason}`], visit.record_pdf_status === 'completed' && ['Newest PDF', at(visit.record_pdf_at)],
            ]}
          />
        </div>
      </Section>
      {record.held.length > 0 && <Section icon={Hourglass} title={`Records to decide about (${record.held.length})`}><Held rows={record.held} canDecide={visit.can_manage} onDecide={(ids, accept) => setDialog({ kind: 'held', ids, accept })} /></Section>}
      {record.can_export && <Section icon={AlertTriangle} title={`Problems and remarks (${record.problems.length})`}><Problems record={record} /></Section>}
      <Section icon={MapPin} title={`Sites (${record.sites.length})`}><Sites record={record} onDecide={(site, approve) => setDialog({ kind: approve ? 'approve' : 'refuse', site })} /></Section>
      <Section icon={TestTube} title={`Samples (${record.samples.length})`}><Samples record={record} /></Section>
      <div className="grid gap-5 xl:grid-cols-2">
        {record.can_export && <Section icon={NotebookPen} title="Notes"><Notes record={record} onComment={(note) => setDialog({ kind: 'comment', note, uuid: newKey() })} onClose={(note) => run(api.put(`${home}/notes/${note.id}/closed`, { closed: !note.closed_at }))} /></Section>}
        <Section icon={PenLine} title="Field record signatures"><Signatures record={record} onOpen={(signature) => setDialog({ kind: 'signature', signature })} /></Section>
      </div>
      <Section icon={Camera} title={`Photos (${record.photos.length})`}><Photos record={record} onOpen={(photo) => setDialog({ kind: 'photo', photo })} /></Section>
      {record.monitors && <Section icon={Smartphone} title="Phones">{record.phones.length ? <Phones rows={record.phones} onChange={refresh} /> : <Empty icon={Smartphone} title="No phone prepared this visit yet" />}</Section>}

      {dialog?.kind === 'reopen' && <ConfirmDialog title="Reopen this visit?" confirmLabel="Reopen" reason="required" consequences={[visit.locked_at && 'The signatures stay in the record as replaced. The collector has to sign again.', 'The team can change and add records again.', 'The PDF has to be made again.']} onConfirm={async (values) => done((await api.post(`${home}/reopen`, values)).data)} onClose={close} />}
      {dialog?.kind === 'approve' && <ConfirmDialog title={`Approve ${dialog.site.site_name}?`} confirmLabel="Approve" consequences={['It becomes an active sampling site of the project.', 'Its position is not changed.']} onConfirm={async () => done((await api.post(`${home}/sites/${dialog.site.id}/decision`, { approve: true })).data)} onClose={close} />}
      {dialog?.kind === 'refuse' && <RefuseSite visit={visit} site={dialog.site} taken={record.samples.filter((s) => s.sampling_site?.id === dialog.site.id && s.status !== 'cancelled').length} onDone={done} onClose={close} />}
      {dialog?.kind === 'held' && (
        <ConfirmDialog
          title={dialog.accept ? `Add ${count(dialog.ids.length, 'record')} to the project?` : `Leave out ${count(dialog.ids.length, 'record')}?`} confirmLabel={dialog.accept ? 'Add' : 'Do not add'} reason={dialog.accept ? undefined : 'required'}
          consequences={dialog.accept ? ['Each record is checked again. One that does not fit stays here with the reason.', 'The person who collected it stays its author.'] : ['The records are not added. They stay in the list of the person, with your reason.']}
          onConfirm={async (values) => decided(await api.post(`/projects/${visit.project.id}/held-records`, { ids: dialog.ids, accept: dialog.accept, ...values }))} onClose={close}
        />
      )}
      {dialog?.kind === 'comment' && (
        <FormDialog title="Comment on the problem" submitLabel="Save" initial={{ body: '' }} onDone={done} onClose={close} send={({ body }) => api.post(`${home}/notes`, { uuid: dialog.uuid, kind: 'comment', parent: dialog.note.uuid, body, choices: {}, mark: null })}>
          {({ bind, errors }) => <Field label="Comment" required error={errors.body}><textarea rows={4} maxLength={5000} {...bind('body')} /></Field>}
        </FormDialog>
      )}
      {dialog?.kind === 'photo' && <Modal title={dialog.photo.caption || (CATEGORIES[dialog.photo.category] ?? humanize(dialog.photo.category))} wide onClose={close}><SitePicture url={`${home}/photos/${dialog.photo.id}/image`} alt={dialog.photo.caption || humanize(dialog.photo.category)} className="max-h-[70vh] min-h-48 w-full object-contain" /></Modal>}
      {dialog?.kind === 'signature' && <Modal title={`Field record signature of ${dialog.signature.printed_name}`} onClose={close}><SitePicture url={`${home}/signatures/${dialog.signature.id}/image`} alt={`Signature of ${dialog.signature.printed_name}`} className="min-h-40 w-full rounded-lg bg-white object-contain" /></Modal>}
    </div>
  )
}

/** The field record of one visit. */
export default function RecordPage() {
  const id = Number(useParams().id)
  const [project, setProject] = useState(null)
  const { request, live } = useFieldData(`/visits/${id}/field-record`, project, (message) => message.id === id)
  const found = request.data?.visit.project.id
  if (found && found !== project) setProject(found)
  return <Loadable request={request} empty={<Empty icon={CircleSlash} title="Visit not found" />}>{(record) => <Page key={id} record={record} live={live} refresh={request.refresh} />}</Loadable>
}
