import { useEffect, useRef } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { MapPin, Flame, Crosshair, Spline, CircleDot, Ruler, Layers3, Group, Atom, Sigma, Landmark, Waves, Droplets, Route, Factory, Sprout } from 'lucide-react'
import Reveal from '../Reveal.jsx'
import AnimatedHeading from '../AnimatedHeading.jsx'
import { BOX, BOX_HOVER, BOX_LIFT } from '../box.js'

// GIS capabilities as listed in the README. No sample sites are plotted until real project data exists.
const LAYER_GROUPS = [
  [
    'Data layers',
    [
      ['Sampling Sites', MapPin, 'bg-leaf-600/12 text-leaf-700'],
      ['Pollution Levels', Flame, 'bg-[#f2702f]/12 text-[#c4561c]'],
      ['Heavy Metal Concentrations', Atom, 'bg-[#2f8fc9]/12 text-[#1d6fa8]'],
      ['Pollution Indices', Sigma, 'bg-[#0b7a86]/12 text-[#0b7a86]'],
    ],
  ],
  [
    'Base layers',
    [
      ['Administrative Boundaries', Landmark, 'bg-ink/8 text-ink/70'],
      ['Rivers', Waves, 'bg-[#38bdf0]/15 text-[#1a68c0]'],
      ['Lakes', Droplets, 'bg-[#38bdf0]/15 text-[#1a68c0]'],
      ['Roads', Route, 'bg-ink/8 text-ink/70'],
      ['Industrial Areas', Factory, 'bg-[#7d8b99]/15 text-[#46556a]'],
      ['Agricultural Areas', Sprout, 'bg-[#6aa833]/15 text-leaf-700'],
      ['Custom Layers', Layers3, 'bg-[#8a5a2e]/12 text-[#8a5a2e]'],
    ],
  ],
]

const TOOLS = [
  ['Marker clustering', Group],
  ['Heatmaps', Flame],
  ['Hotspot detection', Crosshair],
  ['Spatial interpolation', Spline],
  ['Contour maps', CircleDot],
  ['Buffer & distance analysis', Ruler],
]

function LeafletMap() {
  const el = useRef(null)

  useEffect(() => {
    const map = L.map(el.current, {
      // Bangladesh
      center: [23.7, 90.35],
      zoom: 7,
      minZoom: 5.5,
      zoomSnap: 0.25,
      zoomDelta: 0.5,
      maxBounds: [
        [19.0, 85.0],
        [28.5, 95.5],
      ],
      maxBoundsViscosity: 0.8,
      scrollWheelZoom: false,
      attributionControl: false, // credited below the map instead
    })
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map)
    // Leaflet measures its container on init; re-measure once layout settles.
    // Fit the whole of Bangladesh in view (re-measure first, once layout settles).
    const BANGLADESH = [
      [20.55, 88.0],
      [26.65, 92.7],
    ]
    const fit = () => {
      map.invalidateSize()
      map.fitBounds(BANGLADESH, { paddingTopLeft: [20, 60], paddingBottomRight: [20, 20] })
    }
    fit()
    const t = setTimeout(fit, 300)
    // Refit whenever the box changes size, so the whole country always shows.
    const ro = new ResizeObserver(() => fit())
    ro.observe(el.current)
    return () => {
      clearTimeout(t)
      ro.disconnect()
      map.remove()
    }
  }, [])

  return <div ref={el} className="h-full w-full" role="application" aria-label="Interactive map of Bangladesh" />
}

export default function MapSection() {
  return (
    <section id="map" aria-labelledby="map-heading" className="mx-auto max-w-370 scroll-mt-24 px-4 pt-10 sm:px-6 lg:px-10">
      <div className="grid gap-6 lg:grid-cols-12 lg:items-stretch">
        <Reveal className="min-w-0 lg:col-span-4">
          <p className="text-[11px] font-semibold uppercase tracking-[0.12em] text-ink">GIS &amp; Spatial Intelligence</p>
          <AnimatedHeading
            id="map-heading"
            className="mt-1 font-display text-[24px] font-semibold leading-tight text-ink xl:text-[26px]"
            parts={[['See where pollution is —'], ['and where it’s going', true]]}
          />
          <p className="mt-3 text-[13px] leading-relaxed text-ink/80">
            Measurements are linked to geographic coordinates, processed spatially and turned into pollution maps for environmental
            interpretation.
          </p>

          <ul className="mt-5 grid grid-cols-2 gap-2">
            {TOOLS.map(([name, Icon], i) => (
              <Reveal
                as="li"
                key={name}
                delay={i * 60}
                className={`group flex items-center gap-2 px-3 py-2.5 ${BOX} ${BOX_HOVER} hover:-translate-y-0.5`}
              >
                <span className="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-leaf-600/10 text-leaf-700 transition group-hover:bg-leaf-600 group-hover:text-white">
                  <Icon className="h-4 w-4" aria-hidden="true" />
                </span>
                <span className="text-xs font-medium text-ink">{name}</span>
              </Reveal>
            ))}
          </ul>

          <div className={`mt-4 min-w-0 p-3 ${BOX}`}>
            <p className="mb-2 flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-[0.12em] text-ink">
              <Layers3 className="h-3.5 w-3.5 text-leaf-600" aria-hidden="true" /> Supported map layers
            </p>
            <div className="space-y-1.5">
              {LAYER_GROUPS.map(([group, items], g) => (
                <div key={group} className="flex items-center gap-2">
                  <span className="w-9 shrink-0 text-[8.5px] font-semibold uppercase leading-tight tracking-[0.12em] text-ink/45">
                    {group.replace(' layers', '')}
                  </span>
                  <div className="marquee relative min-w-0 flex-1 overflow-hidden mask-[linear-gradient(to_right,transparent,#000_8%,#000_92%,transparent)] motion-reduce:mask-none">
                    <ul
                      className="marquee-track flex w-max gap-1.5 py-0.5 motion-reduce:w-auto motion-reduce:flex-wrap"
                      style={{ animationDuration: `${items.length * 4.5}s`, animationDirection: g % 2 ? 'reverse' : 'normal' }}
                      aria-label={group}
                    >
                      {[...items, ...items].map(([label, Icon, tone], i) => {
                        const copy = i >= items.length
                        return (
                          <li
                            key={`${label}-${i}`}
                            aria-hidden={copy || undefined}
                            className={`group inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white py-0.5 pl-0.5 pr-2.5 ring-1 ring-ink/8 transition hover:ring-leaf-500/40 ${copy ? 'motion-reduce:hidden' : ''}`}
                          >
                            <span className={`grid h-5 w-5 place-items-center rounded-full transition group-hover:scale-110 ${tone}`}>
                              <Icon className="h-3 w-3" aria-hidden="true" />
                            </span>
                            <span className="whitespace-nowrap text-[10.5px] font-medium text-ink/85">{label}</span>
                          </li>
                        )
                      })}
                    </ul>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </Reveal>

        <div className="relative flex flex-col lg:col-span-8">
        <Reveal delay={120} className="relative h-90 overflow-hidden rounded-2xl ring-1 ring-ink/10 shadow-[0_18px_40px_-22px_rgba(15,52,69,0.5)] sm:h-105 lg:h-auto lg:min-h-105 lg:flex-1">
          <LeafletMap />

          {/* empty state: honest about there being no data yet */}
          <div className="pointer-events-none absolute left-14 right-3 top-3 z-500 flex w-fit items-center gap-2 rounded-xl bg-white/95 px-3 py-2 text-xs text-ink shadow-md backdrop-blur">
            <span className="relative flex h-2.5 w-2.5">
              <span className="absolute inset-0 animate-ping rounded-full bg-leaf-500/60" />
              <span className="relative h-2.5 w-2.5 rounded-full bg-leaf-600" />
            </span>
            <span>
              <strong className="font-semibold">No sampling sites yet</strong> — they appear here once project data is imported.
            </span>
          </div>

        </Reveal>
        {/* OpenStreetMap's licence requires this credit near the map */}
          <p className="mt-1.5 text-right text-[10px] text-ink/45 lg:absolute lg:-bottom-5 lg:right-0 lg:mt-0">
            Map data ©{' '}
            <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer" className="underline decoration-ink/20 hover:text-ink/70">
              OpenStreetMap
            </a>{' '}
            contributors
          </p>
        </div>
      </div>
    </section>
  )
}
