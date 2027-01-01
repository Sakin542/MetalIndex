import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { CalendarClock, CornerDownRight, Download, FileText, Gauge, NotebookPen, Pencil, Printer, QrCode, TriangleAlert } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useLaboratoryLive, useLaboratoryOptions } from '../../hooks/useLaboratory.js'
import { api, apiError } from '../../lib/api.js'
import { filled, fromLocal, toLocal } from '../../lib/custody.js'
import { INSTRUMENT_STATES, labPath, LOG_KINDS, WRITTEN_KINDS } from '../../lib/laboratory.js'
import { fmtDay, fmtTime, labelOf } from '../../lib/research.js'
import { showCode } from '../../lib/tracking.js'
import { BTN, BTN_GHOST, Empty, Field, PageHeader, Table, today } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Pagination, Section } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { Details } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState, Pick } from '../../components/samples/parts.jsx'
import { ActionDialog, Picture, useMessage } from '../../components/custody/parts.jsx'
import InstrumentDialog from '../../components/laboratory/InstrumentDialog.jsx'
import { Files, InstrumentState, LabLink, Missing, NotSet, ReasonDialog, Warning } from '../../components/laboratory/parts.jsx'
import { Due } from './Instruments.jsx'

const MOVE = { available: 'Make available', in_use: 'Take into use', maintenance: 'Start maintenance', out_of_service: 'Take out of service', retired: 'Retire' }
const AFTER = {
  available: ['People can use it again. After a failed calibration a passed one is needed first.'], in_use: ['Others see that somebody works with it.'], maintenance: ['Nobody can choose it for an analysis.'], out_of_service: ['Nobody can choose it for an analysis.'],
  retired: ['This is final. Its history stays.'],
}

/** One entry after the other, easy to read and to write on a phone. Nothing is ever changed: a mistake gets a new entry. */
function Logbook({ instrument: i, request, kind, onKind, onPage, onWrite, say }) {
  const { p, readOnly } = useWorkspace()
  const save = async () => { try { await downloadFromApi(`/instruments/${i.id}/logs/export`, {}, 'logbook.csv') } catch (err) { say(apiError(err).message, false) } }
  const write = i.can.work && !readOnly
  return (
    <Section icon={NotebookPen} title="Logbook" action={<button type="button" className={BTN_GHOST} onClick={save}><Download className="h-4 w-4" aria-hidden="true" /> CSV</button>}>
      <div className="flex flex-col gap-2.5 border-b border-ink/8 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
        <span className="sm:w-48"><Pick label="Kind of entry" all="All entries" value={kind} list={LOG_KINDS} onChange={onKind} /></span>
        {write && <button type="button" className={`${BTN} min-h-11`} onClick={() => onWrite({})}><Pencil className="h-4 w-4" aria-hidden="true" /> Write an entry</button>}
      </div>
      <Loadable request={request} empty={<Empty icon={NotebookPen} title="No entry yet" />}>
        {(rows) => (
          <>
            <ol className="divide-y divide-ink/8" aria-label="Entries">
              {rows.map((e) => (
                <li key={e.id} className="px-4 py-3 text-[13.5px] text-ink sm:px-5">
                  <p className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5"><strong>{e.kind_label}</strong><time dateTime={e.happened_at} className="text-[12.5px] text-ink/70">{fmtTime(e.happened_at, p)}</time></p>
                  {e.to_state && <p className="mt-1 flex flex-wrap items-center gap-2">{e.from_state && <><InstrumentState value={e.from_state} /> to </>}<InstrumentState value={e.to_state} /></p>}
                  {e.text && <p className="mt-1 whitespace-pre-line wrap-anywhere">{e.text}</p>}
                  {e.corrects_id && <p className="mt-1 flex items-center gap-1.5 text-[12.5px] font-semibold text-[#9a4a06]"><CornerDownRight className="h-4 w-4" aria-hidden="true" /> Corrects entry {e.corrects_id}</p>}
                  <p className="mt-1 flex flex-wrap items-center justify-between gap-2 text-[12.5px] text-ink/70"><span>Entry {e.id}, {e.by ?? 'MetalIndex'}</span>{write && <button type="button" className="min-h-9 font-semibold text-leaf-700 underline" aria-label={`Correct entry ${e.id}`} onClick={() => onWrite({ corrects: e })}>Correct</button>}</p>
                </li>
              ))}
            </ol>
            <Pagination meta={request.meta} onPage={onPage} />
          </>
        )}
      </Loadable>
    </Section>
  )
}

function Calibrations({ instrument: i, request, onDone, maxMb }) {
  const { p, readOnly } = useWorkspace()
  return (
    <Loadable request={request}>
      {(c) => (
        <div>
          {c.calibrations.length === 0 ? <Empty icon={CalendarClock} title="No calibration or maintenance recorded" /> : (
            <ul className="divide-y divide-ink/8">
              {c.calibrations.map((x) => (
                <li key={x.id} className="space-y-2 px-4 py-3.5 text-[13px] text-ink sm:px-5">
                  <p className="flex flex-wrap items-center justify-between gap-2"><strong>{x.kind === 'calibration' ? 'Calibration' : 'Maintenance'}, {fmtDay(x.done_on, p)}</strong>{x.result === 'failed' ? <Warning>Failed</Warning> : <span className="text-leaf-700">Passed</span>}</p>
                  <p className="text-ink/80 wrap-anywhere">Done by {x.done_by}. Certificate: {x.certificate_number ?? 'not set'}. Next: {x.next_due_on ? fmtDay(x.next_due_on, p) : 'not set'}.{x.note && ` ${x.note}`}</p>
                  <p className="text-[12.5px] text-ink/70">Written by {x.written_by ?? 'somebody who left'}, {fmtTime(x.written_at, p)}</p>
                  <Files files={x.files} offered={[['calibration', 'Certificate']]} id={x.id} can={i.can.work && !readOnly} empty="No certificate file." onDone={(message) => onDone({ message })} maxMb={maxMb} />
                  {x.to_review && (
                    <div role="note" className="rounded-xl border border-[#c46a14]/50 bg-[#fdf1de] px-4 py-3">
                      <p className="flex items-start gap-2 font-semibold"><TriangleAlert className="mt-px h-4 w-4 shrink-0" aria-hidden="true" /> {x.to_review.length ? `Look again at ${x.to_review.length} ${x.to_review.length === 1 ? 'analysis' : 'analyses'} since the last good calibration. Nothing was changed.` : 'No analysis was made since the last good calibration.'}</p>
                      {x.to_review.length > 0 && <ul className="mt-1.5 list-disc pl-6">{x.to_review.map((u) => <li key={u.id}>{u.sample_code}, container {u.container}: {fmtTime(u.taken_at, p)}, {u.by}</li>)}</ul>}
                    </div>
                  )}
                </li>
              ))}
            </ul>
          )}
          {c.permits.length > 0 && <div className="border-t border-ink/8 p-4 sm:p-5"><h3 className="text-[13px] font-semibold text-ink">Use allowed although the calibration was late</h3><Table heads={['Allowed by', 'Reason', 'Was due on', 'Used']} rows={c.permits.map((x) => [x.id, [`${x.by}, ${fmtTime(x.at, p)}`, <span key="r" className="wrap-anywhere">{x.reason}</span>, x.was_due_on && fmtDay(x.was_due_on, p), x.used_at ? `${x.used_by}, ${fmtTime(x.used_at, p)}` : 'Not yet']])} /></div>}
        </div>
      )}
    </Loadable>
  )
}

function CalibrationFields({ form, instrument: i }) {
  const { errors, bind, values } = form
  const interval = values.kind === 'calibration' ? i.calibration_interval_days : i.maintenance_interval_days
  return (
    <>
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Type" required error={errors.kind}><select {...bind('kind')}><option value="calibration">Calibration</option><option value="maintenance">Maintenance</option></select></Field>
        <Field label="Result" required error={errors.result}><select {...bind('result')}><option value="">Choose</option><option value="passed">Passed</option><option value="failed">Failed</option></select></Field>
        <Field label="Date" required error={errors.done_on}><input type="date" {...bind('done_on')} /></Field><Field label="Done by" required error={errors.done_by} hint="A person or a company."><input maxLength={150} {...bind('done_by')} /></Field>
        <Field label="Certificate number" error={errors.certificate_number}><input maxLength={100} {...bind('certificate_number')} /></Field>
        <Field label="Next on" error={errors.next_due_on} hint={interval ? `Empty: ${interval} days after the date, the interval of this instrument.` : 'Interval not set. Empty: no next date.'}><input type="date" {...bind('next_due_on')} /></Field>
      </div>
      {values.kind === 'calibration' && values.result === 'failed' && <p role="status" className="rounded-xl bg-red-50 px-4 py-3 text-[13px] text-ink">The instrument goes out of service. MetalIndex lists the analyses since the last good calibration, and changes none of them.</p>}
      <Field label="Note" error={errors.note}><textarea rows={2} maxLength={1000} {...bind('note')} /></Field>
    </>
  )
}

export default function InstrumentPage() {
  const { id } = useParams()
  const { p, readOnly } = useWorkspace()
  const request = useApi(`/instruments/${id}`, {}, id)
  const i = request.data
  const inside = i?.can.inside
  const [kind, setKind] = useState('')
  const [page, setPage] = useState(1)
  const logs = useApi(inside ? `/instruments/${id}/logs` : null, { kind, page }, id)
  const calibrations = useApi(inside ? `/instruments/${id}/calibrations` : null, {}, id)
  const refresh = () => { request.refresh(); logs.refresh(); calibrations.refresh() }
  const live = useLaboratoryLive(refresh, (m) => (m.kind === 'instrument' && String(m.id) === id) || ['member', 'laboratory'].includes(m.kind))
  const options = useLaboratoryOptions().data
  const { say, notice } = useMessage()
  const [dialog, setDialog] = useState(null)
  const close = () => setDialog(null)
  const done = ({ message }) => { close(); say(message); refresh() }
  if ([403, 404].includes(request.error?.status)) return <Missing icon={Gauge} what="Instrument" />
  const work = i?.can.work && !readOnly
  const warn = options?.settings.laboratory_warning_days ?? 30
  const print = () => { document.body.classList.add('print-label'); window.print(); document.body.classList.remove('print-label') } // only the label: see index.css
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Gauge} title={i?.name ?? 'Instrument'} desc={<LiveState live={live} />}>
        {i?.can.manage && !readOnly && i.state !== 'retired' && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'edit' })}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button>}
        {i && <Link to={labPath(i.laboratory.id, 'instruments')} className={BTN_GHOST}>All instruments of the laboratory</Link>}
      </PageHeader>
      {notice}
      <Loadable request={request}>
        {() => (
          <div className="space-y-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center print:hidden">
              <span role="status"><InstrumentState value={i.state} /></span>
              {work && i.next.filter((to) => to !== 'retired' || i.can.manage).map((to) => <button key={to} type="button" className={`${BTN_GHOST} min-h-11 sm:min-h-0`} onClick={() => setDialog({ kind: 'state', to })}>{MOVE[to]}</button>)}
              {work && i.state !== 'retired' && <button type="button" className={`${BTN_GHOST} min-h-11 sm:min-h-0`} onClick={() => setDialog({ kind: 'calibrate' })}><CalendarClock className="h-4 w-4" aria-hidden="true" /> Record calibration</button>}
            </div>
            {i.late && (
              <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-xl border-2 border-[#c46a14] bg-white px-4 py-3 print:hidden">
                <Warning>{i.permit ? `The calibration is late. ${i.permit.by} allowed one use: ${i.permit.reason}` : `The calibration is late since ${fmtDay(i.next_calibration_date, p)}. The instrument cannot be chosen for new work.`}</Warning>
                {i.can.manage && !readOnly && !i.permit && i.last_calibration_result !== 'failed' && ['available', 'in_use'].includes(i.state) && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'permit' })}>Allow one use</button>}
              </div>
            )}
            {i.last_calibration_result === 'failed' && <p role="alert" className="rounded-xl border-2 border-red-400 bg-white px-4 py-3 print:hidden"><Warning>The last calibration failed. A passed one is needed before the instrument is available again.</Warning></p>}
            <div className="grid gap-5 xl:grid-cols-2">
              <Section icon={Gauge} title="Instrument">
                <div className="px-4 pb-3 sm:px-5">
                  <Details className="sm:grid-cols-1!" rows={[
                    ['Laboratory', <LabLink key="l" laboratory={i.laboratory} tab="instruments" />], ['Type', i.instrument_type], ['Manufacturer', i.manufacturer ?? <NotSet key="m" />], ['Model', i.model ?? <NotSet key="o" />], ['Serial number', i.serial_number ?? `None. ${i.no_serial_reason ?? ''}`], ['Internal number', i.instrument_code], ['Room', i.room ?? <NotSet key="r" />],
                    ['Installed on', i.installed_on ? fmtDay(i.installed_on, p) : <NotSet key="d" />], ['Responsible', i.responsible?.name ?? <NotSet key="p" />], ['Last calibration', i.calibration_date ? fmtDay(i.calibration_date, p) : <NotSet key="c">None recorded</NotSet>], ['Next calibration', <Due key="n" on={i.next_calibration_date} late={i.late} interval={i.calibration_interval_days} today={i.today} warn={warn} />],
                    ['Calibrate every', i.calibration_interval_days ? `${i.calibration_interval_days} days` : <NotSet key="i">Interval not set</NotSet>], ['Next maintenance', <Due key="x" on={i.next_maintenance_date} late={i.maintenance_late} interval={i.maintenance_interval_days} today={i.today} warn={warn} />], ['Notes', i.remarks],
                  ]} />
                </div>
              </Section>
              <div className="space-y-5">
                <Section icon={FileText} title="Manuals and photos"><div className="p-4 sm:p-5">{inside ? <Files files={i.files} offered={[['manual', 'Manual'], ['photo', 'Photo', '.jpg,.jpeg,.png']]} id={i.id} can={i.can.manage && !readOnly} onDone={(message) => done({ message })} maxMb={options?.max_file_mb} /> : <p className="text-[13px] text-ink/70">Only the people of the laboratory see them.</p>}</div></Section>
                {i.code && (
                  <Section icon={QrCode} title="Label">
                    <div className="flex flex-wrap items-center gap-4 p-4 sm:p-5">
                      <div className="instrument-label flex items-center gap-3 rounded-lg border border-ink/20 bg-white p-2.5"><Picture key={i.code} url={`/instruments/${i.id}/label?code=${i.code}`} alt={`QR code of ${i.name}`} className="h-24 w-24" /><span className="text-[13px] text-ink"><strong className="block wrap-anywhere">{i.name}</strong>{i.instrument_code}<span className="block font-mono text-[12px]">{showCode(i.code)}</span></span></div>
                      <span className="btn-row print:hidden"><button type="button" className={BTN_GHOST} onClick={print}><Printer className="h-4 w-4" aria-hidden="true" /> Print</button>{i.can.manage && !readOnly && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'code' })}>New code</button>}</span>
                      <p className="basis-full text-[12.5px] text-ink/70 print:hidden">Scan it on the page Scan. The code only finds the instrument: who may see it is checked again each time.</p>
                    </div>
                  </Section>
                )}
              </div>
            </div>
            {inside && <Logbook instrument={i} request={logs} kind={kind} onKind={(next) => { setKind(next); setPage(1) }} onPage={setPage} onWrite={(row) => setDialog({ kind: 'log', ...row })} say={say} />}
            {inside && <Section icon={CalendarClock} title="Calibration and maintenance"><Calibrations instrument={i} request={calibrations} onDone={done} maxMb={options?.max_file_mb} /></Section>}
            <p className="text-[12.5px] text-ink/70">The state is what people record here. MetalIndex is not connected to the instrument.</p>
          </div>
        )}
      </Loadable>
      {dialog?.kind === 'edit' && <InstrumentDialog laboratoryId={i.laboratory.id} instrument={i} onDone={done} onClose={close} />}
      {dialog?.kind === 'state' && <ConfirmDialog title={`${MOVE[dialog.to]}: ${i.name}?`} confirmLabel={MOVE[dialog.to]} danger={['out_of_service', 'retired'].includes(dialog.to)} consequences={[`${labelOf(INSTRUMENT_STATES, i.state)} now.`, ...AFTER[dialog.to]]} reason="required" onClose={close} onConfirm={async ({ reason }) => done((await api.put(`/instruments/${i.id}/state`, { state: dialog.to, reason, version: i.version })).data)} />}
      {dialog?.kind === 'permit' && <ReasonDialog title={`Allow one use of ${i.name}?`} submitLabel="Allow once" url={`/instruments/${i.id}/permits`} text="The next analysis can use it although its calibration is late. Your name and reason stay visible, also in the record of that analysis." onDone={done} onClose={close} />}
      {dialog?.kind === 'code' && <ReasonDialog title="Make a new code?" submitLabel="Make a new code" url={`/instruments/${i.id}/code`} text="The label that is on the instrument now stops being valid. Print the new one." onDone={done} onClose={close} />}
      {dialog?.kind === 'calibrate' && <ActionDialog wide title={`Calibration or maintenance of ${i.name}`} submitLabel="Save" url={`/instruments/${i.id}/calibrations`} initial={{ kind: 'calibration', result: '', done_on: today(), done_by: '', certificate_number: '', next_due_on: '', note: '' }} body={filled} onDone={done} onClose={close}>{(form) => <CalibrationFields form={form} instrument={i} />}</ActionDialog>}
      {dialog?.kind === 'log' && (
        <ActionDialog title={dialog.corrects ? `Correct entry ${dialog.corrects.id}` : 'Write an entry'} submitLabel="Write" url={`/instruments/${i.id}/logs`} initial={{ kind: 'use', text: '', happened_at: toLocal(new Date().toISOString()) }} onDone={done} onClose={close}
          body={(v) => ({ text: v.text, ...(dialog.corrects ? { corrects_id: dialog.corrects.id } : { kind: v.kind, happened_at: fromLocal(v.happened_at) }) })}>
          {(form) => (
            <>
              {dialog.corrects ? <p className="rounded-xl bg-mint/70 px-4 py-3 text-[13px] text-ink wrap-anywhere">The entry stays as it is: “{dialog.corrects.text || dialog.corrects.kind_label}”. Your correction is a new entry that points to it.</p> : (
                <div className="grid gap-3.5 sm:grid-cols-2"><Field label="Kind" required error={form.errors.kind}><select {...form.bind('kind')}><Options list={WRITTEN_KINDS} /></select></Field><Field label="When" error={form.errors.happened_at}><input type="datetime-local" {...form.bind('happened_at')} /></Field></div>
              )}
              <Field label="What happened?" required error={form.errors.text} hint="An entry cannot be changed later."><textarea rows={4} maxLength={2000} {...form.bind('text')} /></Field>
            </>
          )}
        </ActionDialog>
      )}
    </div>
  )
}
