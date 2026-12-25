import { useOutletContext } from 'react-router-dom'

/** Context of a page inside WorkspaceGate: the organization is loaded. p: how to show dates, numbers and units. */
export function useWorkspace() {
  const context = useOutletContext()
  const org = context.workspace.data.organization
  return { ...context, org, p: org.preferences, readOnly: org.status !== 'active' || !!context.current.visit }
}
