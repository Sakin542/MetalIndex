import { useEffect, useId, useRef, useState } from 'react'
import { Download, Loader2, Printer, Repeat, Ruler, Tag } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { fmtTime, labelOf } from '../../lib/research.js'
import { newKey } from '../../lib/samples.js'
import { LABEL_FIELDS, SYMBOLS } from '../../lib/tracking.js'
import { useApi } from '../../hooks/useApi.js'
import { BTN, BTN_GHOST, DataTable, Empty, Field, INPUT, TD, TH } from '../dashboard/ui.jsx'
import { downloadFromApi, Loadable, Notice, Pagination, Section } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { useWorkspace } from '../research/context.js'

const START = { size: 'bottle', width: '70', height: '40', symbols: 'both', fields: ['container', 'type', 'date', 'preservation'], start: '1' }
const bodyOf = (v) => ({ size: v.size, symbols: v.symbols, fields: v.fields, ...(v.size === 'custom' ? { width: v.width, height: v.height } : {}), ...(v.size === 'a4' ? { start: v.start || '1' } : {}) })

/** One label in its real proportions, from the same measures as the PDF. The codes are drawn as areas; the file has the real ones. */
function Preview({ layout, lines }) {
  const id = useId()
  const { width, height, qr, bar, code, text } = layout
  const size = Math.min(3.2, text.h / Math.max(lines.length, 1) / 1.25)
  return (
    <figure>
      <svg viewBox={`0 0 ${width} ${height}`} role="img" aria-label={`Label of ${width} by ${height} mm`} className="mx-auto max-h-72 w-full max-w-md rounded border border-ink/25 bg-white">
        <defs>
          <pattern id={`${id}q`} width="2" height="2" patternUnits="userSpaceOnUse"><rect width="1" height="1" /><rect x="1" y="1" width="1" height="1" /></pattern>
          <pattern id={`${id}b`} width="2.2" height="4" patternUnits="userSpaceOnUse"><rect width=".6" height="4" /><rect x="1" width=".3" height="4" /><rect x="1.6" width=".3" height="4" /></pattern>
          <clipPath id={`${id}c`}><rect x={text.x} y={text.y} width={text.w} height={text.h} /></clipPath>
        </defs>
        {qr && <rect x={qr.x + qr.side * 0.1} y={qr.y + qr.side * 0.1} width={qr.side * 0.8} height={qr.side * 0.8} fill={`url(#${id}q)`} />}
        {bar && <rect x={bar.x + (bar.w - 156 * bar.module) / 2} y={bar.y} width={156 * bar.module} height={bar.h} fill={`url(#${id}b)`} />}
        <text x={code.x + (qr && !bar ? 0 : code.w / 2)} y={code.y + code.h * 0.8} fontSize={code.h * 0.8} textAnchor={qr && !bar ? 'start' : 'middle'} fontFamily="monospace">0000 0000 000</text>
        <g clipPath={`url(#${id}c)`}>{lines.map((line, i) => <text key={i} x={text.x} y={text.y + size * (1 + i * 1.25)} fontSize={size} fontWeight={line.bold ? 700 : 400}>{line.text}</text>)}</g>
      </svg>
      <figcaption className="mt-1.5 text-center text-[12px] text-ink/70">{width} × {height} mm. The place of the codes and texts; the file has the real codes.</figcaption>
    </figure>
  )
}

/**
 * Size, content, warnings and preview of a label file. chosen: what to print for, sent with it, or null.
 * path: where the file is ordered. onMade(batch)
 */
export function LabelForm({ projectId, options, chosen, path, onMade, preprinted = false, children }) {
  const [v, setV] = useState(preprinted ? { ...START, fields: [] } : START)
  const [check, setCheck] = useState(null)
  const [state, setState] = useState({ busy: '', failure: '', errors: {} })
  const key = useRef(null)
  const set = (name, value) => { setV((all) => ({ ...all, [name]: value })); key.current = null }
  const wanted = chosen && JSON.stringify({ ...chosen, ...bodyOf(v) })
  useEffect(() => { key.current = null }, [wanted])
  useEffect(() => {
    setCheck(null)
    if (!wanted) return undefined
    const controller = new AbortController()
    const timer = setTimeout(() => {
      api.post(`/projects/${projectId}/labels/check`, JSON.parse(wanted), { signal: controller.signal })
        .then(({ data }) => { setCheck(data.data); setState((s) => ({ ...s, failure: '', errors: {} })) })
        .catch((err) => { if (!controller.signal.aborted) { const { message, errors } = apiError(err); setState((s) => ({ ...s, failure: message, errors })) } })
    }, 300)
    return () => { clearTimeout(timer); controller.abort() }
  }, [wanted, projectId])
  const run = (busy, task) => {
    setState({ busy, failure: '', errors: {} })
    return task().then(() => setState({ busy: '', failure: '', errors: {} }), (err) => { const { message, errors } = apiError(err); setState({ busy: '', failure: message, errors }) })
  }
  const make = () => run('make', async () => {
    key.current ??= newKey() // the same for Retry, so that one file is made
    const { data } = await api.post(path, { ...JSON.parse(wanted), request_key: key.current }, { timeout: 120000 })
    key.current = null
    onMade(data)
  })
  const testPage = () => run('test', () => downloadFromApi(`/projects/${projectId}/labels/test-page`, { ...bodyOf(v), fields: undefined }, 'label-test-page.pdf'))
  const { errors } = state
  const tooMany = check && check.count > check.max
  return (
    <Section icon={Tag} title="Label">
      <div className="grid gap-5 p-4 sm:p-5 lg:grid-cols-2">
        <div className="space-y-3.5">
          {children}
          <div className="grid gap-3.5 sm:grid-cols-2">
            <Field label="Size" error={errors.size}><select value={v.size} onChange={(e) => set('size', e.target.value)} className={INPUT}><Options list={options.sizes.map((s) => [s.value, s.label])} /></select></Field>
            <Field label="Codes" error={errors.symbols}><select value={v.symbols} onChange={(e) => set('symbols', e.target.value)} className={INPUT}><Options list={SYMBOLS} /></select></Field>
            {v.size === 'custom' && [['width', 'Width (mm)'], ['height', 'Height (mm)']].map(([side, label]) => <Field key={side} label={label} error={errors[side]} hint={`${options.limits[side][0]} to ${options.limits[side][1]}`}><input type="number" step="any" min={options.limits[side][0]} max={options.limits[side][1]} value={v[side]} onChange={(e) => set(side, e.target.value)} className={INPUT} /></Field>)}
            {v.size === 'a4' && <Field label="First free label on the sheet" error={errors.start} hint="Counted from the top left, row by row, 1 to 21"><input type="number" min={1} max={21} value={v.start} onChange={(e) => set('start', e.target.value)} className={INPUT} /></Field>}
          </div>
          {!preprinted && (
            <fieldset>
              <legend className="mb-1.5 text-[12.5px] font-semibold text-ink">Texts</legend>
              <div className="grid gap-2 text-[13px] text-ink sm:grid-cols-2">
                <label className="flex min-h-7 items-center gap-2 text-ink/70"><input type="checkbox" checked disabled className="h-4 w-4" /> Sample ID and code, always</label>
                {LABEL_FIELDS.map(([field, label]) => <label key={field} className="flex min-h-7 items-center gap-2"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={v.fields.includes(field)} onChange={(e) => set('fields', LABEL_FIELDS.map(([f]) => f).filter((f) => (f === field ? e.target.checked : v.fields.includes(f))))} /> {label}</label>)}
              </div>
            </fieldset>
          )}
        </div>
        <div className="space-y-3">
          {check ? <Preview layout={check.layout} lines={check.lines} /> : <p className="rounded-lg border border-dashed border-ink/25 px-4 py-10 text-center text-[13px] text-ink/70">{chosen ? 'Checking the size…' : 'Choose containers to see a label.'}</p>}
          {check?.warnings.length > 0 && <ul role="status" className="space-y-1.5 rounded-lg border border-[#c46a14]/45 bg-white px-3.5 py-2.5 text-[13px] text-ink">{check.warnings.map((w) => <li key={w.code}>{w.message}</li>)}</ul>}
        </div>
      </div>
      <div className="space-y-3 border-t border-ink/10 px-4 py-3.5 sm:px-5">
        <Notice>{state.failure}</Notice>
        <div className="flex flex-wrap items-center gap-2">
          <button type="button" className={BTN} disabled={!check || !!state.busy || tooMany || check.count === 0} onClick={make}>{state.busy === 'make' ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Printer className="h-4 w-4" aria-hidden="true" />} {check ? `Make ${check.count} ${check.count === 1 ? 'label' : 'labels'}` : 'Make labels'}</button>
          <button type="button" className={BTN_GHOST} disabled={!!state.busy} onClick={testPage}><Ruler className="h-4 w-4" aria-hidden="true" /> Test page</button>
          {check && <span className="text-[12.5px] text-ink/70">{tooMany ? `One file has ${check.max} labels at most.` : `${check.pages} ${check.pages === 1 ? 'page' : 'pages'}. Print at 100 %, not "fit to page".`}</span>}
        </div>
      </div>
    </Section>
  )
}

const BATCH = { queued: 'Waiting', running: 'Being made', completed: 'Ready', failed: 'Failed' }

function Progress({ batch }) {
  if (batch.status !== 'running' && batch.status !== 'queued') return <strong className={batch.status === 'failed' ? 'text-red-700' : 'text-leaf-700'}>{BATCH[batch.status]}</strong>
  return <span className="block min-w-28"><span className="flex justify-between text-[12px]"><span>{BATCH[batch.status]}</span><span className="tabular-nums">{batch.processed} of {batch.total}</span></span><progress max={batch.total} value={batch.processed} aria-label="Labels made" className="block h-1.5 w-full accent-leaf-600" /></span>
}

/** The label files of a project. request: of useLabelFiles */
export function LabelFiles({ request, onPage, preprinted = false }) {
  const { p } = useWorkspace()
  const [again, setAgain] = useState(null)
  const [failure, setFailure] = useState('')
  const [message, setMessage] = useState('')
  const key = useRef(null)
  const save = (b) => downloadFromApi(`/label-batches/${b.id}/file`, {}, `labels-${b.id}.pdf`).then(() => setFailure(''), (err) => setFailure(apiError(err).message))
  const heads = ['Made', 'Labels', 'Size', ...(preprinted ? ['Not linked yet'] : []), 'Reprints', 'State', 'File']
  return (
    <Section icon={Printer} title="Label files">
      {(failure || message) && <div className="p-4 pb-0"><Notice ok={!failure}>{failure || message}</Notice></div>}
      <Loadable request={request} empty={<Empty icon={Printer} title="No label file yet" />}>
        {(rows) => (
          <div className="overflow-x-auto">
            <DataTable className="dash-table-small">
              <thead className="border-b border-ink/8"><tr>{heads.map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
              <tbody className="divide-y divide-ink/6">
                {rows.map((b) => (
                  <tr key={b.id}>
                    <td className={TD}>{fmtTime(b.created_at, p)}<span className="block text-[12px] text-ink/70">{b.created_by}{b.reprint_of_id && ', reprint'}</span></td>
                    <td className={`${TD} tabular-nums`}>{b.total}</td>
                    <td className={TD}>{b.settings.size === 'custom' ? `${b.settings.width} × ${b.settings.height} mm` : b.size}<span className="block text-[12px] text-ink/70">{labelOf(SYMBOLS, b.settings.symbols)}</span></td>
                    {preprinted && <td className={`${TD} tabular-nums`}>{b.unused}</td>}
                    <td className={`${TD} tabular-nums`}>{b.reprints}</td>
                    <td className={TD}><Progress batch={b} /></td>
                    <td className={TD}>
                      <span className="flex flex-wrap gap-1.5">
                        {b.has_file && <button type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} aria-label={`Download label file ${b.id}`} onClick={() => save(b)}><Download className="h-4 w-4" aria-hidden="true" /> PDF</button>}
                        {b.can_reprint && ['completed', 'failed'].includes(b.status) && <button type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} aria-label={`Make label file ${b.id} again`} onClick={() => { key.current = newKey(); setAgain(b) }}><Repeat className="h-4 w-4" aria-hidden="true" /> Again</button>}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </DataTable>
          </div>
        )}
      </Loadable>
      <Pagination meta={request.meta} onPage={onPage} />
      {again && (
        <FormDialog title={`Make ${again.total} ${again.total === 1 ? 'label' : 'labels'} again?`} submitLabel="Make again" initial={{ start: again.settings.start ?? 1 }} send={({ start }) => api.post(`/label-batches/${again.id}/reprint`, { start: Number(start) || 1, request_key: key.current }, { timeout: 120000 })} onClose={() => setAgain(null)} onDone={(body) => { setAgain(null); setMessage(body.message); request.refresh() }}>
          {({ errors, bind }) => (
            <>
              <p className="text-[13px] text-ink">The labels have the same codes. The reprint is counted and stands in the activity log. Remove the old labels, so that no code is on two containers.</p>
              {again.settings.size === 'a4' && <Field label="First free label on the sheet" error={errors.start}><input type="number" min={1} max={21} {...bind('start')} /></Field>}
            </>
          )}
        </FormDialog>
      )}
    </Section>
  )
}

export const useLabelFiles = (projectId, kind, page) => useApi(projectId ? `/projects/${projectId}/${kind}` : null, { page }, `${projectId}`)
