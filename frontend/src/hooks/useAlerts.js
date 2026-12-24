import { useMemo } from 'react'
import { enrich, useDB } from '../data/store.js'
import { buildAlerts } from '../data/insights.js'

/** Live list of alerts; recalculated whenever the data changes. */
export function useAlerts() {
  const d = useDB()
  return useMemo(() => buildAlerts(d, enrich(d)), [d])
}
