import { useState } from 'react'
import { Waves, Droplets, GlassWater, Sprout, Layers, Recycle, Factory, ArrowUpRight } from 'lucide-react'
import Reveal from '../Reveal.jsx'
import AnimatedHeading from '../AnimatedHeading.jsx'
import { useInView } from '../../hooks/useReveal.js'
import ElementTrio from '../illustrations/ElementTrio.jsx'
import { FORMULAS } from '../../data/indices.jsx'
import { BOX, BOX_HOVER, BOX_LIFT } from '../box.js'

// What the platform supports, as documented in the README (no usage figures).
const CATEGORY = {
  transition: { label: 'Transition metal', text: 'text-[#1d6fa8]', orb: 'bg-[#2f8fc9]', dot: 'bg-[#2f8fc9]', tile: 'bg-[#f1f8fc] ring-[#2f8fc9]/15' },
  post: { label: 'Post-transition metal', text: 'text-[#c46a14]', orb: 'bg-[#e58a2e]', dot: 'bg-[#e58a2e]', tile: 'bg-[#fdf5ec] ring-[#e58a2e]/20' },
  metalloid: { label: 'Metalloid', text: 'text-leaf-600', orb: 'bg-[#6aa833]', dot: 'bg-[#6aa833]', tile: 'bg-[#f3f9ec] ring-[#6aa833]/20' },
}

const METALS = [
  ['Pb', 'Lead', 82, 'post'],
  ['Cd', 'Cadmium', 48, 'transition'],
  ['Cr', 'Chromium', 24, 'transition'],
  ['As', 'Arsenic', 33, 'metalloid'],
  ['Hg', 'Mercury', 80, 'transition'],
  ['Ni', 'Nickel', 28, 'transition'],
  ['Cu', 'Copper', 29, 'transition'],
  ['Zn', 'Zinc', 30, 'transition'],
  ['Fe', 'Iron', 26, 'transition'],
  ['Mn', 'Manganese', 25, 'transition'],
  ['Co', 'Cobalt', 27, 'transition'],
  ['Mo', 'Molybdenum', 42, 'transition'],
]

// Typical application of each index in the literature.
const INDICES = [
  ['HPI', 'Heavy Metal Pollution Index', 'water'],
  ['HEI', 'Heavy Metal Evaluation Index', 'water'],
  ['CF', 'Contamination Factor', 'soil'],
  ['DC', 'Degree of Contamination', 'soil'],
  ['PLI', 'Pollution Load Index', 'soil'],
  ['EF', 'Enrichment Factor', 'soil'],
  ['Igeo', 'Geo-accumulation Index', 'soil'],
  ['NPI', 'Nemerow Pollution Index', 'both'],
]

const FILTERS = [
  ['all', 'All'],
  ['water', 'Water'],
  ['soil', 'Soil & Sediment'],
]

const SAMPLE_GROUPS = [
  [
    'Water',
    [
      ['Surface Water', Waves, 'from-[#38bdf0] to-[#1a68c0]'],
      ['Groundwater', Droplets, 'from-[#2f8fc9] to-[#13508f]'],
      ['Drinking Water', GlassWater, 'from-[#5fc6e8] to-[#1d8a9c]'],
      ['Wastewater', Recycle, 'from-[#4fa3a0] to-[#2a6a73]'],
    ],
    'from-[#38bdf0] via-[#1d8a9c] to-[#4fa3a0]',
  ],
  [
    'Soil & sediment',
    [
      ['Soil', Sprout, 'from-[#c48a4a] to-[#8a5020]'],
      ['Sediment', Layers, 'from-[#a3895a] to-[#6b5a32]'],
    ],
    'from-[#c48a4a] to-[#a3895a]',
  ],
  ['Industrial', [['Industrial', Factory, 'from-[#7d8b99] to-[#46556a]']], 'from-[#7d8b99] to-transparent'],
]

// Where each index is typically applied.
const MEDIUM_TAG = {
  water: { label: 'Water', tone: 'text-[#1d6fa8]', Icon: Droplets },
  soil: { label: 'Soil & sediment', tone: 'text-[#9a5b22]', Icon: Layers },
  both: { label: 'Water & soil', tone: 'text-[#0b7a86]', Icon: Waves },
}

// Formulas shared with the hero index card.
const FORMULA = Object.fromEntries(FORMULAS.map((f) => [f.abbr, f.formula]))

function Eyebrow({ n, children }) {
  return (
    <p className="mb-3 flex items-center gap-3 text-[10px] font-semibold uppercase tracking-[0.18em] text-ink/70">
      {/* outlined numeral */}
      <span className="font-display text-[30px] font-bold leading-none text-transparent [-webkit-text-stroke:1.2px_#4a862c]">{n}</span>
      <span className="h-px w-6 bg-linear-to-r from-leaf-600 to-sky" aria-hidden="true" />
      {children}
    </p>
  )
}

// Tinted panels per sample medium: water, soil & sediment, industrial.
const PANEL_TINT = ['bg-[#eaf6fb] ring-[#2f8fc9]/15', 'bg-[#f8f0e4] ring-[#c48a4a]/20', 'bg-[#eef1f4] ring-[#7d8b99]/20']

export function Card({ className = '', children }) {
  return (
    <div className={`${BOX} ${BOX_HOVER} min-w-0 p-3.5 sm:p-6 ${className}`}>{children}</div>
  )
}

function Lead({ children }) {
  return <p className="mb-4 max-w-2xl text-[12.5px] leading-relaxed text-ink/65">{children}</p>
}

export default function Coverage() {
  const [filter, setFilter] = useState('all')
  const [openIndex, setOpenIndex] = useState(null)
  const [ref, inView] = useInView()
  const visible = (use) => filter === 'all' || use === filter || use === 'both'
  const pop = (i, step = 45) => ({ className: inView ? 'animate-pop' : 'opacity-0', style: { animationDelay: `${150 + i * step}ms` } })
  let sampleIndex = 0

  return (
    <section id="data" aria-labelledby="coverage-heading" className="relative mx-auto max-w-370 scroll-mt-24 overflow-x-clip px-4 pt-12 sm:px-6 lg:px-10">
      {/* soft ambient colour, no container */}
      <div className="pointer-events-none absolute left-1/3 top-24 -z-10 h-72 w-72 rounded-full bg-[#cfe8b8] opacity-50 blur-3xl" aria-hidden="true" />
      <div className="pointer-events-none absolute right-10 top-80 -z-10 h-72 w-72 rounded-full bg-[#bfe3f2] opacity-50 blur-3xl" aria-hidden="true" />

      <Reveal>
        <div className="flex items-center gap-4">
          <ElementTrio className="hidden h-16 w-16 shrink-0 sm:block lg:h-20 lg:w-20" />
          <div>
            <p className="text-[10px] font-semibold uppercase tracking-[0.18em] text-leaf-700">Scientific coverage</p>
            <AnimatedHeading
              id="coverage-heading"
              className="mt-1 font-display text-[28px] font-bold leading-[1.1] text-ink sm:text-[34px]"
              parts={[['Built for'], ['heavy-metal science', true]]}
            />
          </div>
        </div>
      </Reveal>

      <div ref={ref}>
        {/* 01 — metals as a typographic periodic strip */}
        <Card className="mt-10">
          <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
            <Eyebrow n="01">Default heavy metals · custom elements supported</Eyebrow>
            <ul className="mb-3 flex flex-wrap gap-x-4 gap-y-1" aria-label="Legend">
              {Object.values(CATEGORY).map((c) => (
                <li key={c.label} className="flex items-center gap-1.5 text-[10px] font-medium text-ink/60">
                  <span className={`h-2 w-2 rounded-full ${c.dot}`} />
                  {c.label}
                </li>
              ))}
            </ul>
          </div>
          <Lead>
            Twelve trace elements ship by default, from lead and cadmium to molybdenum — each with its unit, detection limit, background
            value and environmental standard. Add custom elements whenever your study needs them.
          </Lead>
          <ul className="grid grid-cols-4 gap-1.5 sm:grid-cols-6 sm:gap-2.5 lg:grid-cols-12">
            {METALS.map(([sym, name, z, cat], i) => (
              <li key={sym} title={`${name} · Z = ${z} · ${CATEGORY[cat].label}`} {...pop(i)}>
                <div
                  className={`group relative cursor-default overflow-hidden rounded-lg px-0.5 pb-2 pt-3.5 text-center sm:rounded-xl sm:px-1 sm:pb-2.5 sm:pt-4 shadow-sm ring-1 transition duration-300 hover:-translate-y-1 hover:shadow-md ${CATEGORY[cat].tile}`}
                >
                  {/* soft colour orb */}
                  <span
                    className={`absolute left-1/2 top-2 h-10 w-10 -translate-x-1/2 rounded-full opacity-20 blur-lg transition duration-500 group-hover:scale-150 group-hover:opacity-45 ${CATEGORY[cat].orb}`}
                    aria-hidden="true"
                  />
                  <span className="absolute left-2 top-1.5 text-[8.5px] font-semibold text-ink/40">{z}</span>
                  <span className={`relative block font-display text-lg font-bold leading-none transition duration-300 group-hover:scale-110 sm:text-[26px] ${CATEGORY[cat].text}`}>
                    {sym}
                  </span>
                  <span className="relative mt-1 block truncate text-[8.5px] text-ink/60 sm:mt-1.5 sm:text-[10px] transition group-hover:text-ink">{name}</span>
                  {/* category bar */}
                  <span className={`absolute inset-x-3 bottom-0 h-0.75 rounded-t-full opacity-60 transition group-hover:opacity-100 ${CATEGORY[cat].dot}`} aria-hidden="true" />
                </div>
              </li>
            ))}
          </ul>
        </Card>

        <div className="mt-12 grid gap-6 lg:grid-cols-12 lg:items-stretch">
          {/* 02 — indices as an editorial list */}
          <Card className="lg:col-span-7">
            <div className="flex flex-wrap items-end justify-between gap-3">
              <Eyebrow n="02">Pollution indices · custom formulas supported</Eyebrow>
              <div role="tablist" aria-label="Filter indices by medium" className="mb-3 flex max-w-full flex-wrap gap-1 rounded-full bg-white/60 p-0.5 ring-1 ring-ink/8">
                {FILTERS.map(([key, label]) => (
                  <button
                    key={key}
                    role="tab"
                    aria-selected={filter === key}
                    onClick={() => setFilter(key)}
                    className={`rounded-full px-2.5 py-1 text-[10.5px] font-semibold transition ${
                      filter === key ? 'bg-linear-to-r from-leaf-600 to-[#0b7a86] text-white shadow-sm' : 'text-ink/55 hover:text-ink'
                    }`}
                  >
                    {label}
                  </button>
                ))}
              </div>
            </div>
            <Lead>
              Assess contamination with established indices such as HPI, Igeo and PLI. Formulas, weights, reference values and thresholds
              are stored with every result, so calculations can be audited and reproduced.
            </Lead>
            <ul className="grid gap-2.5 sm:grid-cols-2">
              {INDICES.map(([abbr, name, use], i) => {
                const on = visible(use)
                const medium = MEDIUM_TAG[use]
                const open = openIndex === abbr
                return (
                  <li key={abbr} {...pop(i, 60)}>
                    <button
                      type="button"
                      aria-expanded={open}
                      aria-label={`${name} — show formula`}
                      onClick={() => setOpenIndex(open ? null : abbr)}
                      className={`group relative block h-full w-full overflow-hidden rounded-xl text-left bg-white px-2.5 py-2 sm:px-3 sm:py-2.5 shadow-sm ring-1 ring-ink/8 outline-none transition duration-300 hover:-translate-y-0.5 hover:shadow-md hover:ring-leaf-500/35 focus-visible:ring-2 focus-visible:ring-leaf-500 ${open ? 'ring-leaf-500/50 shadow-md' : ''} ${on ? '' : 'opacity-25'}`}
                    >
                      {/* hover sweep */}
                      <span
                        className={`absolute inset-0 origin-left bg-linear-to-r from-leaf-500/12 via-sky/8 to-transparent transition-transform duration-500 group-hover:scale-x-100 ${open ? 'scale-x-100' : 'scale-x-0'}`}
                        aria-hidden="true"
                      />
                      <span className="relative flex items-center gap-3">
                        {/* gradient ring badge */}
                        <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-linear-to-br from-leaf-500 via-[#0b7a86] to-sky p-0.5 sm:h-9 sm:w-9 shadow-sm transition duration-300 group-hover:rotate-6 group-hover:scale-110">
                          <span className="grid h-full w-full place-items-center rounded-full bg-white font-display text-[11px] font-bold text-leaf-700">{abbr}</span>
                        </span>
                        <span className="min-w-0 flex-1">
                          <span className="block text-[12.5px] font-medium text-ink/85">{name}</span>
                          <span className={`mt-0.5 inline-flex items-center gap-1 text-[9.5px] font-semibold uppercase tracking-wider ${medium.tone}`}>
                            <medium.Icon className="h-2.5 w-2.5" aria-hidden="true" />
                            {medium.label}
                          </span>
                        </span>
                        <ArrowUpRight
                          className={`h-3.5 w-3.5 shrink-0 transition duration-300 group-hover:rotate-45 group-hover:text-leaf-600 ${open ? 'rotate-45 text-leaf-600' : 'text-ink/20'}`}
                          aria-hidden="true"
                        />
                      </span>
                      {/* formula reveal: tap on touch screens, hover on desktop */}
                      <span className={`relative grid transition-[grid-template-rows] duration-500 group-hover:grid-rows-[1fr] ${open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'}`}>
                        <span className="block overflow-hidden">
                          <span className="block ml-11 mt-2 wrap-break-word font-serif text-[12px] sm:ml-12 sm:text-[13px] italic text-ink/80 [&_sub]:text-[9px] [&_sup]:text-[9px]">{FORMULA[abbr]}</span>
                        </span>
                      </span>
                    </button>
                  </li>
                )
              })}
            </ul>
            <p className="mt-3 text-[10.5px] text-ink/45">Tap or hover an index to see its common formula.</p>
          </Card>

          {/* 03 — sample types, grouped by medium */}
          <Card className="lg:col-span-5">
            <Eyebrow n="03">Sample types · custom types supported</Eyebrow>
            <Lead>
              From surface water to industrial effluent — record each sample's site, depth, preservation method and chain of custody, from
              field collection to archive.
            </Lead>
            {/* media spectrum: water → soil & sediment → industrial */}
            <div className="space-y-3">
              {SAMPLE_GROUPS.map(([group, items, line], g) => (
                <div key={group} className={`rounded-xl px-2.5 pb-2.5 pt-2 ring-1 transition sm:px-3.5 sm:pb-3 sm:pt-2.5 hover:shadow-sm ${PANEL_TINT[g]}`}>
                  <p className="mb-2.5 text-[9.5px] font-semibold uppercase tracking-[0.16em] text-ink/50">{group}</p>
                  <div className="relative">
                    <span className="absolute left-4 right-4 top-3.5 h-0.75 sm:top-4" aria-hidden="true">
                      {/* line draws left → right, then a glowing dot travels along it */}
                      <span
                        className={`block h-full origin-left rounded-full bg-linear-to-r opacity-70 transition-transform duration-1000 ease-out ${line} ${inView ? 'scale-x-100' : 'scale-x-0'}`}
                        style={{ transitionDelay: `${g * 250}ms` }}
                      />
                      {inView && (
                        <span
                          className="animate-travel-x absolute top-1/2 h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-white shadow-[0_0_8px_3px_rgba(25,167,214,0.55)]"
                          style={{ animationDelay: `${1 + g * 0.8}s` }}
                        />
                      )}
                    </span>
                    <ul className="relative flex justify-between gap-1 sm:gap-2" style={{ justifyContent: items.length === 1 ? 'flex-start' : undefined }}>
                      {items.map(([name, Icon, grad], j) => (
                        <li key={name} {...pop(sampleIndex++, 70)}>
                          <div className="group flex w-14 flex-col items-center gap-1.5 text-center sm:w-18">
                            <span className="animate-float" style={{ animationDelay: `${(g * 4 + j) * -0.8}s` }}>
                            <span
                              className={`grid h-7 w-7 place-items-center rounded-full bg-linear-to-br text-white shadow-md ring-[3px] ring-white sm:h-8 sm:w-8 transition duration-300 group-hover:-translate-y-1 group-hover:scale-115 group-hover:shadow-lg ${grad}`}
                            >
                              <Icon className="h-3.5 w-3.5" aria-hidden="true" />
                            </span>
                            </span>
                            <span className="text-[9.5px] font-medium leading-tight text-ink sm:text-[11px]">{name}</span>
                          </div>
                        </li>
                      ))}
                    </ul>
                  </div>
                </div>
              ))}
            </div>
          </Card>
        </div>
      </div>
    </section>
  )
}
