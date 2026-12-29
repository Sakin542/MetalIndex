// Wall-clock times in a chosen time zone. A sample is taken in one zone and read in another.
const parts = (moment, zone) => Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(moment).map(({ type, value }) => [type, value]))

/** ISO moment -> "2026-05-02T14:05" on a clock in the zone, the value of a datetime-local input. */
export function toZoned(iso, zone) {
  if (!iso) return ''
  const { year, month, day, hour, minute } = parts(new Date(iso), zone || 'UTC')
  return `${year}-${month}-${day}T${hour}:${minute}`
}

/** The other way round. An hour that the clocks skip becomes the one after it. */
export function fromZoned(local, zone) {
  if (!local) return null
  const wanted = Date.parse(`${local.slice(0, 16)}:00Z`)
  let moment = wanted
  // The offset can differ between the first guess and the answer: twice is enough.
  for (let i = 0; i < 2; i += 1) moment += wanted - Date.parse(`${toZoned(new Date(moment).toISOString(), zone)}:00Z`)
  return new Date(moment).toISOString()
}
