import { useMemo, useRef, useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { newestOnly } from '../lib/tracking.js'
import { useApi } from './useApi.js'
import { useCalm, useLive } from './useLive.js'

/**
 * Keeps a page about metals up to date: refresh() loads the newest from the API.
 * Messages are { kind, id, type, version }, kind: metal, settings, group, targets (id of the project) or usage (counts, limits, rules).
 * wants(message): which ones matter. handled(message): true when the message alone was enough, so nothing has to be loaded. standard: for a page outside every organization, only the standard metals. Returns { state, at }.
 */
export function useMetalsLive(refresh, wants = () => true, { standard = false, handled = () => false } = {}) {
  const { user } = useOutletContext()
  const isNew = useRef(null)
  isNew.current ??= newestOnly()
  const calm = useCalm(refresh)
  return useLive([standard ? 'standard-metals' : 'metals'], user.id, 'metals', (message) => {
    // A message that came twice, or after a newer one, changes nothing.
    if (!message || (wants(message) && (message.version === null || isNew.current({ id: message.id, type: message.kind, version: message.version })) && !handled(message))) calm()
  })
}

const OFFERED = ['metal', 'settings', 'group']
/** Every metal that can be chosen, the saved groups, and what the forms offer. An archived metal leaves open lists at once: the message is enough, the exact state is loaded after it. */
export function useMetalOptions() {
  const request = useApi('/organization-metals/options')
  const [archived, setArchived] = useState({ of: null, ids: [] }) // since this answer of the API
  const { data } = request
  useMetalsLive(request.refresh, ({ kind }) => OFFERED.includes(kind), {
    handled: ({ kind, type, id }) => {
      if (kind === 'metal' && id !== null) setArchived((now) => ({ of: data, ids: [...(now.of === data ? now.ids : []).filter((x) => x !== id), ...(type === 'archived' ? [id] : [])] }))
      return false
    },
  })
  return useMemo(() => {
    if (!data || archived.of !== data) return request
    return { ...request, data: { ...data, metals: data.metals.map((m) => (archived.ids.includes(m.id) ? { ...m, state: 'archived' } : m)) } }
  }, [request, data, archived])
}
