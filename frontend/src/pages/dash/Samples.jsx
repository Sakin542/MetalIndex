import { useMemo, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { TestTube, Plus, Pencil, Trash2 } from 'lucide-react'
import { useDB, db, indexBy } from '../../data/store.js'
import { SAMPLE_TYPES, SAMPLE_STATUS } from '../../data/reference.js'
import { useSearchQuery } from '../../hooks/useSearchQuery.js'
import { PANEL, INPUT, BTN, BTN_GHOST, ICON_BTN, TH, TD, STATUS_TONE, Badge, PageHeader, Modal, Field, SearchBox, Empty, SampleDataNote, today, confirmDelete } from '../../components/dashboard/ui.jsx'

export default function Samples() {
  const d = useDB()
  const [params, setParams] = useSearchParams()
  const [status, setStatus] = useState('All')
  const [q, setQ] = useSearchQuery(() => setStatus('All'))
  const [editing, setEditing] = useState(params.get('new') && d.sites.length ? {} : null)
  const sites = indexBy(d.sites)
  const projects = indexBy(d.projects)
  const results = useMemo(() => {
    const c = {}
    for (const m of d.measurements) c[m.sampleId] = (c[m.sampleId] || 0) + 1
    return c
  }, [d.measurements])

  const rows = d.samples.filter((s) => {
    const site = sites[s.siteId]
    return (status === 'All' || s.status === status) && `${s.code} ${site?.name || ''} ${s.type}`.toLowerCase().includes(q.toLowerCase())
  })

  const close = () => {
    setEditing(null)
    if (params.has('new')) setParams({}, { replace: true })
  }

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={TestTube} title="Samples" desc="Registered samples and their chain-of-custody status.">
        <button type="button" className={BTN} disabled={!d.sites.length} onClick={() => setEditing({})} title={d.sites.length ? undefined : 'Add a sampling site first'}>
          <Plus className="h-4 w-4" /> Register sample
        </button>
      </PageHeader>
      <SampleDataNote show={d.sample} />

      <div className={PANEL}>
        <div className="flex flex-col gap-2 border-b border-ink/8 p-4 sm:flex-row sm:items-center sm:justify-between">
          <SearchBox value={q} onChange={setQ} placeholder="Search samples" />
          <select value={status} onChange={(e) => setStatus(e.target.value)} className={`${INPUT} sm:w-52`} aria-label="Filter by status">
            <option>All</option>
            {SAMPLE_STATUS.map((s) => (
              <option key={s}>{s}</option>
            ))}
          </select>
        </div>

        {rows.length ? (
          <div className="overflow-x-auto">
            <table className="w-full min-w-190">
              <thead>
                <tr className="border-b border-ink/8">
                  <th className={TH}>Sample</th>
                  <th className={TH}>Site · Project</th>
                  <th className={TH}>Type</th>
                  <th className={TH}>Collected</th>
                  <th className={TH}>Depth (m)</th>
                  <th className={TH}>Status</th>
                  <th className={`${TH} text-right`}>Results</th>
                  <th className={TH}>
                    <span className="sr-only">Actions</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {rows.map((s) => {
                  const site = sites[s.siteId]
                  return (
                    <tr key={s.id} className="border-b border-ink/6 last:border-0 hover:bg-mint/40">
                      <td className={`${TD} font-semibold tabular-nums`}>{s.code}</td>
                      <td className={TD}>
                        <p>{site?.name || '—'}</p>
                        <p className="text-[12px] text-ink/55">{projects[site?.projectId]?.name}</p>
                      </td>
                      <td className={TD}>{s.type}</td>
                      <td className={`${TD} whitespace-nowrap`}>{s.collectedOn || '—'}</td>
                      <td className={`${TD} tabular-nums`}>{s.depth || '—'}</td>
                      <td className={TD}>
                        <Badge tone={STATUS_TONE[s.status]}>{s.status}</Badge>
                      </td>
                      <td className={`${TD} text-right tabular-nums`}>{results[s.id] || 0}</td>
                      <td className={`${TD} whitespace-nowrap text-right`}>
                        <button type="button" className={ICON_BTN} aria-label={`Edit ${s.code}`} onClick={() => setEditing(s)}>
                          <Pencil className="h-4 w-4" />
                        </button>
                        <button
                          type="button"
                          className={`${ICON_BTN} hover:text-red-600`}
                          aria-label={`Delete ${s.code}`}
                          onClick={() => confirmDelete(`sample ${s.code} and its results`) && db.remove('samples', s.id)}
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
          <Empty icon={TestTube} title={d.samples.length ? 'No matching samples' : 'No samples yet'}>
            {d.sites.length ? 'Register a sample collected at one of your sites.' : 'Add a sampling site first.'}
          </Empty>
        )}
      </div>

      {editing && <SampleForm item={editing} d={d} onClose={close} />}
    </div>
  )
}

function nextCode(samples) {
  const max = samples.reduce((m, s) => Math.max(m, parseInt(String(s.code).replace(/\D/g, ''), 10) || 0), 0)
  return `SMP-${String(max + 1).padStart(3, '0')}`
}

function SampleForm({ item, d, onClose }) {
  const firstSite = d.sites[0]
  const [v, setV] = useState({
    code: nextCode(d.samples),
    siteId: firstSite?.id || '',
    type: firstSite?.sampleType || 'Surface Water',
    collectedOn: today(),
    depth: '',
    preservation: '',
    collector: '',
    status: 'Collected',
    notes: '',
    ...item,
  })
  const [tried, setTried] = useState(false)
  const duplicate = d.samples.some((s) => s.code.toLowerCase() === String(v.code).trim().toLowerCase() && s.id !== item.id)
  const errors = {
    code: !String(v.code).trim() ? 'Enter a sample ID.' : duplicate && 'This sample ID is already used.',
    siteId: !v.siteId && 'Choose a sampling site.',
  }
  const valid = !errors.code && !errors.siteId
  const set = (k) => (e) => setV((s) => ({ ...s, [k]: e.target.value }))

  const save = (e) => {
    e.preventDefault()
    setTried(true)
    if (!valid) return
    const { id, ...data } = { ...v, code: String(v.code).trim() }
    if (id) db.update('samples', id, data)
    else db.add('samples', data)
    onClose()
  }

  return (
    <Modal
      title={item.id ? `Edit ${item.code}` : 'Register sample'}
      onClose={onClose}
      footer={
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose}>
            Cancel
          </button>
          <button type="submit" form="sample-form" className={BTN}>
            {item.id ? 'Save changes' : 'Register'}
          </button>
        </>
      }
    >
      <form id="sample-form" onSubmit={save} noValidate className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Sample ID" required error={tried && errors.code}>
          <input value={v.code} onChange={set('code')} className={INPUT} />
        </Field>
        <Field label="Status (chain of custody)">
          <select value={v.status} onChange={set('status')} className={INPUT}>
            {SAMPLE_STATUS.map((s) => (
              <option key={s}>{s}</option>
            ))}
          </select>
        </Field>
        <Field label="Sampling site" required error={tried && errors.siteId} className="sm:col-span-2">
          <select
            value={v.siteId}
            onChange={(e) => {
              const site = d.sites.find((s) => s.id === e.target.value)
              setV((s) => ({ ...s, siteId: e.target.value, type: site?.sampleType || s.type }))
            }}
            className={INPUT}
          >
            {d.projects.map((p) => (
              <optgroup key={p.id} label={p.name}>
                {d.sites
                  .filter((s) => s.projectId === p.id)
                  .map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.name}
                    </option>
                  ))}
              </optgroup>
            ))}
          </select>
        </Field>
        <Field label="Sample type">
          <select value={v.type} onChange={set('type')} className={INPUT}>
            {SAMPLE_TYPES.map((t) => (
              <option key={t}>{t}</option>
            ))}
          </select>
        </Field>
        <Field label="Collection date">
          <input type="date" value={v.collectedOn} onChange={set('collectedOn')} className={INPUT} />
        </Field>
        <Field label="Depth (m)">
          <input inputMode="decimal" value={v.depth} onChange={set('depth')} className={INPUT} />
        </Field>
        <Field label="Preservation method">
          <input value={v.preservation} onChange={set('preservation')} className={INPUT} placeholder="e.g. HNO₃, 4 °C" />
        </Field>
        <Field label="Collector" className="sm:col-span-2">
          <input value={v.collector} onChange={set('collector')} className={INPUT} />
        </Field>
        <Field label="Notes" className="sm:col-span-2">
          <textarea rows={2} value={v.notes} onChange={set('notes')} className={INPUT} />
        </Field>
      </form>
    </Modal>
  )
}
