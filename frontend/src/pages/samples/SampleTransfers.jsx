import { Truck } from 'lucide-react'
import { PageHeader } from '../../components/dashboard/ui.jsx'
import RecordPage from '../../components/research/RecordPage.jsx'
import { SampleTabs } from '../../components/samples/parts.jsx'
import { TRANSFERS } from '../research/modules.jsx'

export default function SampleTransfers() {
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Truck} title="Transfers" desc="Who handed a sample to whom, and when." />
      <SampleTabs />
      <RecordPage embedded config={TRANSFERS} />
    </div>
  )
}
