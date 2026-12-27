import { lazy, Suspense, useId, useRef, useState } from 'react'
import { MapPin, PenLine, Trash2, Undo2, Upload } from 'lucide-react'
import { api } from '../../lib/api.js'
import { formatArea } from '../../lib/geo.js'
import { boundaryArea, toPolygon } from '../../lib/projects.js'
import { useCountries } from '../../data/countries.js'
import { BTN, BTN_GHOST, Empty, Field } from '../dashboard/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { Details, toBody } from '../research/fields.jsx'
import { useWorkspace } from '../research/context.js'
import SavedForm from './SavedForm.jsx'

const SiteMap = lazy(() => import('../dashboard/SiteMap.jsx'))
const LAND_USE = ['Agriculture', 'Industry', 'Residential', 'Commercial', 'Mining', 'Forest', 'Wetland', 'River and floodplain', 'Coast', 'Waste disposal', 'Mixed']
const MAX_BYTES = 1000000 // the API refuses more

export function BoundaryMap(props) {
  return <Suspense fallback={<div className="h-72 rounded-xl bg-ink/6" />}><SiteMap className="h-72 sm:h-80" {...props} /></Suspense>
}

/** The outline as GeoJSON: drawn corner by corner, or from a file. */
function BoundaryField({ value, onChange, error }) {
  const [corners, setCorners] = useState(null) // while drawing
  const [failure, setFailure] = useState('')
  const input = useRef(null)
  const upload = async (file) => {
    input.current.value = ''
    if (!file) return
    setFailure('')
    if (file.size > MAX_BYTES) return setFailure('This file is larger than 1 MB. Simplify the outline first.')
    try {
      const geojson = JSON.parse(await file.text())
      boundaryArea(geojson)
      setCorners(null)
      onChange(geojson)
    } catch {
      setFailure('This is not a GeoJSON file with a polygon.')
    }
    return undefined
  }
  const finish = () => {
    onChange(toPolygon(corners))
    setCorners(null)
  }
  return (
    <fieldset className="space-y-2.5 sm:col-span-2">
      <legend className="text-[12.5px] font-semibold text-ink">Boundary <span className="font-normal text-ink/65">(optional)</span></legend>
      <div className="flex flex-wrap items-center gap-2">
        {corners === null ? (
          <>
            <button type="button" className={BTN_GHOST} onClick={() => { setCorners([]); setFailure('') }}><PenLine className="h-4 w-4" aria-hidden="true" /> {value ? 'Draw again' : 'Draw on the map'}</button>
            <label className={`${BTN_GHOST} cursor-pointer focus-within:ring-2 focus-within:ring-leaf-600`}>
              <Upload className="h-4 w-4" aria-hidden="true" /> Upload GeoJSON
              <input ref={input} type="file" className="sr-only" accept=".geojson,.json,application/geo+json,application/json" onChange={(e) => upload(e.target.files[0])} />
            </label>
            {value && <button type="button" className={BTN_GHOST} onClick={() => onChange(null)}><Trash2 className="h-4 w-4" aria-hidden="true" /> Remove boundary</button>}
          </>
        ) : (
          <>
            <button type="button" className={BTN} disabled={corners.length < 3} onClick={finish}>Finish outline</button>
            <button type="button" className={BTN_GHOST} disabled={!corners.length} onClick={() => setCorners(corners.slice(0, -1))}><Undo2 className="h-4 w-4" aria-hidden="true" /> Undo corner</button>
            <button type="button" className={BTN_GHOST} onClick={() => setCorners(null)}>Stop drawing</button>
          </>
        )}
      </div>
      <p role="status" className="text-[12.5px] text-ink/75">
        {corners !== null ? `Click the corners on the map, one after the other. ${corners.length} so far, at least 3.` : value ? `Area: ${formatArea(boundaryArea(value))}, measured on the surface of the Earth.` : 'No boundary yet. The limit for a file is 1 MB and 2,000 points.'}
      </p>
      {(failure || error) && <p role="alert" className="text-[12.5px] text-red-600">{failure || error}</p>}
      <BoundaryMap className="h-80 sm:h-[30rem]" label="Boundary of the study area" outline={corners === null ? value : null} corners={corners} onPick={corners === null ? undefined : ({ lat, lng }) => setCorners((c) => [...c, { lat, lng }])} />
    </fieldset>
  )
}

const FIELDS = ['name', 'description', 'country', 'division', 'district', 'subdistrict', 'land_use', 'pollution_sources']

export function StudyAreaForm({ project, ...form }) {
  const { org } = useWorkspace()
  const countries = useCountries()
  const list = useId()
  const area = project.study_area
  const [version] = useState(area?.version ?? null)
  const initial = { ...Object.fromEntries(FIELDS.map((key) => [key, area?.[key] ?? ''])), country: area?.country ?? org.country ?? '', boundary: area?.boundary ?? null }
  return (
    <SavedForm initial={initial} send={(values) => api.put(`/projects/${project.id}/study-area`, { ...toBody(values), version })} {...form}>
      {({ values, errors, bind, set }) => (
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Name" required error={errors.name} hint="For example: Buriganga river between Sadarghat and Hazaribagh." className="sm:col-span-2"><input maxLength={255} {...bind('name')} /></Field>
          <Field label="Description" error={errors.description} className="sm:col-span-2"><textarea rows={3} maxLength={5000} {...bind('description')} /></Field>
          <Field label="Country" required error={errors.country}><select {...bind('country')}><option value="">Choose</option><Options list={countries} /></select></Field>
          <Field label="Division or state" error={errors.division}><input maxLength={100} {...bind('division')} /></Field>
          <Field label="District" error={errors.district}><input maxLength={100} {...bind('district')} /></Field>
          <Field label="Sub-district or upazila" error={errors.subdistrict}><input maxLength={100} {...bind('subdistrict')} /></Field>
          <Field label="Main land use" error={errors.land_use} className="sm:col-span-2"><input list={list} maxLength={100} {...bind('land_use')} /></Field>
          <datalist id={list}>{LAND_USE.map((use) => <option key={use} value={use} />)}</datalist>
          <Field label="Known pollution sources" error={errors.pollution_sources} hint="For example: tanneries, battery recycling, a landfill." className="sm:col-span-2"><textarea rows={2} maxLength={2000} {...bind('pollution_sources')} /></Field>
          <BoundaryField value={values.boundary} onChange={(boundary) => set('boundary', boundary)} error={errors.boundary} />
        </div>
      )}
    </SavedForm>
  )
}

/** full: with every detail; otherwise the short version of the overview. */
export function StudyAreaView({ area, full = false, action }) {
  const countries = useCountries()
  if (!area) return <Empty icon={MapPin} title="No study area yet">{action ?? 'A Project Manager describes where the study takes place.'}</Empty>
  const place = [area.subdistrict, area.district, area.division, countries.find(([code]) => code === area.country)?.[1]].filter(Boolean).join(', ')
  return (
    <div className="space-y-4 p-4 sm:px-5">
      {area.boundary ? <BoundaryMap outline={area.boundary} label={`Boundary of ${area.name}`} /> : <p className="rounded-xl bg-mint/70 px-4 py-3 text-[13px] text-ink/75">No boundary was drawn or uploaded.</p>}
      <Details
        rows={[
          ['Name', area.name], ['Area', area.area_km2 === null ? null : formatArea(Number(area.area_km2))], ['Place', place, true],
          ...(full ? [['Main land use', area.land_use], ['Pollution sources', area.pollution_sources], ['Description', area.description, true]] : []),
        ]}
      />
    </div>
  )
}
