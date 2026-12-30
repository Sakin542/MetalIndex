import { useEffect, useState } from 'react'
import { useNavigate, useOutletContext } from 'react-router-dom'
import { CalendarDays, CircleCheck, Download, Loader2 } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { store, useField, visitPath } from '../../lib/field/app.js'
import { prepareVisit } from '../../lib/field/prepare.js'
import { isUnsent } from '../../lib/field/store.js'
import { fmtSize, labelOf } from '../../lib/research.js'
import { VISIT_STATUS } from '../../lib/sampling.js'
import { BTN, Empty, today } from '../../components/dashboard/ui.jsx'
import { Notice } from '../../components/access/ui.jsx'
import { Block, Row, Rows, Screen } from '../../components/field/ui.jsx'
import InstallHelp from '../../components/field/InstallHelp.jsx'

const DAY = 86400000
const shift = (day, by) => new Date(Date.parse(day) + by * DAY).toISOString().slice(0, 10)
const days = (v) => (v.start_date === v.end_date ? v.start_date : `${v.start_date} to ${v.end_date}`)
const time = (iso) => new Date(iso).toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })

function Visit({ visit, prepared }) {
  const navigate = useNavigate()
  const { online, signedIn } = useOutletContext()
  const [state, setState] = useState({ busy: false, problem: '' })
  const prepare = async () => {
    setState({ busy: true, problem: '' })
    try {
      const { warning } = await prepareVisit(visit.id)
      setState({ busy: false, problem: warning })
    } catch (error) {
      setState({ busy: false, problem: error.message })
    }
  }
  const waiting = prepared ? store.records(visit.id).filter(isUnsent).length : 0
  const text = <span className="block text-[1rem]">{visit.project.name}<br />{days(visit)}, {labelOf(VISIT_STATUS, visit.status).toLowerCase()}</span>
  if (prepared) {
    return (
      <Row onClick={() => navigate(visitPath(visit.id))} title={visit.plan.name}>
        {text}
        <span className="mt-1 flex items-start gap-1.5 text-[1rem]"><CircleCheck className="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" /> <span>Ready for offline. {fmtSize(prepared.size)}, loaded {time(prepared.loadedAt)}{waiting > 0 && `. ${waiting} waiting to be sent`}</span></span>
        {prepared.gone && <span className="mt-1 block font-semibold">You cannot open this visit on the server any more. Your records are kept here and are sent for a decision.</span>}
        {state.problem && <Notice>{state.problem}</Notice>}
      </Row>
    )
  }
  return (
    <li className="space-y-3 px-4 py-3 text-ink">
      <div><strong className="block font-semibold wrap-anywhere">{visit.plan.name}</strong>{text}</div>
      <Notice>{state.problem}</Notice>
      <button type="button" className={`${BTN} w-full`} disabled={state.busy || !online || !signedIn} onClick={prepare}>{state.busy ? <Loader2 className="h-5 w-5 animate-spin" aria-hidden="true" /> : <Download className="h-5 w-5" aria-hidden="true" />} {state.busy ? 'Loading the visit…' : 'Prepare for offline'}</button>
    </li>
  )
}

/** The visits of this person around today, and everything that is on the phone. */
export default function Today() {
  const { online, signedIn, person } = useOutletContext()
  useField()
  const [list, setList] = useState({ rows: null, problem: '' })
  useEffect(() => {
    if (!online || !signedIn) return undefined
    const stop = new AbortController()
    const day = today()
    const load = () => api.get('/sampling-visits', { params: { mine: 1, from: shift(day, -7), to: shift(day, 14), per_page: 100 }, signal: stop.signal, organizationId: person.organizationId, skipAuthRedirect: true })
      .then(({ data }) => setList({ rows: data.data, problem: '' })).catch((error) => { if (!stop.signal.aborted) setList((l) => ({ ...l, problem: apiError(error).message })) })
    load()
    const timer = setInterval(() => !document.hidden && load(), 30000)
    return () => { stop.abort(); clearInterval(timer) }
  }, [online, signedIn, person.organizationId])

  const packages = store.packages()
  const known = new Map((list.rows ?? []).map((v) => [v.id, v]))
  packages.forEach((p) => known.set(p.visitId, { ...p.data.visit, ...store.view(p.visitId).visit }))
  const day = today()
  const rows = [...known.values()].sort((a, b) => (a.start_date < b.start_date ? -1 : 1))
  const isOpen = (v) => v.start_date <= day && v.end_date >= day
  const groups = [['Today', rows.filter(isOpen)], ['Coming', rows.filter((v) => v.start_date > day && v.status !== 'cancelled')], ['Earlier', rows.filter((v) => v.end_date < day)]].filter(([, r]) => r.length)
  return (
    <Screen title="Today's visits" progress={person.organization}>
      <InstallHelp />
      {list.problem && online && <Notice>{list.problem}</Notice>}
      {!rows.length && (online && signedIn && list.rows === null && !list.problem
        ? <p role="status">Loading your visits…</p>
        : <Empty icon={CalendarDays} title="No visits">{online ? 'You are not in the team of a visit between last week and the next two weeks. A Project Manager plans visits in the sampling plan.' : 'No visit was prepared on this phone. Prepare one when you have a connection.'}</Empty>)}
      {groups.map(([title, visits]) => <Block key={title} title={title}><Rows>{visits.map((v) => <Visit key={v.id} visit={v} prepared={packages.find((p) => p.visitId === v.id)} />)}</Rows></Block>)}
    </Screen>
  )
}
