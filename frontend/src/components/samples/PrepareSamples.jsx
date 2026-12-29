import { useState } from 'react'
import { Link } from 'react-router-dom'
import { TestTube } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { preparedText, SAMPLES_HOME, TYPES } from '../../lib/samples.js'
import { BTN_GHOST, Field } from '../dashboard/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'

/** One planned sample for each point of a visit. Pressing again adds only what is missing. */
export default function PrepareSamples({ visit }) {
  const { user, readOnly } = useWorkspace()
  const [busy, setBusy] = useState(false)
  const [asking, setAsking] = useState(false)
  const [answer, setAnswer] = useState('')
  if (!can(user, 'samples.view')) return null
  const send = (type) => api.post(`/visits/${visit.id}/samples`, type ? { sample_type: type } : {}).then(({ data }) => data)
  const prepare = async () => {
    setBusy(true)
    setAnswer('')
    try {
      const { data } = await send()
      if (data.needs_type.length) setAsking(true)
      else setAnswer(preparedText(data))
    } catch (err) {
      setAnswer(apiError(err).message)
    }
    setBusy(false)
  }
  const may = can(user, 'samples.create') && !readOnly && visit.can.report && ['planned', 'in_progress'].includes(visit.status)
  return (
    <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5 pt-1">
      {may && <button type="button" className={BTN_GHOST} disabled={busy} onClick={prepare}><TestTube className="h-4 w-4" aria-hidden="true" /> {busy ? 'Preparing…' : 'Prepare samples'}</button>}
      <Link to={`${SAMPLES_HOME}?project_id=${visit.project.id}&sampling_visit_id=${visit.id}`} className={LINK}>Samples of this visit</Link>
      <span role="status">{answer}</span>
      {asking && (
        <FormDialog title="Prepare samples" submitLabel="Prepare" initial={{ sample_type: '' }} send={({ sample_type: type }) => send(type)} onDone={({ data }) => { setAsking(false); setAnswer(preparedText(data)) }} onClose={() => setAsking(false)}>
          {({ errors, bind }) => <Field label="Which water is sampled?" required error={errors.sample_type}><select required {...bind('sample_type')}><option value="">Choose</option><Options list={TYPES.filter(([type]) => ['groundwater', 'surface_water'].includes(type))} /></select></Field>}
        </FormDialog>
      )}
    </div>
  )
}
