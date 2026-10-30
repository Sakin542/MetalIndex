import { useMemo, useState } from 'react'
import { Map as MapIcon } from 'lucide-react'
import { useDB, enrich, calcValue, indexBy } from '../../data/store.js'
import { METALS, UNIT, mediumOf, ratioColor, RATIO_LEGEND, fmt } from '../../data/reference.js'
import SiteMap, { MapLegend } from '../../components/dashboard/SiteMap.jsx'
import { PANEL, INPUT, TH, TD, PageHeader, SampleDataNote } from '../../components/dashboard/ui.jsx'

/** Mean concentration of one metal at each site, with its ratio to the reference value. */
export function siteLevels(d, metal) {
  const sums = {}
  for (const r of enrich(d)) {
    if (r.metal !== metal || !r.site) continue
    const s = (sums[r.site.id] ||= { total: 0, n: 0 })
    s.total += calcValue(r)
    s.n++
  }
  const projects = indexBy(d.projects)
  return d.sites.map((site) => {
    const medium = mediumOf(site.sampleType)
    const ref = d.references[medium].values[metal]
    const mean = sums[site.id] ? sums[site.id].total / sums[site.id].n : null
    const ratio = mean != null && ref ? mean / ref : null
    return { ...site, project: projects[site.projectId], medium, mean, ref, ratio, n: sums[site.id]?.n || 0 }
  })
}

export function levelPoints(levels, metal) {
  return levels.map((s) => ({
    ...s,
    color: ratioColor(s.ratio),
    lines: [
      s.project?.name || '',
      s.mean == null ? `No ${metal} data yet` : `${metal}: ${fmt(s.mean)} ${UNIT[s.medium]} (n=${s.n})`,
      s.ratio == null ? '' : `${fmt(s.ratio)} × reference`,
    ].filter(Boolean),
  }))
}

export default function Gis() {
  const d = useDB()
  const [metal, setMetal] = useState('Pb')
  const levels = useMemo(() => siteLevels(d, metal), [d, metal])
  const points = useMemo(() => levelPoints(levels, metal), [levels, metal])

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={MapIcon} title="GIS & Maps" desc="Sampling sites coloured by concentration relative to the reference value." />
      <SampleDataNote show={d.sample} />

      <div className="flex flex-wrap items-center justify-between gap-3">
        <label className="flex items-center gap-2 text-[13px] font-semibold text-ink">
          Metal
          <select value={metal} onChange={(e) => setMetal(e.target.value)} className={`${INPUT} w-auto`}>
            {METALS.map(([s, n]) => (
              <option key={s} value={s}>
                {s} — {n}
              </option>
            ))}
          </select>
        </label>
        <MapLegend items={RATIO_LEGEND} />
      </div>

      <div className="grid gap-5 xl:grid-cols-12">
        <div className={`${PANEL} p-3 xl:col-span-8`}>
          <SiteMap points={points} className="h-[60vh] min-h-90" label={`Map of ${metal} levels at sampling sites`} />
        </div>
        <div className={`${PANEL} xl:col-span-4`}>
          <h2 className="px-5 pt-4 font-display text-[16px] font-semibold text-ink">{metal} by site</h2>
          <div className="max-h-[60vh] overflow-auto p-2">
            <table className="w-full">
              <thead>
                <tr className="border-b border-ink/8">
                  <th className={TH}>Site</th>
                  <th className={`${TH} text-right`}>Mean</th>
                  <th className={`${TH} text-right`}>× ref</th>
                </tr>
              </thead>
              <tbody>
                {[...levels]
                  .sort((a, b) => (b.ratio ?? -1) - (a.ratio ?? -1))
                  .map((s) => (
                    <tr key={s.id} className="border-b border-ink/6 last:border-0">
                      <td className={TD}>
                        <span className="mr-2 inline-block h-2.5 w-2.5 rounded-full align-middle" style={{ background: ratioColor(s.ratio) }} />
                        {s.name}
                      </td>
                      <td className={`${TD} whitespace-nowrap text-right tabular-nums`}>{s.mean == null ? '—' : `${fmt(s.mean)} ${UNIT[s.medium]}`}</td>
                      <td className={`${TD} text-right font-semibold tabular-nums`}>{s.ratio == null ? '—' : fmt(s.ratio)}</td>
                    </tr>
                  ))}
              </tbody>
            </table>
            {!d.sites.length && <p className="p-4 text-[13px] text-ink/60">No sampling sites yet.</p>}
          </div>
        </div>
      </div>
    </div>
  )
}
