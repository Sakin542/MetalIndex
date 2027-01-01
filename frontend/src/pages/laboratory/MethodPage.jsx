import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { CheckCheck, FileText, Gauge, Pencil, Ruler, Send, Undo2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useLaboratoryLive, useLaboratoryOptions } from '../../hooks/useLaboratory.js'
import { api } from '../../lib/api.js'
import { FRACTIONS, instrumentPath, labPath, LABS, METHOD_KINDS, PERCENT_FIELDS, publishedPath, typesText } from '../../lib/laboratory.js'
import { fmtDay, fmtNumber, fmtTime, labelOf, SAMPLE_TYPES } from '../../lib/research.js'
import { BTN, BTN_GHOST, Empty, PageHeader, Table } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Section } from '../../components/access/ui.jsx'
import { Details } from '../../components/research/fields.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState } from '../../components/samples/parts.jsx'
import { useMessage } from '../../components/custody/parts.jsx'
import { useMetalNames } from '../../components/metals/select.jsx'
import { PerformanceDialog, VersionDialog } from '../../components/laboratory/MethodDialogs.jsx'
import PublishedDialog from '../../components/laboratory/PublishedDialog.jsx'
import { amountText, Comparison, Files, InstrumentState, Missing, NotSet, rangeText, ReasonDialog, SourceLine, VersionState, Warning } from '../../components/laboratory/parts.jsx'

const fractionsText = (list) => list.map((f) => labelOf(FRACTIONS, f)).join(', ')

/** What the document itself says. */
function PublishedFacts({ method: m }) {
  return (
    <div className="px-4 pb-3 sm:px-5">
      <Details rows={[
        ['Title', m.name, true], ['Type', labelOf(METHOD_KINDS, m.kind)], ['Technique', m.technique], ['Publisher', m.publisher ?? <NotSet key="p" />], ['Revision', [m.revision, m.published].filter(Boolean).join(', ') || <NotSet key="r" />],
        ['Sample types', typesText(m.sample_types) || <NotSet key="s" />], ['Measures', fractionsText(m.fractions) || <NotSet key="f" />], ['Replaced by', m.replaced_by ? <Link key="n" to={publishedPath(m.replaced_by.id)} className={LINK}>{m.replaced_by.method_code}</Link> : 'Nothing stored'], ['Source', <SourceLine key="o" row={m} />],
        ['Metals here', m.metals.length ? <ul key="m" className="space-y-1">{m.metals.map((x) => <li key={x.id}>{x.name} ({x.symbol}){x.note && <span className="text-ink/75">: {x.note}</span>}</li>)}</ul> : <NotSet key="m" />, true],
        m.listed_analytes && ['List in the document', m.listed_analytes, true], m.scope_note && ['Scope', m.scope_note, true], m.description && ['Description', m.description, true],
      ]} />
    </div>
  )
}

function Performance({ version: v }) {
  const { p } = useWorkspace()
  const names = useMetalNames()
  if (!v.performances.length) return <Empty icon={Gauge} title="Performance not set">The laboratory has not entered a detection or quantification limit.</Empty>
  return (
    <Table
      free heads={['Metal', 'Sample type', 'Detection limit', 'Quantification limit', 'Working range', 'Recovery, precision, uncertainty', 'Compared with limits', 'Determined']}
      rows={v.performances.map((x) => [x.id, [
        names([x.heavy_metal_id]), <span key="t">{labelOf(SAMPLE_TYPES, x.sample_type)}{x.instrument && <span className="block text-[12px] text-ink/70">on {x.instrument.name}</span>}</span>, amountText(x.detection_limit, x.unit, p) ?? <NotSet key="d" />, <span key="q">{amountText(x.quantification_limit, x.unit, p) ?? <NotSet />}{x.basis && <span className="block text-[12px] text-ink/70">{x.basis} weight</span>}</span>, rangeText(x, p) ?? <NotSet key="r" />,
        <span key="%">{PERCENT_FIELDS.map(([key, label]) => <span key={key} className="block text-[12.5px]">{label.replace(' (%)', '')}: {x[key] === null ? <NotSet>not set</NotSet> : `${fmtNumber(x[key], p)} %`}</span>)}</span>, <Comparison key="c" value={x.comparison} />,
        <span key="o" className="text-[12.5px] wrap-anywhere">{x.determined_on ? fmtDay(x.determined_on, p) : <NotSet>Date not set</NotSet>}{x.determined_how && `, ${x.determined_how}`}{x.document && <span className="block">{x.document}</span>}<span className="block text-ink/70">Entered by {x.entered_by ?? 'the laboratory'}</span></span>,
      ]])}
    />
  )
}

function Version({ method: m, version: v, onOpen, onDone, maxMb }) {
  const { p, readOnly } = useWorkspace()
  const names = useMetalNames()
  const inside = m.can.inside
  const button = (kind, Icon, label, look = BTN_GHOST) => <button type="button" className={look} onClick={() => onOpen({ kind, version: v })}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</button>
  const person = (label, name, at) => at && [label, `${name ?? 'Somebody who left'}, ${fmtTime(at, p)}`]
  return (
    <Section icon={Ruler} title={`Version ${v.number}`} action={<VersionState value={v.state} />}>
      {!readOnly && inside && (v.can.update || v.can.approve || v.can.send_back) && (
        <div className="btn-row border-b border-ink/8 px-4 py-3 sm:px-5">
          {v.can.update && <>{button('edit', Pencil, 'Edit')}{button('performance', Gauge, 'Edit performance')}{button('submit', Send, 'Send for a review', BTN)}</>}
          {v.can.approve && button('approve', CheckCheck, 'Approve', BTN)}{v.can.send_back && button('back', Undo2, 'Send back')}
          {v.state === 'in_review' && v.can.own && <span className="self-center text-[12.5px] text-ink/75">Another person has to approve what you wrote.</span>}
        </div>
      )}
      <div className="space-y-3 px-4 pb-4 pt-1 sm:px-5">
        {v.returned_reason && v.state === 'draft' && <p role="status" className="mt-3 rounded-xl border border-[#c46a14]/50 bg-[#fdf1de] px-4 py-2.5 text-[13px] text-ink wrap-anywhere">Sent back: {v.returned_reason}</p>}
        <Details rows={[
          ['Technique', v.technique ?? <NotSet key="t" />], ['Measures', fractionsText(v.fractions) || <NotSet key="f" />], ['Metals', names(v.metal_ids) || <NotSet key="m" />, true], v.outside_metals.length > 0 && ['', <Warning key="w">{names(v.outside_metals)}: not in the list of {m.published.method_code}</Warning>, true],
          ['Sample types', typesText(v.sample_types) || <NotSet key="s" />, true], v.outside_types.length > 0 && [' ', <Warning key="x">{typesText(v.outside_types)}: not a sample type of {m.published.method_code}</Warning>, true],
          ['Instruments', v.instruments.length ? <span key="i" className="flex flex-wrap gap-x-4 gap-y-1.5">{v.instruments.map((i) => <span key={i.id} className="flex items-center gap-2"><Link to={instrumentPath(i.id)} className={LINK}>{i.name}</Link><InstrumentState value={i.state} /></span>)}</span> : <NotSet key="i">None named</NotSet>, true],
          inside && ['SOP number', v.sop_number ?? <NotSet key="n" />], inside && ['Changes', v.changes ?? 'None written down', true], inside && v.reason && ['Why this version', v.reason, true],
          person('Written by', v.created_by, v.created_at), person('Sent by', v.submitted_by, v.submitted_at), person('Approved by', v.approved_by, v.approved_at), v.replaced_at && ['Replaced on', fmtTime(v.replaced_at, p)],
        ].filter(Boolean)} />
        {inside && <div><h3 className="mb-1.5 flex items-center gap-2 text-[13px] font-semibold text-ink"><FileText className="h-4 w-4 text-ink/60" aria-hidden="true" /> SOP and validation</h3><Files files={v.files} offered={[['sop', 'SOP'], ['validation', 'Validation document']]} id={v.id} can={v.can.update && !readOnly} onDone={(message) => onDone({ message })} maxMb={maxMb} /></div>}
      </div>
      <div className="border-t border-ink/8"><h3 className="px-4 pt-3 text-[13px] font-semibold text-ink sm:px-5">Performance, entered by the laboratory</h3><Performance version={v} /></div>
    </Section>
  )
}

/** A method as one laboratory does it, with all its versions. */
export function LaboratoryMethodPage() {
  const { id } = useParams()
  const { readOnly } = useWorkspace()
  const request = useApi(`/laboratory-methods/${id}`, {}, id)
  const m = request.data
  const write = m?.can.work && !readOnly
  const instruments = useApi(write ? `/laboratories/${m.laboratory_id}/instruments` : null, {}, id)
  const live = useLaboratoryLive(() => { request.refresh(); instruments.refresh() }, (x) => (x.kind === 'method' ? String(x.id) === id || x.laboratory_id === null : ['member', 'instrument', 'laboratory'].includes(x.kind)))
  const maxMb = useLaboratoryOptions().data?.max_file_mb
  const { say, notice } = useMessage()
  const [dialog, setDialog] = useState(null)
  const close = () => setDialog(null)
  const done = ({ message, data }) => { close(); say(message); if (data?.versions) request.mutate(() => data); request.refresh() }
  if ([403, 404].includes(request.error?.status)) return <Missing icon={Ruler} what="Method" />
  const v = dialog?.version
  const change = (path) => async () => done((await api.post(`/method-versions/${v.id}/${path}`, { version: v.version })).data)
  const open = m?.versions.some((x) => ['draft', 'in_review'].includes(x.state))
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Ruler} title={m ? `${m.code}: ${m.name}` : 'Method'} desc={<LiveState live={live} />}>
        {write && !open && m.versions.length > 0 && <button type="button" className={BTN} onClick={() => setDialog({ kind: 'next' })}>New version</button>}
        {m && <Link to={labPath(m.laboratory_id, 'methods')} className={BTN_GHOST}>All methods of the laboratory</Link>}
      </PageHeader>
      {notice}
      <Loadable request={request}>
        {() => (
          <div className="space-y-5">
            <p className="text-[13.5px] text-ink">{labelOf(METHOD_KINDS, m.kind)}. {m.published ? <>The laboratory's version of <Link to={publishedPath(m.published.id)} className={LINK}>{m.published.method_code}</Link>.</> : 'An in-house method of the laboratory.'} An approved version is locked. Work that used an older version keeps it.</p>
            {m.versions.length === 0 && <Empty icon={Ruler} title="No version" />}
            {m.versions.map((x) => <Version key={x.id} method={m} version={x} onOpen={setDialog} onDone={done} maxMb={maxMb} />)}
            {m.published && <Section icon={FileText} title={`The published method ${m.published.method_code}`}><PublishedFacts method={m.published} /></Section>}
          </div>
        )}
      </Loadable>
      {dialog?.kind === 'edit' && <VersionDialog method={m} version={v} instruments={instruments.data ?? []} onDone={done} onClose={close} />}
      {dialog?.kind === 'performance' && <PerformanceDialog method={m} version={v} instruments={instruments.data ?? []} onDone={done} onClose={close} />}
      {dialog?.kind === 'submit' && <ConfirmDialog title={`Send version ${v.number} for a review?`} confirmLabel="Send" consequences={['It cannot be changed while somebody reviews it.', 'Another person has to approve it.']} onClose={close} onConfirm={change('submit')} />}
      {dialog?.kind === 'approve' && <ConfirmDialog title={`Approve version ${v.number}?`} confirmLabel="Approve" consequences={['It is locked from now on, and can be chosen for analyses.', 'The approved version before it becomes “Replaced”. Old work keeps it.']} onClose={close} onConfirm={change('approve')} />}
      {dialog?.kind === 'back' && <ConfirmDialog title={`Send version ${v.number} back?`} confirmLabel="Send back" reason="required" consequences={['It becomes a draft again.']} onClose={close} onConfirm={async ({ reason }) => done((await api.post(`/method-versions/${v.id}/return`, { version: v.version, reason })).data)} />}
      {dialog?.kind === 'next' && <ReasonDialog title="Start a new version?" submitLabel="Start" url={`/laboratory-methods/${m.id}/versions`} label="What changes, and why?" text="It starts as a draft with everything from the newest version. The approved one stays in use until the new one is approved." onDone={done} onClose={close} />}
    </div>
  )
}

/** A published document: a reference, not something a laboratory is able to do. */
export function PublishedMethodPage() {
  const { id } = useParams()
  const { readOnly } = useWorkspace()
  const request = useApi(`/analytical-methods/${id}`, {}, id)
  const live = useLaboratoryLive(request.refresh, (m) => m.kind === 'method' && m.laboratory_id === null)
  const [editing, setEditing] = useState(false)
  const { say, notice } = useMessage()
  if ([403, 404].includes(request.error?.status)) return <Missing icon={Ruler} what="Method" to={`${LABS}?tab=methods`} back="All published methods" />
  const m = request.data
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Ruler} title={m ? m.method_code : 'Published method'} desc={<LiveState live={live} />}>
        {m?.can.update && !readOnly && <button type="button" className={BTN_GHOST} onClick={() => setEditing(true)}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button>}
        <Link to={`${LABS}?tab=methods`} className={BTN_GHOST}>All published methods</Link>
      </PageHeader>
      {notice}
      <Loadable request={request}>{() => <div className="space-y-4"><p className="max-w-[80ch] text-[13.5px] text-ink">This is the published document. That it is here does not mean that a laboratory uses it or is accredited for it.</p><Section icon={Ruler} title={m.shared ? 'Published method, the same for everybody' : 'Published method, added by your organization'}><PublishedFacts method={m} /></Section></div>}</Loadable>
      {editing && <PublishedDialog method={m} onClose={() => setEditing(false)} onDone={({ data, message }) => { setEditing(false); request.mutate(() => data); request.refresh(); say(message) }} />}
    </div>
  )
}
