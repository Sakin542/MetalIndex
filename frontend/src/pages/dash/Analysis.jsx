import { useMemo, useState } from 'react'
import { Activity, BarChart3 } from 'lucide-react'
import { useDB, enrich, concBySample, calcValue } from '../../data/store.js'
import { METAL_ORDER, METAL_NAME, UNIT, MEDIUM_LABEL, describe, pearson, fmt } from '../../data/reference.js'
import { PANEL, INPUT, TH, TD, PageHeader, Empty, SampleDataNote } from '../../components/dashboard/ui.jsx'

function MediumToggle({ value, onChange }) {
  return (
    <div role="tablist" aria-label="Sample medium" className="inline-flex rounded-full bg-white p-0.5 ring-1 ring-ink/10">
      {Object.entries(MEDIUM_LABEL).map(([k, label]) => (
        <button
          key={k}
          role="tab"
          type="button"
          aria-selected={value === k}
          onClick={() => onChange(k)}
          className={`rounded-full px-3.5 py-1.5 text-[12.5px] font-semibold transition ${value === k ? 'bg-leaf-600 text-white shadow-sm' : 'text-ink/65 hover:text-ink'}`}
        >
          {label}
        </button>
      ))}
    </div>
  )
}
export { MediumToggle }

const corrColor = (r) => {
  if (r == null) return 'bg-ink/4 text-ink/35'
  const a = Math.abs(r)
  if (a >= 0.7) return r > 0 ? 'bg-leaf-600 text-white' : 'bg-red-500 text-white'
  if (a >= 0.4) return r > 0 ? 'bg-leaf-400/60 text-ink' : 'bg-red-300/70 text-ink'
  return 'bg-ink/6 text-ink/70'
}

export default function Analysis() {
  const d = useDB()
  const [medium, setMedium] = useState('water')
  const [project, setProject] = useState('all')

  const rows = useMemo(() => enrich(d).filter((r) => r.medium === medium && (project === 'all' || r.site?.projectId === project)), [d, medium, project])
  const ref = d.references[medium].values
  const metals = METAL_ORDER.filter((m) => rows.some((r) => r.metal === m))

  const stats = metals.map((m) => {
    const vals = rows.filter((r) => r.metal === m).map(calcValue)
    const s = describe(vals)
    const above = ref[m] ? vals.filter((v) => v > ref[m]).length : null
    return { metal: m, ...s, ref: ref[m], exceed: above == null ? null : (above / vals.length) * 100 }
  })

  const samples = concBySample(rows)
  const matrix = metals.map((a) =>
    metals.map((b) => {
      const pairs = samples.filter((s) => s.conc[a] != null && s.conc[b] != null)
      return a === b ? 1 : pearson(pairs.map((s) => s.conc[a]), pairs.map((s) => s.conc[b]))
    }),
  )

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Activity} title="Analysis" desc="Descriptive statistics, exceedance and correlation, calculated from your laboratory data." />
      <SampleDataNote show={d.sample} />

      <div className="flex flex-wrap items-center gap-3">
        <MediumToggle value={medium} onChange={setMedium} />
        <select value={project} onChange={(e) => setProject(e.target.value)} className={`${INPUT} w-auto`} aria-label="Project">
          <option value="all">All projects</option>
          {d.projects.map((p) => (
            <option key={p.id} value={p.id}>
              {p.name}
            </option>
          ))}
        </select>
        <span className="text-[12px] text-ink/55">
          {samples.length} samples · {rows.length} results · unit {UNIT[medium]}
        </span>
      </div>

      {!rows.length ? (
        <div className={PANEL}>
          <Empty icon={BarChart3} title={`No ${MEDIUM_LABEL[medium].toLowerCase()} results`}>
            Add laboratory results for {MEDIUM_LABEL[medium].toLowerCase()} samples to see statistics here.
          </Empty>
        </div>
      ) : (
        <>
          <section className={PANEL}>
            <h2 className="px-5 pt-4 font-display text-[16px] font-semibold text-ink">Descriptive statistics ({UNIT[medium]})</h2>
            <div className="overflow-x-auto p-2">
              <table className="dash-table min-w-250">
                <thead>
                  <tr className="border-b border-ink/8">
                    {['Metal', 'n', 'Min', 'Max', 'Mean', 'Median', 'SD', 'CV %', medium === 'water' ? 'Standard' : 'Background', '% above'].map((h, i) => (
                      <th key={h} className={`${TH} ${i ? 'text-right' : ''}`}>
                        {h}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {stats.map((s) => (
                    <tr key={s.metal} className="border-b border-ink/6 last:border-0">
                      <td className={TD}>
                        <span className="font-semibold">{s.metal}</span> <span className="text-[12px] text-ink/55">{METAL_NAME[s.metal]}</span>
                      </td>
                      {[s.n, fmt(s.min), fmt(s.max), fmt(s.mean), fmt(s.median), fmt(s.sd), s.cv.toFixed(1), s.ref ? fmt(s.ref) : '—'].map((v, i) => (
                        <td key={i} className={`${TD} text-right tabular-nums`}>
                          {v}
                        </td>
                      ))}
                      <td className={`${TD} text-right tabular-nums`}>
                        {s.exceed == null ? '—' : <span className={s.exceed > 0 ? 'font-semibold text-red-600' : 'text-leaf-700'}>{s.exceed.toFixed(0)}%</span>}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <p className="px-5 pb-4 text-[11.5px] text-ink/55">Values below the detection limit are substituted with LOD/2. Reference values can be edited on the Pollution Indices page.</p>
          </section>

          <section className={PANEL}>
            <h2 className="px-5 pt-4 font-display text-[16px] font-semibold text-ink">Pearson correlation matrix</h2>
            <p className="px-5 text-[12px] text-ink/60">Between metals across samples (needs at least 3 paired samples).</p>
            <div className="overflow-x-auto p-4">
              <table className="border-separate border-spacing-1">
                <thead>
                  <tr>
                    <th />
                    {metals.map((m) => (
                      <th key={m} className="w-14 text-center text-[12px] font-semibold text-ink">
                        {m}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {metals.map((a, i) => (
                    <tr key={a}>
                      <th className="pr-2 text-right text-[12px] font-semibold text-ink">{a}</th>
                      {matrix[i].map((r, j) => (
                        <td key={j} className={`h-10 w-14 rounded-md text-center text-[12px] font-semibold tabular-nums ${corrColor(r)}`} title={`${a} vs ${metals[j]}`}>
                          {r == null ? '—' : r.toFixed(2)}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
              <p className="mt-3 text-[11.5px] text-ink/55">Strong positive (r ≥ 0.7) in green and strong negative in red can suggest common or opposing sources.</p>
            </div>
          </section>
        </>
      )}
    </div>
  )
}
