import { Fragment, lazy, Suspense } from 'react'
import { Link, useOutletContext } from 'react-router-dom'
import { ArrowRight, Bell, Building2, CalendarDays, ClipboardCheck, ClipboardList, Database, FileText, FlaskConical, FolderKanban, Gauge, LineChart, MapPin, TestTube } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { can } from '../../lib/access.js'
import { fmtDay, fmtTime } from '../../lib/research.js'
import { Empty, PANEL, StatRow, today } from '../dashboard/ui.jsx'
import { Loadable, Section } from '../access/ui.jsx'
import SampleCards from '../samples/SampleCards.jsx'
import { LiveState, useSamplesLive } from '../samples/parts.jsx'
import PointsMap from '../site/PointsMap.jsx'
import { MetalsChart, MonthsChart, ProjectProgress, ResultStates, SampleSteps } from './DashboardCharts.jsx'

const DashboardSpatial = lazy(() => import('../spatial/DashboardSpatial.jsx'))
const COUNTS = [
  ['projects', 'projects', 'Projects', FolderKanban], ['samples', 'samples', 'Samples', TestTube], ['measurements', 'measurements', 'Results', FlaskConical], ['tasks', 'tasks?status=open', 'Open tasks', ClipboardList],
  ['sampling_sites', 'sampling-sites', 'Sampling sites', MapPin], ['analyses', 'analyses', 'Analyses', LineChart], ['reports', 'reports', 'Reports', FileText], ['datasets', 'datasets', 'Datasets', Database],
]
const All = ({ to, children }) => <Link to={to} className="inline-flex items-center gap-1 text-[12.5px] font-semibold text-[#0b7a86] hover:underline">{children} <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" /></Link>
const ROW = 'flex flex-wrap items-baseline gap-x-3 gap-y-0.5 px-4 py-2.5 text-[13.5px] text-ink hover:bg-mint sm:px-5'

function MyTasks({ p }) {
  const request = useApi('/tasks', { mine: 1, status: 'open', per_page: 5 })
  return (
    <Section icon={ClipboardList} title="Your open tasks" action={<All to="/dashboard/tasks?mine=1&status=open">All tasks</All>}>
      <Loadable request={request} empty={<Empty icon={ClipboardList} title="No open tasks">Tasks that somebody gives you appear here.</Empty>}>
        {(rows) => (
          <ul className="divide-y divide-ink/8">
            {rows.map((t) => (
              <li key={t.id}>
                <Link to={`/dashboard/tasks?mine=1&status=open&project_id=${t.project_id}`} className={ROW}>
                  <span className="min-w-0 flex-1 basis-48 font-semibold wrap-anywhere">{t.title}</span>
                  <span className={t.due_date && t.due_date < today() ? 'font-semibold text-red-700' : 'text-ink/70'}>{t.due_date ? `Due ${fmtDay(t.due_date, p)}` : 'No date'}</span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Loadable>
    </Section>
  )
}

function Waiting({ user }) {
  const request = useApi('/reviews')
  return (
    <Section icon={ClipboardCheck} title="Waiting for your review" action={<All to="/dashboard/reviews">Reviews</All>}>
      <Loadable request={request}>
        {({ measurements, reports }) => {
          const rows = [can(user, 'measurements.approve') && [measurements.length, 'signed off results'], can(user, 'reports.approve') && [reports.length, 'submitted reports']].filter(Boolean)
          return (
            <ul className="flex flex-1 flex-col justify-center divide-y divide-ink/8">
              {rows.map(([count, label]) => <li key={label}><Link to="/dashboard/reviews" className={ROW}><strong className="font-display text-[24px] tabular-nums">{count}</strong> {label}</Link></li>)}
            </ul>
          )
        }}
      </Loadable>
    </Section>
  )
}

function Messages({ p }) {
  const request = useApi('/notifications')
  return (
    <Section icon={Bell} title="Latest notifications" action={<All to="/dashboard/notifications">All</All>}>
      <Loadable request={request} empty={<Empty icon={Bell} title="No notifications yet">You are told here when a task, review or result needs you.</Empty>}>
        {(rows) => (
          <ul className="divide-y divide-ink/8">
            {rows.slice(0, 5).map((n) => <li key={n.id}><Link to={n.path} className={ROW}><span className={`min-w-0 flex-1 basis-48 ${n.read_at ? '' : 'font-semibold'}`}>{n.title}</span><span className="text-[12.5px] text-ink/65">{fmtTime(n.created_at, p)}</span></Link></li>)}
          </ul>
        )}
      </Loadable>
    </Section>
  )
}

function Hint({ title, children }) {
  return (
    <section className={`${PANEL} flex items-start gap-3 px-5 py-4 text-[13.5px] text-ink`}>
      <Building2 className="mt-0.5 h-5 w-5 shrink-0 text-leaf-700" aria-hidden="true" />
      <p><strong className="block">{title}</strong> {children}</p>
    </section>
  )
}

/** Boxes next to each other: a wide and a narrow one per row. What has no partner takes the whole row. */
const WIDE = { lab_analyst: ['steps', 'months', 'metals'], viewer: ['metals', 'months', 'projects'], project_manager: ['months', 'projects', 'metals'] }
const NARROW = { lab_analyst: ['results', 'tasks', 'messages'], viewer: ['messages', 'tasks'], project_manager: ['results', 'reviews', 'tasks'], admin: ['results', 'reviews', 'tasks'] }

function Boxes({ request, user, visit, p }) {
  const data = request.data
  // While loading nobody knows yet what the role may see: the boxes wait, those without an answer go away.
  const shows = (key) => !data || data[key] !== null
  const reviews = can(user, 'measurements.approve', 'reports.approve')
  const boxes = {
    months: shows('months') && <Section icon={CalendarDays} title="Samples and results by month"><Loadable request={request}>{(d) => <MonthsChart rows={d.months} p={p} />}</Loadable></Section>,
    results: shows('results') && can(user, 'unapproved_data.view') && <Section icon={FlaskConical} title="State of the results"><Loadable request={request}>{(d) => <ResultStates counts={d.results} />}</Loadable></Section>,
    metals: can(user, 'measurements.view') && (
      <Section icon={Gauge} title="Metals compared with their limit" action={can(user, 'gis.view') && <All to="/dashboard/gis">Map</All>}>
        <Loadable request={request}>{(d) => (d.metals ? <MetalsChart metals={d.metals} p={p} /> : <Empty icon={Gauge} title="No approved results yet">Approved results are compared with a published limit here.</Empty>)}</Loadable>
      </Section>
    ),
    projects: shows('projects') && (
      <Section icon={FolderKanban} title="Projects" action={<All to="/dashboard/projects">All projects</All>}>
        <Loadable request={request}>{(d) => (d.projects.length ? <ProjectProgress rows={d.projects} onlyApproved={!can(user, 'unapproved_data.view')} /> : <Empty icon={FolderKanban} title="No projects yet">{can(user, 'projects.create') ? 'Create the first one on the Projects page.' : 'A project manager adds you to a project.'}</Empty>)}</Loadable>
      </Section>
    ),
    steps: shows('samples') && <Section icon={TestTube} title="Samples on their way" action={<All to="/dashboard/samples">Samples</All>}><Loadable request={request}>{(d) => <SampleSteps counts={d.samples} />}</Loadable></Section>,
    tasks: !visit && can(user, 'projects.view') && <MyTasks p={p} />,
    reviews: !visit && reviews && <Waiting user={user} />,
    messages: !visit && can(user, 'notifications.update_preferences', 'alerts.view') && <Messages p={p} />,
  }
  const pick = (lists, other) => (lists[user.roleKey] ?? other).filter((key) => boxes[key])
  const [wide, narrow] = [pick(WIDE, ['months', 'metals', 'projects']), pick(NARROW, ['results', 'tasks', 'messages'])]
  return Array.from({ length: Math.max(wide.length, narrow.length) }, (_, i) => {
    const row = [wide[i], narrow[i]].filter(Boolean)
    return (
      <div key={row.join()} className={`grid gap-5 ${row.length === 2 ? 'xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' : ''}`}>
        {row.map((key) => <Fragment key={key}>{boxes[key]}</Fragment>)}
      </div>
    )
  })
}

/** onChange: a sample changed somewhere, so the other numbers of the page may have changed too. */
function Samples({ onChange }) {
  const request = useApi('/samples/summary')
  const live = useSamplesLive(null, () => { request.refresh(); onChange() })
  return (
    <section aria-label="Samples" className="space-y-2">
      <LiveState live={live} />
      {!request.error && <SampleCards request={request} />}
    </section>
  )
}

const EVERY_SITE = {}
function SitesMap({ filters, empty, action }) {
  return (
    <Section icon={MapPin} title="Map of the sampling sites" action={action}>
      <PointsMap filters={filters} empty={empty} label="Map of the sampling sites" className="h-96 sm:h-110" />
    </Section>
  )
}

/** Work of the current organization, for every role: numbers, own tasks, and what waits for a decision. */
export default function ResearchOverview() {
  const { user, organizations, current, lost, summary, workspace, ready } = useOutletContext()
  const overview = useApi(ready ? '/research/overview' : null)
  if (!organizations.data) return null
  if (lost) return <Hint title="You no longer have access to the organization you worked in">Choose another one at the top of the page, or ask its Owner.</Hint>
  if (!current) {
    return (
      <>
        <Hint title="You are not in an organization yet">Projects, samples and results belong to an organization. Ask its Owner to invite {user.email}.</Hint>
        <SitesMap filters={null} empty="Your sampling sites appear here once you are in an organization." />
      </>
    )
  }
  if (current.status === 'suspended') return <Hint title={`${current.name} is suspended`}>Its data cannot be opened until a MetalIndex administrator restores it.</Hint>
  if (!ready) return null
  const p = workspace.data?.organization.preferences
  // NULL: the role may not look there. Whole rows of four only.
  const items = COUNTS.filter(([key]) => summary.data?.[key] !== null).map(([key, path, label, icon]) => ({ icon, label, value: summary.data?.[key], to: `/dashboard/${path}` }))
  return (
    <>
      {!summary.error && <StatRow items={items.length > 4 ? items.slice(0, items.length - (items.length % 4)) : items} />}
      {can(user, 'sampling_sites.view') && <SitesMap filters={EVERY_SITE} empty="No sampling sites yet." action={<All to="/dashboard/sampling-sites">All sites</All>} />}
      {can(user, 'gis.view') && workspace.data && <Suspense fallback={null}><DashboardSpatial /></Suspense>}
      {can(user, 'samples.view') && workspace.data && <Samples onChange={() => { overview.refresh(); summary.refresh() }} />}
      <Boxes request={overview} user={user} visit={!!current.visit} p={p} />
    </>
  )
}
