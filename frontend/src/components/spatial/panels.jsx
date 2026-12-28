import { useMemo, useState } from 'react'
import { fmtDay, fmtNumber } from '../../lib/research.js'
import { fmtKm2, fmtLength } from '../../lib/sampling.js'
import { classNames, fmtP, HOT, limitNames, moranText, ramp, scaleOf } from '../../lib/spatial.js'
import { Section } from '../access/ui.jsx'
import { BTN_GHOST, INPUT } from '../dashboard/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { Table } from '../../pages/research/AnalysisPage.jsx'
import { Histogram, Scatter, Variogram } from './charts.jsx'

const Body = ({ children }) => <div className="space-y-4 p-4 sm:px-5">{children}</div>
const Text = ({ children }) => <p className="max-w-[80ch] text-[13px] text-ink">{children}</p>
const percent = (share, p) => (share === null || share === undefined ? '–' : `${fmtNumber(share * 100, p, 3)} %`)
const areaName = (key, version) => version.data.layers[key]?.name ?? key

/** Numbers that say something about all sites. */
function Summary({ summary: s, scale, p, limit }) {
  return (
    <Table heads={['Sites', 'Lowest', 'Highest', 'Mean', 'Median', 'Standard deviation', 'Variation', 'Above the limit']} rows={[[s.count, scale.text(s.min), scale.text(s.max), scale.text(s.mean), scale.text(s.median), scale.text(s.sd), percent(s.cv, p), limit === null ? 'No limit chosen' : `${percent(s.share_above, p)} (${s.above_limit})`]]} />
  )
}

function Moran({ moran: m, p }) {
  if (m.refused) return <Text>Moran's I was not calculated. {m.refused}</Text>
  return (
    <>
      <Text><strong>{moranText(m)}</strong> This describes the whole area, not a single place.</Text>
      <Table
        heads={["Moran's I", 'Expected without a pattern', 'z', 'p', 'Neighbours', 'Sites without one']}
        rows={[[fmtNumber(m.i, p, 3), fmtNumber(m.expected, p, 3), fmtNumber(m.z, p, 3), fmtP(m.p, p), m.weights.type === 'distance' ? `within ${fmtLength(m.weights.distance, p)}` : `the ${m.weights.neighbours} nearest`, m.without_neighbours]]}
      />
    </>
  )
}

function Distribution({ version, p, scale, chosen, onChoose }) {
  const { result, inputs, data } = version
  const [bar, setBar] = useState(null)
  const box = useMemo(() => ({ ...result.box, values: result.box.outliers.map((i) => inputs[i].value) }), [result, inputs])
  const pick = (i) => { setBar(i); onChoose(i === null ? null : new Set(inputs.filter((_, k) => result.histogram.bins[k] === i).map((s) => s.id))) }
  const names = data.limit && [undefined, 'limits'].includes(version.settings.classes) ? limitNames(data.limit, scale) : classNames(result.breaks, scale)
  return (
    <>
      <Section title="Numbers"><Summary summary={result.summary} scale={scale} p={p} limit={data.limit?.values?.[0] ?? null} /></Section>
      <div className="grid gap-5 xl:grid-cols-2">
        <Section title="Histogram and box plot">
          <Body>
            <Histogram histogram={result.histogram} box={box} scale={scale} p={p} picked={chosen === null ? null : bar} onPick={pick} />
            <Text>Select a bar to see its sites on the map. The box holds the middle half of the values; circles are unusual ones. They stay in the analysis unless somebody leaves them out with a reason.</Text>
          </Body>
        </Section>
        <Section title="Classes"><Table heads={['Class', 'Sites', 'Share']} rows={names.map((name, i) => { const n = result.classes.filter((k) => k === i).length; return [name, n, percent(n / inputs.length, p)] })} /></Section>
      </div>
      <Section title="Are similar values close together?"><Body><Moran moran={result.moran} p={p} /></Body></Section>
    </>
  )
}

function Heatmap({ version, p }) {
  const { radius, weight } = version.settings
  return (
    <Section title="How to read this map">
      <Body>
        <Text>{weight === 'value'
          ? 'Values of sites close together are added up. A place with many samples therefore looks higher than a place with one, even when the concentrations are the same. Use this map to explore, not for conclusions.'
          : 'This map shows where samples were taken, not where pollution is.'}
        </Text>
        <Text>A site counts up to {fmtLength(radius, p)} around it, on the ground. Zooming does not change that.</Text>
      </Body>
    </Section>
  )
}

function Hotspots({ version, p }) {
  const { result: r, settings, inputs } = version
  const count = (kinds, key) => kinds.filter((k) => k === key).length
  const keys = Object.keys(HOT).filter((key) => key !== 'none' && (settings.statistic === 'gi' ? ['hot', 'cold'] : ['high_high', 'low_low', 'high_low', 'low_high']).includes(key))
  return (
    <Section title="Before and after the correction">
      <Table heads={['Class', 'Before', 'After']} rows={[...keys, 'none'].map((key) => [HOT[key][0], count(r.kinds_before, key), count(r.kinds, key)])} />
      <Body>
        <Text>{inputs.length} tests at once find some patterns by chance. The false discovery rate correction (Benjamini and Hochberg) removes most of these{settings.fdr ? '; the map shows the result after it' : '. It is switched off for this map'}. {r.significant_before} sites were significant before it, {r.significant_after} after it, at a level of {settings.significance}.</Text>
        <Text>A hotspot means that high values lie together. It does not mean that a limit is exceeded: sites above a limit have their own ring on the map.</Text>
        <Text>Neighbours: {settings.weights.type === 'distance' ? `all sites within ${fmtLength(settings.weights.distance, p)}` : `the ${settings.weights.neighbours} nearest sites`}, {fmtNumber(r.neighbours_mean, p, 3)} on average. {r.without_neighbours > 0 && `${r.without_neighbours} sites have none and cannot be tested. `}{settings.permutations} random rearrangements with the seed {version.seed}; the smallest possible p is {fmtNumber(r.smallest_p, p, 2)}.</Text>
      </Body>
    </Section>
  )
}

function Buffers({ version, p, scale }) {
  const { result: r } = version
  const [open, setOpen] = useState('0')
  const c = r.compare
  const row = (name, s) => [name, s.count, scale.text(s.mean), scale.text(s.median), scale.text(s.max), percent(s.share_above, p)]
  const one = r.separate?.[Number(open)]
  const uses = [...new Set(r.rings.flatMap((ring) => (ring.land_use ?? []).map((u) => u.class)))]
  return (
    <>
      <Section title="Rings">
        <Table heads={['Distance', 'Sites', 'Mean', 'Median', 'Highest', 'Above the limit', 'Area']} rows={r.rings.map((ring) => [...row(`${fmtNumber(ring.from, p)} to ${fmtLength(ring.to, p)}`, ring), fmtKm2(ring.km2, p)])} />
        <Body><Text>{r.sources} {r.sources === 1 ? 'shape' : 'shapes'}. {r.merged ? 'The buffers are merged: each site counts once, for its nearest shape.' : 'The rings above count each site once, for its nearest shape.'}{r.excluded_sources > 0 && ` ${r.excluded_sources} sites in the middle of a buffer are not counted.`}</Text></Body>
      </Section>
      {r.separate && (
        <Section title="Each buffer alone" action={r.separate.length > 1 && <select aria-label="Buffer" value={open} onChange={(e) => setOpen(e.target.value)} className={`${INPUT} sm:w-44`}><Options list={r.separate.map((_, i) => [String(i), `Buffer ${i + 1}`])} /></select>}>
          <Table heads={['Distance', 'Sites', 'Mean', 'Median', 'Highest', 'Above the limit']} rows={one.rings.map((ring) => row(`${fmtNumber(ring.from, p)} to ${fmtLength(ring.to, p)}`, ring))} />
          <Body><Text>Here one site can count for several buffers. Do not add these numbers up.</Text></Body>
        </Section>
      )}
      <Section title="Inside and outside">
        <Table heads={['Sites', 'Number', 'Mean', 'Median', 'Highest', 'Above the limit']} rows={[row('Inside', c.inside), row('Outside', c.outside)]} />
        <Body>
          {c.refused ? <Text>No test: {c.refused}</Text> : <Text>Mann-Whitney U test: U = {fmtNumber(c.u, p)}, p = {fmtP(c.p, p)} (two-sided). {c.p < 0.05 ? 'The values inside and outside differ more than chance explains.' : 'The difference can be chance.'}{c.small && ' A group has fewer than 10 sites: read this with care.'}</Text>}
          <Text>The test compares ranks and needs independent samples. Sites close together are rarely independent, so p is often too small. A difference does not prove a source.</Text>
        </Body>
      </Section>
      {uses.length > 0 && <Section title="Land use of the rings"><Table heads={['Land use', ...r.rings.map((ring) => `To ${fmtLength(ring.to, p)}`)]} rows={uses.map((use) => [use, ...r.rings.map((ring) => { const u = ring.land_use?.find((x) => x.class === use); return u ? `${fmtKm2(u.km2, p)} (${percent(u.share, p)})` : '–' })])} /></Section>}
    </>
  )
}

function Distances({ version, p, scale, chosen, onChoose }) {
  const { result: r, inputs, data } = version
  const [key, setKey] = useState(r.targets[0].key)
  const target = r.targets.find((t) => t.key === key) ?? r.targets[0]
  const points = inputs.flatMap((s, i) => (target.metres[i] === null ? [] : [{ id: s.id, x: target.metres[i], y: s.value * scale.factor, title: `${s.name}: ${scale.text(s.value)}, ${fmtLength(target.metres[i], p)}${target.names[i] ? ` to ${target.names[i]}` : ''}` }]))
  return (
    <>
      <Section title="Value and distance" action={<select aria-label="Distance to" value={target.key} onChange={(e) => setKey(e.target.value)} className={`${INPUT} sm:w-52`}><Options list={r.targets.map((t) => [t.key, areaName(t.key, version)])} /></select>}>
        <Body>
          {points.length > 0 ? <Scatter points={points} label="Value and distance" xName="Distance, m" yName={scale.unit || data.subject.symbol} p={p} picked={chosen} onPick={(id) => onChoose(new Set([id]))} /> : <Text>No site has one within {fmtLength(r.search, p)}.</Text>}
          <Text>A relation between value and distance does not prove where a metal comes from. Other things change with distance too.</Text>
        </Body>
      </Section>
      <Section title="Relation with distance">
        <Table
          heads={['To', 'Sites', "Spearman's rho", 'p', 'Meaning', 'Source', 'Date']}
          rows={r.targets.map((t) => [areaName(t.key, version), t.found, t.refused ? '–' : fmtNumber(t.rho, p, 3), t.refused ? '–' : fmtP(t.p, p), t.refused ?? (t.p >= 0.05 ? 'No clear relation' : t.rho < 0 ? 'Higher values nearer to it' : 'Higher values farther from it'), data.layers[t.key]?.source, data.layers[t.key]?.data_date])}
        />
        <Body><Text>Straight lines, searched up to {fmtLength(r.search, p)}. Distances along rivers are not available: the map data does not have a connected network with flow directions.</Text></Body>
      </Section>
      {r.neighbours && <Section title="From site to site"><Table heads={['Shortest', 'Mean', 'Median', 'Longest']} rows={[['min', 'mean', 'median', 'max'].map((k) => fmtLength(r.neighbours[k], p))]} /><Body><Text>Distance from each site to its nearest other site.</Text></Body></Section>}
    </>
  )
}

const METHOD = { idw: 'IDW', kriging: 'Ordinary kriging' }
function Surface({ version, p, scale }) {
  const { result: r, inputs, settings } = version
  const [method, setMethod] = useState(r.method)
  const v = r.validation[method]
  const points = v.predicted ? inputs.flatMap((s, i) => (v.predicted[i] === null ? [] : [{ id: s.id, x: s.value * scale.factor, y: v.predicted[i] * scale.factor, title: `${s.name}: measured ${scale.text(s.value)}, predicted ${scale.text(v.predicted[i])}` }])) : []
  return (
    <>
      <Section title="How good is the estimate?" action={<select aria-label="Method" value={method} onChange={(e) => setMethod(e.target.value)} className={`${INPUT} sm:w-44`}><Options list={Object.entries(METHOD)} /></select>}>
        <Table
          heads={['Method', 'Sites', 'Mean error', 'Mean absolute error', 'Root mean square error']}
          rows={Object.entries(METHOD).map(([key, name]) => { const e = r.validation[key]; return [`${name}${key === r.method ? ' (on the map)' : ''}`, e.n, ...(e.n ? [scale.text(e.me), scale.text(e.mae), scale.text(e.rmse)] : [e.refused, '–', '–'])] })}
        />
        <Body>
          <div className="grid gap-5 lg:grid-cols-2">
            {points.length > 0 && <figure><Scatter points={points} label={`Measured and predicted, ${METHOD[method]}`} xName={`Measured${scale.unit ? `, ${scale.unit}` : ''}`} yName="Predicted" p={p} diagonal /><figcaption className="text-[12.5px] text-ink/75">{METHOD[method]}: on the dashed line both are equal.</figcaption></figure>}
            {r.variogram && <figure><Variogram variogram={r.variogram} p={p} /><figcaption className="text-[12.5px] text-ink/75">Variogram, {r.variogram.model}: nugget {fmtNumber(r.variogram.nugget, p, 3)}, sill {fmtNumber(r.variogram.sill, p, 3)}, range {fmtLength(r.variogram.range, p)}. {r.variogram.fitted ? 'Fitted to the data.' : 'Set by hand.'}</figcaption></figure>}
          </div>
          <Text>Each site was left out once and predicted from the others. A smaller error is better; compare both methods before you choose one.</Text>
          {r.log && <Text>The estimate was made with the logarithm of the values and transformed back. {r.method === 'kriging' ? 'The map shows the estimated mean.' : 'The map shows an estimate nearer to the median than to the mean.'}</Text>}
          <Text>{r.method === 'kriging' ? 'Choose "Standard error" above the legend to see where the estimate is uncertain.' : 'IDW gives no uncertainty. Choose "Distance to the nearest sample" above the legend to see where few samples lie.'} {fmtKm2(r.covered_km2, p)} are covered, in cells of {fmtLength(r.grid.cell, p)}. {settings.extrapolate ? 'The estimate also goes beyond the samples.' : `Nothing is estimated farther than ${fmtLength(r.max_distance, p)} from a sample.`}</Text>
        </Body>
      </Section>
    </>
  )
}

function Limits({ version, p, scale }) {
  const { limit } = version.data
  if (!limit) return null
  return (
    <Section title="Limits">
      {limit.rows.length > 0 && <Table heads={['Limit', 'As published', 'Standard', 'Version', 'For', 'Source']} rows={limit.rows.map((r) => [scale.text(r.value), r.published, `${r.standard}${r.authority ? `, ${r.authority}` : ''}`, r.version, r.environment, r.source])} />}
      {limit.from !== 'standard' && <Body><Text>{limit.from === 'index' ? `The published classes of ${version.data.subject.name}: ${limit.labels.join(', ')}.` : `Set by hand at ${limit.values.map(scale.text).join(', ')}. Reason: ${limit.reason}. Source: ${limit.source}.`}</Text></Body>}
    </Section>
  )
}

function Zones({ version, p, scale }) {
  const { result: r, data } = version
  const names = limitNames(data.limit, scale)
  return (
    <Section title="Zones">
      <Table
        heads={['Zone', 'Area', 'Share of the covered area', 'Share of the study area', 'Sites inside', 'Measured in this class']}
        rows={r.zones.map((z) => [names[z.class], fmtKm2(z.km2, p), percent(z.share_of_covered, p), percent(z.share_of_area, p), z.sites_inside, z.sites_measured])}
      />
      <Body>
        <Text><strong>Estimated zones.</strong> They come from the estimated surface; only the points were measured. This is a research result, not an official declaration.</Text>
        {r.zones.some((z) => z.areas.length > 0) && <ul className="list-disc space-y-1 pl-5 text-[13px] text-ink">{r.zones.filter((z) => z.areas.length > 0).map((z) => <li key={z.class}><strong>{names[z.class]}:</strong> {z.areas.slice(0, 12).map((a) => `${a.name} (${fmtKm2(a.km2, p)})`).join(', ')}{z.areas.length > 12 && ` and ${z.areas.length - 12} more`}</li>)}</ul>}
        <Text>{fmtKm2(r.uncertain.km2, p)} are drawn with lines: {r.uncertain.rule === 'standard_error' ? 'there one standard error is enough to lead into another zone.' : 'there the next sample is far away.'}{r.grid?.chance && ' The chance to be above the limit assumes that the errors of kriging follow a normal distribution.'} Population is not shown, because no licensed data is loaded.</Text>
      </Body>
    </Section>
  )
}

const Contours = ({ version, p, scale }) => (
  <Section title="Contour lines">
    <Body><Text>Lines at {version.result.contours.levels.map((level) => scale.number(level)).join(', ')}{scale.unit && ` ${scale.unit}`}, {version.result.contours.smoothing > 0 ? `after smoothing the surface over ${fmtNumber(version.result.contours.smoothing, p)} cells` : 'without smoothing'}. They stop where nothing was estimated.</Text></Body>
  </Section>
)

const ROWS = 50
/** The map as a table. More columns for each kind of analysis. */
export function SitesTable({ analysis, version, chosen, onChoose }) {
  const { p } = useWorkspace()
  const [page, setPage] = useState(0)
  const { inputs, result: r } = version
  const scale = scaleOf(version.data, p)
  const more = {
    hotspots: [[r.statistic === 'gi' ? 'z' : 'Index', (i) => fmtNumber(r.index?.[i] ?? null, p, 3)], ['p', (i) => fmtP(r.p?.[i], p)], ['Corrected p', (i) => fmtP(r.p_corrected?.[i], p)], ['Neighbours', (i) => r.neighbours?.[i]], ['Class', (i) => HOT[r.kinds?.[i]]?.[0]]],
    buffers: [['Distance to the nearest shape', (i) => fmtLength(r.distances?.[i], p)]],
    distance: (r.targets ?? []).map((t) => [areaName(t.key, version), (i) => (t.metres[i] === null ? '–' : fmtLength(t.metres[i], p))]),
  }[analysis.kind] ?? (r.validation?.[r.method]?.predicted ? [['Predicted from the others', (i) => scale.text(r.validation[r.method].predicted[i])]] : [])
  const rows = inputs.map((site, i) => [site, i]).filter(([site]) => chosen === null || chosen.has(site.id))
  const pages = Math.ceil(rows.length / ROWS)
  const at = Math.min(page, Math.max(0, pages - 1))
  return (
    <Section title={chosen === null ? 'Sites' : `Sites, ${rows.length} chosen`} action={chosen !== null && <button type="button" className={BTN_GHOST} onClick={() => onChoose(null)}>Show all sites</button>}>
      <Table
        heads={['Site', 'Code', 'Value', 'Samples', 'Last sample', ...more.map(([head]) => head)]}
        rows={rows.slice(at * ROWS, (at + 1) * ROWS).map(([site, i]) => [<button key="s" type="button" className={LINK} onClick={() => onChoose(new Set([site.id]))}>{site.name}</button>, site.code ?? '–', `${scale.text(site.value)}${site.below ? ' (below the detection limit)' : ''}`, site.n, fmtDay(site.date, p), ...more.map(([, cell]) => cell(i))])}
      />
      {pages > 1 && (
        <nav aria-label="Pages of the table" className="flex items-center justify-end gap-3 border-t border-ink/8 px-4 py-3 text-[12.5px] text-ink/75">
          <button type="button" className={BTN_GHOST} disabled={at === 0} onClick={() => setPage(at - 1)}>Previous</button> {at + 1} of {pages}
          <button type="button" className={BTN_GHOST} disabled={at === pages - 1} onClick={() => setPage(at + 1)}>Next</button>
        </nav>
      )}
    </Section>
  )
}

/** Everything under the map that belongs to the kind of analysis. */
export default function ResultPanels({ analysis, version, chosen, onChoose }) {
  const { p } = useWorkspace()
  const props = { version, p, scale: scaleOf(version.data, p), chosen, onChoose }
  const { kind } = analysis
  const flat = kind === 'zones' && !version.result.zones // zones of measured sites only: classes at the limits
  return (
    <div className="space-y-5">
      {(kind === 'distribution' || flat) && <Distribution {...props} />}
      {flat && <p className="text-[13px] text-ink">Only measured sites are sorted into zones here. This is a research result, not an official declaration.</p>}
      {kind === 'heatmap' && <Heatmap {...props} />}
      {kind === 'hotspots' && <Hotspots {...props} />}
      {kind === 'buffers' && <Buffers {...props} />}
      {kind === 'distance' && <Distances {...props} />}
      {kind === 'zones' && !flat && <Zones {...props} />}
      {kind === 'contours' && <Contours {...props} />}
      {version.result.validation && <Surface {...props} />}
      <Limits {...props} />
    </div>
  )
}
