import { useMemo, useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { FileText, Printer, Download, FileJson } from 'lucide-react'
import { useDB, enrich, concBySample, calcValue } from '../../data/store.js'
import { METAL_ORDER, METAL_NAME, UNIT, MEDIUM_LABEL, describe, waterIndices, solidIndices, classifyHPI, classifyPLI, fmt } from '../../data/reference.js'
import { PANEL, INPUT, BTN, BTN_GHOST, TH, TD, Badge, PageHeader, Empty, toCSV, download } from '../../components/dashboard/ui.jsx'

const slug = (s) => s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '')

export default function Reports() {
  const d = useDB()
  const { user } = useOutletContext()
  const [projectId, setProjectId] = useState(d.projects[0]?.id || '')
  const project = d.projects.find((p) => p.id === projectId)

  const data = useMemo(() => {
    if (!project) return null
    const sites = d.sites.filter((s) => s.projectId === project.id)
    const siteIds = new Set(sites.map((s) => s.id))
    const samples = d.samples.filter((s) => siteIds.has(s.siteId))
    const rows = enrich(d).filter((r) => r.site?.projectId === project.id)
    const byMedium = ['water', 'solid']
      .map((medium) => {
        const mr = rows.filter((r) => r.medium === medium)
        if (!mr.length) return null
        const ref = d.references[medium].values
        const metals = METAL_ORDER.filter((m) => mr.some((r) => r.metal === m)).map((m) => {
          const vals = mr.filter((r) => r.metal === m).map(calcValue)
          const s = describe(vals)
          return { metal: m, ...s, ref: ref[m], above: ref[m] ? vals.filter((v) => v > ref[m]).length : null }
        })
        const per = concBySample(mr).map((s) => (medium === 'water' ? waterIndices(s.conc, ref) : solidIndices(s.conc, ref))).filter(Boolean)
        const key = medium === 'water' ? 'hpi' : 'pli'
        const idx = per.length ? per.reduce((a, b) => a + b[key], 0) / per.length : null
        return { medium, metals, idx, idxName: medium === 'water' ? 'Mean HPI' : 'Mean PLI', classify: medium === 'water' ? classifyHPI : classifyPLI, n: per.length }
      })
      .filter(Boolean)
    return { sites, samples, rows, byMedium }
  }, [d, project])

  const generated = new Date().toLocaleString()

  if (!d.projects.length)
    return (
      <div className="space-y-5 p-4 sm:p-6">
        <PageHeader icon={FileText} title="Reports" desc="Scientific project reports with statistics and indices." />
        <div className={PANEL}>
          <Empty icon={FileText} title="No projects to report on">Create a project and add results first.</Empty>
        </div>
      </div>
    )

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FileText} title="Reports" desc="Generate a project report, then print it as PDF or export the data.">
        <button type="button" className={BTN_GHOST} onClick={() => download(`${slug(project.name)}-results.csv`, toCSV(data.rows, [
          [(r) => r.sample.code, 'sample_code'], [(r) => r.site?.name, 'site'], ['metal', 'metal'], ['value', 'value'], [(r) => UNIT[r.medium], 'unit'], ['lod', 'lod'], ['method', 'method'], ['analyzedOn', 'analyzed_on'],
        ]))}>
          <Download className="h-4 w-4" /> CSV
        </button>
        <button
          type="button"
          className={BTN_GHOST}
          onClick={() =>
            download(
              `${slug(project.name)}-report.json`,
              JSON.stringify({ project, sites: data.sites, samples: data.samples, measurements: data.rows.map(({ sample, site, project: _p, ...m }) => m), references: d.references, generatedBy: user.name, generatedAt: new Date().toISOString() }, null, 2),
              'application/json',
            )
          }
        >
          <FileJson className="h-4 w-4" /> JSON
        </button>
        <button type="button" className={BTN} onClick={() => window.print()}>
          <Printer className="h-4 w-4" /> Print / Save PDF
        </button>
      </PageHeader>

      <label className="flex items-center gap-2 text-[13px] font-semibold text-ink print:hidden">
        Project
        <select value={projectId} onChange={(e) => setProjectId(e.target.value)} className={`${INPUT} w-auto`}>
          {d.projects.map((p) => (
            <option key={p.id} value={p.id}>
              {p.name}
            </option>
          ))}
        </select>
      </label>

      <article className={`${PANEL} space-y-6 p-6 sm:p-8 print:border-0 print:shadow-none`}>
        <header className="border-b border-ink/10 pb-5">
          <p className="text-[11px] font-semibold uppercase tracking-[0.16em] text-leaf-700">MetalIndex · Project report</p>
          <h2 className="mt-1 font-display text-[26px] font-bold text-ink">{project.name}</h2>
          <p className="mt-1 text-[13px] text-ink/65">
            {project.location} · {project.status} · started {project.startDate || '—'}
          </p>
          {project.description && <p className="mt-3 max-w-3xl text-[13.5px] leading-relaxed text-ink/80">{project.description}</p>}
        </header>

        <section>
          <h3 className="mb-3 font-display text-[16px] font-semibold text-ink">1. Summary</h3>
          <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {[
              ['Sampling sites', data.sites.length],
              ['Samples', data.samples.length],
              ['Laboratory results', data.rows.length],
              ['Metals analysed', new Set(data.rows.map((r) => r.metal)).size],
            ].map(([k, v]) => (
              <div key={k} className="rounded-xl bg-mint/60 p-3">
                <dt className="text-[12px] text-ink/60">{k}</dt>
                <dd className="font-display text-[22px] font-bold text-ink">{v}</dd>
              </div>
            ))}
          </dl>
        </section>

        <section>
          <h3 className="mb-3 font-display text-[16px] font-semibold text-ink">2. Sampling sites</h3>
          {data.sites.length ? (
            <table className="dash-table">
              <thead>
                <tr className="border-b border-ink/10">
                  <th className={TH}>Site</th>
                  <th className={TH}>Sample type</th>
                  <th className={TH}>Coordinates</th>
                </tr>
              </thead>
              <tbody>
                {data.sites.map((s) => (
                  <tr key={s.id} className="border-b border-ink/6">
                    <td className={TD}>{s.name}</td>
                    <td className={TD}>{s.sampleType}</td>
                    <td className={`${TD} tabular-nums`}>
                      {s.lat.toFixed(4)}, {s.lng.toFixed(4)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : (
            <p className="text-[13px] text-ink/60">No sites recorded.</p>
          )}
        </section>

        <section>
          <h3 className="mb-3 font-display text-[16px] font-semibold text-ink">3. Heavy metal concentrations & indices</h3>
          {!data.byMedium.length && <p className="text-[13px] text-ink/60">No laboratory results recorded for this project yet.</p>}
          {data.byMedium.map((m) => (
            <div key={m.medium} className="mb-5">
              <div className="mb-2 flex flex-wrap items-center gap-3">
                <h4 className="text-[14px] font-semibold text-ink">
                  {MEDIUM_LABEL[m.medium]} ({UNIT[m.medium]})
                </h4>
                {m.idx != null && (
                  <span className="text-[12.5px] text-ink/70">
                    {m.idxName}: <strong>{fmt(m.idx)}</strong> <Badge tone={m.classify(m.idx)[1]}>{m.classify(m.idx)[0]}</Badge>
                  </span>
                )}
              </div>
              <div className="overflow-x-auto">
                <table className="dash-table min-w-150">
                  <thead>
                    <tr className="border-b border-ink/10">
                      {['Metal', 'n', 'Mean', 'Min', 'Max', 'Reference', 'Above reference'].map((h, i) => (
                        <th key={h} className={`${TH} ${i ? 'text-right' : ''}`}>
                          {h}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {m.metals.map((r) => (
                      <tr key={r.metal} className="border-b border-ink/6">
                        <td className={TD}>
                          {r.metal} <span className="text-[12px] text-ink/55">{METAL_NAME[r.metal]}</span>
                        </td>
                        {[r.n, fmt(r.mean), fmt(r.min), fmt(r.max), r.ref ? fmt(r.ref) : '—', r.above == null ? '—' : `${r.above} of ${r.n}`].map((v, i) => (
                          <td key={i} className={`${TD} text-right tabular-nums`}>
                            {v}
                          </td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          ))}
        </section>

        <footer className="border-t border-ink/10 pt-4 text-[11.5px] leading-relaxed text-ink/55">
          <p>
            Generated {generated} by {user.name}. Values below the detection limit were substituted with LOD/2. Water results are compared with{' '}
            {d.references.water.source}; soil and sediment with {d.references.solid.source}.
          </p>
          {d.sample && <p className="mt-1 font-semibold text-[#9a5b22]">Prepared from the built-in sample dataset — not real measurements.</p>}
        </footer>
      </article>
    </div>
  )
}
