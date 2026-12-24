import { useMemo } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import {
  ArrowRight,
  BarChart3,
  Gauge,
  MapPin,
  FolderOpen,
  LineChart,
  BrainCircuit,
  Droplet,
  FlaskConical,
  Folder,
  TrendingUp,
  Link2,
  FolderPlus,
  Upload,
  BarChart2,
  FileText,
  Leaf,
  Info,
  History,
  BellRing,
  CheckCircle2,
} from 'lucide-react'
import { GroupedBars, LineTrend, Legend } from '../components/dashboard/Charts.jsx'
import SiteMap, { MapLegend } from '../components/dashboard/SiteMap.jsx'
import { Badge, Empty, STATUS_TONE } from '../components/dashboard/ui.jsx'
import { useDB, enrich, concBySample } from '../data/store.js'
import { waterIndices, solidIndices, classifyHPI, classifyHEI, classifyNPI, classifyPLI, classifyDC, classifyIgeo, ratioColor, fmt } from '../data/reference.js'
import { siteLevels, levelPoints } from './dash/Gis.jsx'
import { withRatios, ratioByMetal, monthlyRatios, buildInsights } from '../data/insights.js'
import { useAlerts } from '../hooks/useAlerts.js'
import ActivityList from '../components/dashboard/ActivityList.jsx'
import AlertList from '../components/dashboard/AlertList.jsx'
import CountUp from '../components/dashboard/CountUp.jsx'
import heroArt from '../assets/dashboard/d-hero.jpg'
import robot from '../assets/dashboard/d-robot.png'
import quickArt from '../assets/dashboard/d-quick.png'

const PANEL = 'rounded-2xl border border-ink/8 bg-white shadow-[0_6px_20px_-14px_rgba(15,52,69,0.35)]'

const STAT_TONE = {
  green: 'bg-linear-to-br from-leaf-500 to-leaf-700',
  blue: 'bg-linear-to-br from-[#38bdf0] to-[#1a68c0]',
  purple: 'bg-linear-to-br from-[#9b6bd6] to-[#6a3fb0]',
  orange: 'bg-linear-to-br from-[#ffb547] to-[#f2702f]',
}

// Colours checked for colour-blind separation and 3:1 contrast on white.
const MEDIA = [
  { key: 'water', label: 'Water', color: '#2f8fc9' },
  { key: 'solid', label: 'Soil & sediment', color: '#c46a14' },
]
const TREND_COLOR = { Pb: '#1a68c0', Cd: '#c46a14', As: '#0b9a8a' }

const INSIGHT_ICON = { trend: TrendingUp, link: Link2, pin: MapPin }

const QUICK = [
  ['Create New Project', FolderPlus, 'text-leaf-600', '/dashboard/projects?new=1'],
  ['Add Sample', Droplet, 'text-[#1a68c0]', '/dashboard/samples?new=1'],
  ['Upload Lab Data', Upload, 'text-[#6a3fb0]', '/dashboard/lab-data?import=1'],
  ['Run Analysis', BarChart2, 'text-[#f2702f]', '/dashboard/analysis'],
  ['Generate Report', FileText, 'text-[#0b7a86]', '/dashboard/reports'],
]

const MAP_LEGEND = [
  ['< 0.5×', ratioColor(0.2)],
  ['0.5–1×', ratioColor(0.7)],
  ['1–2×', ratioColor(1.5)],
  ['> 2×', ratioColor(3)],
]

const mean = (v) => (v.length ? v.reduce((a, b) => a + b, 0) / v.length : null)

function PanelHead({ icon: Icon, title, sub, action, to }) {
  return (
    <div className="flex items-center justify-between gap-3 px-5 pt-4">
      <h2 className="flex flex-wrap items-center gap-2 font-display text-[16px] font-semibold text-ink">
        <Icon className="h-5 w-5 text-ink/80" aria-hidden="true" />
        {title}
        {sub && <span className="font-sans text-[12px] font-normal text-ink/55">{sub}</span>}
      </h2>
      {action && (
        <Link to={to} className="group inline-flex shrink-0 items-center gap-1 text-[12px] font-semibold text-[#0b7a86] hover:text-leaf-700">
          {action} <ArrowRight className="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
        </Link>
      )}
    </div>
  )
}

const NoResults = () => (
  <Empty icon={FlaskConical} title="No results yet">
    <Link to="/dashboard/lab-data" className="font-semibold text-leaf-700 hover:underline">
      Add laboratory results
    </Link>{' '}
    to see this chart.
  </Empty>
)

export default function Dashboard() {
  const d = useDB()
  const { user } = useOutletContext()
  const navigate = useNavigate()
  const alerts = useAlerts()
  const firstName = user.name.split(/\s+/)[0]

  const live = useMemo(() => {
    const rows = enrich(d)
    const ratios = withRatios(rows, d.references)
    const per = concBySample(rows)
    const water = per.filter((s) => s.medium === 'water').map((s) => waterIndices(s.conc, d.references.water.values)).filter(Boolean)
    const solid = per.filter((s) => s.medium === 'solid').map((s) => solidIndices(s.conc, d.references.solid.values)).filter(Boolean)
    const indices = [
      ['HPI', mean(water.map((w) => w.hpi)), classifyHPI],
      ['HEI', mean(water.map((w) => w.hei)), classifyHEI],
      ['NPI', mean(water.map((w) => w.npi)), classifyNPI],
      ['PLI', mean(solid.map((s) => s.pli)), classifyPLI],
      ['DC', mean(solid.map((s) => s.dc)), classifyDC],
      ['Igeo', mean(solid.flatMap((s) => Object.values(s.igeo))), classifyIgeo],
    ]
    const siteProject = Object.fromEntries(d.sites.map((s) => [s.id, s.projectId]))
    const samplesPerProject = {}
    for (const s of d.samples) samplesPerProject[siteProject[s.siteId]] = (samplesPerProject[siteProject[s.siteId]] || 0) + 1
    const active = d.projects.filter((p) => p.status === 'In Progress' || p.status === 'Under Review').length
    return {
      byMetal: ratioByMetal(ratios),
      trend: monthlyRatios(ratios, Object.keys(TREND_COLOR)),
      insights: buildInsights(rows, ratios),
      indices,
      samplesPerProject,
      stats: [
        ['Total Projects', d.projects.length, `${d.projects.filter((p) => p.status === 'Completed').length} completed`, Folder, 'green', '/dashboard/projects'],
        ['Total Samples', d.samples.length, `${d.samples.filter((s) => s.status === 'Analyzed').length} analyzed`, Droplet, 'blue', '/dashboard/samples'],
        ['Lab Results', d.measurements.length, `${new Set(d.measurements.map((m) => m.metal)).size} metals`, FlaskConical, 'purple', '/dashboard/lab-data'],
        ['Active Analysis', active, 'projects in progress', BarChart2, 'orange', '/dashboard/analysis'],
      ],
      points: levelPoints(siteLevels(d, 'Pb'), 'Pb'),
    }
  }, [d])

  const recent = [...d.projects].sort((a, b) => String(b.startDate).localeCompare(String(a.startDate))).slice(0, 5)

  return (
    <div className="space-y-5 p-4 sm:p-6">
      {/* welcome banner */}
      <section className="relative overflow-hidden rounded-2xl border border-ink/8 bg-[linear-gradient(120deg,#fdfcf6_0%,#f4f8ec_45%,#fdf3d9_100%)] shadow-[0_6px_20px_-14px_rgba(15,52,69,0.35)]">
        <svg viewBox="0 0 1000 120" preserveAspectRatio="none" className="absolute inset-x-0 bottom-0 h-24 w-full" aria-hidden="true">
          <path d="M0 70C140 40 260 70 400 55S680 30 820 60 1000 50 1000 50V120H0Z" fill="#cfe3c0" opacity="0.7" />
          <path d="M0 95C160 75 320 100 480 88S800 70 1000 90V120H0Z" fill="#9cc47a" opacity="0.75" />
        </svg>
        <img
          src={heroArt}
          alt="Planet Earth in flames with a thermometer — Small changes make a big impact"
          className="absolute bottom-0 right-0 hidden h-full w-auto mask-[linear-gradient(to_right,transparent,#000_18%)] md:block"
        />

        <div className="relative p-5 sm:p-7 md:max-w-[68%] xl:max-w-[64%]">
          <h1 className="font-display text-[26px] font-bold text-ink sm:text-[32px]">Welcome back, {firstName}!</h1>
          <p className="mt-1 text-[14px] text-ink/75 sm:text-[15px]">Together for a cleaner, healthier and more sustainable planet.</p>
          {d.sample && (
            <p className="mt-2 inline-flex items-center gap-1.5 rounded-full bg-[#fdf1de] px-2.5 py-0.5 text-[11px] font-semibold text-[#9a5b22] ring-1 ring-[#f2a12f]/30">
              <Info className="h-3 w-3" aria-hidden="true" /> Sample dataset — saved in this browser
            </p>
          )}

          <ul className="mt-5 grid grid-cols-2 gap-3 xl:grid-cols-4">
            {live.stats.map(([label, value, note, Icon, tone, to], i) => (
              <li key={label} className="animate-pop" style={{ animationDelay: `${i * 80}ms` }}>
                <Link to={to} className="block h-full rounded-xl bg-white/90 p-3.5 shadow-sm ring-1 ring-ink/6 backdrop-blur transition hover:-translate-y-0.5 hover:shadow-md">
                  <div className="flex items-center gap-3">
                    <span className={`grid h-11 w-11 shrink-0 place-items-center rounded-full text-white shadow ${STAT_TONE[tone]}`}>
                      <Icon className="h-5 w-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0">
                      <p className="text-[12.5px] leading-tight text-ink/70">{label}</p>
                      <p className="font-display text-[22px] font-bold leading-tight text-ink">
                        <CountUp value={value} />
                      </p>
                    </div>
                  </div>
                  <p className="mt-2 text-center text-[11px] text-[#0b7a86]">{note}</p>
                </Link>
              </li>
            ))}
          </ul>
        </div>
      </section>

      {/* row 2 */}
      <div className="grid gap-5 xl:grid-cols-12">
        <section className={`${PANEL} xl:col-span-5`}>
          <PanelHead icon={BarChart3} title="Heavy Metal Levels" sub="Mean ÷ reference value" action="View Details" to="/dashboard/analysis" />
          <div className="flex justify-end px-5 pt-2">
            {live.byMetal.length > 0 && <Legend items={MEDIA} reference />}
          </div>
          <div className="h-56 px-3 pb-3">
            {live.byMetal.length ? (
              <GroupedBars data={live.byMetal} series={MEDIA} label="Mean concentration divided by the reference value, by metal" />
            ) : (
              <NoResults />
            )}
          </div>
        </section>

        <section className={`${PANEL} xl:col-span-3`}>
          <PanelHead icon={Gauge} title="Pollution Indices" action="View All" to="/dashboard/indices" />
          <table className="mx-5 mb-2 mt-3 w-[calc(100%-2.5rem)] text-[13px]">
            <caption className="sr-only">Mean pollution index values across samples</caption>
            <tbody>
              {live.indices.map(([code, value, classify]) => (
                <tr key={code} className="border-b border-ink/6 last:border-0">
                  <th scope="row" className="py-2.5 text-left font-semibold text-ink">
                    {code}
                  </th>
                  <td className="py-2.5">
                    <span className="rounded-md bg-mint px-2 py-0.5 font-semibold tabular-nums text-ink">{fmt(value)}</span>
                  </td>
                  <td className="py-2.5 text-right">{value == null ? <span className="text-[11.5px] text-ink/45">No data</span> : <Badge tone={classify(value)[1]}>{classify(value)[0].replace(/^Class \d · /, '')}</Badge>}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <p className="px-5 pb-4 text-[10.5px] text-ink/45">Mean across samples · HPI, HEI, NPI from water · PLI, DC, Igeo from soil & sediment.</p>
        </section>

        <section className={`${PANEL} md:col-span-2 xl:col-span-4`}>
          <PanelHead icon={MapPin} title="Sampling Locations" action="View Map" to="/dashboard/gis" />
          <div className="p-4 pt-3">
            <SiteMap points={live.points} className="h-60" label="Map of sampling sites in Bangladesh coloured by lead level" />
            <div className="mt-2 flex flex-wrap items-center justify-between gap-2">
              <span className="text-[11px] font-semibold text-ink/60">Pb vs reference</span>
              <MapLegend items={MAP_LEGEND} />
            </div>
          </div>
        </section>
      </div>

      {/* row 3 */}
      <div className="grid gap-5 lg:grid-cols-2 xl:grid-cols-12">
        <section className={`${PANEL} xl:col-span-4`}>
          <PanelHead icon={FolderOpen} title="Recent Projects" action="View All" to="/dashboard/projects" />
          <div className="overflow-x-auto px-5 pb-4 pt-3">
            {recent.length ? (
              <table className="w-full text-[12px]">
                <thead>
                  <tr className="text-left text-[11.5px] text-ink/55">
                    <th className="pb-2 font-medium">Project Name</th>
                    <th className="pb-2 font-medium">Location</th>
                    <th className="pb-2 font-medium">Status</th>
                    <th className="pb-2 text-right font-medium">Samples</th>
                  </tr>
                </thead>
                <tbody>
                  {recent.map((p) => (
                    <tr key={p.id} className="border-t border-ink/6">
                      <td className="py-2.5 pr-2 font-medium text-ink">{p.name}</td>
                      <td className="py-2.5 pr-2 text-ink/70">{p.location}</td>
                      <td className="py-2.5 pr-2">
                        <Badge tone={STATUS_TONE[p.status]}>{p.status}</Badge>
                      </td>
                      <td className="py-2.5 text-right tabular-nums text-ink">{live.samplesPerProject[p.id] || 0}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            ) : (
              <p className="py-6 text-center text-[13px] text-ink/60">
                No projects yet.{' '}
                <Link to="/dashboard/projects?new=1" className="font-semibold text-leaf-700 hover:underline">
                  Create one
                </Link>
              </p>
            )}
          </div>
        </section>

        <section className={`${PANEL} xl:col-span-4`}>
          <PanelHead icon={LineChart} title="Trends" sub="Mean ÷ reference value" action="View Analysis" to="/dashboard/analysis" />
          <div className="px-5 pt-3">
            <Legend items={live.trend.series.map((s) => ({ label: s.key, color: TREND_COLOR[s.key] }))} reference={live.trend.months.length > 0} />
          </div>
          <div className="h-52 px-3 pb-1">
            {live.trend.months.length ? (
              <LineTrend
                months={live.trend.months}
                series={live.trend.series.map((s) => ({ ...s, color: TREND_COLOR[s.key] }))}
                label="Monthly mean concentration divided by the reference value"
              />
            ) : (
              <NoResults />
            )}
          </div>
          <p className="px-5 pb-4 text-[11.5px] text-ink/55">By collection month. Different sites may be sampled each month.</p>
        </section>

        <section className={`${PANEL} lg:col-span-2 xl:col-span-4`}>
          <PanelHead icon={BrainCircuit} title="Data Insights" />
          {live.insights ? (
            <>
              <div className="m-4 flex items-center gap-4 rounded-xl bg-[#eef6f6] p-4">
                <img src={robot} alt="" aria-hidden="true" className="h-16 w-16 shrink-0 animate-float" />
                <div>
                  <p className="text-[13px] leading-snug text-ink">{live.insights.headline}</p>
                  <Link
                    to="/dashboard/analysis"
                    className="mt-2.5 inline-flex items-center gap-1.5 rounded-lg bg-[#0b6a75] px-3.5 py-1.5 text-[12px] font-semibold text-white transition hover:bg-[#0b7a86]"
                  >
                    View Details <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                  </Link>
                </div>
              </div>
              <ul className="px-4 pb-2">
                {live.insights.items.map(({ icon, text }) => {
                  const Icon = INSIGHT_ICON[icon]
                  return (
                    <li key={icon} className="flex items-center gap-3 border-t border-ink/6 px-1 py-2.5 text-[12.5px] text-ink/80">
                      <Icon className="h-4 w-4 shrink-0 text-ink/60" aria-hidden="true" />
                      {text}
                    </li>
                  )
                })}
              </ul>
              <p className="px-5 pb-4 text-[11.5px] text-ink/55">Calculated from your results. A researcher should review them.</p>
            </>
          ) : (
            <NoResults />
          )}
        </section>
      </div>

      {/* row 4: live alerts and activity */}
      <div className="grid gap-5 lg:grid-cols-2">
        <section className={PANEL}>
          <PanelHead icon={BellRing} title="Needs Attention" sub={alerts.length > 5 ? `Top 5 of ${alerts.length}` : ''} />
          <div className="px-1 pb-2 pt-2">
            {alerts.length ? <AlertList alerts={alerts.slice(0, 5)} /> : <Empty icon={CheckCircle2} title="Nothing needs attention" />}
          </div>
        </section>

        <section className={PANEL}>
          <PanelHead icon={History} title="Recent Activity" action="View All" to="/dashboard/activity" />
          <div className="pb-2 pt-2">
            {d.activity.length ? (
              <ActivityList entries={d.activity.slice(0, 5)} />
            ) : (
              <Empty icon={History} title="No activity yet">
                Changes to projects, sites, samples and results appear here as they happen.
              </Empty>
            )}
          </div>
        </section>
      </div>

      {/* quick actions */}
      <section className="relative overflow-hidden rounded-2xl border border-ink/8 bg-[#e9f6f8] shadow-[0_6px_20px_-14px_rgba(15,52,69,0.35)]">
        <img src={quickArt} alt="" aria-hidden="true" className="absolute bottom-0 right-0 hidden h-full w-auto mask-[linear-gradient(to_right,transparent,#000_20%)] xl:block" />
        <div className="relative flex flex-col gap-4 p-5 lg:flex-row lg:items-center xl:pr-104">
          <h2 className="flex shrink-0 items-center gap-2.5 font-display text-[19px] font-semibold text-ink">
            <Leaf className="h-7 w-7 -rotate-12 text-leaf-600" aria-hidden="true" /> Quick Actions
          </h2>
          <ul className="grid flex-1 grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            {QUICK.map(([label, Icon, tone, to]) => (
              <li key={label}>
                <button
                  type="button"
                  onClick={() => navigate(to)}
                  className="group flex h-full w-full flex-col items-center justify-center gap-2 rounded-xl bg-white px-3 py-4 text-center shadow-sm ring-1 ring-ink/6 transition hover:-translate-y-1 hover:shadow-md hover:ring-leaf-500/40"
                >
                  <Icon className={`h-7 w-7 transition group-hover:scale-110 ${tone}`} aria-hidden="true" />
                  <span className="text-[12px] font-medium text-ink/80">{label}</span>
                </button>
              </li>
            ))}
          </ul>
        </div>
      </section>
    </div>
  )
}
