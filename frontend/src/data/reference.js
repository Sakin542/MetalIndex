// Metals, reference values and the calculations used across the dashboard.
// Formulas follow their commonly cited forms; reference values are defaults the user can edit.

export const METALS = [
  ['Pb', 'Lead'],
  ['Cd', 'Cadmium'],
  ['Cr', 'Chromium (total)'],
  ['As', 'Arsenic'],
  ['Hg', 'Mercury'],
  ['Ni', 'Nickel'],
  ['Cu', 'Copper'],
  ['Zn', 'Zinc'],
  ['Fe', 'Iron'],
  ['Mn', 'Manganese'],
  ['Co', 'Cobalt'],
  ['Mo', 'Molybdenum'],
]
export const METAL_NAME = Object.fromEntries(METALS)
export const METAL_ORDER = METALS.map(([s]) => s)

export const SAMPLE_TYPES = ['Surface Water', 'Groundwater', 'Drinking Water', 'Wastewater', 'Soil', 'Sediment', 'Industrial']

/** Water samples are compared with water-quality standards; everything else with geochemical background. */
export const mediumOf = (type = '') => (/water/i.test(type) ? 'water' : 'solid')
export const MEDIUM_LABEL = { water: 'Water', solid: 'Soil & sediment' }
export const UNIT = { water: 'mg/L', solid: 'mg/kg' }

export const DEFAULT_REFERENCES = {
  water: {
    source: 'WHO Guidelines for Drinking-water Quality — guideline values (mg/L)',
    values: { Pb: 0.01, Cd: 0.003, Cr: 0.05, As: 0.01, Hg: 0.006, Ni: 0.07, Cu: 2 },
  },
  solid: {
    source: 'Average shale, Turekian & Wedepohl (1961) — background values (mg/kg)',
    values: { Pb: 20, Cd: 0.3, Cr: 90, As: 13, Hg: 0.4, Ni: 68, Cu: 45, Zn: 95, Fe: 47200, Mn: 850, Co: 19, Mo: 2.6 },
  },
}

export const SAMPLE_STATUS = ['Collected', 'Packaged', 'Transferred', 'Received by Laboratory', 'Analyzed', 'Stored', 'Archived']
export const PROJECT_STATUS = ['Planning', 'In Progress', 'Under Review', 'Completed']
export const USER_ROLES = ['Admin', 'Researcher', 'Laboratory Analyst', 'Project Manager', 'Reviewer', 'Viewer']

// ---------- statistics ----------

const avg = (v) => v.reduce((a, b) => a + b, 0) / v.length

export function describe(values) {
  const v = values.filter(Number.isFinite).sort((a, b) => a - b)
  const n = v.length
  if (!n) return null
  const mean = avg(v)
  const median = n % 2 ? v[(n - 1) / 2] : (v[n / 2 - 1] + v[n / 2]) / 2
  const sd = n > 1 ? Math.sqrt(v.reduce((a, b) => a + (b - mean) ** 2, 0) / (n - 1)) : 0
  return { n, min: v[0], max: v[n - 1], mean, median, sd, cv: mean ? (sd / mean) * 100 : 0 }
}

export function pearson(x, y) {
  const n = x.length
  if (n < 3) return null
  const mx = avg(x)
  const my = avg(y)
  let sxy = 0
  let sxx = 0
  let syy = 0
  for (let i = 0; i < n; i++) {
    sxy += (x[i] - mx) * (y[i] - my)
    sxx += (x[i] - mx) ** 2
    syy += (y[i] - my) ** 2
  }
  return sxx && syy ? sxy / Math.sqrt(sxx * syy) : null
}

// ---------- pollution indices ----------

/** Water: HPI (Mohan et al. 1996), HEI (Edet & Offiong 2002), Nemerow index. conc/std keyed by metal. */
export function waterIndices(conc, std) {
  const metals = Object.keys(conc).filter((m) => std[m] > 0 && Number.isFinite(conc[m]))
  if (!metals.length) return null
  let num = 0
  let den = 0
  let hei = 0
  const p = []
  for (const m of metals) {
    const s = std[m]
    const c = conc[m]
    const w = 1 / s
    num += w * ((100 * c) / s)
    den += w
    hei += c / s
    p.push(c / s)
  }
  const pAvg = avg(p)
  const pMax = Math.max(...p)
  return { hpi: num / den, hei, npi: Math.sqrt((pAvg ** 2 + pMax ** 2) / 2), n: metals.length }
}

/** Soil/sediment: CF, DC (Håkanson 1980), PLI (Tomlinson et al. 1980), Igeo (Müller 1969). */
export function solidIndices(conc, bg) {
  const metals = Object.keys(conc).filter((m) => bg[m] > 0 && conc[m] > 0)
  if (!metals.length) return null
  const cf = {}
  const igeo = {}
  for (const m of metals) {
    cf[m] = conc[m] / bg[m]
    igeo[m] = Math.log2(conc[m] / (1.5 * bg[m]))
  }
  const cfs = Object.values(cf)
  return {
    cf,
    igeo,
    dc: cfs.reduce((a, b) => a + b, 0),
    pli: Math.exp(avg(cfs.map(Math.log))),
    n: metals.length,
  }
}

// Classification thresholds → [label, tone]
export const classifyCF = (v) => (v < 1 ? ['Low', 'green'] : v < 3 ? ['Moderate', 'yellow'] : v < 6 ? ['Considerable', 'orange'] : ['Very high', 'red'])
export const classifyDC = (v) => (v < 8 ? ['Low', 'green'] : v < 16 ? ['Moderate', 'yellow'] : v < 32 ? ['Considerable', 'orange'] : ['Very high', 'red'])
export const classifyPLI = (v) => (v < 1 ? ['Unpolluted', 'green'] : v === 1 ? ['Baseline', 'yellow'] : ['Polluted', 'red'])
export const classifyIgeo = (v) =>
  v <= 0
    ? ['Class 0 · Unpolluted', 'green']
    : v <= 1
      ? ['Class 1 · Unpolluted–moderate', 'green']
      : v <= 2
        ? ['Class 2 · Moderate', 'yellow']
        : v <= 3
          ? ['Class 3 · Moderate–heavy', 'orange']
          : v <= 4
            ? ['Class 4 · Heavy', 'orange']
            : v <= 5
              ? ['Class 5 · Heavy–extreme', 'red']
              : ['Class 6 · Extreme', 'red']
export const classifyHPI = (v) => (v < 100 ? ['Below critical', 'green'] : ['Above critical', 'red'])
export const classifyHEI = (v) => (v < 10 ? ['Low', 'green'] : v <= 20 ? ['Medium', 'yellow'] : ['High', 'red'])
export const classifyNPI = (v) =>
  v <= 0.7 ? ['Clean', 'green'] : v <= 1 ? ['Warning', 'yellow'] : v <= 2 ? ['Slight', 'yellow'] : v <= 3 ? ['Moderate', 'orange'] : ['Heavy', 'red']

/** Map marker colour from concentration ÷ reference. */
export function ratioColor(r) {
  if (r == null || !Number.isFinite(r)) return '#94a3b8'
  if (r < 0.5) return '#5fb84a'
  if (r < 1) return '#f7c23b'
  if (r < 2) return '#f2702f'
  return '#e5262b'
}
export const RATIO_LEGEND = [
  ['< 0.5 × reference', '#5fb84a'],
  ['0.5 – 1 ×', '#f7c23b'],
  ['1 – 2 ×', '#f2702f'],
  ['> 2 ×', '#e5262b'],
  ['No data', '#94a3b8'],
]

/** Compact number formatting that keeps small concentrations readable. */
export function fmt(v) {
  if (v == null || !Number.isFinite(v)) return '—'
  const a = Math.abs(v)
  if (a === 0) return '0'
  if (a >= 1000) return v.toFixed(0)
  if (a >= 100) return v.toFixed(1)
  if (a >= 1) return v.toFixed(2)
  return v.toPrecision(2)
}
