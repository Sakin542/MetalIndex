// What somebody typed in a form, kept on this device until it is saved. Cleared at logout.
const PREFIX = 'metalindex.draft.'
const keyOf = (userId, organizationId, name) => `${PREFIX}${userId}.${organizationId}.${name}`

export function readDraft(...key) {
  try {
    return JSON.parse(localStorage.getItem(keyOf(...key)))
  } catch {
    return null
  }
}

/** draft = null removes it. */
export function writeDraft(draft, ...key) {
  try {
    if (draft === null) localStorage.removeItem(keyOf(...key))
    else localStorage.setItem(keyOf(...key), JSON.stringify(draft))
  } catch {
    // Storage is full or blocked: the form works without a draft.
  }
}

/** All drafts, or those of everybody but one person. */
export function clearDrafts(exceptUserId = null) {
  try {
    Object.keys(localStorage).filter((key) => key.startsWith(PREFIX) && (exceptUserId === null || !key.startsWith(`${PREFIX}${exceptUserId}.`))).forEach((key) => localStorage.removeItem(key))
  } catch {
    // Storage is blocked: there are no drafts.
  }
}
