import { useState } from 'react'
import { Link } from 'react-router-dom'
import { BadgeCheck, Eye, Pencil, Plus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useLaboratoryLive, useLaboratoryOptions } from '../../hooks/useLaboratory.js'
import { api, apiError } from '../../lib/api.js'
import { filled } from '../../lib/custody.js'
import { CHECK_RESULTS, dueText, LABS, OFFERED_TYPES } from '../../lib/laboratory.js'
import { countryOf } from '../../lib/metals.js'
import { fmtDay, fmtTime, labelOf, SAMPLE_TYPES } from '../../lib/research.js'
import { BTN, BTN_GHOST, Empty, Field, INPUT, PANEL, Table, today } from '../../components/dashboard/ui.jsx'
import { Loadable, Section } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import { Details } from '../../components/research/fields.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { ActionDialog, useMessage } from '../../components/custody/parts.jsx'
import { MetalSelect } from '../../components/metals/select.jsx'
import { AccreditationMark, EditDialog, External, Files, NotSet, Warning } from '../../components/laboratory/parts.jsx'

const KEYS = ['standard', 'certificate_number', 'issued_on', 'expires_on', 'public_url', 'marks', 'note']
const LABELS = { accreditation_body_id: 'Accreditation body', standard: 'Standard', certificate_number: 'Certificate number', issued_on: 'Issued on', expires_on: 'Expires on', public_url: 'Official page', marks: 'Marks on the certificate', note: 'Note' }
const formOf = (a = {}) => ({ accreditation_body_id: a.body?.id ? String(a.body.id) : '', ...Object.fromEntries(KEYS.map((key) => [key, a[key] ?? ''])) })

function CertificateFields({ form, bodies }) {
  const { errors, bind } = form
  return (
    <>
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Accreditation body" required error={errors.accreditation_body_id} hint={bodies.length ? undefined : 'None stored yet. Add it first on the page Laboratories, under Accreditation bodies.'}><select {...bind('accreditation_body_id')}><option value="">Choose</option><Options list={bodies.map((b) => [b.id, b.short_name ? `${b.name} (${b.short_name})` : b.name])} /></select></Field>
        <Field label="Standard" required error={errors.standard} hint="As on the certificate, for example ISO/IEC 17025:2017."><input maxLength={100} {...bind('standard')} /></Field>
        <Field label="Certificate number" required error={errors.certificate_number}><input maxLength={100} {...bind('certificate_number')} /></Field><Field label="Marks on the certificate" error={errors.marks} hint="In words, for example ILAC MRA. An older mark is no mistake."><input maxLength={255} {...bind('marks')} /></Field>
        <Field label="Issued on" error={errors.issued_on}><input type="date" {...bind('issued_on')} /></Field><Field label="Expires on" error={errors.expires_on} hint="It is still valid on this day."><input type="date" {...bind('expires_on')} /></Field>
      </div>
      <Field label="Link to the official page of the body" error={errors.public_url}><input type="url" maxLength={500} {...bind('public_url')} /></Field>
      <Field label="Note" error={errors.note}><textarea rows={2} maxLength={1000} {...bind('note')} /></Field>
    </>
  )
}

function LineFields({ form, methods }) {
  const { errors, bind, values, set } = form
  const published = useApi('/analytical-methods', { per_page: 100 }, 'published', { live: false }).data ?? []
  return (
    <>
      <p className="text-[13px] text-ink/75">Enter the line exactly as the official scope document has it.</p>
      <div className="grid gap-3.5 sm:grid-cols-2">
        <MetalSelect label="Metal or form" required value={values.heavy_metal_id} onChange={(id) => set('heavy_metal_id', id)} error={errors.heavy_metal_id} />
        <Field label="Sample type" required error={errors.sample_type}><select {...bind('sample_type')}><option value="">Choose</option><Options list={OFFERED_TYPES} /></select></Field>
        <Field label="Method" required error={errors.method ?? errors.analytical_method_id ?? errors.laboratory_method_id} className="sm:col-span-2" hint="The published method, or an in-house method of this laboratory.">
          <select value={values.method} onChange={(e) => set('method', e.target.value)} className={INPUT}><option value="">Choose</option><optgroup label="Published methods"><Options list={published.map((m) => [`p${m.id}`, `${m.method_code}, ${m.name}`])} /></optgroup><optgroup label="Methods of the laboratory"><Options list={methods.map((m) => [`l${m.id}`, `${m.code}, ${m.name}`])} /></optgroup></select>
        </Field>
        <Field label="Range" error={errors.range}><input maxLength={255} {...bind('range')} /></Field><Field label="Location" error={errors.location} hint="If the document names one."><input maxLength={255} {...bind('location')} /></Field>
        <Field label="In the scope from" error={errors.from_on}><input type="date" {...bind('from_on')} /></Field><Field label="Until" error={errors.until_on}><input type="date" {...bind('until_on')} /></Field>
      </div>
      <Field label="Wording of the document" error={errors.wording}><textarea rows={2} maxLength={1000} {...bind('wording')} /></Field>
    </>
  )
}
const lineBody = ({ method, ...v }) => ({ ...filled(v), analytical_method_id: method.startsWith('p') ? Number(method.slice(1)) : null, laboratory_method_id: method.startsWith('l') ? Number(method.slice(1)) : null })

/** What a person saw on the official page. MetalIndex never looks there by itself. */
function CheckDialog({ certificate: a, onDone, onClose }) {
  const body = ({ file: _file, ...v }) => filled(v)
  const [file, setFile] = useState(null)
  const done = async (answer) => {
    if (!file) return onDone(answer)
    const form = new FormData()
    Object.entries({ purpose: 'check', id: answer.data.check_id, file }).forEach(([key, value]) => form.append(key, value))
    try { await api.post('/laboratory-files', form, { timeout: 180000 }) } catch (err) { return onDone({ message: `The check is saved, but the file is not: ${apiError(err).message} Add it in the list of checks.`, failed: true }) }
    return onDone(answer)
  }
  return (
    <ActionDialog title={`Check ${a.certificate_number}`} submitLabel="Save check" url={`/accreditations/${a.id}/checks`} initial={{ checked_on: today(), result: '', effective_on: '', url: a.public_url ?? '', note: '' }} body={body} onDone={done} onClose={onClose}>
      {({ errors, bind, values }) => (
        <>
          <p className="text-[13px] text-ink">Open the official page of {a.body.name} yourself and write down what it says.{a.public_url && <> <External href={a.public_url}>Open the page</External></>}</p>
          <div className="grid gap-3.5 sm:grid-cols-2">
            <Field label="Checked on" required error={errors.checked_on}><input type="date" {...bind('checked_on')} /></Field><Field label="What the page says" required error={errors.result}><select {...bind('result')}><option value="">Choose</option><Options list={CHECK_RESULTS} /></select></Field>
            {['suspended', 'withdrawn'].includes(values.result) && <Field label="Since when?" error={errors.effective_on} hint="Empty: since the day of this check."><input type="date" {...bind('effective_on')} /></Field>}
          </div>
          <Field label="Link that you opened" required error={errors.url}><input type="url" maxLength={500} {...bind('url')} /></Field>
          <Field label="Screenshot or document" hint="PDF, JPG or PNG."><input type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => setFile(e.target.files[0] ?? null)} className={INPUT} /></Field>
          <Field label="Note" error={errors.note}><textarea rows={2} maxLength={1000} {...bind('note')} /></Field>
        </>
      )}
    </ActionDialog>
  )
}

function Certificate({ a, day, change, review, onOpen, onDone, maxMb }) {
  const { p } = useWorkspace()
  const newest = a.checks[0]
  return (
    <Section icon={BadgeCheck} title={`${a.body.short_name ?? a.body.name}, ${a.certificate_number}`} action={<AccreditationMark value={a.state} />}>
      {(change || review) && (
        <div className="btn-row border-b border-ink/8 px-4 py-3 sm:px-5">
          {review && <button type="button" className={BTN_GHOST} onClick={() => onOpen({ kind: 'check', a })}><Eye className="h-4 w-4" aria-hidden="true" /> Record a check</button>}
          {change && <><button type="button" className={BTN_GHOST} onClick={() => onOpen({ kind: 'line', a })}><Plus className="h-4 w-4" aria-hidden="true" /> Add a scope line</button><button type="button" className={BTN_GHOST} onClick={() => onOpen({ kind: 'edit', a })}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button></>}
        </div>
      )}
      <div className="space-y-4 px-4 pb-4 pt-1 sm:px-5">
        <Details rows={[
          ['Body', a.body.name], ['Country', countryOf(a.body.country)], ['Standard', a.standard], ['Marks', a.marks ?? <NotSet key="m" />], ['Issued on', a.issued_on ? fmtDay(a.issued_on, p) : <NotSet key="i" />], ['Expires on', a.expires_on ? `${fmtDay(a.expires_on, p)}, ${dueText(a.expires_on, day)}` : <NotSet key="e" />],
          ['Official page', a.public_url ? <External key="u" href={a.public_url} /> : <NotSet key="u" />], ['Checked', newest ? `Checked by ${newest.checked_by ?? 'somebody who left'} on ${fmtDay(newest.checked_on, p)}: ${labelOf(CHECK_RESULTS, newest.result).toLowerCase()}` : <NotSet key="c">Not checked</NotSet>],
          ['Check again', a.recheck_on ? (a.recheck_on <= day ? <Warning key="r">Since {fmtDay(a.recheck_on, p)}</Warning> : fmtDay(a.recheck_on, p)) : <NotSet key="r">After the first check</NotSet>], ['Entered by', `${a.entered_by ?? 'Somebody who left'}, ${fmtTime(a.entered_at, p)}`], a.note && ['Note', a.note, true],
        ].filter(Boolean)} />
        <Files files={a.files} offered={[['certificate', 'Certificate'], ['scope', 'Scope document']]} id={a.id} can={review} onDone={(message) => onDone({ message })} maxMb={maxMb} />
      </div>
      <div className="border-t border-ink/8">
        <h3 className="px-4 pt-3 text-[13px] font-semibold text-ink sm:px-5">Scope: what it is accredited for</h3>
        {a.lines.length === 0 ? <p className="px-4 pb-4 pt-2 text-[13px] text-ink/70 sm:px-5">No scope line yet. Without one, no test is shown as accredited.</p> : (
          <Table
            free heads={['Metal', 'Sample type', 'Method', 'Range and place', 'Wording', 'In the scope', ...(change ? ['End'] : [])]}
            rows={a.lines.map((s) => [s.id, [
              `${s.metal.name} (${s.metal.symbol})`, labelOf(SAMPLE_TYPES, s.sample_type), <span key="m">{s.method}{s.in_house && <span className="block text-[12px] text-ink/70">Method of the laboratory</span>}</span>, [s.range, s.location].filter(Boolean).join(', '), s.wording && <span key="w" className="wrap-anywhere">{s.wording}</span>,
              <span key="d">{s.from_on ? fmtDay(s.from_on, p) : 'From the start'} to {s.until_on ? fmtDay(s.until_on, p) : 'now'}<span className="block text-[12px] text-ink/70">Entered by {s.entered_by ?? 'somebody who left'}</span></span>, ...(change ? [!s.until_on && <button key="b" type="button" className={BTN_GHOST} aria-label={`End the line for ${s.metal.name}`} onClick={() => onOpen({ kind: 'end', a, line: s })}>End</button>] : []),
            ]])}
          />
        )}
      </div>
      {a.checks.length > 0 && (
        <div className="border-t border-ink/8 p-4 sm:p-5">
          <h3 className="text-[13px] font-semibold text-ink">Checks by people</h3>
          <ul className="mt-1 divide-y divide-ink/8">
            {a.checks.map((c) => (
              <li key={c.id} className="space-y-1.5 py-2.5 text-[13px] text-ink">
                <p>{fmtDay(c.checked_on, p)}, {c.checked_by ?? 'somebody who left'}: <strong>{labelOf(CHECK_RESULTS, c.result)}</strong>{c.effective_on !== c.checked_on && ` since ${fmtDay(c.effective_on, p)}`}. <External href={c.url}>The page</External>{c.note && <span className="block text-ink/80 wrap-anywhere">{c.note}</span>}</p>
                {(c.files.length > 0 || review) && <Files files={c.files} offered={[['check', 'Screenshot']]} id={c.id} can={review} empty="No screenshot." onDone={(message) => onDone({ message })} />}
              </li>
            ))}
          </ul>
        </div>
      )}
    </Section>
  )
}

export default function Accreditation({ laboratory: l }) {
  const { readOnly } = useWorkspace()
  const request = useApi(`/laboratories/${l.id}/accreditations`, {}, l.id)
  const review = l.can.review && !readOnly
  const change = (l.can.manage || l.can.review) && !readOnly && l.status !== 'archived'
  const bodies = useApi(change ? '/accreditation-bodies' : null, {}, 'bodies')
  const methods = useApi(change ? `/laboratories/${l.id}/methods` : null, {}, l.id)
  useLaboratoryLive(() => { request.refresh(); bodies.refresh(); methods.refresh() }, (m) => ['accreditation', 'method'].includes(m.kind) && (m.laboratory_id === l.id || m.laboratory_id === null))
  const maxMb = useLaboratoryOptions().data?.max_file_mb
  const { say, notice } = useMessage()
  const [dialog, setDialog] = useState(null)
  const close = () => setDialog(null)
  const done = ({ message, failed }) => { close(); say(message, !failed); request.refresh() }
  const a = dialog?.a
  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="max-w-[75ch] text-[13px] text-ink/75">Accreditation is for a metal, a sample type and a method, not for the whole laboratory. MetalIndex does not look at the pages of the accreditation bodies: people check them and write down what they saw.</p>
        {change && <button type="button" className={BTN} onClick={() => setDialog({ kind: 'new' })}><Plus className="h-4 w-4" aria-hidden="true" /> New certificate</button>}
      </div>
      {notice}
      <Loadable request={request} empty={<section className={PANEL}><Empty icon={BadgeCheck} title="No certificate stored">This says nothing about the laboratory: nobody entered one here. {change && <>The list of bodies is <Link to={`${LABS}?tab=bodies`} className={LINK}>on the page Laboratories</Link>.</>}</Empty></section>}>
        {(rows) => <div className="space-y-5">{rows.map((row) => <Certificate key={row.id} a={row} day={request.meta.today} change={change} review={review} onOpen={setDialog} onDone={done} maxMb={maxMb} />)}</div>}
      </Loadable>
      {dialog?.kind === 'new' && <ActionDialog wide title="New certificate" submitLabel="Add" url={`/laboratories/${l.id}/accreditations`} initial={formOf()} body={filled} onDone={done} onClose={close}>{(form) => <CertificateFields form={form} bodies={bodies.data ?? []} />}</ActionDialog>}
      {dialog?.kind === 'edit' && <EditDialog wide title={`Edit ${a.certificate_number}`} row={a} formOf={formOf} labels={LABELS} url={`/accreditations/${a.id}`} load={async () => (await api.get(`/laboratories/${l.id}/accreditations`)).data.data.find((x) => x.id === a.id)} toBody={filled} onDone={done} onClose={close}>{(form) => <CertificateFields form={form} bodies={bodies.data ?? []} />}</EditDialog>}
      {dialog?.kind === 'line' && <FormDialog clear wide title={`Scope line of ${a.certificate_number}`} submitLabel="Add" initial={{ heavy_metal_id: '', sample_type: '', method: '', wording: '', range: '', location: '', from_on: a.issued_on ?? '', until_on: '' }} send={(v) => api.post(`/accreditations/${a.id}/scope-lines`, lineBody(v))} onDone={done} onClose={close}>{(form) => <LineFields form={form} methods={methods.data ?? []} />}</FormDialog>}
      {dialog?.kind === 'end' && <FormDialog clear title="End this scope line" submitLabel="End line" initial={{ until_on: today() }} send={(v) => api.post(`/accreditations/${a.id}/scope-lines/${dialog.line.id}/end`, v)} onDone={done} onClose={close}>{({ errors, bind }) => <><p className="text-[13px] text-ink">The line stays in the history. Tests before this day keep what was true then.</p><Field label="Last day in the scope" required error={errors.until_on}><input type="date" {...bind('until_on')} /></Field></>}</FormDialog>}
      {dialog?.kind === 'check' && <CheckDialog certificate={a} onDone={done} onClose={close} />}
    </div>
  )
}
