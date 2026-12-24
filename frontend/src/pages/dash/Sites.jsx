import { useMemo, useState } from 'react'
import { MapPin, Plus, Pencil, Trash2 } from 'lucide-react'
import { useDB, db, indexBy } from '../../data/store.js'
import { SAMPLE_TYPES } from '../../data/reference.js'
import { useSearchQuery } from '../../hooks/useSearchQuery.js'
import SiteMap from '../../components/dashboard/SiteMap.jsx'
import { PANEL, INPUT, BTN, BTN_GHOST, ICON_BTN, TH, TD, PageHeader, Modal, Field, SearchBox, Empty, SampleDataNote, confirmDelete } from '../../components/dashboard/ui.jsx'

const PROJECT_COLORS = ['#1a68c0', '#4a862c', '#f2702f', '#6a3fb0', '#0b7a86', '#c46a14', '#e5262b']

export default function Sites() {
  const d = useDB()
  const [q, setQ] = useSearchQuery()
  const [editing, setEditing] = useState(null)
  const projects = indexBy(d.projects)
  const color = Object.fromEntries(d.projects.map((p, i) => [p.id, PROJECT_COLORS[i % PROJECT_COLORS.length]]))
  const sampleCount = useMemo(() => {
    const c = {}
    for (const s of d.samples) c[s.siteId] = (c[s.siteId] || 0) + 1
    return c
  }, [d.samples])

  const rows = d.sites.filter((s) => `${s.name} ${projects[s.projectId]?.name || ''}`.toLowerCase().includes(q.toLowerCase()))
  const points = useMemo(
    () => rows.map((s) => ({ ...s, color: color[s.projectId], lines: [projects[s.projectId]?.name || '', s.sampleType, `${s.lat.toFixed(4)}, ${s.lng.toFixed(4)}`] })),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [d.sites, d.projects, q],
  )

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={MapPin} title="Sampling Sites" desc="Where samples are collected — coordinates, sample type and project.">
        <button type="button" className={BTN} disabled={!d.projects.length} onClick={() => setEditing({})} title={d.projects.length ? undefined : 'Create a project first'}>
          <Plus className="h-4 w-4" /> New site
        </button>
      </PageHeader>
      <SampleDataNote show={d.sample} />

      <div className="grid gap-5 xl:grid-cols-12">
        <div className={`${PANEL} p-3 xl:col-span-5`}>
          <SiteMap points={points} className="h-80 xl:h-full xl:min-h-110" label="Map of sampling sites in Bangladesh" />
        </div>

        <div className={`${PANEL} xl:col-span-7`}>
          <div className="border-b border-ink/8 p-4">
            <SearchBox value={q} onChange={setQ} placeholder="Search sites" />
          </div>
          {rows.length ? (
            <div className="overflow-x-auto">
              <table className="w-full min-w-150">
                <thead>
                  <tr className="border-b border-ink/8">
                    <th className={TH}>Site</th>
                    <th className={TH}>Project</th>
                    <th className={TH}>Sample type</th>
                    <th className={TH}>Coordinates</th>
                    <th className={`${TH} text-right`}>Samples</th>
                    <th className={TH}>
                      <span className="sr-only">Actions</span>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((s) => (
                    <tr key={s.id} className="border-b border-ink/6 last:border-0 hover:bg-mint/40">
                      <td className={`${TD} font-semibold`}>
                        <span className="mr-2 inline-block h-2.5 w-2.5 rounded-full align-middle" style={{ background: color[s.projectId] }} />
                        {s.name}
                      </td>
                      <td className={TD}>{projects[s.projectId]?.name || '—'}</td>
                      <td className={TD}>{s.sampleType}</td>
                      <td className={`${TD} whitespace-nowrap tabular-nums text-ink/70`}>
                        {s.lat.toFixed(4)}, {s.lng.toFixed(4)}
                      </td>
                      <td className={`${TD} text-right tabular-nums`}>{sampleCount[s.id] || 0}</td>
                      <td className={`${TD} whitespace-nowrap text-right`}>
                        <button type="button" className={ICON_BTN} aria-label={`Edit ${s.name}`} onClick={() => setEditing(s)}>
                          <Pencil className="h-4 w-4" />
                        </button>
                        <button
                          type="button"
                          className={`${ICON_BTN} hover:text-red-600`}
                          aria-label={`Delete ${s.name}`}
                          onClick={() => confirmDelete(`“${s.name}” and its samples and results`) && db.remove('sites', s.id)}
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : (
            <Empty icon={MapPin} title={d.sites.length ? 'No matching sites' : 'No sampling sites yet'}>
              {d.projects.length ? 'Add a site and pick its location on the map.' : 'Create a project first, then add its sampling sites.'}
            </Empty>
          )}
        </div>
      </div>

      {editing && <SiteForm item={editing} projects={d.projects} onClose={() => setEditing(null)} />}
    </div>
  )
}

function SiteForm({ item, projects, onClose }) {
  const [v, setV] = useState({
    name: '',
    projectId: projects[0]?.id || '',
    sampleType: 'Surface Water',
    lat: '',
    lng: '',
    elevation: '',
    description: '',
    ...item,
  })
  const [tried, setTried] = useState(false)
  const lat = parseFloat(v.lat)
  const lng = parseFloat(v.lng)
  const errors = {
    name: !String(v.name).trim() && 'Enter a site name.',
    projectId: !v.projectId && 'Choose a project.',
    lat: !(lat >= -90 && lat <= 90) && 'Latitude must be between −90 and 90.',
    lng: !(lng >= -180 && lng <= 180) && 'Longitude must be between −180 and 180.',
  }
  const valid = !Object.values(errors).some(Boolean)
  const set = (k) => (e) => setV((s) => ({ ...s, [k]: e.target.value }))
  const picked = Number.isFinite(lat) && Number.isFinite(lng) ? { lat, lng } : null

  const save = (e) => {
    e.preventDefault()
    setTried(true)
    if (!valid) return
    const { id, ...data } = { ...v, lat, lng }
    if (id) db.update('sites', id, data)
    else db.add('sites', data)
    onClose()
  }

  return (
    <Modal
      wide
      title={item.id ? 'Edit sampling site' : 'New sampling site'}
      onClose={onClose}
      footer={
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose}>
            Cancel
          </button>
          <button type="submit" form="site-form" className={BTN}>
            {item.id ? 'Save changes' : 'Add site'}
          </button>
        </>
      }
    >
      <form id="site-form" onSubmit={save} noValidate className="grid gap-4 md:grid-cols-2">
        <div className="space-y-3.5">
          <Field label="Site name" required error={tried && errors.name}>
            <input value={v.name} onChange={set('name')} className={INPUT} />
          </Field>
          <Field label="Project" required error={tried && errors.projectId}>
            <select value={v.projectId} onChange={set('projectId')} className={INPUT}>
              {projects.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.name}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Sample type">
            <select value={v.sampleType} onChange={set('sampleType')} className={INPUT}>
              {SAMPLE_TYPES.map((t) => (
                <option key={t}>{t}</option>
              ))}
            </select>
          </Field>
          <div className="grid grid-cols-2 gap-3">
            <Field label="Latitude" required error={tried && errors.lat}>
              <input inputMode="decimal" value={v.lat} onChange={set('lat')} className={INPUT} placeholder="23.7046" />
            </Field>
            <Field label="Longitude" required error={tried && errors.lng}>
              <input inputMode="decimal" value={v.lng} onChange={set('lng')} className={INPUT} placeholder="90.4066" />
            </Field>
          </div>
          <Field label="Elevation (m)">
            <input inputMode="decimal" value={v.elevation} onChange={set('elevation')} className={INPUT} />
          </Field>
          <Field label="Location description">
            <textarea rows={2} value={v.description} onChange={set('description')} className={INPUT} />
          </Field>
        </div>
        <div>
          <p className="mb-1 text-[12.5px] font-semibold text-ink">Pick on the map</p>
          <SiteMap
            className="h-72 md:h-[calc(100%-1.5rem)]"
            picked={picked}
            onPick={({ lat: la, lng: ln }) => setV((s) => ({ ...s, lat: la.toFixed(5), lng: ln.toFixed(5) }))}
            label="Click to set the site location"
          />
        </div>
      </form>
    </Modal>
  )
}
