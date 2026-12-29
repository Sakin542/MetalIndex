import { useRef, useState } from 'react'
import { useNavigate, useOutletContext } from 'react-router-dom'
import { AlertTriangle, Building2, Camera, Database, FlaskConical, Globe, Loader2, Settings, TestTube, Trash2, UserCheck } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { BTN, BTN_DANGER, BTN_GHOST, Field, PageHeader } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, PasswordField, Section } from '../../components/access/ui.jsx'
import { FormDialog, MemberField, Options, OrganizationLogo, useForm } from '../../components/organization/parts.jsx'
import OrganizationFields, { organizationBody, organizationValues } from '../../components/organization/OrganizationFields.jsx'
import { DATE_FORMATS, INVITE_ROLES, LANGUAGES, NUMBER_FORMATS, orgCan, runsOrganization, SOIL_UNITS, TIMEZONES, WATER_UNITS } from '../../lib/organizations.js'
import { fmtSize } from '../../lib/research.js'
import AccessDenied from '../dash/AccessDenied.jsx'

function Usage({ org }) {
  const request = useApi(`/organizations/${org.id}/usage`)
  return (
    <Section icon={Database} title="Usage" className="xl:col-span-2">
      <Loadable request={request}>
        {(u) => (
          <dl className="grid grid-cols-3 divide-x divide-ink/10 text-ink">
            {[['Members', u.members], ['Projects', u.projects], ['Storage used', fmtSize(u.storage_bytes)]].map(([label, value]) => (
              <div key={label} className="px-4 py-4 sm:px-5"><dt className="text-[13px] text-ink/70">{label}</dt><dd className="mt-1 font-display text-[24px] font-semibold tabular-nums">{value}</dd></div>
            ))}
          </dl>
        )}
      </Loadable>
    </Section>
  )
}

/** One group of settings with its own Save button. */
function FormSection({ icon, title, disabled, form, saved, className, children }) {
  return (
    <Section icon={icon} title={title} className={className}>
      <form aria-label={title} noValidate onSubmit={form.submit} className="p-5 pt-3">
        <fieldset disabled={disabled || form.busy} className="space-y-3.5">
          {children}
          <Notice>{form.failure}</Notice>
          <Notice ok>{saved}</Notice>
          {!disabled && <button type="submit" className={BTN}>{form.busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Save</button>}
        </fieldset>
      </form>
    </Section>
  )
}

function Logo({ org, disabled, onSaved }) {
  const input = useRef(null)
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')

  const run = async (request) => {
    setBusy(true)
    setFailure('')
    try {
      await request()
      onSaved()
    } catch (err) {
      setFailure(apiError(err).message)
    } finally {
      setBusy(false)
      if (input.current) input.current.value = ''
    }
  }
  const choose = (file) => {
    if (!file) return undefined
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) return setFailure('The logo must be a JPG, PNG or WebP image.')
    if (file.size > 2 * 1024 * 1024) return setFailure('The logo must not be larger than 2 MB.')
    const form = new FormData()
    form.append('logo', file)
    return run(() => api.post(`/organizations/${org.id}/logo`, form))
  }

  return (
    <div className="flex flex-1 flex-col gap-2 p-4 sm:p-5">
      <div className="flex flex-1 flex-wrap items-center gap-5">
        <OrganizationLogo org={org} className="h-20 w-20 text-[24px]" />
        {!disabled && (
          <div className="btn-row">
            <input ref={input} id="logo" type="file" accept="image/jpeg,image/png,image/webp" className="peer sr-only" disabled={busy} onChange={(e) => choose(e.target.files[0])} />
            <label htmlFor="logo" className={`${BTN_GHOST} cursor-pointer peer-focus-visible:ring-2 peer-focus-visible:ring-leaf-600`}>
              {busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Camera className="h-4 w-4" aria-hidden="true" />} {org.logo_url ? 'Change logo' : 'Upload logo'}
            </label>
            {org.logo_url && <button type="button" className={BTN_GHOST} disabled={busy} onClick={() => run(() => api.delete(`/organizations/${org.id}/logo`))}><Trash2 className="h-4 w-4" aria-hidden="true" /> Remove</button>}
          </div>
        )}
      </div>
      <p className="text-[12px] text-ink/60">JPG, PNG or WebP, up to 2 MB.</p>
      <Notice>{failure}</Notice>
    </div>
  )
}

function General({ org, disabled, onSaved }) {
  const [saved, setSaved] = useState('')
  const form = useForm(organizationValues(org), (values) => {
    setSaved('')
    return api.put(`/organizations/${org.id}`, organizationBody(values, false))
  }, ({ message }) => {
    setSaved(message)
    onSaved()
  })
  return (
    <FormSection icon={Building2} title="General" className="xl:row-span-2" disabled={disabled} form={form} saved={saved}>
      <OrganizationFields form={form} org={org} />
    </FormSection>
  )
}

/** Saves only its own keys, so two people in different groups do not overwrite each other. */
function SettingsGroup({ org, icon, title, keys, settings, disabled, toBody = (v) => v, onSaved, children }) {
  const [saved, setSaved] = useState('')
  const form = useForm(Object.fromEntries(keys.map((key) => [key, settings[key]])), (values) => {
    setSaved('')
    return api.put(`/organizations/${org.id}/settings`, toBody(values))
  }, ({ message }) => {
    setSaved(message)
    onSaved()
  })
  return <FormSection icon={icon} title={title} disabled={disabled} form={form} saved={saved}>{children(form)}</FormSection>
}

const select = ({ bind, errors }, key, label, list, hint) => (
  <Field label={label} error={errors[key]} hint={hint}><select {...bind(key)}><Options list={list} /></select></Field>
)

function DangerZone({ org, onTransferred }) {
  const [dialog, setDialog] = useState(null)
  const { organizations, reloadOrg } = useOutletContext()
  const navigate = useNavigate()
  const close = () => setDialog(null)
  return (
    <Section icon={AlertTriangle} title="Danger zone" className="border-red-200 xl:col-span-2">
      <ul className="divide-y divide-ink/6 px-5 pb-3 pt-1 text-[13px] text-ink">
        <li className="flex flex-wrap items-center justify-between gap-3 py-3">
          <span className="min-w-0 max-w-2xl"><strong className="block">Transfer ownership</strong> Another member becomes the Owner.{org.is_member && ' You become Organization Admin.'}</span>
          <button type="button" className={BTN_DANGER} onClick={() => setDialog('transfer')}>Transfer ownership</button>
        </li>
        <li className="flex flex-wrap items-center justify-between gap-3 py-3">
          <span className="min-w-0 max-w-2xl"><strong className="block">Archive organization</strong> It becomes read-only for everybody. Only a MetalIndex administrator can restore it.</span>
          <button type="button" className={BTN_DANGER} onClick={() => setDialog('archive')}>Archive organization</button>
        </li>
      </ul>
      {dialog === 'transfer' && (
        <FormDialog
          title="Transfer ownership" submitLabel="Transfer" initial={{ member_id: null, current_password: '' }}
          send={(values) => api.post(`/organizations/${org.id}/transfer-ownership`, values)} onDone={({ message }) => { close(); onTransferred(message) }} onClose={close}
        >
          {({ values, errors, set }) => (
            <>
              {org.is_member && <Notice>You cannot take the ownership back yourself. Only the new Owner can return it.</Notice>}
              <MemberField orgId={org.id} label="New Owner" required value={values.member_id} onChange={(id) => set('member_id', id)} error={errors.member_id} exclude={(m) => m.is_me} />
              <PasswordField value={values.current_password} onChange={(v) => set('current_password', v)} error={errors.current_password} />
            </>
          )}
        </FormDialog>
      )}
      {dialog === 'archive' && (
        <ConfirmDialog
          title={`Archive ${org.name}?`} confirmLabel="Archive organization" danger reason="optional" password
          consequences={['Everybody can still read, but nobody can change anything.', 'Open invitations stop working.', 'Only a MetalIndex administrator can restore it. All data is kept.']}
          onConfirm={async (values) => {
            await api.post(`/organizations/${org.id}/archive`, values)
            organizations.reload()
            reloadOrg()
            navigate(`/dashboard/organizations/${org.id}`)
          }}
          onClose={close}
        />
      )}
    </Section>
  )
}

function SettingsPage({ org }) {
  const { organizations, reloadOrg } = useOutletContext()
  const request = useApi(`/organizations/${org.id}/settings`)
  const [message, setMessage] = useState('')
  const disabled = !orgCan(org, 'settings.manage')
  const refresh = () => {
    reloadOrg()
    organizations.reload()
  }

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Settings} title="Settings" desc="Profile, regional and research settings of this organization." />
      <Notice ok>{message}</Notice>
      <Loadable request={request}>
        {({ settings }) => {
          const group = { org, settings, disabled, onSaved: reloadOrg }
          return (
            <div className="grid gap-5 xl:grid-cols-2">
              <Section icon={Camera} title="Logo"><Logo org={org} disabled={disabled} onSaved={refresh} /></Section>
              <SettingsGroup {...group} icon={FlaskConical} title="Research defaults" keys={['water_unit', 'soil_sediment_unit']}>
                {(form) => (
                  <>
                    <div className="grid gap-3.5 sm:grid-cols-2">
                      {select(form, 'water_unit', 'Unit for water', WATER_UNITS)}
                      {select(form, 'soil_sediment_unit', 'Unit for soil and sediment', SOIL_UNITS)}
                    </div>
                    <p className="text-[12px] text-ink/60">Only for showing calculated values; stored results do not change. Members can choose other units in their profile.</p>
                  </>
                )}
              </SettingsGroup>
              <Usage org={org} />
              <General org={org} disabled={disabled} onSaved={refresh} />
              <SettingsGroup {...group} icon={Globe} title="Regional" keys={['timezone', 'language', 'date_format', 'number_format']}>
                {(form) => (
                  <>
                    {select(form, 'timezone', 'Time zone', TIMEZONES.some(([z]) => z === settings.timezone) ? TIMEZONES : [[settings.timezone, settings.timezone], ...TIMEZONES])}
                    {select(form, 'language', 'Language', LANGUAGES, 'Saved for now. The pages stay in English until the translation is ready.')}
                    <div className="grid gap-3.5 sm:grid-cols-2">
                      {select(form, 'date_format', 'Date format', DATE_FORMATS)}
                      {select(form, 'number_format', 'Number format', NUMBER_FORMATS)}
                    </div>
                  </>
                )}
              </SettingsGroup>
              <SettingsGroup
                {...group} settings={{ ...settings, allowed_email_domains: settings.allowed_email_domains.join('\n') }} icon={UserCheck} title="Membership" keys={['allowed_email_domains', 'invitation_expiry_days', 'default_member_role']}
                toBody={(v) => ({ ...v, allowed_email_domains: v.allowed_email_domains.split(/[\s,;]+/).filter(Boolean), invitation_expiry_days: Number(v.invitation_expiry_days) })}
              >
                {(form) => (
                  <>
                    <Field label="Allowed email domains" error={form.errors.allowed_email_domains} hint="One per line, e.g. university.edu. Leave empty to allow every address.">
                      <textarea rows={3} {...form.bind('allowed_email_domains')} />
                    </Field>
                    <div className="grid gap-3.5 sm:grid-cols-2">
                      <Field label="Invitations expire after (days)" error={form.errors.invitation_expiry_days} hint="1 to 30"><input type="number" min={1} max={30} {...form.bind('invitation_expiry_days')} /></Field>
                      {select(form, 'default_member_role', 'Default role for new members', INVITE_ROLES)}
                    </div>
                  </>
                )}
              </SettingsGroup>
              <SettingsGroup
                {...group} settings={{ ...settings, safety_procedure_url: settings.safety_procedure_url ?? '' }} icon={TestTube} title="Samples" keys={['sample_id_format', 'sample_gps_warning_m', 'holding_warning_hours', 'custody_gap_hours', 'safety_procedure_url']}
                toBody={(v) => ({ ...v, sample_gps_warning_m: Number(v.sample_gps_warning_m), holding_warning_hours: Number(v.holding_warning_hours), custody_gap_hours: Number(v.custody_gap_hours), safety_procedure_url: v.safety_procedure_url || null })}
              >
                {(form) => (
                  <>
                    <Field label="Format of new sample IDs" error={form.errors.sample_id_format} hint="{project}, {type}, {year} and {number} are filled in. IDs that exist never change."><input maxLength={40} {...form.bind('sample_id_format')} /></Field>
                    <div className="grid gap-3.5 sm:grid-cols-2">
                      <Field label="Warn when farther from the site than (m)" error={form.errors.sample_gps_warning_m}><input type="number" min={5} max={100000} {...form.bind('sample_gps_warning_m')} /></Field>
                      <Field label="Warn before a holding time ends (hours)" error={form.errors.holding_warning_hours}><input type="number" min={1} max={2000} {...form.bind('holding_warning_hours')} /></Field>
                      <Field label="Report a custody gap after (hours)" error={form.errors.custody_gap_hours} hint="No custody event for longer than this"><input type="number" min={1} max={2000} {...form.bind('custody_gap_hours')} /></Field>
                    </div>
                    <Field label="Link to your safety procedure for acids" error={form.errors.safety_procedure_url} hint="Shown where somebody enters an acid."><input type="url" maxLength={500} {...form.bind('safety_procedure_url')} /></Field>
                  </>
                )}
              </SettingsGroup>
              {orgCan(org, 'organization.transfer') && <DangerZone org={org} onTransferred={(text) => { setMessage(text); refresh() }} />}
            </div>
          )
        }}
      </Loadable>
    </div>
  )
}

export default function OrgSettings() {
  const { org } = useOutletContext()
  return runsOrganization(org) ? <SettingsPage org={org} /> : <AccessDenied />
}
