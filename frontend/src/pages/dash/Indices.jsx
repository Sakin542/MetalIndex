import { useMemo, useState } from 'react'
import { BarChart3, Gauge, RotateCcw, Save } from 'lucide-react'
import { useDB, db, enrich, concBySample } from '../../data/store.js'
import {
  METAL_ORDER,
  METAL_NAME,
  UNIT,
  MEDIUM_LABEL,
  waterIndices,
  solidIndices,
  classifyHPI,
  classifyHEI,
  classifyNPI,
  classifyPLI,
  classifyDC,
  classifyCF,
  classifyIgeo,
  fmt,
  DEFAULT_REFERENCES,
} from '../../data/reference.js'
import { MediumToggle } from './Analysis.jsx'
import { PANEL, INPUT, BTN, BTN_GHOST, TH, TD, Badge, PageHeader, Empty, SampleDataNote } from '../../components/dashboard/ui.jsx'

function Cell({ value, classify }) {
  if (value == null) return <span className="text-ink/40">—</span>
  const [label, tone] = classify(value)
  return (
    <span className="inline-flex items-center gap-2">
      <span className="font-semibold tabular-nums">{fmt(value)}</span>
      <Badge tone={tone}>{label}</Badge>
    </span>
  )
}

export default function Indices() {
  const d = useDB()
  const [medium, setMedium] = useState('water')
  const ref = d.references[medium]
  const samples = useMemo(() => concBySample(enrich(d).filter((r) => r.medium === medium)), [d, medium])

  const rows = samples
    .map((s) => ({ ...s, idx: medium === 'water' ? waterIndices(s.conc, ref.values) : solidIndices(s.conc, ref.values) }))
    .filter((s) => s.idx)
    .sort((a, b) => a.sample.code.localeCompare(b.sample.code))

  // per-metal mean CF / Igeo (soil & sediment)
  const perMetal = METAL_ORDER.map((m) => {
    const vals = samples.map((s) => s.conc[m]).filter((v) => v > 0)
    if (!vals.length || !(ref.values[m] > 0)) return null
    const mean = vals.reduce((a, b) => a + b, 0) / vals.length
    return { metal: m, mean, bg: ref.values[m], cf: mean / ref.values[m], igeo: Math.log2(mean / (1.5 * ref.values[m])) }
  }).filter(Boolean)

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Gauge} title="Pollution Indices" desc="Calculated per sample from your laboratory data and the reference values below." />
      <SampleDataNote show={d.sample} />
      <MediumToggle value={medium} onChange={setMedium} />

      {!rows.length ? (
        <div className={PANEL}>
          <Empty icon={BarChart3} title={`No ${MEDIUM_LABEL[medium].toLowerCase()} samples to evaluate`}>
            Indices need results for metals that have a reference value.
          </Empty>
        </div>
      ) : medium === 'water' ? (
        <section className={PANEL}>
          <h2 className="px-5 pt-4 font-display text-[16px] font-semibold text-ink">Water quality indices by sample</h2>
          <div className="overflow-x-auto p-2">
            <table className="dash-table min-w-190">
              <thead>
                <tr className="border-b border-ink/8">
                  <th className={TH}>Sample</th>
                  <th className={TH}>Site</th>
                  <th className={TH}>HPI</th>
                  <th className={TH}>HEI</th>
                  <th className={TH}>Nemerow (NPI)</th>
                  <th className={`${TH} text-right`}>Metals</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((s) => (
                  <tr key={s.sample.id} className="border-b border-ink/6 last:border-0">
                    <td className={`${TD} font-semibold`}>{s.sample.code}</td>
                    <td className={TD}>{s.site?.name}</td>
                    <td className={TD}>
                      <Cell value={s.idx.hpi} classify={classifyHPI} />
                    </td>
                    <td className={TD}>
                      <Cell value={s.idx.hei} classify={classifyHEI} />
                    </td>
                    <td className={TD}>
                      <Cell value={s.idx.npi} classify={classifyNPI} />
                    </td>
                    <td className={`${TD} text-right tabular-nums`}>{s.idx.n}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p className="px-5 pb-4 text-[11.5px] text-ink/55">
            HPI = Σ WᵢQᵢ / Σ Wᵢ with Wᵢ = 1/Sᵢ and Qᵢ = 100·Cᵢ/Sᵢ (critical value 100) · HEI = Σ Cᵢ/Sᵢ · NPI = √[(P̄² + Pmax²)/2] with Pᵢ = Cᵢ/Sᵢ.
          </p>
        </section>
      ) : (
        <>
          <section className={PANEL}>
            <h2 className="px-5 pt-4 font-display text-[16px] font-semibold text-ink">Contamination by sample</h2>
            <div className="overflow-x-auto p-2">
              <table className="dash-table min-w-170">
                <thead>
                  <tr className="border-b border-ink/8">
                    <th className={TH}>Sample</th>
                    <th className={TH}>Site</th>
                    <th className={TH}>Pollution Load Index</th>
                    <th className={TH}>Degree of Contamination</th>
                    <th className={TH}>Highest CF</th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((s) => {
                    const [topMetal, topCf] = Object.entries(s.idx.cf).sort((a, b) => b[1] - a[1])[0]
                    return (
                      <tr key={s.sample.id} className="border-b border-ink/6 last:border-0">
                        <td className={`${TD} font-semibold`}>{s.sample.code}</td>
                        <td className={TD}>{s.site?.name}</td>
                        <td className={TD}>
                          <Cell value={s.idx.pli} classify={classifyPLI} />
                        </td>
                        <td className={TD}>
                          <Cell value={s.idx.dc} classify={classifyDC} />
                        </td>
                        <td className={TD}>
                          <span className="mr-1.5 font-semibold">{topMetal}</span>
                          <Cell value={topCf} classify={classifyCF} />
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          </section>

          <section className={PANEL}>
            <h2 className="px-5 pt-4 font-display text-[16px] font-semibold text-ink">By metal (mean of all samples)</h2>
            <div className="overflow-x-auto p-2">
              <table className="dash-table min-w-170">
                <thead>
                  <tr className="border-b border-ink/8">
                    <th className={TH}>Metal</th>
                    <th className={`${TH} text-right`}>Mean ({UNIT.solid})</th>
                    <th className={`${TH} text-right`}>Background</th>
                    <th className={TH}>Contamination Factor</th>
                    <th className={TH}>Geo-accumulation (Igeo)</th>
                  </tr>
                </thead>
                <tbody>
                  {perMetal.map((m) => (
                    <tr key={m.metal} className="border-b border-ink/6 last:border-0">
                      <td className={TD}>
                        <span className="font-semibold">{m.metal}</span> <span className="text-[12px] text-ink/55">{METAL_NAME[m.metal]}</span>
                      </td>
                      <td className={`${TD} text-right tabular-nums`}>{fmt(m.mean)}</td>
                      <td className={`${TD} text-right tabular-nums text-ink/70`}>{fmt(m.bg)}</td>
                      <td className={TD}>
                        <Cell value={m.cf} classify={classifyCF} />
                      </td>
                      <td className={TD}>
                        <Cell value={m.igeo} classify={classifyIgeo} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <p className="px-5 pb-4 text-[11.5px] text-ink/55">
              CF = C/B · DC = Σ CF (Håkanson thresholds, defined for 8 pollutants) · PLI = (CF₁ × … × CFₙ)^1/n · Igeo = log₂(C / 1.5B).
            </p>
          </section>
        </>
      )}

      <ReferenceEditor key={medium} medium={medium} reference={ref} />
    </div>
  )
}

function ReferenceEditor({ medium, reference }) {
  const [vals, setVals] = useState(Object.fromEntries(METAL_ORDER.map((m) => [m, reference.values[m] ?? ''])))
  const [saved, setSaved] = useState(false)
  const invalid = Object.values(vals).some((v) => v !== '' && !(parseFloat(v) > 0))

  const save = () => {
    db.setReferences(medium, Object.fromEntries(Object.entries(vals).filter(([, v]) => v !== '').map(([m, v]) => [m, parseFloat(v)])))
    setSaved(true)
    setTimeout(() => setSaved(false), 2000)
  }

  return (
    <section className={`${PANEL} p-5`}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="font-display text-[16px] font-semibold text-ink">{medium === 'water' ? 'Standards' : 'Background values'} ({UNIT[medium]})</h2>
          <p className="text-[12px] text-ink/60">Default: {reference.source}. Edit to match the standard your study uses.</p>
        </div>
        <div className="flex gap-2">
          <button
            type="button"
            className={BTN_GHOST}
            onClick={() => {
              db.resetReferences(medium)
              setVals(Object.fromEntries(METAL_ORDER.map((m) => [m, DEFAULT_REFERENCES[medium].values[m] ?? ''])))
            }}
          >
            <RotateCcw className="h-4 w-4" /> Reset
          </button>
          <button type="button" className={BTN} onClick={save} disabled={invalid}>
            <Save className="h-4 w-4" /> {saved ? 'Saved' : 'Save'}
          </button>
        </div>
      </div>
      <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
        {METAL_ORDER.map((m) => (
          <label key={m} className="block">
            <span className="mb-1 block text-[12px] font-semibold text-ink">
              {m} <span className="font-normal text-ink/50">{METAL_NAME[m]}</span>
            </span>
            <input
              inputMode="decimal"
              value={vals[m]}
              placeholder="—"
              onChange={(e) => setVals((v) => ({ ...v, [m]: e.target.value }))}
              className={`${INPUT} ${vals[m] !== '' && !(parseFloat(vals[m]) > 0) ? 'border-red-400' : ''}`}
            />
          </label>
        ))}
      </div>
      {invalid && <p className="mt-2 text-[12px] text-red-600">Reference values must be numbers greater than 0 (leave empty to skip a metal).</p>}
    </section>
  )
}
