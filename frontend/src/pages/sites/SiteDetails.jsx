import { useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Archive, ArchiveRestore, ClipboardList, History, Layers, Lock, MapPin, Pencil, Trash2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { can as allowed } from '../../lib/access.js'
import { toDms } from '../../lib/coordinates.js'
import { fmtDay, fmtNumber, fmtTime, labelOf } from '../../lib/research.js'
import { colorOfType, coverOf, detailsOf, ENVIRONMENTS, POOR_M, PURPOSES, SITE_TYPES, SOURCES, SURFACES } from '../../lib/sites.js'
import { useCountries } from '../../data/countries.js'
import { BTN, BTN_DANGER, BTN_GHOST, DataTable, Empty, Field, INPUT, PageHeader, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, Section } from '../../components/access/ui.jsx'
import ActivityLines from '../../components/project/ActivityLines.jsx'
import { BoundaryMap } from '../../components/project/StudyArea.jsx'
import { Details } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LINK, Status } from '../../components/research/RecordPage.jsx'
import SiteSurroundings from '../../components/gis/SiteSurroundings.jsx'
import { SITES_HOME, WithSite } from '../../components/site/frame.jsx'
import SiteSamples from '../../components/samples/SiteSamples.jsx'
import { Warnings } from '../../components/site/SiteLocation.jsx'
import SiteNotes from '../../components/site/SiteNotes.jsx'
import SitePhotos, { SitePicture } from '../../components/site/SitePhotos.jsx'

function Position({ site }) {
  const { p } = useWorkspace()
  const countries = useCountries()
  const { id, site_name: name, latitude: lat, longitude: lng, site_type: type, site_code: code } = site
  const { id: photoId, caption } = site.cover ?? {}
  const points = useMemo(() => [{ id, name, lat, lng, color: colorOfType(type), lines: [code], photo: coverOf({ id, site_name: name, cover: photoId ? { id: photoId, caption } : null }) }], [id, name, lat, lng, type, code, photoId, caption])
  const place = [site.address, site.village, site.union_ward, site.subdistrict, site.district, site.division, site.postal_code, countries.find(([code]) => code === site.country)?.[1]].filter(Boolean).join(', ')
  return (
    <Section icon={MapPin} title="Location">
      <div className="space-y-4 p-4 sm:px-5">
        <BoundaryMap points={points} label={`Location of ${site.site_name}`} />
        <Details
          rows={[
            ['Decimal degrees', `${site.latitude.toFixed(7)}, ${site.longitude.toFixed(7)}`, true], ['Degrees', `${toDms(site.latitude, 'latitude')} ${toDms(site.longitude, 'longitude')}`, true],
            ['Source', site.coordinate_source && labelOf(SOURCES, site.coordinate_source)], ['Accuracy', site.coordinate_accuracy === null ? null : `${fmtNumber(site.coordinate_accuracy, p)} m${site.coordinate_accuracy > POOR_M ? `, worse than ${POOR_M} m` : ''}`],
            ['Elevation', site.elevation === null ? null : `${fmtNumber(site.elevation, p)} m`], ['Measured', site.coordinates_captured_at && fmtTime(site.coordinates_captured_at, p)], ['Area', place, true],
          ]}
        />
      </div>
    </Section>
  )
}

function Facts({ site }) {
  const { p } = useWorkspace()
  const cover = coverOf(site)
  return (
    <Section icon={ClipboardList} title="About">
      {cover && <SitePicture key={cover.url} {...cover} className="h-56 w-full object-cover" />}
      <div className="px-4 pb-4 pt-2 sm:px-5">
        <Details
          rows={[
            ['Project', <Link key="p" to={`/dashboard/projects/${site.project.id}`} className={LINK}>{site.project.name}</Link>], ['Field code', site.field_code], site.plan && ['Sampling plan', <Link key="s" to={`/dashboard/sampling-plans/${site.plan.id}`} className={LINK}>{site.plan.name}, version {site.plan.version_number}, {site.plan.label}</Link>], ['Type', site.site_type === 'other' ? site.type_description : labelOf(SITE_TYPES, site.site_type)], ['Purpose', site.purpose && labelOf(PURPOSES, site.purpose)],
            ['Sampled', labelOf(ENVIRONMENTS, site.sampling_environment)], ['Land use', site.land_use],
            ...detailsOf(site.site_type).map(({ key, label, unit, options }) => {
              const value = site.details[key]
              return [label, value == null ? null : options ? labelOf(options, value) : `${value}${unit ? ` ${unit}` : ''}`]
            }),
            ['Samples', String(site.samples_count)], ['Registered', `${fmtDay(site.created_at, p)}${site.created_by ? `, ${site.created_by}` : ''}`],
            ['Pollution sources', site.pollution_sources, true], ['Description', site.description, true], site.sees_internal && ['How to get there', site.access_directions, true],
          ]}
        />
      </div>
    </Section>
  )
}

function Depths({ site }) {
  return (
    <Section icon={Layers} title="Planned depths">
      {site.depths.length === 0 ? <Empty icon={Layers} title="No depths planned" /> : (
        <DataTable>
          <thead className="border-b border-ink/8"><tr>{['Depth', 'In metres', 'Measured from'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
          <tbody className="divide-y divide-ink/6">{site.depths.map((d) => <tr key={d.id}><td className={TD}>{d.min_depth}–{d.max_depth} {d.unit}</td><td className={TD}>{d.min_depth_m}–{d.max_depth_m} m</td><td className={TD}>{labelOf(SURFACES, d.measured_from)}</td></tr>)}</tbody>
        </DataTable>
      )}
    </Section>
  )
}

function SiteHistory({ site, version }) {
  const [page, setPage] = useState(1)
  const request = useApi(`/sites/${site.id}/history`, { page }, `${site.id}`)
  const [seen, setSeen] = useState(version)
  if (seen !== version) {
    setSeen(version)
    request.reload()
  }
  return (
    <Section icon={History} title="History">
      <Loadable request={request} empty={<Empty icon={History} title="Nothing has happened yet" />}>{(entries) => <ActivityLines entries={entries} changes />}</Loadable>
      {(request.meta?.last_page ?? 1) > 1 && <Pagination meta={request.meta} onPage={setPage} />}
    </Section>
  )
}

function Page({ site, setSite, reload, summary, user }) {
  const navigate = useNavigate()
  const [message, setMessage] = useState('')
  const [dialog, setDialog] = useState(null)
  const [code, setCode] = useState('')
  const [changes, setChanges] = useState(0)
  const { can } = site
  const close = () => { setDialog(null); setCode('') }
  const post = (action) => async (values) => {
    const { data } = await api.post(`/sites/${site.id}/${action}`, values)
    close()
    setSite(data.data)
    setMessage(data.message)
  }
  const changed = () => { setChanges((n) => n + 1); reload() }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={MapPin} title={site.site_name} desc={<span className="flex flex-wrap items-center gap-2">{site.site_code} <Status value={site.site_status} /></span>}>
        {can.update && <Link to="edit" className={BTN}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</Link>}
        {can.restore && <button type="button" className={BTN_GHOST} onClick={() => setDialog('restore')}><ArchiveRestore className="h-4 w-4" aria-hidden="true" /> Restore</button>}
        {can.archive && <button type="button" className={BTN_GHOST} onClick={() => setDialog('archive')}><Archive className="h-4 w-4" aria-hidden="true" /> Archive</button>}
        {can.delete && <button type="button" className={BTN_DANGER} onClick={() => setDialog('delete')}><Trash2 className="h-4 w-4" aria-hidden="true" /> Delete</button>}
      </PageHeader>
      <Notice ok>{message}</Notice>
      {site.site_status === 'archived' && <p role="status" className="flex items-center gap-2 rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-2.5 text-[13px] text-amber-900"><Lock className="h-4 w-4 shrink-0" aria-hidden="true" /> This site is archived: it can be read, but not changed. A Project Manager can restore it.</p>}
      <Warnings rows={site.warnings?.map((w) => w.message)} />
      <div className="grid gap-5 xl:grid-cols-2">
        <Position site={site} />
        <Facts site={site} />
      </div>
      {allowed(user, 'gis.view') && <SiteSurroundings site={site} />}
      {allowed(user, 'samples.view') && <SiteSamples site={site} onChange={reload} />}
      <SitePhotos site={site} onChange={changed} />
      <div className="grid gap-5 xl:grid-cols-2">
        <SiteNotes site={site} onChange={changed} />
        <Depths site={site} />
      </div>
      <SiteHistory site={site} version={`${site.version}-${site.site_status}-${changes}`} />
      {dialog === 'archive' && <ConfirmDialog title={`Archive ${site.site_code}?`} confirmLabel="Archive" reason="optional" consequences={['It disappears from the list and cannot be changed or sampled.', 'Nothing is deleted. It can be restored, and its ID is never used again.']} onConfirm={post('archive')} onClose={close} />}
      {dialog === 'restore' && <ConfirmDialog title={`Restore ${site.site_code}?`} confirmLabel="Restore" consequences={['It is in the list again and can be changed.']} onConfirm={post('restore')} onClose={close} />}
      {dialog === 'delete' && (
        <ConfirmDialog
          title={`Delete ${site.site_code} permanently?`} confirmLabel="Delete" danger disabled={code !== site.site_code} consequences={['Its photos, notes and depths are deleted. This cannot be undone.', 'The ID is never used again.']} onClose={close}
          onConfirm={async () => { await api.delete(`/sites/${site.id}`, { data: { code } }); summary.reload(); navigate(SITES_HOME, { replace: true }) }}
        >
          <Field label={`Type ${site.site_code} to confirm`}><input value={code} onChange={(e) => setCode(e.target.value)} autoComplete="off" className={INPUT} /></Field>
        </ConfirmDialog>
      )}
    </div>
  )
}

export default function SiteDetails() {
  return <WithSite>{(context) => <Page {...context} />}</WithSite>
}
