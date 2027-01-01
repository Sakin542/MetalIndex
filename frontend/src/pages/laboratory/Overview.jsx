import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { BadgeCheck, CalendarClock, CircleCheck, CircleDashed, Clock, FileText, FlaskConical, Gauge, History, Hourglass, Inbox, ListChecks, Microscope, UserRound, Warehouse } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useLaboratoryLive } from '../../hooks/useLaboratory.js'
import { useCustodyLive } from '../../hooks/useTracking.js'
import { api, apiError } from '../../lib/api.js'
import { CUSTODY } from '../../lib/custody.js'
import { CONTACTS, dueText, INSTRUMENT_STATES, instrumentPath, LAB_TYPES, labPath, typesText } from '../../lib/laboratory.js'
import { countryOf } from '../../lib/metals.js'
import { fmtDay, labelOf } from '../../lib/research.js'
import { BTN_GHOST, StatRow } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { Details } from '../../components/research/fields.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { Picture } from '../../components/custody/parts.jsx'
import { AccreditationMark, External, InstrumentState, NotSet, StateHistory, Warning } from '../../components/laboratory/parts.jsx'

function Logo({ laboratory: l, onDone }) {
  const input = useRef(null)
  const [failure, setFailure] = useState('')
  const run = async (request) => { setFailure(''); try { onDone((await request()).data) } catch (err) { const { message, errors } = apiError(err); setFailure(errors.logo ?? message) } if (input.current) input.current.value = '' }
  const send = (file) => { if (!file) return; const body = new FormData(); body.append('logo', file); run(() => api.post(`/laboratories/${l.id}/logo`, body)) }
  return (
    <div className="flex flex-wrap items-center gap-3 border-b border-ink/8 px-4 py-3 sm:px-5">
      {l.has_logo && <Picture key={l.version} url={`/laboratories/${l.id}/logo?v=${l.version}`} alt={`Logo of ${l.name}`} className="h-14 max-w-40 rounded-lg object-contain" />}
      <input ref={input} type="file" hidden accept="image/png,image/jpeg" aria-label="Choose a logo" onChange={(e) => send(e.target.files[0])} />
      <button type="button" className={BTN_GHOST} onClick={() => input.current.click()}>{l.has_logo ? 'Change the logo' : 'Add a logo'}</button>
      {l.has_logo && <button type="button" className={BTN_GHOST} onClick={() => run(() => api.delete(`/laboratories/${l.id}/logo`))}>Remove</button>}
      <Notice>{failure}</Notice>
    </div>
  )
}

function Profile({ laboratory: l, onDone }) {
  const { readOnly } = useWorkspace()
  const contact = (c) => c && <span className="block">{[c.name, c.email, c.phone].filter(Boolean).map((x) => <span key={x} className="block">{x}</span>)}</span>
  return (
    <Section icon={Microscope} title="Profile">
      {l.can.manage && !readOnly ? <Logo laboratory={l} onDone={onDone} /> : l.has_logo && <div className="border-b border-ink/8 px-4 py-3 sm:px-5"><Picture url={`/laboratories/${l.id}/logo?v=${l.version}`} alt={`Logo of ${l.name}`} className="h-14 max-w-40 rounded-lg object-contain" /></div>}
      <div className="px-4 pb-3 sm:px-5">
        <Details rows={[
          ['Type', l.type ? labelOf(LAB_TYPES, l.type) : <NotSet key="t" />], ['Registration', l.registration_number ?? <NotSet key="r" />], ['Address', [l.address, l.city, l.country && countryOf(l.country)].filter(Boolean).join(', ')],
          ['Map position', l.latitude === null ? <NotSet key="m" /> : <External key="m" href={`https://www.openstreetmap.org/?mlat=${l.latitude}&mlon=${l.longitude}#map=16/${l.latitude}/${l.longitude}`}>{l.latitude}, {l.longitude}</External>],
          ['Phone', l.phone ?? <NotSet key="p" />], ['Email', l.email ?? <NotSet key="e" />], ['Website', l.website ? <External key="w" href={l.website} /> : <NotSet key="w" />], ['Time zone', `${l.zone.replaceAll('_', ' ')}${l.timezone ? '' : ' (of the organization)'}`], ['Opening hours', l.opening_hours ?? <NotSet key="o" />],
          ['Accepts', typesText(l.sample_types) || <NotSet key="a" />], ...CONTACTS.map(([kind, label]) => [`${label} contact`, contact(l.contacts[kind]) ?? <NotSet key={kind} />]), ['Delivery', l.delivery_instructions ?? <NotSet key="d" />, true],
        ]} />
      </div>
    </Section>
  )
}

const TAB_OF = { manager: 'analysts', analyst: 'analysts', instrument: 'instruments', method: 'methods', accreditation: 'accreditation' }
function Readiness({ rows, id }) {
  const open = rows.filter((r) => !r.done).length
  return (
    <Section icon={ListChecks} title="Readiness">
      <div className="p-4 sm:p-5">
        <p className="text-[13px] text-ink">{open ? `${open} of ${rows.length} are still missing.` : 'Nothing on this list is missing.'} <span className="text-ink/70">This is a list of what is stored, not a score of quality.</span></p>
        <ul className="mt-3 grid gap-x-6 gap-y-2 sm:grid-cols-2">
          {rows.map((r) => <li key={r.key} className="flex items-center gap-2 text-[13px] text-ink">{r.done ? <CircleCheck className="h-4 w-4 shrink-0 text-leaf-700" aria-hidden="true" /> : <CircleDashed className="h-4 w-4 shrink-0 text-[#9a4a06]" aria-hidden="true" />}{!r.done && TAB_OF[r.key] ? <Link to={labPath(id, TAB_OF[r.key])} className={LINK}>{r.label}</Link> : r.label}<span className="text-ink/70">{r.done ? 'stored' : 'missing'}</span></li>)}
        </ul>
      </div>
    </Section>
  )
}

const Lines = ({ rows, empty }) => (rows.length ? <ul className="divide-y divide-ink/8">{rows.map(([key, left, right]) => <li key={key} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2 text-[13px] text-ink"><span className="min-w-0 wrap-anywhere">{left}</span><span>{right}</span></li>)}</ul> : <p className="text-[13px] text-ink/70">{empty}</p>)

function Dashboard({ laboratory: l, request }) {
  const { p } = useWorkspace()
  return (
    <Loadable request={request}>
      {(d) => {
        const soon = `in the next ${d.warning_days} days`
        const due = (day) => `${fmtDay(day, p)}, ${dueText(day, d.today)}`
        return (
          <div className="space-y-5">
            <StatRow items={[
              { icon: Inbox, label: 'To receive', value: d.samples.to_receive, to: `${CUSTODY}/receipt` }, { icon: Warehouse, label: 'In storage', value: d.samples.in_storage, to: `${CUSTODY}/board?laboratory=${l.id}` },
              { icon: FlaskConical, label: 'In analysis', value: d.samples.in_analysis, to: `${CUSTODY}/board?laboratory=${l.id}` }, { icon: Hourglass, label: 'Holding time ending', value: d.samples.holding, to: `${CUSTODY}/board?laboratory=${l.id}` },
            ]} />
            <div className="grid gap-5 xl:grid-cols-2">
              <Section icon={Gauge} title="Instruments"><div className="p-4 sm:p-5"><Lines empty="No instrument yet." rows={INSTRUMENT_STATES.filter(([state]) => d.instruments[state]).map(([state]) => [state, <InstrumentState key={state} value={state} />, d.instruments[state]])} />{d.without_interval > 0 && <p className="mt-2 text-[12.5px] text-ink/75">Interval not set for {d.without_interval}.</p>}</div></Section>
              <Section icon={CalendarClock} title="Calibration due"><div className="p-4 sm:p-5"><Lines empty={`Nothing is late or due ${soon}.`} rows={d.calibration.map((i) => [i.id, <Link key="l" to={instrumentPath(i.id)} className={LINK}>{i.name}</Link>, i.late ? <Warning key="w">Late: {due(i.on)}</Warning> : due(i.on)])} /></div></Section>
              <Section icon={UserRound} title="Authorizations ending"><div className="p-4 sm:p-5"><Lines empty={`No authorization ends ${soon}.`} rows={d.authorizations.map((a) => [a.id, `${a.name}, ${a.method}`, due(a.on)])} /></div></Section>
              <Section icon={BadgeCheck} title="Accreditation to look at"><div className="p-4 sm:p-5"><Lines empty="Nothing to look at." rows={d.accreditation.map((a) => [a.id, `${a.body}, ${a.certificate_number}`, <span key="s" className="flex items-center gap-2"><AccreditationMark value={a.state} />{a.on && fmtDay(a.on, p)}</span>])} /></div></Section>
              <Section icon={FileText} title="Reports to review"><p className="p-4 text-[13px] text-ink sm:p-5">{d.reports_to_review ? <Link to={`${labPath(l.id, 'reports')}&state=to_review`} className={LINK}>{d.reports_to_review} {d.reports_to_review === 1 ? 'report waits' : 'reports wait'} for a review</Link> : 'No report waits for a review.'}</p></Section>
              <Section icon={Clock} title="From receipt to report"><p className="p-4 text-[13px] text-ink sm:p-5">{d.turnaround.median === null ? <>Not enough data. {d.turnaround.count} of at least {d.turnaround.enough} reports have both dates.</> : <><strong>{d.turnaround.median} days</strong>, the median of {d.turnaround.count} reports.</>}</p></Section>
            </div>
          </div>
        )
      }}
    </Loadable>
  )
}

export default function Overview({ laboratory: l, onDone }) {
  const inside = l.can.inside
  const dashboard = useApi(inside ? `/laboratories/${l.id}/dashboard` : null, {}, l.id)
  const history = useApi(inside ? `/laboratories/${l.id}/history` : null, {}, l.id)
  useLaboratoryLive(() => { dashboard.refresh(); history.refresh() }, (m) => m.laboratory_id === l.id)
  useCustodyLive(dashboard.refresh, () => inside)
  return (
    <div className="space-y-5">
      {inside && <Dashboard laboratory={l} request={dashboard} />}
      {l.readiness && <Readiness rows={l.readiness} id={l.id} />}
      <Profile laboratory={l} onDone={onDone} />
      {inside && <Section icon={History} title="Changes of the state"><Loadable request={history}>{(rows) => <StateHistory rows={rows} icon={History} />}</Loadable></Section>}
    </div>
  )
}
