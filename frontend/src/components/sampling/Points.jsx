import { useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { Check, CheckCheck, CirclePlus, Link2, MapPin, MapPinPlus, Move, Replace, RotateCcw, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { pointOf } from '../../lib/coordinates.js'
import { fmtNumber, labelOf } from '../../lib/research.js'
import { ORIGINS, POINT_LOOK, POINT_STATUS } from '../../lib/sampling.js'
import { BTN, BTN_GHOST, DataTable, Empty, Field, ICON_BTN, INPUT, TD, TH } from '../dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, Section } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { LeaveGuard } from '../project/SavedForm.jsx'
import { BoundaryMap } from '../project/StudyArea.jsx'
import { LINK, Status } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { Warnings } from '../site/SiteLocation.jsx'
import { SITES_HOME } from '../site/frame.jsx'
import { shapesOf } from './PlanMap.jsx'

const STEP = {
  move: { title: (x) => `Move ${x.label}`, label: 'Move', hint: 'For example: no access, now 40 m farther along the road.' },
  replace: { title: (x) => `Replace ${x.label}`, label: 'Replace', hint: 'The old point stays in the plan with this reason.' },
  add: { title: () => 'Add a point', label: 'Add point', hint: 'For example: outlet of the tannery drain.' },
}

/** The place of a point: typed, or chosen on the map. */
function PlaceDialog({ step, point, plan, others, onDone, onClose }) {
  const { title, label, hint } = STEP[step]
  const shapes = useMemo(() => shapesOf({ ...plan, line: plan.method === 'line' ? plan.line : null }), [plan])
  const start = point && { latitude: point.latitude.toFixed(7), longitude: point.longitude.toFixed(7) }
  const send = (values) => {
    const path = `/sampling-plans/${plan.id}/points`
    if (step === 'move') return api.put(`${path}/${point.id}`, values)
    return step === 'replace' ? api.post(`${path}/${point.id}/replace`, values) : api.post(path, values)
  }
  return (
    <FormDialog title={title(point)} submitLabel={label} wide initial={{ latitude: '', longitude: '', ...start, reason: '', ...(step === 'add' ? { is_background: false } : {}) }} send={send} onDone={onDone} onClose={onClose}>
      {({ values, errors, bind, set }) => (
        <>
          <LeaveGuard dirty={values.reason !== ''} />
          <div className="grid gap-3.5 sm:grid-cols-2">
            <Field label="Latitude" required error={errors.latitude}><input {...bind('latitude')} /></Field>
            <Field label="Longitude" required error={errors.longitude}><input {...bind('longitude')} /></Field>
          </div>
          <BoundaryMap className="h-72" shapes={shapes} points={others} picked={pointOf(values.latitude, values.longitude)} label="Choose the place" onPick={({ lat, lng }) => { set('latitude', lat.toFixed(7)); set('longitude', lng.toFixed(7)) }} />
          <Field label="Reason" required error={errors.reason} hint={hint}><textarea rows={2} maxLength={450} {...bind('reason')} /></Field>
          {step === 'add' && <label className="flex items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={values.is_background} onChange={(e) => set('is_background', e.target.checked)} /> Background or control location</label>}
        </>
      )}
    </FormDialog>
  )
}

/** Every point of a plan with the reason for its place, and the decisions about it. onChange() after something was saved; map: the answer of /map or null. */
export default function Points({ plan, map, onChange }) {
  const { p } = useWorkspace()
  const [filters, setFilters] = useState({ status: '', stratum: '', page: 1 })
  const request = useApi(`/sampling-plans/${plan.id}/points`, { ...filters, per_page: 50 }, null, {})
  const [chosen, setChosen] = useState([])
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const [warnings, setWarnings] = useState([])
  const [failure, setFailure] = useState('')
  const edit = plan.can.update
  const counts = request.meta?.counts ?? {}
  const rows = request.data ?? []
  const url = `/sampling-plans/${plan.id}/points`
  const others = useMemo(() => (map?.points ?? []).filter((x) => ['suggested', 'accepted'].includes(x.status) && x.id !== dialog?.point?.id).map((x) => ({ id: x.id, name: x.label, lat: x.latitude, lng: x.longitude, ...POINT_LOOK[x.status] })), [map, dialog?.point?.id])

  const done = (body) => {
    setDialog(null)
    setChosen([])
    setFailure('')
    setMessage(body.message)
    setWarnings((body.data?.warnings ?? []).map((w) => `${body.data.label}: ${w.message}`))
    request.reload()
    onChange()
  }
  const act = (promise) => promise.then(({ data }) => done(data), (err) => { setMessage(''); setFailure(apiError(err).message) })
  const decide = (action, points, more = {}) => api.post(`${url}/decide`, { action, ...(points ? { points } : {}), ...more })
  const filter = (key) => (e) => { setChosen([]); setFilters({ ...filters, page: 1, [key]: e.target.value }) }
  const toggle = (id) => setChosen((ids) => (ids.includes(id) ? ids.filter((x) => x !== id) : [...ids, id]))
  const free = rows.filter((x) => x.status !== 'replaced').map((x) => x.id)
  const strata = [...new Set((map?.strata ?? []).map((s) => s.name))]
  const small = (label, Icon, onClick, name) => <button type="button" className={ICON_BTN} title={label} aria-label={`${label} ${name}`} onClick={onClick}><Icon className="h-4 w-4" aria-hidden="true" /></button>
  const background = map?.points.some((x) => x.is_background && ['suggested', 'accepted'].includes(x.status))
  return (
    <Section
      icon={MapPin} title={edit ? 'Suggested points' : 'Points'}
      action={edit && (
        <span className="btn-row">
          <button type="button" className={BTN_GHOST} onClick={() => setDialog({ step: 'add' })}><MapPinPlus className="h-4 w-4" aria-hidden="true" /> Add a point</button>
          {plan.method !== 'line' && <button type="button" className={BTN_GHOST} disabled={!map?.density.gaps.length} onClick={() => act(api.post(`${url}/suggest`, { count: 1 }, { timeout: 60000 }))}><CirclePlus className="h-4 w-4" aria-hidden="true" /> Suggest a point</button>}
          {counts.suggested > 0 && <button type="button" className={BTN} onClick={() => act(decide('accept'))}><CheckCheck className="h-4 w-4" aria-hidden="true" /> Accept all {fmtNumber(counts.suggested, p)}</button>}
        </span>
      )}
    >
      <div className="space-y-3 px-4 py-3 empty:hidden sm:px-5">
        {edit && <p className="text-[13px] text-ink/75">These points follow from your settings and the rules of the method. You decide which ones are used.</p>}
        {edit && map && !background && <p className="text-[13px] text-ink">No background location yet. Choose places away from the source you study, and mark them as background, so that the results can be compared. Whether such a place is free of the metal, only the samples can show.</p>}
        <Notice ok>{message}</Notice>
        <Warnings rows={warnings} />
        <Notice>{failure}</Notice>
        <div className="btn-row">
          <select aria-label="Status" value={filters.status} onChange={filter('status')} className={`${INPUT} sm:w-44`}><option value="">All points</option>{POINT_STATUS.map(([value, label]) => <option key={value} value={value}>{label} ({counts[value] ?? 0})</option>)}</select>
          {strata.length > 0 && <select aria-label="Stratum" value={filters.stratum} onChange={filter('stratum')} className={`${INPUT} sm:w-52`}><option value="">All strata</option>{strata.map((name) => <option key={name}>{name}</option>)}</select>}
          {chosen.length > 0 && (
            <>
              <button type="button" className={BTN_GHOST} onClick={() => act(decide('accept', chosen))}><Check className="h-4 w-4" aria-hidden="true" /> Accept {chosen.length}</button>
              <button type="button" className={BTN_GHOST} onClick={() => setDialog({ step: 'reject', ids: chosen, name: chosen.length === 1 ? '1 point' : `${chosen.length} points` })}><X className="h-4 w-4" aria-hidden="true" /> Reject {chosen.length}</button>
            </>
          )}
        </div>
      </div>
      <Loadable request={request} empty={<Empty icon={MapPin} title={filters.status || filters.stratum ? 'No point matches these filters' : 'No points yet'}>{!filters.status && !filters.stratum && edit && (plan.method === 'manual' ? 'Add the first point.' : 'Generate the points in the step Preview.')}</Empty>}>
        {() => (
          <div className="overflow-x-auto">
            <DataTable className="min-w-240">
              <thead className="border-b border-ink/8">
                <tr>
                  {edit && <th scope="col" className={TH}><input type="checkbox" className="h-4 w-4 accent-leaf-600" aria-label="Choose all on this page" checked={free.length > 0 && free.every((id) => chosen.includes(id))} onChange={(e) => setChosen(e.target.checked ? free : [])} /></th>}
                  {['Label', 'Coordinates', ...(strata.length ? ['Stratum'] : []), 'Reason', 'Status', ...(edit ? ['Actions'] : [])].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}
                </tr>
              </thead>
              <tbody className="divide-y divide-ink/6">
                {rows.map((x) => (
                  <tr key={x.id}>
                    {edit && <td className={TD}>{x.status !== 'replaced' && <input type="checkbox" className="h-4 w-4 accent-leaf-600" aria-label={`Choose ${x.label}`} checked={chosen.includes(x.id)} onChange={() => toggle(x.id)} />}</td>}
                    <td className={`${TD} font-semibold`}>{x.label}{x.is_background && <span className="block text-[12px] font-normal text-ink/70">Background</span>}</td>
                    <td className={`${TD} tabular-nums`}>{x.latitude.toFixed(6)}, {x.longitude.toFixed(6)}{x.original && <span className="block text-[12px] text-ink/65">Suggested at {x.original.latitude.toFixed(6)}, {x.original.longitude.toFixed(6)}</span>}</td>
                    {strata.length > 0 && <td className={`${TD} wrap-anywhere`}>{x.stratum ?? '–'}</td>}
                    <td className={`${TD} wrap-anywhere`}>
                      {x.reason}<span className="block text-[12px] text-ink/65">{labelOf(ORIGINS, x.origin)}{x.replaces && `, instead of ${x.replaces}`}</span>
                      {x.warnings.map((w) => <span key={w.code} className="block text-[12px] text-amber-900">Check: {w.message}</span>)}
                    </td>
                    <td className={TD}>
                      <Status value={x.status} />{x.decision_reason && <span className="mt-1 block text-[12px] text-ink/70 wrap-anywhere">{x.decision_reason}</span>}
                      {x.site && <Link to={`${SITES_HOME}/${x.site.id}`} className={`${LINK} mt-1 flex items-center gap-1 text-[12px]`}><Link2 className="h-3.5 w-3.5" aria-hidden="true" /> {x.site.site_code}</Link>}
                      {x.near_site && !x.site && (
                        <span className="mt-1 block text-[12px] text-ink">
                          {x.near_site.site_code} {x.near_site.site_name} is {Math.round(x.near_site.distance_m)} m away.{' '}
                          {edit && x.status !== 'replaced' && <button type="button" className={`${LINK} text-[12px]`} aria-label={`Use the site ${x.near_site.site_code} for ${x.label}`} onClick={() => act(api.put(`${url}/${x.id}`, { sampling_site_id: x.near_site.id }))}>Use this site</button>}
                        </span>
                      )}
                    </td>
                    {edit && (
                      <td className={TD}>
                        {x.status !== 'replaced' && (
                          <span className="flex flex-wrap gap-0.5">
                            {x.status !== 'accepted' && small('Accept', Check, () => act(decide('accept', [x.id])), x.label)}
                            {small('Move', Move, () => setDialog({ step: 'move', point: x }), x.label)}
                            {small('Replace', Replace, () => setDialog({ step: 'replace', point: x }), x.label)}
                            {x.status !== 'rejected' && small('Reject', X, () => setDialog({ step: 'reject', ids: [x.id], name: x.label }), x.label)}
                            {x.status !== 'suggested' && small('Undo the decision for', RotateCcw, () => act(decide('reset', [x.id])), x.label)}
                            <label className="flex items-center gap-1.5 px-1 text-[12px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" aria-label={`${x.label} is a background location`} checked={x.is_background} onChange={(e) => act(api.put(`${url}/${x.id}`, { is_background: e.target.checked }))} /> Background</label>
                          </span>
                        )}
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </DataTable>
          </div>
        )}
      </Loadable>
      <Pagination meta={request.meta} onPage={(page) => { setChosen([]); setFilters({ ...filters, page }) }} />
      {dialog?.step === 'reject' && <ConfirmDialog title={`Reject ${dialog.name}?`} confirmLabel="Reject" reason="required" consequences={['Rejected points stay in the plan with the reason, and are not sampled.']} onConfirm={async ({ reason }) => done((await decide('reject', dialog.ids, { reason })).data)} onClose={() => setDialog(null)} />}
      {STEP[dialog?.step] && <PlaceDialog {...dialog} plan={plan} others={others} onDone={done} onClose={() => setDialog(null)} />}
    </Section>
  )
}
