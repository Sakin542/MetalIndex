import { useState } from 'react'
import { ExternalLink, Pencil, Plus, Snowflake, Trash2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { choices, nameOf, ruleMetal, typeName } from '../../lib/samples.js'
import { BTN, DataTable, Empty, Field, ICON_BTN, PageHeader, PANEL, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { toBody } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { MetalSelect } from '../../components/metals/select.jsx'
import { useMetalsLive } from '../../hooks/useMetals.js'
import { LiveState, SampleTabs } from '../../components/samples/parts.jsx'

const FIELDS = ['sample_type', 'heavy_metal_id', 'preservation_method', 'preservation_chemical', 'max_ph', 'max_temperature', 'holding_hours', 'source', 'source_url']
const time = (hours) => (hours === null ? 'None' : hours % 24 ? `${hours} hours` : `${hours / 24} days`)

function RuleDialog({ rule, meta, onDone, onClose }) {
  const days = rule?.holding_hours && rule.holding_hours % 24 === 0
  const initial = { ...Object.fromEntries(FIELDS.map((key) => [key, String(rule?.[key] ?? '')])), holding_hours: rule?.holding_hours ? String(days ? rule.holding_hours / 24 : rule.holding_hours) : '', unit: rule?.holding_hours && !days ? 'hours' : 'days', containers: rule?.containers ?? [] }
  const send = ({ unit, holding_hours: amount, ...values }) => {
    const body = { ...toBody(values), holding_hours: amount === '' ? null : Number(amount) * (unit === 'days' ? 24 : 1) }
    return rule ? api.put(`/preservation-rules/${rule.id}`, body) : api.post('/preservation-rules', body)
  }
  return (
    <FormDialog wide title={rule ? 'Change the rule' : 'New preservation rule'} submitLabel={rule ? 'Save as a new version' : 'Save'} initial={initial} send={send} onDone={onDone} onClose={onClose}>
      {({ values, errors, bind, set }) => (
        <>
          <div className="grid gap-3.5 sm:grid-cols-2">
            <Field label="Sample type" required error={errors.sample_type}><select {...bind('sample_type')}><option value="">Choose</option><Options list={meta.types.map((t) => [t.value, t.label])} /></select></Field>
            <MetalSelect value={values.heavy_metal_id} onChange={(id) => set('heavy_metal_id', id)} empty={ruleMetal(null)} error={errors.heavy_metal_id} />
            <Field label="Source" required error={errors.source} hint="The method or document, with its section or table." className="sm:col-span-2"><input maxLength={500} {...bind('source')} /></Field>
            <Field label="Link to the source" error={errors.source_url} className="sm:col-span-2"><input type="url" maxLength={500} {...bind('source_url')} /></Field>
            <Field label="Holding time" error={errors.holding_hours} hint="From the collection to the analysis. Empty: none.">
              <span className="grid grid-cols-[1fr_6rem] gap-2"><input type="number" min={1} step={1} {...bind('holding_hours')} aria-label="Holding time" /><select {...bind('unit')} aria-label="Unit of the holding time"><option>days</option><option>hours</option></select></span>
            </Field>
            <Field label="Preservation" error={errors.preservation_method}><select {...bind('preservation_method')}><option value="">Not said</option><Options list={choices(meta.preservations)} /></select></Field>
            <Field label="Chemical" error={errors.preservation_chemical}><input maxLength={100} {...bind('preservation_chemical')} /></Field>
            <Field label="pH at most" error={errors.max_ph}><input type="number" step="any" min={0} max={14} {...bind('max_ph')} /></Field>
            <Field label="Storage temperature at most (°C)" error={errors.max_temperature}><input type="number" step="any" {...bind('max_temperature')} /></Field>
          </div>
          <fieldset>
            <legend className="mb-1 text-[12.5px] font-semibold text-ink">Containers that may be used <span className="font-normal text-ink/70">(none ticked: any)</span></legend>
            <div className="grid grid-cols-2 gap-1 sm:grid-cols-3">
              {choices(meta.containers).map(([value, label]) => <label key={value} className="flex min-h-8 items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={values.containers.includes(value)} onChange={(e) => set('containers', e.target.checked ? [...values.containers, value] : values.containers.filter((x) => x !== value))} /> {label}</label>)}
            </div>
          </fieldset>
        </>
      )}
    </FormDialog>
  )
}

/** The rules the organization works with. Nothing is set until somebody enters a rule with its source. */
export default function PreservationRules() {
  const { readOnly } = useWorkspace()
  const request = useApi('/preservation-rules')
  const live = useMetalsLive(request.refresh, (m) => m.kind === 'metal' || m.kind === 'usage')
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const manages = request.meta?.can_manage && !readOnly
  const done = ({ message: text }) => { setDialog(null); setMessage(text); request.reload() }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Snowflake} title="Preservation rules" desc="How long a sample may wait and how it is kept, by sample type and metal. Each rule names its source. A form, for example chromium VI, needs rules of its own.">
        {manages && <button type="button" className={BTN} onClick={() => setDialog({ kind: 'edit', rule: null })}><Plus className="h-4 w-4" aria-hidden="true" /> New rule</button>}
      </PageHeader>
      <SampleTabs />
      <LiveState live={live} />
      <Notice ok>{message}</Notice>
      <section className={PANEL} aria-label="Rules">
        <Loadable request={request} empty={<Empty icon={Snowflake} title="No rules yet">{manages ? 'Without a rule, samples say “Holding time not set”.' : 'The Organization Admin can enter the rules.'}</Empty>}>
          {(rules) => (
            <div className="overflow-x-auto">
              <DataTable className="min-w-220">
                <thead className="border-b border-ink/8"><tr>{['Type', 'Metal', 'Holding time', 'Preservation', 'Containers', 'Source', 'Version', ...(manages ? ['Change'] : [])].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
                <tbody className="divide-y divide-ink/6">
                  {rules.map((r) => (
                    <tr key={r.id}>
                      <td className={TD}>{typeName(r.sample_type)}</td><td className={TD}>{ruleMetal(r.metal)}</td><td className={TD}>{time(r.holding_hours)}</td>
                      <td className={TD}>{[r.preservation_method && nameOf(r.preservation_method), r.preservation_chemical, r.max_ph !== null && `pH ${r.max_ph} at most`, r.max_temperature !== null && `${r.max_temperature} °C at most`].filter(Boolean).join(', ') || '–'}</td>
                      <td className={TD}>{r.containers?.map(nameOf).join(', ') || 'Any'}</td>
                      <td className={TD}>{r.source_url ? <a href={r.source_url} target="_blank" rel="noreferrer" className={LINK}>{r.source} <ExternalLink className="inline h-3.5 w-3.5" aria-hidden="true" /></a> : r.source}</td>
                      <td className={TD}>{r.version}</td>
                      {manages && (
                        <td className={TD}>
                          <span className="flex gap-1">
                            <button type="button" className={ICON_BTN} title="Change" aria-label={`Change the rule for ${typeName(r.sample_type)}, ${ruleMetal(r.metal)}`} onClick={() => setDialog({ kind: 'edit', rule: r })}><Pencil className="h-4 w-4" aria-hidden="true" /></button>
                            <button type="button" className={ICON_BTN} title="Remove" aria-label={`Remove the rule for ${typeName(r.sample_type)}, ${ruleMetal(r.metal)}`} onClick={() => setDialog({ kind: 'remove', rule: r })}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>
                          </span>
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
      </section>
      {dialog?.kind === 'edit' && <RuleDialog rule={dialog.rule} meta={request.meta} onDone={done} onClose={() => setDialog(null)} />}
      {dialog?.kind === 'remove' && <ConfirmDialog title="Remove this rule?" confirmLabel="Remove" danger consequences={['Samples that still wait lose the holding time of this rule.', 'The activity log keeps the rule.']} onConfirm={async () => done((await api.delete(`/preservation-rules/${dialog.rule.id}`)).data)} onClose={() => setDialog(null)} />}
    </div>
  )
}
