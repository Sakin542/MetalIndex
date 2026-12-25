import { useCountries } from '../../data/countries.js'
import { Field, INPUT } from '../dashboard/ui.jsx'
import { ORG_TYPES } from '../../lib/organizations.js'
import { Options } from './parts.jsx'

const FIELDS = ['name', 'code', 'organization_type', 'country', 'description', 'email', 'phone', 'website', 'address', 'city']

export const organizationValues = (org) => Object.fromEntries(FIELDS.map((key) => [key, org?.[key] ?? (key === 'organization_type' ? 'university' : '')]))

/** What the API expects: empty fields are null; the short code only from a platform administrator. */
export const organizationBody = (values, withCode) =>
  Object.fromEntries(FIELDS.filter((key) => key !== 'code' || withCode).map((key) => [key, String(values[key]).trim() || null]))

/** Profile and contact details, used to create and to edit. form: see useForm. */
export default function OrganizationFields({ form: { bind, errors }, org, withCode = false }) {
  const countries = useCountries()
  const types = org && !ORG_TYPES.some(([value]) => value === org.organization_type) ? [...ORG_TYPES, [org.organization_type, org.organization_type_label]] : ORG_TYPES
  return (
    <div className="grid gap-3.5 sm:grid-cols-2">
      <Field label="Name" required error={errors.name} className="sm:col-span-2">
        <input type="text" maxLength={255} {...bind('name')} />
      </Field>
      {withCode && (
        <Field label="Short code" required error={errors.code} hint="Unique, e.g. DU-ENV." className="sm:col-span-2">
          <input type="text" maxLength={20} autoComplete="off" {...bind('code')} className={`${INPUT} uppercase`} />
        </Field>
      )}
      <Field label="Type" required error={errors.organization_type}>
        <select {...bind('organization_type')}><Options list={types} /></select>
      </Field>
      <Field label="Country" required error={errors.country}>
        <select {...bind('country')}>
          <option value="">Choose a country</option>
          <Options list={countries} />
        </select>
      </Field>
      <Field label="Description" error={errors.description} className="sm:col-span-2">
        <textarea rows={3} maxLength={2000} {...bind('description')} />
      </Field>
      <Field label="Email" error={errors.email}>
        <input type="email" autoComplete="off" {...bind('email')} />
      </Field>
      <Field label="Phone" error={errors.phone}>
        <input type="tel" autoComplete="off" maxLength={40} {...bind('phone')} />
      </Field>
      <Field label="Website" error={errors.website} hint="Starts with https://" className="sm:col-span-2">
        <input type="url" maxLength={255} {...bind('website')} />
      </Field>
      <Field label="Address" error={errors.address}>
        <input type="text" maxLength={255} autoComplete="off" {...bind('address')} />
      </Field>
      <Field label="City" error={errors.city}>
        <input type="text" maxLength={100} autoComplete="off" {...bind('city')} />
      </Field>
    </div>
  )
}
