import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { Microscope, Pencil, Trash2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useLaboratoryLive } from '../../hooks/useLaboratory.js'
import { api } from '../../lib/api.js'
import { LAB_MOVES, LAB_ROLES, LABS } from '../../lib/laboratory.js'
import { labelOf } from '../../lib/research.js'
import { BTN, BTN_GHOST, PageHeader } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable } from '../../components/access/ui.jsx'
import { Tabs } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState } from '../../components/samples/parts.jsx'
import { useMessage } from '../../components/custody/parts.jsx'
import ProfileDialog from '../../components/laboratory/ProfileDialog.jsx'
import { LabState, Missing } from '../../components/laboratory/parts.jsx'
import Overview from './Overview.jsx'
import People from './People.jsx'
import Instruments from './Instruments.jsx'
import Methods from './Methods.jsx'
import Accreditation from './Accreditation.jsx'
import Reports from './Reports.jsx'

const AFTER = {
  active: ['It can get new transfers.'],
  suspended: ['It gets no new transfers.', 'What was already sent can still be received, returned, stored and disposed of.', 'The projects with open transfers to it are told at once.'],
  archived: ['Nobody can choose it any more. Everything it did stays.', 'This only works when nothing is open: no samples on their way or in its care.'],
  draft: ['It can be completed and made active again.'],
}

function StateButtons({ laboratory: l, onDone }) {
  const [to, setTo] = useState(null)
  const close = () => setTo(null)
  const move = async ({ reason }) => { const { data } = await api.put(`/laboratories/${l.id}/state`, { state: to, reason: reason ?? null, version: l.version }); close(); onDone(data) }
  return (
    <>
      {l.next.map((state) => <button key={state} type="button" className={state === 'active' && l.status === 'draft' ? BTN : BTN_GHOST} onClick={() => setTo(state)}>{LAB_MOVES[state]}</button>)}
      {to && <ConfirmDialog title={`${LAB_MOVES[to]}: ${l.name}?`} confirmLabel={LAB_MOVES[to]} danger={['suspended', 'archived'].includes(to)} consequences={AFTER[to]} reason={to === 'suspended' ? 'required' : 'optional'} onConfirm={move} onClose={close} />}
    </>
  )
}

export default function LaboratoryPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { readOnly } = useWorkspace()
  const request = useApi(`/laboratories/${id}`, {}, id)
  // The counts, the readiness list and the role of the person depend on everything in the laboratory.
  const live = useLaboratoryLive(request.refresh, (m) => String(m.laboratory_id) === id)
  const { say, notice } = useMessage()
  const [dialog, setDialog] = useState(null)
  const done = (body) => { setDialog(null); if (body.data) request.mutate(() => body.data); request.refresh(); say(body.message) }
  if ([403, 404].includes(request.error?.status)) return <Missing icon={Microscope} what="Laboratory" />
  const l = request.data
  const change = l?.can.manage && !readOnly
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Microscope} title={l?.name ?? 'Laboratory'} desc={<LiveState live={live} />}>
        {change && l.status !== 'archived' && <button type="button" className={BTN_GHOST} onClick={() => setDialog('edit')}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button>}
        {l?.can.run && !readOnly && <StateButtons laboratory={l} onDone={done} />}
        {l?.can.run && !readOnly && l.status === 'draft' && <button type="button" className={BTN_GHOST} onClick={() => setDialog('delete')}><Trash2 className="h-4 w-4" aria-hidden="true" /> Delete</button>}
        <Link to={LABS} className={BTN_GHOST}>All laboratories</Link>
      </PageHeader>
      <Loadable request={request}>
        {(lab) => (
          <div className="space-y-5">
            <p className="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[13.5px] text-ink"><LabState value={lab.status} /><span className="font-mono text-ink/75">{lab.laboratory_code}</span>{lab.name_bn && <span lang="bn">{lab.name_bn}</span>}{lab.role && <span>Your role here: {labelOf(LAB_ROLES, lab.role)}</span>}</p>
            {lab.state_reason && lab.status === 'suspended' && <p role="status" className="rounded-xl border border-[#c46a14]/50 bg-[#fdf1de] px-4 py-2.5 text-[13px] text-ink wrap-anywhere">Suspended: {lab.state_reason}. It gets no new transfers.</p>}
            {notice}
            <Tabs
              label="Laboratory"
              tabs={[
                ['overview', 'Overview', <Overview key="o" laboratory={lab} onDone={done} />], ['analysts', 'Analysts', <People key="p" laboratory={lab} />], ['instruments', 'Instruments', <Instruments key="i" laboratory={lab} />],
                ['methods', 'Methods', <Methods key="m" laboratory={lab} />], ['accreditation', 'Accreditation', <Accreditation key="a" laboratory={lab} />], ['reports', 'Reports', <Reports key="r" laboratory={lab} />],
              ]}
            />
          </div>
        )}
      </Loadable>
      {dialog === 'edit' && <ProfileDialog laboratory={l} onDone={done} onClose={() => setDialog(null)} />}
      {dialog === 'delete' && <ConfirmDialog title={`Delete ${l.name}?`} danger confirmLabel="Delete" consequences={['Only a draft that nobody uses can be deleted. Otherwise archive it.']} onClose={() => setDialog(null)} onConfirm={async () => { await api.delete(`/laboratories/${l.id}`); navigate(LABS) }} />}
    </div>
  )
}
