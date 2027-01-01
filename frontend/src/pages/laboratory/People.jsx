import { useState } from 'react'
import { Link } from 'react-router-dom'
import { BadgeCheck, CircleCheck, CircleDashed, CircleSlash, Pencil, UserPlus, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useLaboratoryLive, useLaboratoryOptions } from '../../hooks/useLaboratory.js'
import { api } from '../../lib/api.js'
import { can as may } from '../../lib/access.js'
import { filled } from '../../lib/custody.js'
import { AUTHORIZATION_STATES, LAB_ROLES, OFFERED_TYPES, typesText, WORK } from '../../lib/laboratory.js'
import { fmtDay, labelOf } from '../../lib/research.js'
import { BTN, BTN_GHOST, Empty, Field, Table, today } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Section } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { ActionDialog, Mark, useMessage } from '../../components/custody/parts.jsx'
import { Choices, EditDialog, Files, NotSet, SampleTypes, Warning } from '../../components/laboratory/parts.jsx'

const FIELDS = ['role', 'job_title', 'starts_on', 'ends_on', 'email', 'phone', 'qualifications']
const LABELS = { name: 'Name', role: 'Laboratory role', job_title: 'Job title', starts_on: 'Starts on', ends_on: 'Ends on', email: 'Email', phone: 'Phone', qualifications: 'Qualifications' }
const formOf = (m = {}) => ({ ...Object.fromEntries(FIELDS.map((key) => [key, m[key] ?? ''])), role: m.role ?? 'analyst' })

function PersonFields({ form, mayManager }) {
  const { errors, bind } = form
  const roles = mayManager ? LAB_ROLES : LAB_ROLES.filter(([role]) => role !== 'manager')
  return (
    <>
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Laboratory role" required error={errors.role} hint={mayManager ? undefined : 'An owner or admin of the organization names a manager.'}><select {...bind('role')}><Options list={roles} /></select></Field>
        <Field label="Job title" error={errors.job_title}><input maxLength={150} {...bind('job_title')} /></Field>
        <Field label="Starts on" error={errors.starts_on}><input type="date" {...bind('starts_on')} /></Field><Field label="Ends on" error={errors.ends_on} hint="Empty: no end."><input type="date" {...bind('ends_on')} /></Field>
        <Field label="Email" error={errors.email}><input type="email" {...bind('email')} /></Field><Field label="Phone" error={errors.phone}><input type="tel" maxLength={40} {...bind('phone')} /></Field>
      </div>
      <Field label="Qualifications" error={errors.qualifications} hint="Email, phone, qualifications and training files are open to this person and the managers of the laboratory only."><textarea rows={3} maxLength={5000} {...bind('qualifications')} /></Field>
    </>
  )
}

const AUTHORIZED = { valid: [CircleCheck, 'green'], later: [CircleDashed, 'blue'], ended: [CircleSlash, 'gray'] }

function AuthorizeFields({ form, people, methods, instruments }) {
  const { errors, bind, values, set } = form
  return (
    <>
      <p className="text-[13px] text-ink/75">Nobody can authorize themselves. Without a valid authorization nobody can choose this method for an analysis.</p>
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Person" required error={errors.laboratory_member_id}><select {...bind('laboratory_member_id')}><option value="">Choose</option><Options list={people.map((m) => [m.id, `${m.name} (${m.role_label})`])} /></select></Field>
        <Field label="Method" required error={errors.laboratory_method_id}><select {...bind('laboratory_method_id')}><option value="">Choose</option><Options list={methods.map((m) => [m.id, `${m.code}, ${m.name}`])} /></select></Field>
        <Field label="Instrument" error={errors.instrument_id} hint="Empty: any instrument of the method."><select {...bind('instrument_id')}><option value="">Any</option><Options list={instruments.map((i) => [i.id, `${i.name} (${i.instrument_code})`])} /></select></Field>
      </div>
      <SampleTypes form={form} required list={OFFERED_TYPES} /><Choices label="Permitted work" required list={WORK} value={values.work} onChange={(v) => set('work', v)} error={errors.work} />
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Valid from" required error={errors.valid_from}><input type="date" {...bind('valid_from')} /></Field><Field label="Valid until" error={errors.valid_until} hint="It is still valid on this day. Empty: no end."><input type="date" {...bind('valid_until')} /></Field>
      </div>
      <Field label="Evidence" error={errors.evidence} hint="What shows that this person can do it. You can add a file after saving."><textarea rows={2} maxLength={1000} {...bind('evidence')} /></Field>
    </>
  )
}

export default function People({ laboratory: l }) {
  const { user, readOnly, p } = useWorkspace()
  const [ended, setEnded] = useState(false)
  const inside = l.can.inside
  const people = useApi(`/laboratories/${l.id}/people`, { ended: ended ? 1 : '' }, l.id)
  const given = useApi(inside ? `/laboratories/${l.id}/authorizations` : null, { ended: ended ? 1 : '' }, l.id)
  const manages = l.can.manage && !readOnly && l.status !== 'archived'
  const methods = useApi(manages ? `/laboratories/${l.id}/methods` : null, {}, l.id)
  const instruments = useApi(manages ? `/laboratories/${l.id}/instruments` : null, {}, l.id)
  const options = useLaboratoryOptions()
  useLaboratoryLive(() => { people.refresh(); given.refresh(); methods.refresh(); instruments.refresh() }, (m) => m.laboratory_id === l.id && m.kind !== 'report')
  const [dialog, setDialog] = useState(null)
  const { say, notice } = useMessage()
  const close = () => setDialog(null)
  const done = ({ message }) => { close(); say(message); people.refresh(); given.refresh() }
  const files = (row, offered, can) => <Files files={row.files} offered={offered} id={row.id} can={can} empty="No file." onDone={(text) => done({ message: text })} />
  const here = (people.data ?? []).filter((m) => m.current)
  const taken = (people.data ?? []).filter((m) => !m.ended_at).map((m) => m.user_id)
  return (
    <div className="space-y-5">
      {notice}
      <div className="flex flex-wrap items-center justify-between gap-3">
        {inside ? <label className="flex items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={ended} onChange={(e) => setEnded(e.target.checked)} /> Also show what has ended</label> : <span />}
        {manages && <span className="btn-row"><button type="button" className={BTN} onClick={() => setDialog({ kind: 'add' })}><UserPlus className="h-4 w-4" aria-hidden="true" /> Add a person</button><button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'authorize' })}><BadgeCheck className="h-4 w-4" aria-hidden="true" /> Authorize somebody</button></span>}
      </div>
      <Section icon={Users} title="People">
        <Loadable request={people} empty={<Empty icon={Users} title="Nobody works here yet">{manages ? <>Add people who are already in the organization.{may(user, 'users.invite') && <> Somebody new is <Link to="/dashboard/invitations" className={LINK}>invited by email</Link> first.</>}</> : 'A manager of the laboratory adds them.'}</Empty>}>
          {(rows) => (
            <Table
              free heads={['Name', 'Role', 'From and until', ...(inside ? ['Qualifications and training'] : []), ...(manages ? ['Change'] : [])]}
              rows={rows.map((m) => [m.id, [
                <span key="n" className="wrap-anywhere"><strong>{m.name}</strong>{m.user_id === user.id && ' (you)'}{m.job_title && <span className="block text-[12px] text-ink/70">{m.job_title}</span>}{!m.login && <span className="mt-1 block text-[12px] font-semibold text-ink/75">No login: cannot sign or approve</span>}</span>, m.role_label,
                <span key="d">{m.starts_on ? fmtDay(m.starts_on, p) : <NotSet />} to {m.ends_on ? fmtDay(m.ends_on, p) : 'no end'}{m.ended_at ? <span className="block text-[12px] text-ink/75 wrap-anywhere">Left on {fmtDay(m.ended_at, p)}{m.end_reason && `: ${m.end_reason}`}</span> : !m.current && <span className="block"><Warning>Not working now</Warning></span>}</span>,
                ...(inside ? [m.private ? <div key="q" className="space-y-2"><p className="whitespace-pre-line wrap-anywhere">{m.qualifications ?? <NotSet />}</p>{[m.email, m.phone].filter(Boolean).length > 0 && <p className="text-[12px] text-ink/75">{[m.email, m.phone].filter(Boolean).join(', ')}</p>}{files(m, [['training', 'Training document']], manages && !m.ended_at)}</div> : <span key="q" className="text-ink/65">Only for this person and the managers</span>] : []),
                ...(manages ? [m.can.update && <span key="c" className="btn-row"><button type="button" className={BTN_GHOST} aria-label={`Edit ${m.name}`} onClick={() => setDialog({ kind: 'edit', row: m })}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button><button type="button" className={BTN_GHOST} aria-label={`End the membership of ${m.name}`} onClick={() => setDialog({ kind: 'end', row: m })}>End</button></span>] : []),
              ]])}
            />
          )}
        </Loadable>
      </Section>
      {inside && (
        <Section icon={BadgeCheck} title="Authorizations">
          <Loadable request={given} empty={<Empty icon={BadgeCheck} title="No authorization yet">An authorization says which method a person may use, for which samples and until when.</Empty>}>
            {(rows) => (
              <Table
                free heads={['Person', 'Method', 'Samples and work', 'Valid', 'Approved by', 'Evidence', ...(manages ? ['End'] : [])]}
                rows={rows.map((a) => {
                  const [icon, tone] = AUTHORIZED[a.state]
                  const warn = a.state === 'valid' && a.days_left !== null && a.days_left <= (options.data?.settings.laboratory_warning_days ?? 30)
                  return [a.id, [
                    a.member.name, <span key="m">{a.method.code}<span className="block text-[12px] text-ink/70 wrap-anywhere">{a.method.name}{a.instrument && `, on ${a.instrument.name}`}</span></span>, <span key="w">{typesText(a.sample_types)}<span className="block text-[12px] text-ink/70">{a.work.map((w) => labelOf(WORK, w)).join(', ')}</span></span>,
                    <span key="v" className="flex flex-col items-start gap-1"><Mark icon={icon} tone={tone}>{labelOf(AUTHORIZATION_STATES, a.state)}</Mark><span className="text-[12px] text-ink/75">{fmtDay(a.valid_from, p)} to {a.valid_until ? fmtDay(a.valid_until, p) : 'no end'}</span>{warn && <Warning>Ends {a.days_left === 0 ? 'today' : `in ${a.days_left} ${a.days_left === 1 ? 'day' : 'days'}`}</Warning>}{a.end_reason && <span className="text-[12px] text-ink/75 wrap-anywhere">Ended by {a.ended_by}: {a.end_reason}</span>}</span>,
                    <span key="a">{a.approved_by}<span className="block text-[12px] text-ink/70">{fmtDay(a.approved_at, p)}</span></span>, <div key="e" className="space-y-1.5"><p className="wrap-anywhere">{a.evidence ?? <NotSet />}</p>{files(a, [['evidence', 'Evidence']], manages && a.state !== 'ended')}</div>,
                    ...(manages ? [a.state !== 'ended' && <button key="x" type="button" className={BTN_GHOST} aria-label={`End the authorization of ${a.member.name} for ${a.method.code}`} onClick={() => setDialog({ kind: 'stop', row: a })}>End</button>] : []),
                  ]]
                })}
              />
            )}
          </Loadable>
        </Section>
      )}
      {dialog?.kind === 'add' && (
        <FormDialog clear wide title="Add a person" submitLabel="Add" initial={{ ...formOf(), who: 'user', user_id: '', name: '', starts_on: today() }} send={({ who, user_id, name, ...v }) => api.post(`/laboratories/${l.id}/people`, { ...filled(v), ...(who === 'user' ? { user_id: user_id || null } : { name: name.trim() || null }) })} onDone={done} onClose={close}>
          {(form) => (
            <>
              <Field label="Who"><select {...form.bind('who')}><option value="user">Somebody in the organization</option><option value="name">Somebody without an account (no login)</option></select></Field>
              {form.values.who === 'user' ? (
                <Field label="Person" required error={form.errors.user_id ?? form.errors.name} hint={may(user, 'users.invite') ? 'Somebody who is not in the list is invited by email first, on the page Invitations.' : 'Somebody who is not in the list is invited first by an owner or admin of the organization.'}><select {...form.bind('user_id')}><option value="">Choose</option><Options list={(options.data?.people ?? []).filter((x) => !taken.includes(x.id)).map((x) => [x.id, x.name])} /></select></Field>
              ) : <Field label="Name" required error={form.errors.name ?? form.errors.user_id} hint="This person is only written down. They cannot sign or approve."><input maxLength={150} {...form.bind('name')} /></Field>}
              <PersonFields form={form} mayManager={l.can.run} />
            </>
          )}
        </FormDialog>
      )}
      {dialog?.kind === 'edit' && <EditDialog wide title={`Edit ${dialog.row.name}`} row={dialog.row} formOf={formOf} labels={LABELS} url={`/laboratory-people/${dialog.row.id}`} load={async () => (await api.get(`/laboratories/${l.id}/people`, { params: { ended: 1 } })).data.data.find((m) => m.id === dialog.row.id)} toBody={filled} onDone={done} onClose={close}>{(form) => <PersonFields form={form} mayManager={l.can.run} />}</EditDialog>}
      {dialog?.kind === 'end' && <ConfirmDialog title={`End the membership of ${dialog.row.name}?`} danger confirmLabel="End membership" reason="required" consequences={['Access to this laboratory and its live updates stop at once.', 'Their authorizations end too.', 'The name stays in every record.']} onClose={close} onConfirm={async (v) => done((await api.post(`/laboratory-people/${dialog.row.id}/end`, v)).data)} />}
      {dialog?.kind === 'stop' && <ConfirmDialog title={`End the authorization of ${dialog.row.member.name}?`} danger confirmLabel="End authorization" reason="required" consequences={['New work with this method is not possible any more. Finished work stays as it is.']} onClose={close} onConfirm={async (v) => done((await api.post(`/laboratory-authorizations/${dialog.row.id}/end`, v)).data)} />}
      {dialog?.kind === 'authorize' && <ActionDialog wide title="Authorize somebody" submitLabel="Approve" url={`/laboratories/${l.id}/authorizations`} initial={{ laboratory_member_id: '', laboratory_method_id: '', instrument_id: '', sample_types: [], work: [], valid_from: today(), valid_until: '', evidence: '' }} body={filled} onDone={done} onClose={close}>{(form) => <AuthorizeFields form={form} people={here.filter((m) => m.user_id !== user.id)} methods={methods.data ?? []} instruments={(instruments.data ?? []).filter((i) => i.state !== 'retired')} />}</ActionDialog>}
    </div>
  )
}
