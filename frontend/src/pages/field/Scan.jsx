import { useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { useScanSound } from '../../hooks/useScanner.js'
import { sampleTitle, samplePath, store, useField } from '../../lib/field/app.js'
import { nameOf } from '../../lib/samples.js'
import { showCode } from '../../lib/tracking.js'
import { Notice } from '../../components/access/ui.jsx'
import Scanner from '../../components/tracking/Scanner.jsx'
import { findCode, isKnownFree, linkCode } from '../../components/field/Labels.jsx'
import { Block, Row, Rows, Screen, SIDE } from '../../components/field/ui.jsx'

/** A label: opens its sample, or links a new pre-printed one. */
export default function Scan() {
  useField()
  const { online, signedIn } = useOutletContext()
  const sound = useScanSound()
  const navigate = useNavigate()
  const [code, setCode] = useState(null)
  const [problem, setProblem] = useState('')
  const take = (scanned) => {
    const found = findCode(scanned)
    sound.play('ok')
    if (found) navigate(samplePath(found.visitId, found.sample.ref, '?step=labels'))
    else { setCode(scanned); setProblem('') }
  }
  const views = store.packages().map((p) => ({ visitId: p.visitId, view: store.view(p.visitId), gone: p.gone })).filter(({ view, gone }) => !gone && view.visit.can_collect && !view.visit.locked_at)
  const free = views.flatMap(({ visitId, view }) => view.samples.filter((s) => !['planned', 'cancelled'].includes(s.status)).flatMap((sample) => sample.containers.filter((c) => !c.code).map((container) => ({ visitId, view, sample, container }))))
  const link = async ({ visitId, view, sample, container }) => {
    const wrong = await linkCode(visitId, view, container, code).catch(() => 'The code could not be saved on this phone.')
    if (wrong) setProblem(wrong)
    else navigate(samplePath(visitId, sample.ref, '?step=labels'))
  }
  return (
    <Screen title="Scan a label" progress="Works without a connection">
      <Scanner onCode={take} sound={sound} action="Find" />
      <Link className={SIDE} to="/field/transfer">Prepare a transfer</Link>
      {code && (
        <Block title={showCode(code)}>
          <p role="status" className="text-ink">{views.some(({ view }) => isKnownFree(view, code)) ? 'This is a free pre-printed label. Choose its container.' : 'This phone does not know the label. It may be new, or belong to another visit. The server checks it when it is sent.'}</p>
          <Notice>{problem}</Notice>
          {free.length > 0 ? <Rows>{free.map((f) => <Row key={f.container.ref} onClick={() => link(f)} title={`${sampleTitle(f.sample)}, container ${f.container.number}`}><span className="block">{[f.container.type && nameOf(f.container.type), f.sample.sampling_site?.site_name].filter(Boolean).join(', ')}</span></Row>)}</Rows> : <p className="text-ink">No container on this phone is without a code. Add the sample and its container first.</p>}
          {online && signedIn && <Link className={SIDE} to={`/dashboard/scan/${code}`}>Look it up on the server</Link>}
        </Block>
      )}
    </Screen>
  )
}
