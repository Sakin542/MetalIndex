import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { CheckCheck, CircleHelp, Download, FileText, FlaskConical, History, ListChecks, Loader2, MessageSquare, Pencil, Play, Send, TriangleAlert, Upload, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useLaboratoryLive, useLaboratoryOptions } from '../../hooks/useLaboratory.js'
import { api, apiError } from '../../lib/api.js'
import { ANSWERS, labPath, LABS, methodPath, reportPath } from '../../lib/laboratory.js'
import { fmtDay, fmtSize, fmtTime, labelOf, SAMPLE_TYPES } from '../../lib/research.js'
import { SAMPLES_HOME } from '../../lib/samples.js'
import { BTN, BTN_DANGER, BTN_GHOST, Empty, Field, INPUT, PageHeader, Table } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { ActionDialog, Check, useMessage } from '../../components/custody/parts.jsx'
import { Details } from '../../components/research/fields.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState } from '../../components/samples/parts.jsx'
import { useMetalNames } from '../../components/metals/select.jsx'
import ReportDialog from '../../components/laboratory/ReportDialog.jsx'
import { LabLink, Missing, NotSet, ReasonDialog, ReportState, ScopeMark, StateHistory, VersionState } from '../../components/laboratory/parts.jsx'

/** The file of the laboratory, as it was uploaded. It is loaded only when a person asks for it, because every opening is written down. */
function Pdf({ report: r, upload, onDone, maxMb }) {
  const { p } = useWorkspace()
  const [url, setUrl] = useState(null)
  const [busy, setBusy] = useState('')
  const [failure, setFailure] = useState('')
  const sha = r.file?.sha256
  useEffect(() => () => url && URL.revokeObjectURL(url), [url])
  useEffect(() => setUrl(null), [sha]) // another file now
  const run = async (kind, work) => { setBusy(kind); setFailure(''); try { await work() } catch (err) { const { message, errors } = apiError(err); setFailure(errors.file ?? message) } setBusy('') }
  const show = () => run('show', async () => {
    try {
      const { data } = await api.get(`/laboratory-reports/${r.id}/file`, { responseType: 'blob', timeout: 180000 })
      setUrl(URL.createObjectURL(new Blob([data], { type: 'application/pdf' })))
    } catch (err) {
      const text = err.response?.data instanceof Blob ? await err.response.data.text() : null
      try { if (text) err.response.data = JSON.parse(text) } catch { /* not from the API */ }
      throw err
    }
  })
  const send = (file) => file && run('send', async () => {
    const body = new FormData()
    body.append('file', file)
    onDone((await api.post(`/laboratory-reports/${r.id}/file`, body, { timeout: 180000 })).data)
  })
  return (
    <Section icon={FileText} title="The report">
      <div className="space-y-3 p-4 text-[13px] text-ink sm:p-5">
        {r.file ? (
          <>
            <p className="wrap-anywhere"><strong>{r.file.name}</strong>, {fmtSize(r.file.size)}. {r.file.scan_state === 'clean' ? 'No virus found.' : 'Not scanned for viruses.'}<span className="block text-[12.5px] text-ink/75">Uploaded by {r.file.uploaded_by ?? 'somebody who left'}, {fmtTime(r.file.uploaded_at, p)}. Fingerprint (SHA-256): <span className="font-mono text-[11.5px]">{sha}</span></span></p>
            <div className="btn-row">
              {url ? <button type="button" className={BTN_GHOST} onClick={() => setUrl(null)}><X className="h-4 w-4" aria-hidden="true" /> Close the PDF</button> : <button type="button" className={BTN_GHOST} disabled={!!busy} onClick={show}>{busy === 'show' ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <FileText className="h-4 w-4" aria-hidden="true" />} Show the PDF</button>}
              <button type="button" className={BTN_GHOST} disabled={!!busy} onClick={() => run('save', () => downloadFromApi(`/laboratory-reports/${r.id}/file`, {}, r.file.name))}><Download className="h-4 w-4" aria-hidden="true" /> Download</button>
            </div>
          </>
        ) : <p className="text-ink/75">No PDF yet.</p>}
        {upload && <label className={`${BTN_GHOST} cursor-pointer focus-within:ring-2 focus-within:ring-leaf-600`}>{busy === 'send' ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Upload className="h-4 w-4" aria-hidden="true" />} {busy === 'send' ? 'Sending…' : r.file ? 'Choose another PDF' : 'Add the PDF'}<input type="file" accept=".pdf,application/pdf" className="sr-only" disabled={!!busy} onChange={(e) => { send(e.target.files[0]); e.target.value = '' }} /></label>}
        {upload && maxMb && <p className="text-[12px] text-ink/70">PDF, {maxMb} MB at most. It is kept exactly as it is.</p>}
        <Notice>{failure}</Notice>
        {url && <iframe src={url} title={`Report ${r.number}`} className="h-[75vh] w-full rounded-lg border border-ink/15" />}
        <p className="text-[12.5px] text-ink/70">MetalIndex does not read values from the PDF.</p>
      </div>
    </Section>
  )
}

/** One line of the completeness check. What is being typed stays when another line changes. */
function CheckRow({ row, can, save }) {
  const { p } = useWorkspace()
  const [note, setNote] = useState(null)
  const [busy, setBusy] = useState(false)
  const put = async (answer, text) => { setBusy(true); if (await save({ item: row.item, answer, note: text || null })) setNote(null); setBusy(false) }
  const text = note ?? row.note ?? ''
  return (
    <li className="px-4 py-3 text-[13px] text-ink sm:px-5">
      <div className="grid gap-2 sm:grid-cols-[1fr_10rem] sm:items-center">
        <span>{row.label}{row.answer && <span className="block text-[12px] text-ink/70">{row.by ?? 'Somebody who left'}, {fmtTime(row.at, p)}{!can && row.note && `: ${row.note}`}</span>}</span>
        {can ? <select className={INPUT} aria-label={row.label} value={row.answer ?? ''} disabled={busy} onChange={(e) => put(e.target.value, text)}>{!row.answer && <option value="">Not looked at</option>}<Options list={ANSWERS} /></select> : <strong className={row.answer === 'missing' ? 'text-red-700' : ''}>{row.answer ? labelOf(ANSWERS, row.answer) : 'Not looked at'}</strong>}
      </div>
      {can && row.answer && <input className={`${INPUT} mt-2`} maxLength={500} aria-label={`Note: ${row.label}`} placeholder="Note" value={text} onChange={(e) => setNote(e.target.value)} onBlur={() => note !== null && note !== (row.note ?? '') && put(row.answer, note)} />}
    </li>
  )
}

export default function ReportPage() {
  const { id } = useParams()
  const { p, readOnly } = useWorkspace()
  const navigate = useNavigate()
  const names = useMetalNames()
  const request = useApi(`/laboratory-reports/${id}`, {}, id)
  const live = useLaboratoryLive(request.refresh, (m) => (m.kind === 'report' ? String(m.id) === id : ['member', 'laboratory'].includes(m.kind)))
  const maxMb = useLaboratoryOptions().data?.max_file_mb
  const { say, notice } = useMessage()
  const [dialog, setDialog] = useState(null)
  const close = () => setDialog(null)
  if ([403, 404].includes(request.error?.status)) return <Missing icon={FileText} what="Report" to={`${LABS}?tab=reports`} back="All reports" />

  const r = request.data
  const done = ({ message, data }) => { close(); if (data?.id === r?.id) request.mutate(() => data); request.refresh(); say(message) }
  const can = readOnly || !r ? {} : r.can
  const act = (path, extra = {}) => async () => done((await api.post(`/laboratory-reports/${id}/${path}`, { version: r.version, ...extra })).data)
  const button = (kind, Icon, label, look = BTN_GHOST) => <button type="button" className={look} onClick={() => setDialog(kind)}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</button>
  const saveCheck = async (v) => { try { const { data } = await api.put(`/laboratory-reports/${id}/checks`, v); request.mutate(() => data.data); return true } catch (err) { say(apiError(err).message, false); request.refresh(); return false } }
  const day = (value) => (value ? fmtDay(value, p) : <NotSet />)
  const missing = r?.checks.filter((c) => c.answer === 'missing').length
  const left = r?.checks.filter((c) => !c.answer).length
  const questions = r ? r.findings.length + missing : 0
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FileText} title={r ? `Report ${r.number}` : 'Report'} desc={<span className="flex flex-wrap items-center gap-3">{r && <ReportState value={r.state} />}<LiveState live={live} /></span>}>
        {r && <Link to={labPath(r.laboratory.id, 'reports')} className={BTN_GHOST}>All reports of the laboratory</Link>}
      </PageHeader>
      {notice}
      <Loadable request={request}>
        {() => (
          <div className="space-y-5">
            {r.replaced_by && r.state === 'replaced' && <div role="alert" className="flex items-start gap-3 rounded-xl border-2 border-red-700 bg-white px-4 py-3 text-[14px] text-ink"><TriangleAlert className="mt-0.5 h-5 w-5 shrink-0 text-red-700" aria-hidden="true" /><p><strong>Replaced.</strong> Use the report <Link to={reportPath(r.replaced_by.id)} className={LINK}>{r.replaced_by.number}</Link>. {r.reason}</p></div>}
            {r.replaces && <p className="text-[13.5px] text-ink">This corrects the report <Link to={reportPath(r.replaces.id)} className={LINK}>{r.replaces.number}</Link>{r.reason && `: ${r.reason}`}. Both stay available.</p>}
            {r.state === 'withdrawn' && r.reason && <p role="status" className="rounded-xl border border-ink/15 bg-white px-4 py-3 text-[13.5px] text-ink wrap-anywhere">Withdrawn: {r.reason}</p>}
            {Object.values(can).some((x) => x === true) && (
              <div className="btn-row">
                {can.update && button('edit', Pencil, 'Edit')}{can.submit && button('submit', Send, 'Give in', BTN)}{can.review && button('review', Play, 'Start the review', BTN)}
                {can.accept && button('accept', CheckCheck, 'Accept', BTN)}{can.question && button('question', CircleHelp, 'Ask a question')}{can.answer && button('answer', MessageSquare, 'Answer')}
                {can.replace && button('replace', FileText, 'Add a correction')}{can.withdraw && button('withdraw', X, 'Withdraw', BTN_DANGER)}
              </div>
            )}
            {can.own && ['received', 'in_review'].includes(r.state) && <p className="text-[13px] text-ink/75">You uploaded this report, so another person has to accept it.</p>}
            <div className="grid items-start gap-5 xl:grid-cols-2">
              <div className="space-y-5">
                <Pdf report={r} upload={can.update} maxMb={maxMb} onDone={done} />
                <Section icon={FlaskConical} title="What the report is about">
                  <div className="px-4 pb-3 sm:px-5">
                    <Details rows={[
                      ['Laboratory', <LabLink key="l" laboratory={r.laboratory} />], ['Customer', r.customer ?? <NotSet key="c" />], ['Project', r.project ? <Link key="p" to={`/dashboard/projects/${r.project.id}`} className={LINK}>{r.project.name}</Link> : r.has_project ? 'A project that is not open to you' : <NotSet key="p" />],
                      ['Received on', day(r.received_on)], ['Analysed from', day(r.analysed_from)], ['Analysed until', day(r.analysed_until)], ['Issued on', day(r.issued_on)], ['Authorized by', r.authorized_by ?? <NotSet key="a" />], ['Metals', names(r.metal_ids) || <NotSet key="m" />, true],
                      ['Methods', r.methods.length ? <ul key="v" className="space-y-1">{r.methods.map((m) => <li key={m.id} className="flex flex-wrap items-center gap-2"><Link to={methodPath(m.method_id)} className={LINK}>{m.code}</Link> version {m.number} <VersionState value={m.state} /></li>)}</ul> : <NotSet key="v" />, true], ['Work done by others', r.subcontracted ?? <NotSet key="s" />, true], ['Statement on accreditation', r.accreditation_statement ?? <NotSet key="t" />, true],
                      r.decided_by && ['Decided by', `${r.decided_by}, ${fmtTime(r.decided_at, p)}`],
                    ].filter(Boolean)} />
                  </div>
                  {r.items.length > 0 && <div className="border-t border-ink/8"><Table free heads={['Sample', 'Type', 'Transfer']} rows={r.items.map((i) => [i.id, [<span key="s"><Link to={`${SAMPLES_HOME}/${i.sample_id}`} className={LINK}>{i.sample_code}</Link><span className="block text-[12px] text-ink/70">Container {i.container}</span></span>, labelOf(SAMPLE_TYPES, i.sample_type), i.transfer ?? <NotSet key="t">Not sent here</NotSet>]])} /></div>}
                </Section>
                {r.accreditation?.length > 0 && (
                  <Section icon={ListChecks} title="Accreditation on the days of the analysis">
                    <p className="px-4 pt-3 text-[12.5px] text-ink/75 sm:px-5">As MetalIndex knew it when the report was given in. It does not change later.</p>
                    <Table free heads={['Metal', 'Sample type', 'Method', 'Accreditation']} rows={r.accreditation.map((a) => [`${a.heavy_metal_id}-${a.sample_type}-${a.method_version_id}`, [names([a.heavy_metal_id]), labelOf(SAMPLE_TYPES, a.sample_type), a.method, <ScopeMark key="s" value={a} />]])} />
                  </Section>
                )}
              </div>
              <div className="space-y-5">
                {r.state !== 'draft' && (
                  <Section icon={CircleHelp} title={`Compared with the records (${r.findings.length})`}>
                    {r.findings.length === 0 ? <Empty icon={CheckCheck} title="Nothing to ask">The samples, dates, holding times and methods fit the records of the custody.</Empty> : (
                      <><p className="px-4 pt-3 text-[12.5px] text-ink/75 sm:px-5">Questions for a person. None of them rejects the report.</p><ul className="divide-y divide-ink/8">{r.findings.map((f) => <li key={`${f.kind}-${f.text}`} className="flex items-start gap-2 px-4 py-3 text-[13px] text-ink sm:px-5"><CircleHelp className="mt-px h-4 w-4 shrink-0 text-[#9a4a06]" aria-hidden="true" /><span className="wrap-anywhere">{f.text}{f.sample_id && <> <Link to={`${SAMPLES_HOME}/${f.sample_id}?tab=custody`} className={LINK}>Open the sample</Link></>}</span></li>)}</ul></>
                    )}
                  </Section>
                )}
                {r.state !== 'draft' && (
                  <Section icon={ListChecks} title="Completeness check">
                    <p className="px-4 pt-3 text-[12.5px] text-ink/75 sm:px-5">{left ? `${left} of ${r.checks.length} not looked at yet. ` : ''}What a laboratory report usually contains. It says nothing about conformity with a standard.{r.can.accept || r.state !== 'received' ? '' : ' It starts with the review.'}</p>
                    <ul className="mt-1 divide-y divide-ink/8">{r.checks.map((c) => <CheckRow key={c.item} row={c} can={can.check} save={saveCheck} />)}</ul>
                  </Section>
                )}
                {(r.messages.length > 0 || can.question || can.answer) && (
                  <Section icon={MessageSquare} title={`Questions and answers (${r.messages.length})`}>
                    {r.messages.length === 0 ? <Empty icon={MessageSquare} title="No question yet" /> : <ul className="divide-y divide-ink/8" aria-live="polite">{r.messages.map((m) => <li key={m.id} className="px-4 py-3 text-[13.5px] text-ink sm:px-5"><p className="text-[12.5px] text-ink/75"><strong className="text-ink">{m.kind === 'question' ? 'Question' : 'Answer'}</strong> by {m.by ?? 'somebody who left'}, {fmtTime(m.at, p)}</p><p className="mt-0.5 whitespace-pre-wrap wrap-anywhere">{m.text}</p></li>)}</ul>}
                  </Section>
                )}
              </div>
            </div>
            <Section icon={History} title="History"><StateHistory rows={r.history} icon={History} /></Section>
          </div>
        )}
      </Loadable>
      {dialog === 'edit' && <ReportDialog laboratoryId={r.laboratory.id} report={r} onDone={done} onClose={close} />}
      {dialog === 'submit' && <ConfirmDialog title={`Give in ${r.number}?`} confirmLabel="Give in" consequences={['The fields and the PDF cannot be changed any more. A mistake needs a correction with its own number.', ...(r.replaces ? [`${r.replaces.number} is marked as replaced.`] : []), 'Whoever reviews it gets a message.']} onClose={close} onConfirm={act('submit')} />}
      {dialog === 'review' && <ConfirmDialog title={`Start the review of ${r.number}?`} confirmLabel="Start" consequences={['You or another reviewer go through the completeness check and the questions.']} onClose={close} onConfirm={act('review')} />}
      {dialog === 'accept' && <ActionDialog title={`Accept ${r.number}?`} submitLabel="Accept" url={`/laboratory-reports/${id}/accept`} initial={{ confirmed: false }} body={(v) => ({ ...v, version: r.version })} onDone={done} onClose={close}>{(form) => <><p className="text-[13px] text-ink">You accept the document. Its numbers do not become approved results in MetalIndex.</p>{questions > 0 && <Check form={form} name="confirmed">I looked at the {questions} open {questions === 1 ? 'question or missing content' : 'questions and missing contents'}, and accept it anyway.</Check>}</>}</ActionDialog>}
      {dialog === 'question' && <ReasonDialog title={`Ask about ${r.number}`} submitLabel="Ask" url={`/laboratory-reports/${id}/question`} name="text" label="Question" rows={4} max={2000} text="The report is “Questioned” until the review goes on. The laboratory gets a message." onDone={done} onClose={close} />}
      {dialog === 'answer' && <ReasonDialog title={`Answer about ${r.number}`} submitLabel="Answer" url={`/laboratory-reports/${id}/answer`} name="text" label="Answer" rows={4} max={2000} onDone={done} onClose={close} />}
      {dialog === 'withdraw' && <ConfirmDialog title={`Withdraw ${r.number}?`} danger confirmLabel="Withdraw" reason="required" consequences={['It stays available and is marked as withdrawn. This is final.']} onClose={close} onConfirm={({ reason }) => act('withdraw', { reason })()} />}
      {dialog === 'replace' && (
        <ActionDialog title={`Correction of ${r.number}`} submitLabel="Make the draft" url={`/laboratory-reports/${id}/replace`} initial={{ number: '', reason: '' }} onDone={({ data }) => { close(); navigate(reportPath(data.id)) }} onClose={close}>
          {({ errors, bind }) => <><p className="text-[13px] text-ink">The correction is a report of its own. This one is marked as replaced when the correction is given in.</p><Field label="Number of the new report" required error={errors.number}><input maxLength={100} {...bind('number')} /></Field><Field label="What is corrected, and why?" required error={errors.reason}><textarea rows={3} maxLength={500} {...bind('reason')} /></Field></>}
        </ActionDialog>
      )}
    </div>
  )
}
