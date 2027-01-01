import { useRef } from 'react'
import { newestOnly } from '../lib/tracking.js'
import { useWorkspace } from '../components/research/context.js'
import { useApi } from './useApi.js'
import { useCalm, useLive } from './useLive.js'

/**
 * Keeps a page about laboratories up to date: refresh() loads the newest from the API.
 * Messages are { kind, id, laboratory_id, type, version }, kind: laboratory, member, authorization, instrument, method, accreditation or report.
 * wants(message): which ones matter. Returns { state, at }.
 */
export function useLaboratoryLive(refresh, wants = () => true) {
  const { user } = useWorkspace()
  const isNew = useRef(null)
  isNew.current ??= newestOnly()
  const calm = useCalm(refresh)
  return useLive(['laboratory'], user.id, 'laboratory', (message) => {
    // A message that came twice, or after a newer one, changes nothing.
    if (!message || (wants(message) && (message.version === null || isNew.current({ id: message.id, type: message.kind, version: message.version })))) calm()
  })
}

/** What the forms offer: people, metals, the settings of the organization and the largest file. */
export const useLaboratoryOptions = () => useApi('/laboratory-options', {}, 'laboratory-options', { live: false })
