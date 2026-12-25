import { Link } from 'react-router-dom'
import { ArrowRight, BookOpen } from 'lucide-react'
import { BOX } from '../components/box.js'
import { useApi } from '../hooks/useApi.js'
import { formatValue } from '../lib/geo.js'

const MEDIA = [
  ['water', 'Drinking water', 'Guideline value'],
  ['solid', 'Soil & sediment', 'Natural background'],
]

/** A limit is one value, or a range with a lower and/or upper end. */
function amount({ limit_value: value, minimum_value: min, maximum_value: max, unit }) {
  if (value != null) return `${formatValue(value)} ${unit}`
  if (min != null && max != null) return `${formatValue(min)} – ${formatValue(max)} ${unit}`
  return min != null ? `at least ${formatValue(min)} ${unit}` : `up to ${formatValue(max)} ${unit}`
}

function Limits({ limits }) {
  if (!limits.length) return <span className="text-[12px] text-ink/65">No limit stored</span>
  return limits.map((l) => (
    <span key={l.id} className="block">
      <span className="whitespace-nowrap font-semibold tabular-nums text-ink">{amount(l)}</span>
      {limits.length > 1 && <span className="block text-[11px] text-ink/70">{l.standard}</span>}
      {l.notes && <span className="block text-[11px] text-ink/70">{l.notes}</span>}
    </span>
  ))
}

function MetalsTable({ metals, limits }) {
  return (
    <div className={`overflow-x-auto ${BOX}`} role="region" aria-labelledby="metals-title" tabIndex={0}>
      <table className="w-full text-left text-[12px] text-ink/85 sm:text-[13px]">
        <thead className="border-b border-ink/10 bg-mint text-[12px] text-ink">
          <tr>
            <th scope="col" className="px-2 py-3 font-semibold sm:px-5">Metal</th>
            <th scope="col" className="hidden px-5 py-3 font-semibold md:table-cell">Atomic number</th>
            <th scope="col" className="hidden px-5 py-3 font-semibold md:table-cell">Group</th>
            {MEDIA.map(([medium, title, kind]) => (
              <th key={medium} scope="col" className="px-2 py-3 font-semibold sm:px-5">{title}<span className="block text-[11px] font-normal text-ink/70">{kind}</span></th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-ink/8">
          {metals.map((m) => (
            <tr key={m.id} className="hover:bg-mint/50">
              <th scope="row" className="px-2 py-2.5 font-semibold text-ink sm:px-5">
                <span className="flex flex-col items-start gap-1 sm:flex-row sm:items-center sm:gap-3">
                  <span className="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-leaf-600 font-display text-[15px] text-white">{m.symbol}</span> {m.name}
                </span>
              </th>
              <td className="hidden px-5 py-2.5 tabular-nums md:table-cell">{m.atomic_number}</td>
              <td className="hidden px-5 py-2.5 md:table-cell">{m.chemical_group}</td>
              {MEDIA.map(([medium]) => (
                <td key={medium} className="px-2 py-2.5 sm:px-5"><Limits limits={limits.filter((l) => l.heavy_metal_id === m.id && l.environmental_medium === medium)} /></td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

function StandardCard({ standard: s }) {
  const facts = [s.standard_type_label, s.publication_year, `${s.limits.length} ${s.limits.length === 1 ? 'limit' : 'limits'}`].filter(Boolean)
  return (
    <li className={`flex flex-col p-5 ${BOX}`}>
      <h3 className="font-display text-[18px] font-semibold leading-tight text-ink">{s.name}</h3>
      <p className="mt-1.5 text-[12px] font-semibold text-leaf-700">{facts.join(' · ')}</p>
      {s.description && <p className="mt-2 flex-1 text-[13px] leading-relaxed text-ink/80">{s.description}</p>}
      {s.reference_document && (
        <p className="mt-3 flex gap-2 border-t border-ink/10 pt-3 text-[12px] leading-snug text-ink/70">
          <BookOpen className="mt-px h-4 w-4 shrink-0 text-[#0b7a86]" aria-hidden="true" /> <span>{s.reference_document}</span>
        </p>
      )}
    </li>
  )
}

const HEADING = 'font-display text-[22px] font-semibold text-ink'

/** Public reference data: every metal, its limits and the standards they come from. */
export default function DataPage() {
  const metals = useApi('/metals', { per_page: 100 })
  const standards = useApi('/standards', { per_page: 100 })
  const failed = [metals, standards].filter((r) => r.error)

  let content
  if (failed.length) {
    content = (
      <div role="alert" className={`p-5 text-[13.5px] text-ink ${BOX}`}>
        <p>{failed[0].error.message}</p>
        <button type="button" onClick={() => failed.forEach((r) => r.reload())} className="mt-2 font-semibold text-leaf-700 underline">Try again</button>
      </div>
    )
  } else if (!metals.data || !standards.data) {
    content = <p role="status" className="py-20 text-center text-sm text-ink/70">Loading the data…</p>
  } else {
    const active = standards.data.filter((s) => s.status === 'active')
    const limits = active.flatMap((s) => s.limits.map((l) => ({ ...l, standard: s.name })))
    const rows = [...metals.data].sort((a, b) => a.name.localeCompare(b.name))
    content = (
      <>
        <h2 id="metals-title" className={HEADING}>Metals and their limits</h2>
        <p className="mb-4 mt-1 max-w-3xl text-[13px] leading-relaxed text-ink/75">
          The drinking-water value is the most a litre of water should contain. The soil and sediment value is not a legal limit: it is the natural amount that measurements are compared with.
        </p>
        {rows.length ? <MetalsTable metals={rows} limits={limits} /> : <p className="text-sm text-ink/70">No metals are stored yet.</p>}

        <h2 className={`mt-10 ${HEADING}`}>Where the values come from</h2>
        {active.length ? (
          <ul className="mt-4 grid gap-4 md:grid-cols-2">{active.map((s) => <StandardCard key={s.id} standard={s} />)}</ul>
        ) : (
          <p className="mt-2 text-sm text-ink/70">No standards are stored yet.</p>
        )}

        <div className="mt-10 flex flex-col items-start justify-between gap-4 rounded-xl bg-deep p-5 text-white sm:flex-row sm:items-center">
          <p className="max-w-2xl text-[13.5px] leading-relaxed text-white/85">This page shows reference values only. MetalIndex has no published measurements from sampling sites yet.</p>
          <Link to="/map" className="group inline-flex shrink-0 items-center gap-2 rounded-full bg-leaf-600 px-5 py-2.5 text-[13px] font-semibold text-white transition hover:bg-leaf-700">
            Open the map <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" aria-hidden="true" />
          </Link>
        </div>
      </>
    )
  }

  return (
    <section aria-labelledby="data-title" className="mx-auto max-w-6xl px-4 pb-20 pt-8 sm:px-6 sm:pb-28 sm:pt-10">
      <h1 id="data-title" className="font-display text-[28px] font-bold leading-tight text-ink sm:text-[34px]">Heavy metal data</h1>
      <p className="mb-8 mt-1.5 text-[13.5px] text-ink/75">The metals MetalIndex works with, the values they are compared with, and the source of each value.</p>
      {content}
    </section>
  )
}
