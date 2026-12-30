// IndexedDB of Field Mode. It never holds a password or a token: the session stays in its HttpOnly cookie.
import { openDB } from 'idb'

export const NAME = 'metalindex-field'

/** An update of the app adds stores or indexes here. It never removes what is waiting. */
export const openField = (name = NAME) => openDB(name, 1, {
  upgrade(db) {
    db.createObjectStore('meta') // device, person, prefs, last
    db.createObjectStore('packages', { keyPath: ['userId', 'visitId'] })
    db.createObjectStore('records', { keyPath: 'uuid' })
    db.createObjectStore('files', { keyPath: 'uuid' }) // photos: { uuid, type, bytes, thumb }
  },
  // Another tab opens a newer version: let it.
  blocking: (_current, _blocked, event) => event.target.close(),
})
