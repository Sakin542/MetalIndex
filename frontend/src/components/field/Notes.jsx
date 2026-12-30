import { useState } from 'react'
import { AlertTriangle, CircleCheck, NotebookPen, Star } from 'lucide-react'
import { useOutletContext } from 'react-router-dom'
import { humanize } from '../../lib/access.js'
import { store, useSync } from '../../lib/field/app.js'
import { noteValues } from '../../lib/field/form.js'
import { at } from '../../lib/field/screens.js'
import { newKey } from '../../lib/samples.js'
import { BTN, BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'
import { Choice } from '../samples/fields.jsx'
import { MAIN, RecordState, Saved } from './ui.jsx'

const QUIET = 4000 // a moment without typing before it is sent
const EMPTY = { kind: 'note', body: '', mark: null, choices: {} }
const isEmpty = (v) => !v.body.trim() && !Object.values(v.choices).some((list) => list.length)
export const choiceLabel = (value) => humanize(value)

function Editor({ visitId, uuid, about, initial, choices, onClose }) {
  const [values, setValues] = useState(initial)
  const change = (patch) => {
    const next = { ...values, ...patch }
    setValues(next)
    if (!isEmpty(next) || store.record(uuid)) store.saveNote(visitId, uuid, { ...next, ...about }, { quiet: QUIET }).catch(() => {})
  }
  const toggle = (key, value) => { const list = values.choices[key] ?? []; change({ choices: { ...values.choices, [key]: list.includes(value) ? list.filter((v) => v !== value) : [...list, value] } }) }
  const done = async () => {
    const record = store.record(uuid)
    if (record && isEmpty(values) && !record.sent && record.version === null) await store.drop([record])
    onClose()
  }
  return (
    <div className="space-y-4 rounded-xl border border-ink/20 bg-white p-4">
      <Field label="Note" hint="Use the microphone of your keyboard to speak it."><textarea rows={4} autoFocus maxLength={5000} className={INPUT} value={values.body} onChange={(e) => change({ body: e.target.value })} /></Field>
      {Object.entries(choices).map(([key, list]) => (
        <fieldset key={key}>
          <legend className="mb-1.5 font-semibold text-ink">{humanize(key)}</legend>
          <div className="flex flex-wrap gap-2">
            {list.map((value) => {
              const on = !!values.choices[key]?.includes(value)
              return <label key={value} className={`flex cursor-pointer items-center gap-2 rounded-lg border px-3 text-ink ${on ? 'border-leaf-600 bg-mint font-semibold' : 'border-ink/20'}`}><input type="checkbox" className="accent-leaf-600" checked={on} onChange={() => toggle(key, value)} /> {choiceLabel(value)}</label>
            })}
          </div>
        </fieldset>
      ))}
      <Choice legend="Mark" value={values.mark ?? ''} options={[['', 'Normal'], ['important', 'Important'], ['problem', 'Problem']]} onChange={(mark) => change({ mark: mark || null })} hint="The Project Managers see a problem at once when the note is sent." />
      <Saved />
      <button type="button" className={`${BTN} w-full`} onClick={done}>Done</button>
    </div>
  )
}

function Correction({ visitId, note, onClose }) {
  const [body, setBody] = useState('')
  const save = async (e) => { e.preventDefault(); await store.add(visitId, 'note', { kind: 'correction', parent: note.uuid, body: body.trim(), choices: {}, mark: null }).catch(() => {}); onClose() }
  return <form onSubmit={save} className="space-y-3 pt-2"><Field label="Correction" required><textarea rows={3} autoFocus maxLength={5000} className={INPUT} value={body} onChange={(e) => setBody(e.target.value)} /></Field><button type="submit" className={`${BTN} w-full`} disabled={!body.trim()}>Add the correction</button></form>
}

const MARKS = { important: [Star, 'Important'], problem: [AlertTriangle, 'Problem'] }

/** Notes of a visit, a site or a sample, with their corrections and the comments of the managers. */
export default function Notes({ visitId, view, about = {}, writable, locked }) {
  const { person } = useOutletContext()
  const { sending } = useSync()
  const [open, setOpen] = useState(null)
  const [correct, setCorrect] = useState(null)
  const { site, sample } = about
  const link = sample ? { sample: sample.ref } : site ? { site: site.ref } : {}
  const rows = view.notes.filter((n) => n.kind === 'note' && (sample ? n.sample_id === sample.id : site ? n.site_id === site.id && !n.sample_id : !n.site_id && !n.sample_id))
  return (
    <div className="space-y-3">
      {rows.map((n) => {
        if (open === n.uuid) return <Editor key={n.uuid} visitId={visitId} uuid={n.uuid} about={link} choices={view.note_choices} initial={{ ...noteValues(n), kind: 'note' }} onClose={() => setOpen(null)} />
        const record = store.record(n.uuid)
        const [Icon, label] = MARKS[n.mark] ?? []
        return (
          <article key={n.uuid} className="space-y-1.5 rounded-xl border border-ink/20 bg-white p-4 text-ink">
            {Icon && <p className="flex items-center gap-1.5 font-semibold"><Icon className="h-5 w-5" aria-hidden="true" /> {label}{n.closed_at && <span className="ml-2 inline-flex items-center gap-1 font-normal"><CircleCheck className="h-5 w-5" aria-hidden="true" /> Solved</span>}</p>}
            {n.body && <p className="whitespace-pre-wrap wrap-anywhere">{n.body}</p>}
            {Object.entries(n.choices ?? {}).map(([key, list]) => <p key={key}><strong className="font-semibold">{humanize(key)}:</strong> {list.map(choiceLabel).join(', ')}</p>)}
            <p>{n.user?.name}, {at(n.written_at)}</p>
            <RecordState record={record} sending={sending} />
            {record?.problem && <Notice>{record.problem.message}</Notice>}
            {view.notes.filter((c) => c.parent === n.uuid).map((c) => <div key={c.uuid} className="border-l-4 border-ink/20 pl-3"><p className="whitespace-pre-wrap wrap-anywhere"><strong className="font-semibold">{c.kind === 'correction' ? 'Correction' : 'Comment'}:</strong> {c.body}</p><p>{c.user?.name}, {at(c.written_at)}</p></div>)}
            {writable && n.user?.id === person.id && !open && <button type="button" className={BTN_GHOST} onClick={() => setOpen(n.uuid)}>Edit</button>}
            {locked && view.visit.can_collect && (correct === n.uuid ? <Correction visitId={visitId} note={n} onClose={() => setCorrect(null)} /> : <button type="button" className={BTN_GHOST} onClick={() => setCorrect(n.uuid)}>Add a correction</button>)}
          </article>
        )
      })}
      {!rows.length && !writable && <p className="text-ink">No notes.</p>}
      {open && !rows.some((n) => n.uuid === open) && <Editor key={open} visitId={visitId} uuid={open} about={link} choices={view.note_choices} initial={EMPTY} onClose={() => setOpen(null)} />}
      {writable && !open && <button type="button" className={MAIN} onClick={() => setOpen(newKey())}><NotebookPen className="h-5 w-5" aria-hidden="true" /> Write a note</button>}
    </div>
  )
}
