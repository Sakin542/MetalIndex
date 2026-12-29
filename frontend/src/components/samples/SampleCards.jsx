import { AlertTriangle, CalendarCheck, CircleDashed, ClockAlert, Copy, Hourglass, PackageOpen, TestTube } from 'lucide-react'
import { fmtDay } from '../../lib/research.js'
import { PROBLEMS, SAMPLES_HOME, TAKEN, WAITING } from '../../lib/samples.js'
import { StatRow } from '../dashboard/ui.jsx'
import { useWorkspace } from '../research/context.js'

/** The numbers of a project or of all projects. Blanks and duplicates have their own number. request: of .../samples/summary */
export default function SampleCards({ request, projectId }) {
  const { p } = useWorkspace()
  const d = request.data
  const to = (query) => `${SAMPLES_HOME}?${new URLSearchParams({ ...(projectId ? { project_id: projectId } : {}), ...query })}`
  return (
    <StatRow
      items={[
        { icon: TestTube, label: 'Samples', value: d?.total, note: 'Without blanks and duplicates', to: to({ qc_kind: 'normal', status: TAKEN }) },
        { icon: CalendarCheck, label: 'Collected today', value: d?.collected_today, note: d && fmtDay(d.today, p), to: to({ qc_kind: 'normal', collected: 'today' }) },
        { icon: PackageOpen, label: 'Waiting to be sent', value: d?.waiting, note: 'Collected or stored', to: to({ status: WAITING }) },
        { icon: AlertTriangle, label: 'Problems', value: d?.problems, note: 'Rejected, lost or damaged', to: to({ status: PROBLEMS }) },
        { icon: Hourglass, label: 'Holding time ends soon', value: d?.holding_soon, note: 'Not over yet', to: to({ holding: 'soon' }) },
        { icon: ClockAlert, label: 'Holding time over', value: d?.holding_over, note: 'Not analysed in time', to: to({ holding: 'over' }) },
        { icon: CircleDashed, label: 'Planned', value: d?.planned, note: 'Not collected yet', to: to({ status: 'planned' }) },
        { icon: Copy, label: 'Quality control', value: d?.quality_control, note: 'Blanks and duplicates', to: to({ qc_kind: 'quality_control', status: TAKEN }) },
      ]}
    />
  )
}
