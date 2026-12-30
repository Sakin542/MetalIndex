import { useNavigate } from 'react-router-dom'
import { LocateFixed } from 'lucide-react'
import { sitePath, visitPath } from '../../lib/field/app.js'
import { far, useGps, wayTo } from '../../lib/field/gps.js'
import { useVisit } from '../../lib/field/screens.js'
import { Notice } from '../../components/access/ui.jsx'
import FieldMap from '../../components/field/FieldMap.jsx'
import { MAIN, Missing, Row, Rows, Screen, SiteState } from '../../components/field/ui.jsx'

export default function VisitMap() {
  const { visitId, view } = useVisit()
  const navigate = useNavigate()
  const gps = useGps()
  if (!view) return <Missing />
  const here = gps.best && { latitude: gps.best.latitude, longitude: gps.best.longitude, accuracy: gps.best.accuracy }
  const sites = view.sites.map((s) => ({ ...s, way: here && s.latitude !== null ? wayTo(here, s) : null })).sort((a, b) => (a.way?.metres ?? 0) - (b.way?.metres ?? 0))
  return (
    <Screen back={visitPath(visitId)} title="Map" progress="Works without a connection" action={<button type="button" className={MAIN} onClick={gps.phase === 'looking' ? gps.finish : gps.start}><LocateFixed className="h-5 w-5" aria-hidden="true" /> {gps.phase === 'looking' ? 'Stop' : 'Show where I am'}</button>}>
      <Notice>{gps.problem}</Notice>
      <FieldMap sites={view.sites} area={view.project.study_area} here={here} onSite={(s) => navigate(sitePath(visitId, s.ref))} />
      <p className="text-ink">Your position is read for one minute after you press the button. It is not saved and not sent.</p>
      <Rows>{sites.map((s) => <Row key={s.ref} to={sitePath(visitId, s.ref)} title={s.site_name}><SiteState value={s.progress.status} />{s.way && <span className="block">{far(s.way.metres)} to the {s.way.wind}</span>}{s.latitude === null && <span className="block">No coordinates</span>}</Row>)}</Rows>
    </Screen>
  )
}
