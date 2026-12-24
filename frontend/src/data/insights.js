// Alerts, chart series and insights derived from the stored results. Fixed rules, no predictions.
import { calcValue, concBySample } from './store.js'
import { METAL_ORDER, MEDIUM_LABEL, UNIT, fmt, pearson } from './reference.js'

const mean = (v) => (v.length ? v.reduce((a, b) => a + b, 0) / v.length : null)

/** Each result divided by its reference value; results without a reference value are left out. */
export function withRatios(rows, references) {
  return rows.flatMap((r) => {
    const ref = references[r.medium].values[r.metal]
    return ref > 0 ? [{ ...r, ref, ratio: calcValue(r) / ref }] : []
  })
}

/**
 * Items that need attention, most severe first: samples above a reference value and
 * samples the laboratory has received but not reported. The id includes the metals, so
 * a sample already marked as read alerts again when another metal exceeds its limit.
 */
export function buildAlerts(d, rows) {
  const bySample = {}
  for (const r of withRatios(rows, d.references)) {
    if (r.ratio > 1) (bySample[r.sampleId] ||= []).push(r)
  }
  const read = new Set(d.readAlerts)

  const exceeded = Object.values(bySample).map((list) => {
    list.sort((a, b) => b.ratio - a.ratio)
    const [top] = list
    const metals = [...new Set(list.map((r) => r.metal))]
    return {
      id: `exceed:${top.sampleId}:${[...metals].sort().join('.')}`,
      severity: top.ratio >= 2 ? 'high' : 'medium',
      rank: top.ratio,
      title: `${metals.join(', ')} above reference in ${top.sample.code}`,
      detail: `${top.site?.name ?? 'Unknown site'}: ${top.metal} ${fmt(top.value)} ${UNIT[top.medium]}, ${fmt(top.ratio)} × reference`,
      code: top.sample.code,
    }
  })

  const reported = new Set(d.measurements.map((m) => m.sampleId))
  const waiting = d.samples
    .filter((s) => s.status === 'Received by Laboratory' && !reported.has(s.id))
    .map((s) => ({
      id: `waiting:${s.id}`,
      severity: 'info',
      rank: 0,
      title: `${s.code} is waiting for laboratory results`,
      detail: d.sites.find((x) => x.id === s.siteId)?.name ?? 'Unknown site',
      code: s.code,
    }))

  return [...exceeded, ...waiting].sort((a, b) => b.rank - a.rank).map((a) => ({ ...a, unread: !read.has(a.id) }))
}

/** Mean concentration ÷ reference per metal, for water and for soil & sediment. */
export function ratioByMetal(ratios) {
  return METAL_ORDER.flatMap((metal) => {
    const of = (medium) => mean(ratios.filter((r) => r.metal === metal && r.medium === medium).map((r) => r.ratio))
    const row = { metal, water: of('water'), solid: of('solid') }
    return row.water == null && row.solid == null ? [] : [row]
  })
}

/** Mean concentration ÷ reference per collection month: the `count` calendar months up to the latest sample. */
export function monthlyRatios(ratios, metals, count = 6) {
  const dated = ratios.filter((r) => /^\d{4}-\d{2}/.test(r.sample.collectedOn || ''))
  if (!dated.length) return { months: [], series: [] }
  const latest = dated.reduce((m, r) => (r.sample.collectedOn > m ? r.sample.collectedOn : m), '').slice(0, 7)
  const [y, m] = latest.split('-').map(Number)
  const keys = Array.from({ length: count }, (_, i) => {
    const t = new Date(Date.UTC(y, m - count + i, 1))
    return t.toISOString().slice(0, 7)
  })
  return {
    months: keys.map((k) => new Date(`${k}-01T00:00:00Z`).toLocaleDateString('en', { month: 'short', year: '2-digit', timeZone: 'UTC' })),
    series: metals.map((metal) => ({
      key: metal,
      values: keys.map((k) => mean(dated.filter((r) => r.metal === metal && r.sample.collectedOn.startsWith(k)).map((r) => r.ratio))),
    })),
  }
}

const MIN_PAIRS = 5

/** Metal pair with the largest |r| within one medium, from at least MIN_PAIRS samples. */
function strongestCorrelation(rows) {
  let best = null
  for (const medium of Object.keys(MEDIUM_LABEL)) {
    const samples = concBySample(rows.filter((r) => r.medium === medium))
    const metals = METAL_ORDER.filter((m) => samples.some((s) => s.conc[m] != null))
    metals.forEach((a, i) => {
      for (const b of metals.slice(i + 1)) {
        const pairs = samples.filter((s) => s.conc[a] != null && s.conc[b] != null)
        if (pairs.length < MIN_PAIRS) continue
        const r = pearson(pairs.map((s) => s.conc[a]), pairs.map((s) => s.conc[b]))
        if (r != null && (!best || Math.abs(r) > Math.abs(best.r))) best = { a, b, r, n: pairs.length, medium }
      }
    })
  }
  return best
}

/** Short statements for the dashboard: { headline, items: [{ icon, text }] }, or null without results. */
export function buildInsights(rows, ratios) {
  if (!ratios.length) return null
  const above = ratios.filter((r) => r.ratio > 1)
  const items = []

  const top = ratios.reduce((a, b) => (b.ratio > a.ratio ? b : a))
  items.push({ icon: 'trend', text: `Highest result: ${top.metal} in ${top.sample.code}, ${fmt(top.ratio)} × its reference value` })

  const sites = {}
  for (const r of above) if (r.site) (sites[r.site.id] ||= { name: r.site.name, n: 0 }).n++
  const worst = Object.values(sites).sort((a, b) => b.n - a.n)[0]
  if (worst) items.push({ icon: 'pin', text: `Most results above reference: ${worst.name} (${worst.n})` })

  const c = strongestCorrelation(rows)
  if (c) items.push({ icon: 'link', text: `Strongest correlation: ${c.a} and ${c.b} in ${MEDIUM_LABEL[c.medium].toLowerCase()} (r = ${c.r.toFixed(2)}, n = ${c.n})` })

  return {
    headline: `${above.length} of ${ratios.length} results (${Math.round((above.length / ratios.length) * 100)}%) are above their reference value.`,
    items,
  }
}
