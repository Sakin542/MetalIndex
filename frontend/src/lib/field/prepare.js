// "Prepare for offline": the visit with everything it needs, after a look at the free space.
import { apiError } from '../api.js'
import { askPersistent, freeSpace, sync } from './app.js'

const NEEDED = 50 * 1048576 // the visit is small; its photos are not

/** Returns { warning } or throws an Error with a message for the person. */
export async function prepareVisit(visitId) {
  const free = await freeSpace()
  if (free !== null && free < 5 * 1048576) throw new Error('This phone has almost no free space for the app. Free some space first.')
  await askPersistent()
  try {
    await sync.refresh(visitId, { gone: null })
  } catch (error) {
    throw error.isAxiosError ? new Error(apiError(error).message) : error
  }
  return { warning: free !== null && free < NEEDED ? 'Little space is left on this phone. There may not be enough for photos.' : '' }
}
