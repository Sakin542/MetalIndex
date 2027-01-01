import { useNavigate, useOutletContext, useParams } from 'react-router-dom'
import { Atom } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useMetalOptions } from '../../hooks/useMetals.js'
import { METALS, metalName, metalPath } from '../../lib/metals.js'
import { Empty, Field, INPUT, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'
import MetalForm from '../../components/metals/MetalForm.jsx'
import { MetalSelect } from '../../components/metals/select.jsx'
import AccessDenied from '../dash/AccessDenied.jsx'
import { MetalNotFound } from './MetalPage.jsx'

const Frame = ({ title, desc, children }) => <div className="space-y-5 p-4 sm:p-6"><PageHeader icon={Atom} title={title} desc={desc} />{children}</div>
const Wait = ({ request }) => <section className={PANEL}><Loadable request={request}>{() => null}</Loadable></section>

function OwnForm({ metal, options, buttons, back }) {
  const { p } = useWorkspace()
  const navigate = useNavigate()
  const elements = useApi('/organization-metals/elements', {}, 'elements', { live: false })
  if (!elements.data) return <Wait request={elements} />
  return (
    <MetalForm
      metal={metal} path="/organization-metals" options={options} elements={elements.data} buttons={buttons} p={p} back={back}
      parentField={(props) => <MetalSelect {...props} only={(m) => !m.is_form && m.id !== metal?.id} />}
      onSaved={({ data }) => navigate(metalPath(data.id), { state: { saved: true } })}
    />
  )
}

export function NewMetal() {
  const options = useMetalOptions()
  const can = options.data?.can
  if (!can) return <Frame title="Add metal"><Wait request={options} /></Frame>
  if (!can.create && !can.propose) return <AccessDenied />
  return (
    <Frame title={can.create ? 'Add metal' : 'Propose a metal'} desc={can.create ? 'For a metal that is not in the list. Only your organization sees it.' : 'Write a draft. A Project Manager or an administrator of your organization has to accept it before it can be chosen.'}>
      <OwnForm options={options.data} buttons={can.create ? [['active', 'Add metal'], ['draft', 'Save as draft']] : [['draft', 'Save draft']]} back={METALS} />
    </Frame>
  )
}

export function EditMetal() {
  const { id } = useParams()
  const options = useMetalOptions()
  const request = useApi(`/organization-metals/${id}`, {}, id, { live: false })
  const metal = request.data
  if (request.error?.status === 404) return <MetalNotFound />
  if (!metal || !options.data) return <Frame title="Edit metal"><Wait request={metal ? options : request} /></Frame>
  if (metal.state === 'archived') return <Frame title={metalName(metal)}><section className={PANEL}><Empty icon={Atom} title="This metal is archived">Restore it before you change it.</Empty></section></Frame>
  if (!metal.can.update) return <AccessDenied />
  return <Frame title={`Edit ${metalName(metal)}`} desc={metal.verified ? 'This metal is confirmed. A change takes that away until somebody confirms it again.' : undefined}><OwnForm key={metal.id} metal={metal} options={options.data} buttons={[['save', 'Save']]} back={metalPath(metal.id)} /></Frame>
}

export const STANDARD = '/dashboard/standard-metals'
/** For a platform administrator, outside every organization. */
export function StandardMetalForm() {
  const { id } = useParams()
  const navigate = useNavigate()
  const context = useOutletContext()
  const p = context.workspace.data?.organization.preferences
  const options = useApi('/metals/form', {}, 'form', { live: false })
  const list = useApi('/metals', { per_page: 100 }, 'list', { live: false })
  const request = useApi(id ? `/metals/${id}` : null, {}, id ?? 'new', { live: false })
  const metal = request.data
  const waiting = [options, list, ...(id ? [request] : [])].find((r) => !r.data)
  if (waiting) return <Frame title="Standard metal"><Wait request={waiting} /></Frame>
  const parents = list.data.filter((m) => !m.is_form && m.id !== metal?.id && (m.state === 'active' || m.id === metal?.parent?.id))
  return (
    <Frame title={metal ? `Edit ${metalName(metal)}` : 'Add a standard metal'} desc="Everybody who uses MetalIndex sees this. Every value needs a source with its link.">
      <MetalForm
        key={id ?? 'new'} standard metal={metal} path="/metals" options={options.data} elements={options.data.elements} buttons={metal ? [['save', 'Save']] : [['active', 'Add metal']]} p={p} back={STANDARD}
        parentField={({ label, value, onChange, error, hint, disabled, required }) => <Field label={label} error={error} hint={hint} required={required}><select value={value} onChange={(e) => onChange(e.target.value)} disabled={disabled} className={INPUT}><option value="">Choose a metal</option>{parents.map((m) => <option key={m.id} value={m.id}>{metalName(m)}</option>)}</select></Field>}
        onSaved={() => navigate(STANDARD, { state: { saved: true } })}
      />
    </Frame>
  )
}
