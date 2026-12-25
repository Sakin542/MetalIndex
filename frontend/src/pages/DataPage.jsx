import { useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowRight, ExternalLink } from 'lucide-react'
import { BOX } from '../components/box.js'
import { SURVEYS } from '../data/surveys.js'
import { useApi } from '../hooks/useApi.js'
import { formatValue } from '../lib/geo.js'

const GROUPS = [
  { title: 'Drinking water', unit: 'mg/L', types: ['drinking_water'], text: 'The most a litre of drinking water should contain.' },
  { title: 'Rivers & farming', unit: 'mg/L', types: ['surface_water', 'groundwater', 'water_quality'], text: 'The most that river, lake or well water should contain when it is used for fish or fields.' },
  { title: 'Soil & sediment', unit: 'mg/kg', types: ['soil_quality', 'sediment_quality', 'geochemical_background'], text: 'Guidelines for farm soil and river mud. The natural background is not a limit: it is the usual amount that measurements are compared with.' },
]
const OTHER = { title: 'Other', unit: null, text: 'Limits for other uses.' }
const GROUPED = GROUPS.flatMap((g) => g.types)
const inGroup = (group, s) => (group.types ? group.types.includes(s.standard_type) : !GROUPED.includes(s.standard_type))

const isBackground = (s) => s.standard_type === 'geochemical_background'
const SOURCES = [
  ['Bangladesh government', (s) => s.country === 'BD'],
  ['International organisations', (s) => !s.country && !isBackground(s)],
  ['Other governments', (s) => s.country && s.country !== 'BD'],
  ['Scientific reference', (s) => !s.country && isBackground(s)],
]
// Bangladesh, then international, then other governments, then the natural background.
const rank = (s) => SOURCES.findIndex(([, belongs]) => belongs(s))

const regions = new Intl.DisplayNames(['en'], { type: 'region' })
function place(s) {
  if (isBackground(s)) return 'Natural background'
  if (!s.country) return s.issuing_authority
  try {
    return regions.of(s.country)
  } catch {
    return s.country
  }
}

/** A limit is one value or a published range. µg/L is shown as mg/L so columns can be compared. */
function amount(limit, unit) {
  const micro = /^[uµμ]g\/L$/i.test(limit.unit)
  const show = (value) => formatValue(micro ? Number(value) / 1000 : value)
  const { limit_value: value, minimum_value: min, maximum_value: max } = limit
  const text = min != null && max != null ? `${show(min)} – ${show(max)}` : value != null ? show(value) : min != null ? `at least ${show(min)}` : `up to ${show(max)}`
  const shown = micro ? 'mg/L' : limit.unit
  return shown === unit ? text : `${text} ${shown}`
}

function Cell({ limits, unit }) {
  if (!limits.length) return <span className="text-ink/60"><span aria-hidden="true">–</span><span className="sr-only">No limit</span></span>
  return limits.map((l) => (
    <span key={l.id} className="block">
      <span className="whitespace-nowrap font-semibold tabular-nums text-ink">{amount(l, unit)}</span>
      {l.notes && <span className="block text-[11px] leading-snug text-ink/70">{l.notes}</span>}
    </span>
  ))
}

function LimitsTable({ metals, standards, unit }) {
  return (
    <div className={`overflow-x-auto ${BOX}`} role="region" aria-labelledby="data-title" tabIndex={0}>
      <table className="w-full table-fixed text-left text-[13px] text-ink/85">
        <thead className="border-b border-ink/10 bg-mint text-[12.5px] text-ink">
          <tr className="h-24 sm:h-20">
            <th scope="col" className="sticky left-0 w-[8.5rem] bg-mint px-3 py-3 align-top font-semibold sm:w-40 sm:px-4">Metal</th>
            {standards.map((s) => (
              <th key={s.id} scope="col" className={`w-[8.5rem] px-3 py-3 align-top font-semibold sm:w-40 sm:px-4 ${s.country === 'BD' ? 'bg-leaf-600 text-white' : ''}`}>
                {place(s)}
                <span className={`block text-[11px] font-normal leading-snug ${s.country === 'BD' ? 'text-white' : 'text-ink/70'}`}>{s.name.split(': ').at(-1).replace(/ \(.*\)$/, '')}</span>
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-ink/8">
          {metals.map((m) => (
            <tr key={m.id} className="h-24 sm:h-20">
              <th scope="row" className="sticky left-0 bg-[#fdfef5] px-3 py-1.5 font-semibold text-ink sm:px-4">
                <span className="flex flex-col items-start gap-1 sm:flex-row sm:items-center sm:gap-3">
                  <span className="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-leaf-600 font-display text-[15px] text-white">{m.symbol}</span> {m.name}
                </span>
              </th>
              {standards.map((s) => (
                <td key={s.id} className={`px-3 py-1.5 sm:px-4 ${s.country === 'BD' ? 'bg-mint/60' : ''}`}><Cell limits={s.limits.filter((l) => l.heavy_metal_id === m.id)} unit={unit} /></td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

function Limits({ metals, standards }) {
  const [picked, setPicked] = useState(null)
  const groups = [...GROUPS, OTHER].filter((g) => standards.some((s) => inGroup(g, s)))
  if (!metals.length || !groups.length) return <p className="mt-2 text-sm text-ink/70">No limits are stored yet.</p>
  const group = groups.find((g) => g.title === picked) ?? groups[0]
  return (
    <>
      <div className="mt-4 flex flex-wrap gap-2" role="group" aria-label="Kind of limit">
        {groups.map((g) => (
          <button
            key={g.title}
            type="button"
            aria-pressed={g === group}
            onClick={() => setPicked(g.title)}
            className={`rounded-full border px-4 py-2 text-[13px] font-semibold transition ${g === group ? 'border-leaf-600 bg-leaf-600 text-white' : 'border-ink/15 bg-white text-ink hover:border-leaf-500 hover:bg-mint'}`}
          >
            {g.title}
          </button>
        ))}
      </div>
      <p className="mb-4 mt-3 max-w-3xl text-[13px] leading-relaxed text-ink/75">{group.text}{group.unit && ` All values are in ${group.unit}.`}</p>
      <LimitsTable metals={metals} standards={standards.filter((s) => inGroup(group, s))} unit={group.unit} />
    </>
  )
}

const HEADING = 'font-display text-[22px] font-semibold text-ink'
const LINK = 'inline-flex items-center gap-1 text-[12.5px] font-semibold text-leaf-700 underline underline-offset-2'

function SourceLink({ href, children }) {
  return (
    <a href={href} target="_blank" rel="noreferrer" className={LINK}>
      {children} <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" /><span className="sr-only">(opens in a new tab)</span>
    </a>
  )
}

function Surveys() {
  return (
    <section aria-labelledby="surveys-title" className="mt-12">
      <h2 id="surveys-title" className={HEADING}>What surveys found in Bangladesh</h2>
      <ul className="mt-4 grid gap-4 md:grid-cols-3">
        {SURVEYS.map((s) => (
          <li key={s.title} className={`flex min-h-[21.5rem] lg:min-h-[19rem] flex-col p-5 ${BOX}`}>
            <h3 className="text-[13.5px] font-semibold text-ink">{s.title}</h3>
            <p className="mt-2 font-display text-[34px] font-bold leading-none text-leaf-700">{s.figure}</p>
            <p className="mt-2 flex-1 text-[13px] leading-relaxed text-ink/80">{s.text}</p>
            <p className="mt-3 border-t border-ink/10 pt-3 text-[12px] leading-snug text-ink/70">{s.by}</p>
            <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1">{s.links.map(([label, href]) => <SourceLink key={href} href={href}>{label}</SourceLink>)}</p>
          </li>
        ))}
      </ul>
    </section>
  )
}

function StandardCard({ standard: s }) {
  const facts = [s.standard_type_label, s.publication_year, `${s.limits.length} ${s.limits.length === 1 ? 'limit' : 'limits'}`].filter(Boolean)
  const url = s.reference_document?.match(/https?:\/\/\S+/)?.[0]
  const source = url ? s.reference_document.replace(url, '').trim() : s.reference_document
  return (
    <li className={`flex min-h-[21.5rem] lg:min-h-[19rem] flex-col p-5 ${BOX}`}>
      <h4 className="font-display text-[17px] font-semibold leading-tight text-ink">{s.name}</h4>
      <p className="mt-1.5 text-[12px] font-semibold text-leaf-700">{facts.join(' · ')}</p>
      {s.description && <p className="mt-2 flex-1 text-[13px] leading-relaxed text-ink/80">{s.description}</p>}
      {source && <p className="mt-3 border-t border-ink/10 pt-3 text-[12px] leading-snug text-ink/70">{source}</p>}
      {url && <p className="mt-2"><SourceLink href={url}>Open the source</SourceLink></p>}
    </li>
  )
}

function Sources({ standards }) {
  return (
    <section aria-labelledby="sources-title" className="mt-12">
      <h2 id="sources-title" className={HEADING}>Where the values come from</h2>
      {!standards.length && <p className="mt-2 text-sm text-ink/70">No standards are stored yet.</p>}
      {SOURCES.map(([title, belongs]) => {
        const list = standards.filter(belongs)
        return list.length > 0 && (
          <div key={title}>
            <h3 className="mb-3 mt-6 text-[14px] font-semibold text-ink">{title}</h3>
            <ul className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">{list.map((s) => <StandardCard key={s.id} standard={s} />)}</ul>
          </div>
        )
      })}
    </section>
  )
}

/** Public reference data: limits of Bangladesh, other governments and organisations, survey results and sources. */
export default function DataPage() {
  const metals = useApi('/metals', { per_page: 100 })
  const standards = useApi('/standards', { per_page: 100 })
  const failed = [metals, standards].filter((r) => r.error)

  let content
  if (failed.length) {
    content = (
      <div role="alert" className={`mt-4 p-5 text-[13.5px] text-ink ${BOX}`}>
        <p>{failed[0].error.message}</p>
        <button type="button" onClick={() => failed.forEach((r) => r.reload())} className="mt-2 font-semibold text-leaf-700 underline">Try again</button>
      </div>
    )
  } else if (!metals.data || !standards.data) {
    content = <p role="status" className="py-20 text-center text-sm text-ink/70">Loading the data…</p>
  } else {
    const active = standards.data.filter((s) => s.status === 'active').sort((a, b) => rank(a) - rank(b))
    const rows = [...metals.data].sort((a, b) => a.name.localeCompare(b.name))
    content = (
      <>
        <Limits metals={rows} standards={active} />
        <Surveys />
        <Sources standards={active} />
        <div className="mt-12 flex flex-col items-start justify-between gap-4 rounded-xl bg-deep p-5 text-white sm:flex-row sm:items-center">
          <p className="max-w-2xl text-[13.5px] leading-relaxed text-white/85">The limits and survey results come from other organisations. MetalIndex has no published measurements of its own yet.</p>
          <Link to="/map" className="group inline-flex shrink-0 items-center gap-2 rounded-full bg-leaf-600 px-5 py-2.5 text-[13px] font-semibold text-white transition hover:bg-leaf-700">
            Open the map <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" aria-hidden="true" />
          </Link>
        </div>
      </>
    )
  }

  return (
    <section aria-labelledby="data-title" className="mx-auto max-w-6xl px-4 pb-20 pt-8 sm:px-6 sm:pb-28 sm:pt-10">
      <h1 id="data-title" className={HEADING}>Metals and their limits</h1>
      {content}
    </section>
  )
}
