import { useState } from 'react'
import { Barcode, QrCode, TestTube } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { readCode, readScan, showCode } from '../../lib/tracking.js'
import { useApi } from '../../hooks/useApi.js'
import { useKeyboardScanner } from '../../hooks/useScanner.js'
import { useDebouncedInput } from '../../hooks/useListParams.js'
import { Field, INPUT, Modal, SearchBox, Empty, BTN_GHOST } from '../dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Notice } from '../access/ui.jsx'
import { FormDialog } from '../organization/parts.jsx'
import { useWorkspace } from '../research/context.js'
import { fmtTime } from '../../lib/research.js'
import { nameOf } from '../../lib/samples.js'
import { containerName } from './parts.jsx'

const codeOf = (text) => readScan(text) ?? readCode(text) ?? text

/** A code that is scanned while the dialog is open goes into this field, wherever the cursor is. */
function CodeField({ form, name, label, error, ...props }) {
  useKeyboardScanner((text) => form.set(name, codeOf(text)))
  return <Field label={label} error={error} {...props}><input {...form.bind(name)} maxLength={300} autoComplete="off" autoCapitalize="characters" spellCheck={false} className={`${INPUT} font-mono uppercase`} /></Field>
}

/** Lost or copied label: the old code stays known and points to the same container. */
export function ReplaceDialog({ code, name, onDone, onClose }) {
  return (
    <FormDialog title={`Replace the code of ${name}`} submitLabel="Replace" initial={{ reason: '', with: '' }} send={(v) => api.post(`/codes/${code.id}/replace`, { reason: v.reason, with: v.with ? codeOf(v.with) : null })} onDone={onDone} onClose={onClose}>
      {(form) => (
        <>
          <p className="text-[13px] text-ink">Code now: <span className="font-mono font-semibold">{showCode(code.text)}</span>. Whoever scans the old label still finds this container and sees a warning.</p>
          <Field label="Reason" required error={form.errors.reason}><textarea rows={2} maxLength={500} {...form.bind('reason')} /></Field>
          <CodeField form={form} name="with" label="Pre-printed label (optional)" error={form.errors.with ?? form.errors.code} hint="Leave it empty to get a new code, then print its label." />
        </>
      )}
    </FormDialog>
  )
}

/** Puts a pre-printed label on a known container. */
export function LinkCodeDialog({ container, onDone, onClose }) {
  const { user } = useWorkspace()
  return (
    <FormDialog title={`Link a pre-printed label to ${containerName(container)}`} submitLabel="Link" initial={{ code: '', reason: '' }} send={(v) => api.post(`/containers/${container.id}/codes`, { code: codeOf(v.code), reason: v.reason || null })} onDone={onDone} onClose={onClose}>
      {(form) => (
        <>
          <CodeField form={form} name="code" label="Code on the new label" required error={form.errors.code} hint="Scan it with a USB or Bluetooth scanner, or type it." />
          {container.prints > 0 && can(user, 'samples.manage_codes') && <Field label="Reason" required error={form.errors.reason} hint="This container has a printed label. Its code is replaced."><textarea rows={2} maxLength={500} {...form.bind('reason')} /></Field>}
        </>
      )}
    </FormDialog>
  )
}

/** The other way round: an unused label was scanned, and its container is chosen. */
export function ChooseContainer({ code, projectId, onDone }) {
  const [term, setTerm] = useState('')
  const [text, setText] = useDebouncedInput(term, setTerm)
  const [chosen, setChosen] = useState(null)
  const request = useApi(`/projects/${projectId}/containers`, { search: term, per_page: 15 })
  return (
    <>
      <div className="border-b border-ink/8 p-4"><SearchBox value={text} onChange={setText} placeholder="Sample ID or field ID" /></div>
      <Loadable request={request} empty={<Empty icon={TestTube} title="No container found" />}>
        {(rows) => (
          <ul className="divide-y divide-ink/6">
            {rows.map((c) => (
              <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-[13px] text-ink">
                <span className="min-w-0 wrap-anywhere"><strong>{c.sample.sample_code}</strong><span className="block text-ink/70">Container {c.number}, {nameOf(c.type)}{c.prints > 0 && ', has a printed label'}</span></span>
                <button type="button" className={BTN_GHOST} aria-label={`Link to ${containerName(c)}`} onClick={() => setChosen(c)}>Link</button>
              </li>
            ))}
          </ul>
        )}
      </Loadable>
      {chosen && (
        <ConfirmDialog
          title={`Link this label to ${containerName(chosen)}?`} confirmLabel="Link" reason={chosen.prints > 0 ? 'required' : undefined} onClose={() => setChosen(null)}
          consequences={['The label belongs to this container for good. It cannot move to another one.', chosen.prints > 0 && 'The container has a printed label. Its code is replaced, which only a Project Manager may do.']}
          onConfirm={async ({ reason }) => onDone((await api.post(`/containers/${chosen.id}/codes`, { code: code.text, reason: reason ?? null })).data)}
        />
      )}
    </>
  )
}

const CODE_STATUS = { active: 'In use', replaced: 'Replaced', unused: 'Not linked' }
/** Every code a container has or had. */
export function CodesDialog({ container, onClose }) {
  const { user, p } = useWorkspace()
  const request = useApi(`/containers/${container.id}/codes`)
  const [failure, setFailure] = useState('')
  const save = (code, symbol, format) => downloadFromApi(`/codes/${code.id}/image`, { symbol, format }, `${symbol}.${format}`).then(() => setFailure(''), (err) => setFailure(apiError(err).message))
  return (
    <Modal title={`Codes of ${containerName(container)}`} onClose={onClose} footer={<button type="button" className={BTN_GHOST} onClick={onClose}>Close</button>}>
      <Notice>{failure}</Notice>
      <Loadable request={request} empty={<Empty icon={Barcode} title="No code yet" />}>
        {(codes) => (
          <ul className="divide-y divide-ink/8">
            {codes.map((c) => (
              <li key={c.id} className="space-y-1.5 py-3 text-[13px] text-ink">
                <p className="flex flex-wrap items-center justify-between gap-2"><span className="font-mono text-[15px] font-semibold">{showCode(c.text)}</span><strong>{CODE_STATUS[c.status]}</strong></p>
                <p className="text-ink/75">Made {fmtTime(c.created_at, p)}{c.created_by && ` by ${c.created_by}`}. {c.prints ? `In ${c.prints} label ${c.prints === 1 ? 'file' : 'files'}.` : 'No label made yet.'}</p>
                {c.replaced_at && <p className="wrap-anywhere">Replaced {fmtTime(c.replaced_at, p)}{c.replaced_by && ` by ${c.replaced_by}`}: {c.replace_reason}</p>}
                {c.status === 'active' && can(user, 'samples.print_labels') && (
                  <p className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    {[['qr', 'QR', QrCode], ['barcode', 'Barcode', Barcode]].flatMap(([symbol, label, Icon]) => ['svg', 'png'].map((format) => <button key={symbol + format} type="button" className={`${BTN_GHOST} px-2!`} onClick={() => save(c, symbol, format)}><Icon className="h-4 w-4" aria-hidden="true" /> {label} {format.toUpperCase()}</button>))}
                  </p>
                )}
              </li>
            ))}
          </ul>
        )}
      </Loadable>
    </Modal>
  )
}
