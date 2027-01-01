// Words and links of the chain of custody. What is allowed, the API decides: it sends `can` with every record.
export const CUSTODY = '/dashboard/custody'
export const transferPath = (id) => `${CUSTODY}/transfers/${id}`
export const receiptPath = (id) => `${CUSTODY}/receipt/${id}`
export const placePath = (id) => `${CUSTODY}/storage/${id}`
/** The draft of a new transfer on this device: see lib/drafts.js. Field Mode writes the same one without a connection. */
export const DRAFT = 'transfer'

export const TYPES = [['person', 'Person to person'], ['storage', 'To storage'], ['laboratory', 'To laboratory'], ['between_laboratories', 'Between laboratories'], ['return', 'Return']]
export const STATES = [['draft', 'Draft'], ['sent', 'Sent'], ['in_transit', 'In transit'], ['partly_received', 'Partly received'], ['received', 'Received'], ['refused', 'Refused'], ['cancelled', 'Cancelled']]
export const CUSTODY_STATES = [['held', 'With a person'], ['stored', 'In storage'], ['received', 'Received'], ['in_analysis', 'In analysis'], ['rejected', 'Rejected'], ['used_up', 'Used up'], ['lost', 'Lost'], ['disposed', 'Disposed of']]
export const RESULTS = { accepted: 'green', problem: 'orange', rejected: 'red', refused: 'red', missing: 'red', cancelled: 'gray', lost: 'red' }
export const SEAL_STATES = [['intact', 'Intact'], ['none', 'No seal'], ['broken', 'Broken'], ['missing', 'Missing'], ['different', 'Number is different']]
export const UNITS = ['uL', 'mL', 'L', 'mg', 'g', 'kg']
export const SUB_KINDS = [['aliquot', 'Aliquot'], ['digest', 'Digest'], ['other', 'Other']]
/** Box of the board -> [label, what it counts] */
export const BOXES = {
  to_send: 'To send', drafts: 'Drafts', waiting: 'Waiting for acceptance', in_transit: 'In transit', late: 'Late', to_receive: 'To receive',
  in_storage: 'In storage', in_analysis: 'In analysis', problems: 'Open problems', holding: 'Holding time ending',
}

export const unitOf = (unit) => (unit === 'uL' ? 'µL' : unit)
export const amountOf = (value, unit) => (value === null || value === undefined ? null : `${value} ${unitOf(unit) ?? ''}`.trim())
export const receiverOf = (t) => t.to_user?.name ?? t.to_laboratory?.name ?? t.to_place?.path ?? t.to_location ?? null
export const moving = (t) => ['sent', 'in_transit', 'partly_received'].includes(t.state) && !t.completed_at
/** Until the receiver accepts, the sender stays responsible. */
export const waits = (t) => ['sent', 'in_transit'].includes(t.state)

const two = (n) => String(n).padStart(2, '0')
/** A time of the API in a field of this device, and back. */
export function toLocal(iso) {
  if (!iso) return ''
  const d = new Date(iso)
  return `${d.getFullYear()}-${two(d.getMonth() + 1)}-${two(d.getDate())}T${two(d.getHours())}:${two(d.getMinutes())}`
}
export const fromLocal = (text) => (text ? new Date(text).toISOString() : null)
/** An empty field is no answer. */
export const filled = (values) => Object.fromEntries(Object.entries(values).map(([key, value]) => [key, typeof value === 'string' ? value.trim() || null : value ?? null]))
/** Numbers of seals in one field: with commas or on lines of their own. */
export const listOf = (text) => [...new Set(text.split(/[\n,;]+/).map((part) => part.trim()).filter(Boolean))]

/** The code of a storage place on its label. No address is ever opened. */
export function readPlace(text, places) {
  const wanted = String(text).trim().toLowerCase()
  return places.find((place) => place.code.toLowerCase() === wanted) ?? null
}

/** Parents before their children. rows: [{ id, parent_id }] -> [[row, depth]] */
export function treeOf(rows) {
  const known = new Set(rows.map((row) => row.id))
  const below = (parent, depth) => rows.filter((row) => (known.has(row.parent_id) ? row.parent_id : null) === parent).flatMap((row) => [[row, depth], ...below(row.id, depth + 1)])
  return below(null, 0)
}
