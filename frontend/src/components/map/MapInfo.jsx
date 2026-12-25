import { MapPin, MousePointerClick, Ruler, Search } from 'lucide-react'
import { BOX } from '../box.js'
import { COUNTS } from './MapCanvas.jsx'

const CARD = `p-4 ${BOX}`
const HEADING = 'font-display text-[18px] font-semibold leading-tight text-ink'

// Area: Bangladesh Bureau of Statistics.
const FACTS = [
  [COUNTS.divisions, 'divisions'],
  [COUNTS.districts, 'districts'],
  [COUNTS.rivers, 'rivers drawn'],
  ['147,570', 'km² in area'],
]

const STEPS = [
  [MousePointerClick, 'Click the map to see the district and its coordinates.'],
  [Search, 'Search for a town, river or village by name.'],
  [Ruler, 'Open Measure for distances, areas or a circle around a factory.'],
]

// Places described in published research and reports. Positions are approximate.
const PLACES = [
  { name: 'Hazaribagh', metals: ['Cr'], text: 'Tanneries worked by the Buriganga until 2017.', point: { lat: 23.735, lng: 90.365 } },
  { name: 'Hemayetpur, Savar', metals: ['Cr'], text: 'The tanneries moved to this estate beside the Dhaleshwari.', point: { lat: 23.777, lng: 90.243 } },
  { name: 'Sitakunda', metals: ['Pb', 'Cd'], text: 'Old ships are broken up on the beach here.', point: { lat: 22.5, lng: 91.725 } },
  { name: 'Chandpur', metals: ['As'], text: 'Very high arsenic in tube wells (BGS, DPHE 2001).', point: { lat: 23.233, lng: 90.663 }, zoom: 10 },
]

export function MapFacts() {
  return (
    <aside aria-labelledby="map-facts" className="grid h-full auto-rows-fr gap-4">
      <div className={CARD}>
        <h2 id="map-facts" className={HEADING}>Bangladesh at a glance</h2>
        <dl className="mt-3 grid grid-cols-2 gap-x-3 gap-y-3">
          {FACTS.map(([value, label]) => (
            <div key={label} className="flex flex-col-reverse">
              <dt className="text-[12px] text-ink/70">{label}</dt>
              <dd className="font-display text-[22px] font-semibold leading-tight text-leaf-700">{value} </dd>
            </div>
          ))}
        </dl>
      </div>
      <div className={CARD}>
        <h2 className={HEADING}>How to use the map</h2>
        <ul className="mt-3 space-y-2.5">
          {STEPS.map(([Icon, text]) => (
            <li key={text} className="flex gap-2.5 text-[12.5px] leading-snug text-ink/85">
              <Icon className="mt-px h-4 w-4 shrink-0 text-[#0b7a86]" aria-hidden="true" /> {text}
            </li>
          ))}
        </ul>
      </div>
    </aside>
  )
}

export function KnownPlaces({ onShow }) {
  return (
    <aside aria-labelledby="map-places" className={`flex h-full flex-col ${CARD}`}>
      <h2 id="map-places" className={HEADING}>Places to know</h2>
      <p className="mt-1.5 text-[12.5px] leading-snug text-ink/75">Where heavy metals are a known concern. Click one to see it.</p>
      <ul className="mt-3 grid flex-1 auto-rows-fr gap-2">
        {PLACES.map((place) => (
          <li key={place.name}>
            <button type="button" onClick={() => onShow(place)} className="flex h-full w-full flex-col justify-center rounded-lg border border-ink/10 bg-white p-3 text-left transition hover:border-leaf-500 hover:bg-mint">
              <span className="flex items-center gap-1.5 text-[13px] font-semibold text-ink">
                <MapPin className="h-4 w-4 shrink-0 text-[#c4561c]" aria-hidden="true" />
                <span className="flex-1">{place.name}</span>
                {place.metals.map((m) => <span key={m} className="rounded-md bg-leaf-600 px-1.5 py-0.5 text-[11px] text-white">{m}</span>)}
              </span>
              <span className="mt-1 block text-[12px] leading-snug text-ink/75">{place.text}</span>
            </button>
          </li>
        ))}
      </ul>
      <p className="mt-3 text-[11px] leading-snug text-ink/65">From published research, not MetalIndex measurements. Positions are approximate.</p>
    </aside>
  )
}
