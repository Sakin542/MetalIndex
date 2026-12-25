import { useMemo, useState } from 'react'
import { useOutletContext, useSearchParams } from 'react-router-dom'
import { FlaskConical, Plus, Upload, Download, Pencil, Trash2, FileDown, CheckCircle2, AlertCircle } from 'lucide-react'
import { useDB, db, enrich } from '../../data/store.js'
import { METALS, METAL_NAME, UNIT, mediumOf, fmt } from '../../data/reference.js'
import { PANEL, INPUT, BTN, BTN_GHOST, ICON_BTN, TH, TD, Badge, PageHeader, Modal, Field, SearchBox, Empty, SampleDataNote, today, confirmDelete, toCSV, download } from '../../components/dashboard/ui.jsx'

const EXPORT_COLS = [
  [(r) => r.sample.code, 'sample_code'],
  [(r) => r.site?.name, 'site'],
  [(r) => r.project?.name, 'project'],
  ['metal', 'metal'],
  ['value', 'value'],
  [(r) => UNIT[r.medium], 'unit'],
  ['lod', 'lod'],
  [(r) => (r.lod > 0 && r.value < r.lod ? '<LOD' : ''), 'qualifier'],
  ['method', 'method'],
  ['analyst', 'analyst'],
  ['analyzedOn', 'analyzed_on'],
]

export default function LabData() {
  const d = useDB()
  const { user } = useOutletContext()
  const [params, setParams] = useSearchParams()
  const [q, setQ] = useState('')
  const [metal, setMetal] = useState('All')
  const [editing, setEditing] = useState(null)
  const [importing, setImporting] = useState(params.has('import'))

  const all = useMemo(() => enrich(d).sort((a, b) => String(b.analyzedOn).localeCompare(String(a.analyzedOn))), [d])
  const rows = all.filter((r) => (metal === 'All' || r.metal === metal) && `${r.sample.code} ${r.site?.name || ''}`.toLowerCase().includes(q.toLowerCase()))
  const metalsPresent = METALS.filter(([s]) => all.some((r) => r.metal === s))

  const closeImport = () => {
    setImporting(false)
    if (params.has('import')) setParams({}, { replace: true })
  }

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FlaskConical} title="Laboratory Data" desc="Heavy-metal measurements with units, detection limits and methods.">
        <button type="button" className={BTN_GHOST} onClick={() => setImporting(true)} disabled={!d.samples.length}>
          <Upload className="h-4 w-4" /> Import CSV
        </button>
        <button type="button" className={BTN_GHOST} onClick={() => download('metalindex-lab-data.csv', toCSV(rows, EXPORT_COLS))} disabled={!rows.length}>
          <Download className="h-4 w-4" /> Export CSV
        </button>
        <button type="button" className={BTN} onClick={() => setEditing({})} disabled={!d.samples.length} title={d.samples.length ? undefined : 'Register a sample first'}>
          <Plus className="h-4 w-4" /> Add result
        </button>
      </PageHeader>
      <SampleDataNote show={d.sample} />

      <div className={PANEL}>
        <div className="flex flex-col gap-2 border-b border-ink/8 p-4 sm:flex-row sm:items-center sm:justify-between">
          <SearchBox value={q} onChange={setQ} placeholder="Search by sample or site" />
          <div className="flex items-center gap-3">
            <span className="text-[12px] text-ink/55">{rows.length} results</span>
            <select value={metal} onChange={(e) => setMetal(e.target.value)} className={`${INPUT} sm:w-40`} aria-label="Filter by metal">
              <option value="All">All metals</option>
              {metalsPresent.map(([s, n]) => (
                <option key={s} value={s}>
                  {s} — {n}
                </option>
              ))}
            </select>
          </div>
        </div>

        {rows.length ? (
          <div className="max-h-[65vh] overflow-auto">
            <table className="dash-table min-w-260">
              <thead className="sticky top-0 bg-white">
                <tr className="border-b border-ink/8">
                  <th className={TH}>Sample</th>
                  <th className={TH}>Site</th>
                  <th className={TH}>Metal</th>
                  <th className={`${TH} text-right`}>Value</th>
                  <th className={TH}>Unit</th>
                  <th className={`${TH} text-right`}>LOD</th>
                  <th className={TH}>Method</th>
                  <th className={TH}>Analyzed</th>
                  <th className={TH}>
                    <span className="sr-only">Actions</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {rows.map((r) => {
                  const below = r.lod > 0 && r.value < r.lod
                  return (
                    <tr key={r.id} className="border-b border-ink/6 last:border-0 hover:bg-mint/40">
                      <td className={`${TD} font-semibold tabular-nums`}>{r.sample.code}</td>
                      <td className={TD}>{r.site?.name || '—'}</td>
                      <td className={TD}>
                        <span className="font-semibold">{r.metal}</span> <span className="text-[12px] text-ink/55">{METAL_NAME[r.metal]}</span>
                      </td>
                      <td className={`${TD} text-right tabular-nums`}>
                        {fmt(r.value)} {below && <Badge tone="yellow">&lt;LOD</Badge>}
                      </td>
                      <td className={`${TD} text-ink/70`}>{UNIT[r.medium]}</td>
                      <td className={`${TD} text-right tabular-nums text-ink/70`}>{r.lod ? fmt(r.lod) : '—'}</td>
                      <td className={`${TD} text-ink/70`}>{r.method || '—'}</td>
                      <td className={`${TD} whitespace-nowrap text-ink/70`}>{r.analyzedOn || '—'}</td>
                      <td className={`${TD} whitespace-nowrap text-right`}>
                        <button type="button" className={ICON_BTN} aria-label="Edit result" onClick={() => setEditing(r)}>
                          <Pencil className="h-4 w-4" />
                        </button>
                        <button
                          type="button"
                          className={`${ICON_BTN} hover:text-red-600`}
                          aria-label="Delete result"
                          onClick={() => confirmDelete(`the ${r.metal} result for ${r.sample.code}`) && db.remove('measurements', r.id)}
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        ) : (
          <Empty icon={FlaskConical} title={all.length ? 'No matching results' : 'No laboratory results yet'}>
            {d.samples.length ? 'Add a result or import a CSV file from your laboratory.' : 'Register a sample first.'}
          </Empty>
        )}
      </div>

      {editing && <ResultForm item={editing} d={d} analyst={user.name} onClose={() => setEditing(null)} />}
      {importing && <ImportCSV d={d} analyst={user.name} onClose={closeImport} />}
    </div>
  )
}

function ResultForm({ item, d, analyst, onClose }) {
  const [v, setV] = useState({
    sampleId: d.samples[0]?.id || '',
    metal: 'Pb',
    value: '',
    lod: '',
    method: '',
    analyst,
    analyzedOn: today(),
    ...item,
  })
  const [tried, setTried] = useState(false)
  const sample = d.samples.find((s) => s.id === v.sampleId)
  const value = parseFloat(v.value)
  const lod = v.lod === '' ? 0 : parseFloat(v.lod)
  const duplicate = d.measurements.some((m) => m.sampleId === v.sampleId && m.metal === v.metal && m.id !== item.id)
  const errors = {
    sampleId: !v.sampleId && 'Choose a sample.',
    metal: duplicate && `This sample already has a ${v.metal} result — edit that one instead.`,
    value: !(value >= 0) && 'Enter a concentration of 0 or more.',
    lod: !(lod >= 0) && 'Detection limit cannot be negative.',
  }
  const valid = !Object.values(errors).some(Boolean)
  const set = (k) => (e) => setV((s) => ({ ...s, [k]: e.target.value }))

  const save = (e) => {
    e.preventDefault()
    setTried(true)
    if (!valid) return
    const data = { sampleId: v.sampleId, metal: v.metal, value, lod, method: v.method, analyst: v.analyst, analyzedOn: v.analyzedOn }
    if (item.id) db.update('measurements', item.id, data)
    else db.add('measurements', data)
    onClose()
  }

  return (
    <Modal
      title={item.id ? 'Edit result' : 'Add laboratory result'}
      onClose={onClose}
      footer={
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose}>
            Cancel
          </button>
          <button type="submit" form="result-form" className={BTN}>
            Save result
          </button>
        </>
      }
    >
      <form id="result-form" onSubmit={save} noValidate className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Sample" required error={tried && errors.sampleId}>
          <select value={v.sampleId} onChange={set('sampleId')} className={INPUT}>
            {d.samples.map((s) => (
              <option key={s.id} value={s.id}>
                {s.code} · {s.type}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Metal" required error={tried && errors.metal}>
          <select value={v.metal} onChange={set('metal')} className={INPUT}>
            {METALS.map(([s, n]) => (
              <option key={s} value={s}>
                {s} — {n}
              </option>
            ))}
          </select>
        </Field>
        <Field label={`Concentration (${UNIT[mediumOf(sample?.type)]})`} required error={tried && errors.value}>
          <input inputMode="decimal" value={v.value} onChange={set('value')} className={INPUT} />
        </Field>
        <Field label="Detection limit (LOD)" error={tried && errors.lod} hint="Values below the LOD are used as LOD/2.">
          <input inputMode="decimal" value={v.lod} onChange={set('lod')} className={INPUT} />
        </Field>
        <Field label="Method">
          <input value={v.method} onChange={set('method')} className={INPUT} placeholder="e.g. ICP-MS" />
        </Field>
        <Field label="Analysis date">
          <input type="date" value={v.analyzedOn} onChange={set('analyzedOn')} className={INPUT} />
        </Field>
        <Field label="Analyst" className="sm:col-span-2">
          <input value={v.analyst} onChange={set('analyst')} className={INPUT} />
        </Field>
      </form>
    </Modal>
  )
}

const TEMPLATE = 'sample_code,metal,value,lod,method,analyzed_on\nSMP-001,Pb,0.012,0.001,ICP-MS,2026-10-01\n'

function parseCSV(text, d) {
  const lines = text.split(/\r?\n/).filter((l) => l.trim())
  if (!lines.length) return { error: 'The file is empty.' }
  const head = lines[0].split(',').map((h) => h.trim().toLowerCase())
  const col = (name) => head.indexOf(name)
  if (col('sample_code') < 0 || col('metal') < 0 || col('value') < 0) return { error: 'The first row must include sample_code, metal and value columns.' }
  const byCode = Object.fromEntries(d.samples.map((s) => [s.code.toLowerCase(), s]))
  const known = new Set(METALS.map(([s]) => s.toLowerCase()))
  const existing = new Set(d.measurements.map((m) => `${m.sampleId}|${m.metal}`))
  const seen = new Set()

  const rows = lines.slice(1).map((line, i) => {
    const c = line.split(',').map((x) => x.trim())
    const get = (n) => (col(n) >= 0 ? c[col(n)] || '' : '')
    const sample = byCode[get('sample_code').toLowerCase()]
    const metalRaw = get('metal')
    const metal = METALS.find(([s]) => s.toLowerCase() === metalRaw.toLowerCase())?.[0]
    const value = parseFloat(get('value'))
    const lod = get('lod') === '' ? 0 : parseFloat(get('lod'))
    const key = sample && metal && `${sample.id}|${metal}`
    let error = ''
    if (!sample) error = `Unknown sample “${get('sample_code')}”`
    else if (!known.has(metalRaw.toLowerCase())) error = `Unknown metal “${metalRaw}”`
    else if (!(value >= 0)) error = 'Value must be a number ≥ 0'
    else if (!(lod >= 0)) error = 'Invalid LOD'
    else if (existing.has(key)) error = 'Result already exists'
    else if (seen.has(key)) error = 'Duplicate row in file'
    if (key) seen.add(key)
    return { line: i + 2, raw: line, error, data: error ? null : { sampleId: sample.id, metal, value, lod, method: get('method'), analyzedOn: get('analyzed_on') || today() } }
  })
  return { rows }
}

function ImportCSV({ d, analyst, onClose }) {
  const [text, setText] = useState('')
  const [done, setDone] = useState(0)
  const parsed = text ? parseCSV(text, d) : null
  const good = parsed?.rows?.filter((r) => r.data) || []
  const bad = parsed?.rows?.filter((r) => r.error) || []

  const onFile = (e) => {
    const f = e.target.files?.[0]
    if (!f) return
    if (f.size > 2 * 1024 * 1024) return alert('Please choose a CSV file under 2 MB.')
    f.text().then(setText)
  }

  const run = () => {
    db.addMany('measurements', good.map((r) => ({ ...r.data, analyst })))
    setDone(good.length)
    setText('')
  }

  return (
    <Modal
      wide
      title="Import laboratory results (CSV)"
      onClose={onClose}
      footer={
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose}>
            {done ? 'Close' : 'Cancel'}
          </button>
          {!done && (
            <button type="button" className={BTN} onClick={run} disabled={!good.length}>
              Import {good.length || ''} valid row{good.length === 1 ? '' : 's'}
            </button>
          )}
        </>
      }
    >
      {done ? (
        <p className="flex items-center gap-2 rounded-xl bg-mint px-4 py-3 text-[13px] text-leaf-700">
          <CheckCircle2 className="h-4 w-4" /> Imported {done} result{done === 1 ? '' : 's'}.
        </p>
      ) : (
        <div className="space-y-3">
          <div className="flex flex-wrap items-center gap-2">
            <label className={`${BTN_GHOST} cursor-pointer`}>
              <Upload className="h-4 w-4" /> Choose CSV file
              <input type="file" accept=".csv,text/csv" onChange={onFile} className="sr-only" />
            </label>
            <button type="button" className={BTN_GHOST} onClick={() => download('metalindex-import-template.csv', TEMPLATE)}>
              <FileDown className="h-4 w-4" /> Download template
            </button>
          </div>
          <Field label="…or paste CSV" hint="Columns: sample_code, metal, value (required); lod, method, analyzed_on (optional).">
            <textarea rows={5} value={text} onChange={(e) => setText(e.target.value)} className={`${INPUT} font-mono text-[12px]`} placeholder={TEMPLATE} />
          </Field>

          {parsed?.error && <p className="rounded-xl bg-red-50 px-3.5 py-2.5 text-[13px] text-red-600">{parsed.error}</p>}
          {parsed?.rows && (
            <div>
              <p className="mb-2 text-[13px] text-ink">
                <span className="font-semibold text-leaf-700">{good.length} valid</span> · <span className="font-semibold text-red-600">{bad.length} with errors</span>
              </p>
              {bad.length > 0 && (
                <ul className="max-h-40 space-y-1 overflow-auto rounded-xl bg-red-50/60 p-3 text-[12px] text-red-700">
                  {bad.slice(0, 50).map((r) => (
                    <li key={r.line} className="flex gap-2">
                      <AlertCircle className="mt-0.5 h-3.5 w-3.5 shrink-0" /> Row {r.line}: {r.error}
                    </li>
                  ))}
                </ul>
              )}
            </div>
          )}
        </div>
      )}
    </Modal>
  )
}
