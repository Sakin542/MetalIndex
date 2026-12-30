import { useState } from 'react'
import { ClipboardCheck, Map as MapIcon, Pause, Play, Plus } from 'lucide-react'
import { sitePath, store, useField, visitPath } from '../../lib/field/app.js'
import { seconds } from '../../lib/field/form.js'
import { at, isDone, isTaken, planOf, useVisit } from '../../lib/field/screens.js'
import { labelOf } from '../../lib/research.js'
import { VISIT_STATUS } from '../../lib/sampling.js'
import { Link } from 'react-router-dom'
import { BTN_GHOST } from '../../components/dashboard/ui.jsx'
import { Notice } from '../../components/access/ui.jsx'
import { Block, MAIN, Missing, Row, Rows, Screen, SIDE, SiteState } from '../../components/field/ui.jsx'
import Notes from '../../components/field/Notes.jsx'
import Photos from '../../components/field/Photos.jsx'

/** Start, pause or go on. The server gets the time of the phone. */
export const act = (visitId, action) => store.add(visitId, 'visit', { action, at: seconds(store.now()) }).catch(() => {})

function Equipment({ visitId, items }) {
  const { equipment } = useField()
  const checked = equipment[visitId] ?? []
  if (!items?.length) return null
  const toggle = (name) => store.setMeta('equipment', { ...equipment, [visitId]: checked.includes(name) ? checked.filter((n) => n !== name) : [...checked, name] }).catch(() => {})
  return (
    <Block title="Equipment" aside={<span className="tabular-nums text-ink">{items.filter((n) => checked.includes(n)).length} of {items.length}</span>}>
      <ul className="divide-y divide-[var(--field-line)] overflow-hidden rounded-xl border border-ink/20 bg-white">{items.map((name) => <li key={name}><label className="flex items-center gap-3 px-4 text-ink"><input type="checkbox" className="accent-leaf-600" checked={checked.includes(name)} onChange={() => toggle(name)} /> <span className="wrap-anywhere">{name}</span></label></li>)}</ul>
    </Block>
  )
}

export default function Visit() {
  const { visitId, pack, view, locked, closed, writable } = useVisit()
  const [tab, setTab] = useState('sites')
  if (!view) return <Missing />
  const { visit, sites, samples, points } = view
  const next = sites.find((s) => !isDone(s))
  const taken = samples.filter(isTaken).length
  const started = !!visit.started_at
  const action = !writable ? <Link className={MAIN} to={visitPath(visitId, '/review')}><ClipboardCheck className="h-5 w-5" aria-hidden="true" /> Open the review</Link>
    : !started ? <button type="button" className={MAIN} onClick={() => act(visitId, 'start')}><Play className="h-5 w-5" aria-hidden="true" /> Start the visit</button>
      : visit.paused_at ? <button type="button" className={MAIN} onClick={() => act(visitId, 'resume')}><Play className="h-5 w-5" aria-hidden="true" /> Continue the visit</button>
        : next ? <Link className={MAIN} to={sitePath(visitId, next.ref)}>{next.progress.status === 'in_progress' ? 'Go on at' : 'Next site:'} {next.site_name}</Link>
          : <Link className={MAIN} to={visitPath(visitId, '/review')}><ClipboardCheck className="h-5 w-5" aria-hidden="true" /> Review and sign</Link>
  return (
    <Screen back="/field" title={visit.plan.name} progress={`${sites.filter(isDone).length} of ${sites.length} sites, ${taken} of ${Math.max(points.length, taken)} samples`} action={action}>
      <Notice>{closed}</Notice>
      <p className="text-ink">{pack.data.project.name}. {labelOf(VISIT_STATUS, visit.status)}{started && `, started ${at(visit.started_at)}`}{visit.paused_at && `, paused ${at(visit.paused_at)}`}{visit.finished_at && `, finished ${at(visit.finished_at)}`}.</p>
      {visit.reopen_reason && !visit.finished_at && <Notice ok>Reopened: {visit.reopen_reason}</Notice>}
      <div role="group" aria-label="Parts of the visit" className="grid grid-cols-3 gap-2">
        {[['sites', 'Sites'], ['photos', 'Photos'], ['notes', 'Notes']].map(([key, label]) => <button key={key} type="button" aria-pressed={tab === key} className={`min-h-12 rounded-lg border border-ink/20 font-semibold ${tab === key ? 'bg-leaf-600 text-white' : 'bg-white text-ink'}`} onClick={() => setTab(key)}>{label}</button>)}
      </div>
      {tab === 'photos' && <Photos visitId={visitId} view={view} writable={writable} />}
      {tab === 'notes' && <Notes visitId={visitId} view={view} writable={writable} locked={locked} />}
      {tab === 'sites' && (
        <>
          <Rows>
            {sites.map((s, i) => {
              const { points: planned, taken: here } = planOf(view, s)
              return (
                <Row key={s.ref} to={sitePath(visitId, s.ref)} title={`${i + 1}. ${s.site_name}`}>
                  <span className="block">{s.site_code}{s.site_status === 'proposed' && ', proposed'}</span>
                  <span className="mt-0.5 flex flex-wrap gap-x-4"><SiteState value={s.progress.status} /><span className="tabular-nums">{here.length} of {Math.max(planned.length, here.length)} samples</span></span>
                </Row>
              )
            })}
          </Rows>
          <div className="grid gap-2 sm:grid-cols-2">
            <Link className={SIDE} to={visitPath(visitId, '/map')}><MapIcon className="h-5 w-5" aria-hidden="true" /> Map</Link>
            {writable && <Link className={SIDE} to={visitPath(visitId, '/sites/new')}><Plus className="h-5 w-5" aria-hidden="true" /> Propose a new site</Link>}
          </div>
          <Equipment visitId={visitId} items={visit.equipment} />
          {visit.team.length > 0 && <Block title="Team"><p className="text-ink">{visit.team.map((m) => `${m.name}${m.is_leader ? ' (leader)' : ''}`).join(', ')}</p></Block>}
          {visit.notes && <Block title="Notes of the plan"><p className="whitespace-pre-wrap text-ink wrap-anywhere">{visit.notes}</p></Block>}
          {started && writable && (
            <div className="grid gap-2 sm:grid-cols-2">
              {!visit.paused_at && !visit.finished_at && <button type="button" className={BTN_GHOST} onClick={() => act(visitId, 'pause')}><Pause className="h-5 w-5" aria-hidden="true" /> Pause the visit</button>}
              {next && <Link className={BTN_GHOST} to={visitPath(visitId, '/review')}><ClipboardCheck className="h-5 w-5" aria-hidden="true" /> Review and sign</Link>}
            </div>
          )}
        </>
      )}
    </Screen>
  )
}
