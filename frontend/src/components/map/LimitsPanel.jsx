import { useState } from 'react'
import { useApi } from '../../hooks/useApi.js'
import { formatValue, legendFor } from '../../lib/geo.js'

const MEDIA = [
  ['water', 'Drinking water', 'No drinking-water limit is stored for this metal.'],
  ['solid', 'Soil & sediment', 'No soil background value is stored for this metal.'],
]

function Problem({ request }) {
  return (
    <div className="text-[12.5px] text-ink" role="alert">
      <p>{request.error.message}</p>
      <button type="button" onClick={request.reload} className="mt-2 font-semibold text-leaf-700 underline">Try again</button>
    </div>
  )
}

function Limits({ id }) {
  const request = useApi(`/metals/${id}`)
  if (request.error) return <Problem request={request} />
  if (request.data?.id !== id) return <p className="text-[12.5px] text-ink/70">Loading limits…</p>
  const limits = request.data.standard_limits
  const legend = legendFor(limits)
  return (
    <div className="space-y-4">
      {MEDIA.map(([medium, title, none]) => {
        const limit = limits.find((l) => l.environmental_medium === medium)
        return (
          <section key={medium}>
            <h3 className="text-[12.5px] font-semibold text-ink">{title}{limit && <span className="font-normal text-ink/65"> ({limit.unit})</span>}</h3>
            {!legend[medium] ? (
              <p className="mt-1 text-[12px] text-ink/70">{none}</p>
            ) : (
              <>
                <ul className="mt-1.5 space-y-1">
                  {legend[medium].map((c) => (
                    <li key={c.label} className="flex items-center gap-2 text-[12px] text-ink">
                      <span className="h-3.5 w-3.5 shrink-0 rounded-full ring-1 ring-ink/15" style={{ background: c.color }} aria-hidden="true" />
                      <span className="flex-1">{c.label}</span>
                      <span className="tabular-nums text-ink/75">{c.range}</span>
                    </li>
                  ))}
                </ul>
                <p className="mt-1.5 text-[11px] leading-snug text-ink/65">
                  {medium === 'water' ? 'Limit' : 'Natural background'} {formatValue(limit.limit_value)} {limit.unit}: <span>{limit.standard.name}</span>
                  {medium === 'solid' && '. Classes: contamination factor, Håkanson (1980).'}
                </p>
              </>
            )}
          </section>
        )
      })}
    </div>
  )
}

/** Choose a metal, see its limits and the colours that sampling sites will use. */
export default function LimitsPanel() {
  const request = useApi('/metals', { per_page: 100 })
  const [picked, setPicked] = useState(null)
  if (request.error) return <Problem request={request} />
  if (!request.data) return <p className="text-[12.5px] text-ink/70">Loading metals…</p>
  const metals = request.data
  const metal = metals.find((m) => m.id === picked) ?? metals.find((m) => m.symbol === 'Pb') ?? metals[0]
  if (!metal) return <p className="text-[12.5px] text-ink/70">No metals are stored yet.</p>
  return (
    <div>
      <div className="grid grid-cols-6 gap-1.5" role="group" aria-label="Metal">
        {metals.map((m) => (
          <button
            key={m.id}
            type="button"
            title={m.name}
            aria-label={`${m.symbol} ${m.name}`}
            aria-pressed={m.id === metal.id}
            onClick={() => setPicked(m.id)}
            className={`rounded-lg border py-2 text-[13px] font-semibold transition ${m.id === metal.id ? 'border-leaf-600 bg-leaf-600 text-white' : 'border-ink/12 bg-white text-ink hover:border-leaf-500 hover:bg-mint'}`}
          >
            {m.symbol}
          </button>
        ))}
      </div>
      <h2 className="mb-2 mt-3 font-display text-[17px] font-semibold text-ink">{metal.name}</h2>
      <Limits key={metal.id} id={metal.id} />
      <p className="mt-4 rounded-lg bg-mint px-3 py-2 text-[11.5px] leading-snug text-ink/80">Sampling sites will use these colours once measurements are recorded. There are none yet.</p>
    </div>
  )
}
