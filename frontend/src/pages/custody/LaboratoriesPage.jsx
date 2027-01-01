import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Microscope, Settings, UserMinus, UserPlus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useCustodyLive } from '../../hooks/useTracking.js'
import { api } from '../../lib/api.js'
import { CUSTODY, filled } from '../../lib/custody.js'
import { labPath } from '../../lib/laboratory.js'
import { BTN_GHOST, Empty, Field, ICON_BTN, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Section } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import { Details } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState } from '../../components/samples/parts.jsx'
import { useMessage } from '../../components/custody/parts.jsx'
import { LabState } from '../../components/laboratory/parts.jsx'

/** Who works in which laboratory, and how it receives samples. The address and contact are on the page Laboratories. */
export default function LaboratoriesPage() {
  const { readOnly } = useWorkspace()
  const request = useApi('/custody-laboratories', {}, 'laboratories')
  const live = useCustodyLive(request.refresh, (m) => m.type === 'laboratory')
  const { say, notice } = useMessage()
  const [dialog, setDialog] = useState(null)
  const close = () => setDialog(null)
  const done = (body) => { close(); request.refresh(); say(body?.message === 'Request completed successfully' || !body?.message ? 'Saved.' : body.message) }
  const people = request.meta?.people ?? []
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Microscope} title="Laboratories and people" desc={<LiveState live={live} />}><Link to="/dashboard/laboratories" className={BTN_GHOST}>All laboratories</Link></PageHeader>
      {notice}
      <Loadable request={request} empty={<section className={PANEL}><Empty icon={Microscope} title="No laboratories yet">Add them on the page <Link to="/dashboard/laboratories" className="font-semibold text-leaf-700 underline">Laboratories</Link>.</Empty></section>}>
        {(rows) => (
          <div className="grid auto-rows-fr gap-5 xl:grid-cols-2">
            {rows.map((l) => (
              <Section key={l.id} icon={Microscope} title={l.name} action={<LabState value={l.status} />}>
                <div className="flex flex-1 flex-col gap-4 p-4 sm:p-5">
                  <Details rows={[['Code', l.laboratory_code], ['Accreditation', [l.accreditation_number, l.accreditation_body].filter(Boolean).join(', ')], ['Address', [l.address, l.city, l.country].filter(Boolean).join(', ')], ['Contact', [l.email, l.phone].filter(Boolean).join(', ')], ['Arrival temperature', l.range], ['Sample numbers', l.sample_number_format ?? 'Typed by hand']]} />
                  <div>
                    <h3 className="text-[13px] font-semibold text-ink">People who receive here</h3>
                    {l.members.length === 0 ? <p className="mt-1 text-[13px] text-ink/75">Nobody yet. Until then a handover to this laboratory is recorded with a name and a proof, and marked as not verified by login.</p> : (
                      <ul className="mt-1 divide-y divide-ink/8">{l.members.map((m) => <li key={m.id} className="flex min-h-10 items-center justify-between gap-2 text-[13px] text-ink">{m.name}{l.can.members && !readOnly && <button type="button" className={ICON_BTN} title="Remove" aria-label={`Remove ${m.name} from ${l.name}`} onClick={() => setDialog({ kind: 'remove', laboratory: l, person: m })}><UserMinus className="h-4 w-4" aria-hidden="true" /></button>}</li>)}</ul>
                    )}
                  </div>
                  <div className="btn-row mt-auto">
                    <Link to={labPath(l.id)} className={BTN_GHOST}>Profile</Link>
                    {l.can.board && <Link to={`${CUSTODY}/board?laboratory=${l.id}`} className={BTN_GHOST}>Open its board</Link>}
                    {l.can.members && !readOnly && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'add', laboratory: l })}><UserPlus className="h-4 w-4" aria-hidden="true" /> Add a person</button>}
                    {l.can.settings && !readOnly && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'settings', laboratory: l })}><Settings className="h-4 w-4" aria-hidden="true" /> Receipt settings</button>}
                  </div>
                </div>
              </Section>
            ))}
          </div>
        )}
      </Loadable>
      {dialog?.kind === 'add' && (
        <FormDialog clear title={`Add a person to ${dialog.laboratory.name}`} submitLabel="Add" initial={{ user_id: '' }} send={(v) => api.post(`/laboratories/${dialog.laboratory.id}/members`, { user_id: v.user_id || null })} onDone={done} onClose={close}>
          {({ errors, bind }) => <Field label="Person" required error={errors.user_id} hint="Only people who may receive samples, for example Laboratory Analysts."><select {...bind('user_id')}><option value="">Choose</option><Options list={people.filter((x) => !dialog.laboratory.members.some((m) => m.id === x.id)).map((x) => [x.id, x.name])} /></select></Field>}
        </FormDialog>
      )}
      {dialog?.kind === 'settings' && (
        <FormDialog clear title={`Receipt settings of ${dialog.laboratory.name}`} submitLabel="Save" initial={{ temperature_min: dialog.laboratory.temperature_min ?? '', temperature_max: dialog.laboratory.temperature_max ?? '', sample_number_format: dialog.laboratory.sample_number_format ?? '' }} send={(v) => api.put(`/laboratories/${dialog.laboratory.id}/receipt-settings`, filled(v))} onDone={done} onClose={close}>
          {({ errors, bind }) => (
            <>
              <div className="grid gap-3.5 sm:grid-cols-2">
                <Field label="Lowest arrival temperature (°C)" error={errors.temperature_min}><input type="number" step="any" inputMode="decimal" {...bind('temperature_min')} /></Field>
                <Field label="Highest arrival temperature (°C)" error={errors.temperature_max} hint="Both empty: the range of the organization."><input type="number" step="any" inputMode="decimal" {...bind('temperature_max')} /></Field>
              </div>
              <Field label="Format of laboratory sample numbers" error={errors.sample_number_format} hint="For example LAB-{year}-{number}. Empty: the numbers are typed by hand."><input maxLength={40} {...bind('sample_number_format')} /></Field>
            </>
          )}
        </FormDialog>
      )}
      {dialog?.kind === 'remove' && <ConfirmDialog title={`Remove ${dialog.person.name}?`} danger confirmLabel="Remove" consequences={[`${dialog.person.name} sees no samples of ${dialog.laboratory.name} any more, and gets no live updates.`, 'What they signed stays in the history.']} onClose={close} onConfirm={async () => done((await api.delete(`/laboratories/${dialog.laboratory.id}/members/${dialog.person.id}`)).data)} />}
    </div>
  )
}
