import { api } from '../../lib/api.js'
import { containerBody, containerValues, EMPTY_CONTAINER, readingBody, sampleValues } from '../../lib/sampleForm.js'
import { Field } from '../dashboard/ui.jsx'
import { FormDialog } from '../organization/parts.jsx'
import { ContainerFields, readingErrors, ReadingFields, RuleList } from './fields.jsx'

// The sample is the one the person saw when the dialog opened: when somebody else saves in between, the API refuses this change.

/** container: null for a new one. */
export function ContainerDialog({ sample, container, options, onDone, onClose }) {
  const zone = sample.collected_timezone
  const initial = { ...(container ? containerValues(container, zone) : { ...EMPTY_CONTAINER, unit: ['soil', 'sediment'].includes(sample.sample_type) ? 'g' : 'mL' }), reason: '' }
  const send = ({ reason, ...values }) => {
    const body = { ...containerBody(values, zone), version: sample.version, reason: reason.trim() || null }
    return container ? api.put(`/samples/${sample.id}/containers/${container.id}`, body) : api.post(`/samples/${sample.id}/containers`, body)
  }
  return (
    <FormDialog wide title={container ? `Container ${container.number} of ${sample.sample_code}` : `Add a container to ${sample.sample_code}`} submitLabel="Save" initial={initial} send={send} onDone={onDone} onClose={onClose}>
      {({ values, errors, bind, set }) => (
        <>
          <RuleList rules={options.rules[sample.sample_type]} />
          <ContainerFields value={values} errors={errors} options={options} onChange={(next) => Object.keys(next).forEach((key) => { if (next[key] !== values[key]) set(key, next[key]) })} />
          {container && sample.status !== 'planned' && <Field label="Why does this change?" error={errors.reason} hint="Needed when the container or its preservation changes. The old values stay in the history."><textarea rows={2} maxLength={500} {...bind('reason')} /></Field>}
        </>
      )}
    </FormDialog>
  )
}

export function ReadingsDialog({ sample, options, onDone, onClose }) {
  const zone = sample.collected_timezone
  return (
    <FormDialog wide title={`Field readings of ${sample.sample_code}`} submitLabel="Save" initial={{ readings: sampleValues(sample).readings }} send={({ readings }) => api.put(`/samples/${sample.id}/readings`, { readings: readingBody(readings, zone), version: sample.version })} onDone={onDone} onClose={onClose}>
      {({ values, errors, set }) => <ReadingFields values={values.readings} onChange={(next) => set('readings', next)} errors={readingErrors(values.readings, errors)} options={options} />}
    </FormDialog>
  )
}
