import { CATEGORIES } from '../../lib/gis.js'
import { Field, INPUT } from '../dashboard/ui.jsx'
import { Options } from '../organization/parts.jsx'

const LICENSES = {
  'CC BY 4.0': 'https://creativecommons.org/licenses/by/4.0/', 'CC BY-SA 4.0': 'https://creativecommons.org/licenses/by-sa/4.0/', 'CC0 1.0': 'https://creativecommons.org/publicdomain/zero/1.0/',
  'ODbL 1.0': 'https://opendatacommons.org/licenses/odbl/1-0/',
}
export const COLOR = '#8a4b08'
export const LAYER_FIELDS = ['name', 'category', 'source', 'source_url', 'license', 'license_url', 'attribution', 'data_date', 'resolution', 'limitations']

/** What must be known about a layer before others may see it. */
export default function LayerFields({ form }) {
  const { bind, errors, values, set } = form
  const text = (key, label, more = {}, input = {}) => <Field label={label} error={errors[key]} {...more}><input {...bind(key)} {...input} /></Field>
  return (
    <div className="grid gap-3.5 sm:grid-cols-2">
      {text('name', 'Name', { required: true }, { maxLength: 150 })}
      <Field label="Category" required error={errors.category}><select {...bind('category')} className={INPUT}><option value="">Choose</option><Options list={CATEGORIES} /></select></Field>
      {text('source', 'Source', { hint: 'Who made the data, e.g. an authority or a survey of your project.' }, { maxLength: 255 })}
      {text('source_url', 'Web address of the source', {}, { type: 'url', placeholder: 'https://' })}
      <Field label="License" error={errors.license} hint="What the source allows, e.g. CC BY 4.0. For data of your own team write that.">
        <input {...bind('license')} list="licenses" maxLength={255} onChange={(e) => { set('license', e.target.value); if (LICENSES[e.target.value] && !values.license_url) set('license_url', LICENSES[e.target.value]) }} />
        <datalist id="licenses">{Object.keys(LICENSES).map((name) => <option key={name} value={name} />)}</datalist>
      </Field>
      {text('license_url', 'Web address of the license', {}, { type: 'url', placeholder: 'https://' })}
      {text('attribution', 'Credit on the map', { hint: 'Shown in the credits of the map and on exported pictures.', className: 'sm:col-span-2' }, { maxLength: 500 })}
      {text('data_date', 'Date of the data', { hint: '2024, 2024-05 or 2024-05-31' }, { maxLength: 10 })}
      {text('resolution', 'Resolution or scale', {}, { maxLength: 255, placeholder: 'e.g. 1:50,000' })}
      <Field label="Limits" error={errors.limitations} className="sm:col-span-2" hint="What the data does not show, or where it is not complete."><textarea rows={2} maxLength={2000} {...bind('limitations')} /></Field>
    </div>
  )
}
