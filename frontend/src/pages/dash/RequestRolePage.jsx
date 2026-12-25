import { useOutletContext } from 'react-router-dom'
import { KeyRound } from 'lucide-react'
import { PageHeader } from '../../components/dashboard/ui.jsx'
import RoleCard from '../../components/access/RoleCard.jsx'

export default function RequestRolePage() {
  const { user } = useOutletContext()
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={KeyRound} title="Request a higher role" desc="An administrator reads your request and decides." />
      <div className="max-w-2xl"><RoleCard user={user} /></div>
    </div>
  )
}
