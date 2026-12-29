// Codes on labels, and the words of the tracking pages. The API has the same rule in app/Support/Tracking/CodeFormat.php.
export const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ'
const LENGTH = 11

/** The code in what was typed: spaces, hyphens and small letters do not matter. null when it cannot be one. */
export function readCode(text) {
  const code = String(text).replace(/[\s-]+/g, '').toUpperCase()
  const values = [...code].map((letter) => ALPHABET.indexOf(letter))
  if (code.length !== LENGTH || values.includes(-1)) return null
  const sum = values.slice(0, LENGTH - 1).reduce((all, value, i) => all + (i + 1) * value, 0)
  return sum % ALPHABET.length === values[LENGTH - 1] ? code : null
}

/** The code in what a camera or scanner read: only the code, or a link to this app. Any other address is refused and never opened. */
export function readScan(text, origin = window.location.origin) {
  const trimmed = String(text).trim()
  if (!/^[a-z][a-z0-9+.-]*:/i.test(trimmed)) return readCode(trimmed)
  try {
    const url = new URL(trimmed)
    const path = /^\/s\/([^/]+)\/?$/.exec(url.pathname)
    return url.origin === origin && path && !url.username ? readCode(decodeURIComponent(path[1])) : null
  } catch {
    return null
  }
}

/** In groups, so that people can compare it with a label. */
export const showCode = (code) => `${code.slice(0, 4)} ${code.slice(4, 8)} ${code.slice(8)}`

/** value -> [label, tone]. Worked out by the API from the status of the sample. */
export const LAB_STATUS = {
  not_sent: ['Not sent', 'gray'], in_transit: ['In transit', 'yellow'], received: ['Received', 'blue'], in_analysis: ['In analysis', 'purple'], completed: ['Completed', 'green'], rejected: ['Rejected', 'red'], disposed: ['Disposed', 'gray'],
}
export const CONDITIONS = { good: ['Good', 'green'], damaged: ['Damaged', 'orange'], leaking: ['Leaking', 'red'], seal_broken: ['Seal broken', 'orange'] }
export const KINDS = [['created', 'Registered'], ['collected', 'Collected'], ['status', 'Status'], ['label', 'Codes and labels'], ['custody', 'Custody'], ['correction', 'Corrections'], ['transfer', 'Transfers'], ['change', 'Changes'], ['photo', 'Photos']]
export const SYMBOLS = [['qr', 'QR code'], ['barcode', 'Barcode'], ['both', 'QR code and barcode']]
export const LABEL_FIELDS = [['container', 'Container number and type'], ['type', 'Sample type'], ['date', 'Sampling date'], ['preservation', 'Preservation']]
export const ONLY = [['gap', 'Custody gap'], ['holding', 'Holding time ends soon or is over'], ['problems', 'Open problems'], ['untracked', 'No custody event yet'], ['unprinted', 'No label printed yet']]

/** What to know about a scanned label or its sample before touching it. */
export function scanWarnings({ code, container }) {
  const dead = { rejected: 'was rejected', lost: 'is recorded as lost', damaged: 'is recorded as damaged', cancelled: 'was cancelled', disposed: 'was disposed of' }
  return [
    code.status === 'replaced' && `This label was replaced${code.replace_reason ? `: ${code.replace_reason}` : ''}. The container has a newer label. Use that one.`,
    container?.removed && 'This container was removed from its sample.',
    dead[container?.sample.status] && `This sample ${dead[container.sample.status]}.`,
    ['damaged', 'leaking', 'seal_broken'].includes(container?.last_condition) && `The last person noted: ${CONDITIONS[container.last_condition][0].toLowerCase()}.`,
  ].filter(Boolean)
}

/** Message -> whether it says something new. Repeated messages and older ones do not. */
export function newestOnly() {
  const seen = new Map()
  return ({ id, type, version }) => {
    if (id === null || type === 'bulk') return true
    const key = `${type}-${id}`
    if ((seen.get(key) ?? -1) >= version) return false
    seen.set(key, version)
    return true
  }
}
