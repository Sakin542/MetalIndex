import { useState } from 'react'
import { NotebookPen, Pencil, Pin, PinOff, Plus, Trash2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { fmtTime, labelOf } from '../../lib/research.js'
import { NOTE_CATEGORIES } from '../../lib/sites.js'
import { Badge, BTN_GHOST, Empty, Field, ICON_BTN } from '../dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, Section } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { useWorkspace } from '../research/context.js'

const TONE = { access: 'blue', safety: 'red', pollution_source: 'orange', weather: 'purple', observation: 'green' }

export default function SiteNotes({ site, onChange }) {
  const { p } = useWorkspace()
  const path = `/sites/${site.id}/notes`
  const [page, setPage] = useState(1)
  const request = useApi(path, { page })
  const [dialog, setDialog] = useState(null)
  const [result, setResult] = useState({ ok: true, message: '' })
  const close = () => setDialog(null)
  const done = ({ message }) => {
    close()
    setResult({ ok: true, message })
    request.reload()
    onChange()
  }
  const pin = (note) => api.put(`${path}/${note.id}`, { is_pinned: !note.is_pinned }).then(({ data }) => done(data), (err) => setResult({ ok: false, message: apiError(err).message }))
  return (
    <Section icon={NotebookPen} title="Notes" action={site.can.update && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'form' })}><Plus className="h-4 w-4" aria-hidden="true" /> Add note</button>}>
      {result.message && <div className="px-4 pt-4 sm:px-5"><Notice ok={result.ok}>{result.message}</Notice></div>}
      <Loadable request={request} empty={<Empty icon={NotebookPen} title="No notes yet" />}>
        {(notes) => (
          <ul className="divide-y divide-ink/8">
            {notes.map((note) => {
              const name = `${labelOf(NOTE_CATEGORIES, note.category)} note of ${note.author ?? 'a former member'}`
              const icon = (label, Icon, onClick) => <button type="button" className={ICON_BTN} title={label} aria-label={`${label}: ${name}`} onClick={onClick}><Icon className="h-4 w-4" aria-hidden="true" /></button>
              return (
                <li key={note.id} className="px-4 py-3 text-[13.5px] text-ink sm:px-5">
                  <div className="flex items-center justify-between gap-2">
                    <span className="flex flex-wrap items-center gap-1.5"><Badge tone={TONE[note.category]}>{labelOf(NOTE_CATEGORIES, note.category)}</Badge>{note.is_pinned && <Badge>Pinned</Badge>}</span>
                    <span className="flex shrink-0">
                      {note.can.pin && icon(note.is_pinned ? 'Unpin' : 'Pin', note.is_pinned ? PinOff : Pin, () => pin(note))}
                      {note.can.update && icon('Edit', Pencil, () => setDialog({ kind: 'form', note }))}
                      {note.can.delete && icon('Remove', Trash2, () => setDialog({ kind: 'remove', note }))}
                    </span>
                  </div>
                  <p className="mt-1.5 whitespace-pre-line wrap-anywhere">{note.body}</p>
                  <p className="mt-1 text-[12px] text-ink/65">{note.author ?? 'Former member'} · {fmtTime(note.created_at, p)}{note.edited_at && ` · edited ${fmtTime(note.edited_at, p)}`}</p>
                </li>
              )
            })}
          </ul>
        )}
      </Loadable>
      {(request.meta?.last_page ?? 1) > 1 && <Pagination meta={request.meta} onPage={setPage} />}
      {dialog?.kind === 'form' && (
        <FormDialog
          title={dialog.note ? 'Edit note' : 'Add note'} submitLabel="Save" initial={{ category: dialog.note?.category ?? 'general', body: dialog.note?.body ?? '' }}
          send={(values) => (dialog.note ? api.put(`${path}/${dialog.note.id}`, values) : api.post(path, values))} onDone={done} onClose={close}
        >
          {({ errors, bind }) => (
            <>
              <Field label="Category" error={errors.category} hint="Viewers of the project do not see access and safety notes."><select {...bind('category')}><Options list={NOTE_CATEGORIES} /></select></Field>
              <Field label="Note" required error={errors.body}><textarea rows={5} maxLength={5000} {...bind('body')} /></Field>
            </>
          )}
        </FormDialog>
      )}
      {dialog?.kind === 'remove' && <ConfirmDialog title="Remove this note?" confirmLabel="Remove" danger consequences={['It disappears for everybody. The history shows that you removed it.']} onConfirm={async () => done((await api.delete(`${path}/${dialog.note.id}`)).data)} onClose={close} />}
    </Section>
  )
}
