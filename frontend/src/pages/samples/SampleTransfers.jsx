import { Link } from 'react-router-dom'
import { Truck } from 'lucide-react'
import { BTN, PageHeader } from '../../components/dashboard/ui.jsx'
import RecordPage from '../../components/research/RecordPage.jsx'
import { SampleTabs } from '../../components/samples/parts.jsx'
import { CUSTODY } from '../../lib/custody.js'
import { TRANSFERS } from '../research/modules.jsx'

export default function SampleTransfers() {
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Truck} title="Earlier transfers" desc="Written down before the chain of custody. They can only be read."><Link to={`${CUSTODY}/transfers`} className={BTN}>Open transfers</Link></PageHeader>
      <SampleTabs />
      <RecordPage embedded config={TRANSFERS} />
    </div>
  )
}
