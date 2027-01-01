import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { BadgeCheck, Barcode, CircleCheck, ClipboardList, Gauge, History, Link2, ListChecks, PackageOpen, Printer, QrCode, RefreshCw, SearchX, TestTube, TriangleAlert, Truck } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useScanSound } from '../../hooks/useScanner.js'
import { useServerNow, useTrackingLive } from '../../hooks/useTracking.js'
import { can as may } from '../../lib/access.js'
import { CUSTODY, transferPath } from '../../lib/custody.js'
import { SAMPLES_HOME } from '../../lib/samples.js'
import { scanWarnings, showCode } from '../../lib/tracking.js'
import { BTN, BTN_GHOST, Empty, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Notice, Section } from '../../components/access/ui.jsx'
import { Details } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState, SampleStatus, useSampleOptions } from '../../components/samples/parts.jsx'
import { ChooseContainer, CodesDialog, LinkCodeDialog, ReplaceDialog } from '../../components/tracking/CodeDialogs.jsx'
import CustodyDialog from '../../components/tracking/CustodyDialog.jsx'
import { containerRows, useTrackingOptions } from '../../components/tracking/parts.jsx'
import Scanner from '../../components/tracking/Scanner.jsx'
import { InstrumentState } from '../../components/laboratory/parts.jsx'
import { instrumentPath } from '../../lib/laboratory.js'

const BUSY = 'Finish or close the open form first. The scan was not used.'

/** What the person must know before touching the container. */
const ScanWarnings = ({ rows }) => rows.length > 0 && (
  <div role="alert" className="rounded-xl border-2 border-[#c46a14] bg-white px-4 py-3 text-ink">
    {rows.map((text) => <p key={text} className="flex items-start gap-2 py-0.5 text-[14px] font-semibold wrap-anywhere"><TriangleAlert className="mt-0.5 h-4.5 w-4.5 shrink-0 text-[#9a4a06]" aria-hidden="true" /> {text}</p>)}
  </div>
)

/** The label is on an instrument of a laboratory. The code alone gives no access: the page asks for the permission again. */
const Instrument = ({ instrument: i }) => (
  <Section icon={Gauge} title="Instrument">
    <div className="space-y-3 p-4 text-[13.5px] text-ink sm:p-5" role="status">
      <p className="flex flex-wrap items-center gap-3"><strong className="font-display text-[20px] wrap-anywhere">{i.name}</strong> {i.instrument_code} <InstrumentState value={i.state} /></p>
      <Link to={instrumentPath(i.id)} className={BTN}>Open its logbook</Link>
    </div>
  </Section>
)

function NotFound({ message, retry }) {
  const { organizations } = useWorkspace()
  const several = (organizations.data?.organizations.length ?? 0) > 1
  return (
    <section className={PANEL} role="alert">
      <Empty icon={SearchX} title={message}>
        {several && 'You belong to several organizations. If the label is from another one, choose it at the top and scan again.'}
        {retry && <button type="button" className={`${BTN_GHOST} mx-auto mt-3 flex`} onClick={retry}><RefreshCw className="h-4 w-4" aria-hidden="true" /> Try again</button>}
      </Empty>
    </section>
  )
}

function Unused({ code, project, can, onLinked }) {
  return (
    <>
      <div className={`${PANEL} px-4 py-3 text-[13.5px] text-ink sm:px-5`}>
        <p className="font-semibold">This pre-printed label is not linked to a container yet.</p>
        <p className="mt-0.5 text-ink/75">Code <span className="font-mono">{showCode(code.text)}</span>, for the project {project.name}.</p>
      </div>
      {can.link && <Section icon={Link2} title="Choose its container"><ChooseContainer code={code} projectId={project.id} onDone={onLinked} /></Section>}
    </>
  )
}

function Result({ text, onBusy, scanned }) {
  const { user, p } = useWorkspace()
  const scan = useApi(`/scan/${encodeURIComponent(text)}`, {}, text, { live: false })
  const id = scan.data?.container?.id ?? null
  const removed = !!scan.data?.container?.removed
  const newest = useApi(id && !removed ? `/containers/${id}` : null, {}, text)
  const [dialog, setDialogState] = useState(null)
  const [message, setMessage] = useState('')
  const [own, setOwn] = useState(null)
  const [news, setNews] = useState('')
  const setDialog = (kind) => { setDialogState(kind); onBusy(!!kind) }
  useEffect(() => () => onBusy(false), []) // eslint-disable-line react-hooks/exhaustive-deps

  const shown = newest.data ?? scan.data
  const container = shown?.container
  const projectId = container?.project?.id ?? scan.data?.project?.id
  const live = useTrackingLive(container && !container.project ? 'custody' : projectId, () => { scan.reload(); newest.refresh() }, (m) => m.id === container?.sample.id)
  const now = useServerNow(newest.meta?.server_time ?? scan.meta?.server_time)
  const options = useTrackingOptions(container && shown.can?.custody ? projectId : null).data
  const place = container?.holder === null && (container.outside_holder ?? container.place?.path)
  const hours = useSampleOptions(null).data?.holding_warning_hours

  // Say who has it now when somebody else changed that.
  const held = container ? `${container.last_event_id}` : null
  const [seen, setSeen] = useState(held)
  if (held !== seen) {
    setSeen(held)
    if (seen !== null && held !== null && held !== own) {
      setMessage('')
      setNews(container.holder ? `${container.holder.id === user.id ? 'You have' : `${container.holder.name} has`} this container now.` : place ? `${place} has this container now.` : `Nobody holds this container now.${container.last_location ? ` Last location: ${container.last_location}.` : ''}`)
    }
  }

  const problem = scan.error ?? ([403, 404].includes(newest.error?.status) ? { status: 404, message: 'Sample not found.' } : null)
  if (problem && (!scan.data || [403, 404].includes(problem.status))) return <NotFound message={problem.message} retry={[0, 429, 500].includes(problem.status) ? scan.reload : null} />
  if (!shown) return <p role="status" className={`${PANEL} px-5 py-8 text-center text-[13.5px] text-ink`}>Looking up the code…</p>
  const { code } = scan.data
  const can = shown.can
  const done = (text) => (body) => { setDialog(null); setNews(''); setOwn(`${body?.data?.event?.id}`); setMessage(body?.message ?? text); scan.reload(); newest.refresh() }
  if (scan.data.instrument) return <Instrument instrument={scan.data.instrument} />
  if (!container) return <Unused code={code} project={scan.data.project} can={can} onLinked={done('Label linked.')} />

  const mine = container.holder?.id === user.id
  const others = container.transfer ? <>It is in the transfer <Link to={transferPath(container.transfer.id)} className="font-semibold text-leaf-700 underline">{container.transfer.number}</Link>. It can change hands only there.</> : container.holder && !mine ? `${container.holder.name} has this container. They hand it over with a transfer, which the receiver accepts.` : null
  const button = (kind, Icon, label, look = BTN_GHOST, disabled = false) => <button type="button" className={`${look}`} disabled={disabled} onClick={() => { setMessage(''); setDialog(kind) }}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</button>
  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <div className="min-w-0">
          <h2 className="font-display text-[22px] font-semibold leading-tight text-ink wrap-anywhere">{container.sample.sample_code}</h2>
          <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13.5px] text-ink">Container {container.number} <SampleStatus value={container.sample.status} /> <LiveState live={live} /></p>
        </div>
        <p className="font-mono text-[15px] text-ink/75">{showCode(code.text)}</p>
      </div>
      <Notice ok>{message}</Notice>
      <p role="status" className={news ? 'rounded-lg border border-leaf-600 bg-white px-3.5 py-2.5 text-[13.5px] font-semibold text-ink' : 'sr-only'}>{news}</p>
      {others && can.custody && <p className={`${PANEL} px-4 py-3 text-[13.5px] text-ink`}>{others}</p>}
      <ScanWarnings rows={scanWarnings({ code, container })} />
      <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap print:hidden">
        {can.custody && !container.holder && !container.transfer && button('taken', CircleCheck, 'I have this sample', BTN, !options)}
        {can.custody && button('custody', PackageOpen, 'Record custody', mine ? BTN : BTN_GHOST, !options)}
        <Link to={`${SAMPLES_HOME}/${container.sample.id}?tab=timeline`} className={`${BTN_GHOST}`}><History className="h-4 w-4" aria-hidden="true" /> Timeline</Link>
        <Link to={`${SAMPLES_HOME}/${container.sample.id}`} className={`${BTN_GHOST}`}><TestTube className="h-4 w-4" aria-hidden="true" /> Sample</Link>
        {can.custody && may(user, 'samples.transfer') && mine && !container.transfer && <Link to={`${CUSTODY}/new-transfer`} className={BTN_GHOST}><Truck className="h-4 w-4" aria-hidden="true" /> New transfer</Link>}
        <Link to={`${SAMPLES_HOME}/${container.sample.id}?tab=custody`} className={BTN_GHOST}><BadgeCheck className="h-4 w-4" aria-hidden="true" /> Custody</Link>
        {can.print && container.project && <Link to={`/dashboard/labels?project_id=${container.project.id}&container_ids=${container.id}`} className={`${BTN_GHOST}`}><Printer className="h-4 w-4" aria-hidden="true" /> Print label</Link>}
        {can.link && button('link', Link2, 'Link a label')}
        {can.replace && code.status === 'active' && button('replace', RefreshCw, 'Replace code')}
        {!removed && button('codes', Barcode, 'Codes')}
      </div>
      <Section icon={ClipboardList} title="Container"><div className="px-4 pb-4 pt-2 sm:px-5"><Details rows={containerRows(container, p, now, hours)} /></div></Section>
      {(dialog === 'taken' || dialog === 'custody') && <CustodyDialog containers={[container]} options={options} type={dialog === 'taken' ? 'taken' : mine ? 'moved' : 'checked'} onRefresh={newest.refresh} onDone={done('Custody saved.')} onClose={() => setDialog(null)} />}
      {dialog === 'link' && <LinkCodeDialog container={container} onDone={done('Label linked.')} onClose={() => setDialog(null)} />}
      {dialog === 'replace' && <ReplaceDialog code={code} name={`container ${container.number}`} onDone={done('Code replaced. Print the new label.')} onClose={() => setDialog(null)} />}
      {dialog === 'codes' && <CodesDialog container={container} onClose={() => setDialog(null)} />}
      <span className="sr-only" role="status">{scanned && `Found ${container.sample.sample_code}, container ${container.number}.`}</span>
    </div>
  )
}

/** Scan one container, and see at once which sample it is, where it has been and who has it. */
export default function ScanPage() {
  const { code } = useParams()
  const { user } = useWorkspace()
  const navigate = useNavigate()
  const sound = useScanSound()
  const [busy, setBusy] = useState(false)
  const [round, setRound] = useState(0)
  const find = (text) => {
    sound.play('ok')
    setRound(round + 1) // the same label again asks again
    navigate(`/dashboard/scan/${text}`)
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={QrCode} title="Scan" desc="Scan the QR code or barcode on a bottle or bag.">
        {may(user, 'samples.track') && <Link to="/dashboard/batch-scan" className={BTN_GHOST}><ListChecks className="h-4 w-4" aria-hidden="true" /> Scan many</Link>}
      </PageHeader>
      <Scanner onCode={find} sound={sound} paused={busy ? BUSY : ''} />
      {code && <Result key={`${code}-${round}`} text={code} onBusy={setBusy} scanned={round > 0} />}
    </div>
  )
}
