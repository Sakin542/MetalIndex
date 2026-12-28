import { useState } from 'react'
import { Download, Loader2, Printer } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { creditsOf, OVERLAY_STYLE } from '../../lib/gis.js'
import { GIS_BASES } from '../../lib/mapBases.js'
import { drawPicture, printPicture, savePng } from '../../lib/mapPicture.js'
import { fmtTime } from '../../lib/research.js'
import { methodName, periodOf, scaleOf, STATES } from '../../lib/spatial.js'
import { downloadFromApi, Notice } from '../access/ui.jsx'
import { BTN, BTN_GHOST, Modal } from '../dashboard/ui.jsx'
import { useWorkspace } from '../research/context.js'
import { notesOf } from './frame.jsx'

/** Everything under the picture that a reader needs to judge it. */
export function pictureLines(analysis, version, p) {
  const { kind } = analysis
  const { data } = version
  return [
    `${data.environment}, ${periodOf(data, p)}. ${version.sites_count} sites, ${version.results_count} results. Method: ${methodName(kind, version)}.`,
    `${analysis.mode === 'snapshot' ? 'Snapshot' : 'Live analysis'}, version ${version.number}, calculated ${fmtTime(version.created_at, p)}.`,
    ...(kind === 'heatmap' ? ['For exploration only: many samples in one place look like high values.'] : []),
    ...(kind === 'zones' ? ['Zones are estimated from the measured sites. This is a research result, not an official declaration.'] : []),
    ...notesOf(version),
  ]
}

/** drawn: { drawing, base, area, day } of ResultMap. The API records every export and keeps its version. */
export default function ExportDialog({ analysis, version, map, drawn, onClose }) {
  const { p } = useWorkspace()
  const [busy, setBusy] = useState('')
  const [failure, setFailure] = useState('')
  const { kind } = analysis
  const path = `/spatial-analyses/${analysis.id}/export`
  const run = (key, action) => async () => {
    setBusy(key)
    setFailure('')
    try {
      await action()
    } catch (err) {
      setFailure(err.isAxiosError ? apiError(err).message : 'The picture could not be made. Try the background "No background".')
    }
    setBusy('')
  }
  const picture = (format, save) => run(format, async () => {
    const { drawing, base, area, day } = drawn
    const background = GIS_BASES[base]
    const withBase = !!background.picture
    const layers = Object.values(version.data.layers).map((l) => ({ attribution: l.attribution ?? l.source }))
    const canvas = drawPicture({
      map, title: `${analysis.is_preliminary || version.is_preliminary ? 'PRELIMINARY: ' : ''}${analysis.name}`, subtitle: `${version.data.subject.name}${version.data.unit ? `, ${scaleOf(version.data, p).unit}` : ''}${day ? `, samples of ${day}` : ''}`, date: fmtTime(new Date().toISOString(), p),
      marks: null, overlays: area, layers: [], credits: [...creditsOf(withBase ? background : {}, layers), 'measured sites of the project'], withBase, legend: [...drawing.legend, ...(area ? [{ color: OVERLAY_STYLE.study_areas.color, line: true, label: 'Study area' }] : [])], lines: pictureLines(analysis, version, p), labels: drawing.labels,
    })
    await api.post(path, { format, version: version.number })
    await save(canvas, analysis.name)
  })
  const file = (format, ending) => run(format, () => downloadFromApi(path, { format, version: version.number }, `${kind}.${ending}`))
  const button = (key, Icon, onClick, label, main) => <button key={key} type="button" className={main ? BTN : BTN_GHOST} disabled={!!busy} onClick={onClick}>{busy === key ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Icon className="h-4 w-4" aria-hidden="true" />} {label}</button>
  return (
    <Modal title={`Export version ${version.number}`} onClose={onClose}>
      <div className="space-y-5">
        <Notice>{failure}</Notice>
        <section aria-label="Map" className="space-y-3">
          <p className="text-[13px] text-ink">The map as it is shown now, with legend, scale, north arrow, method, date, sources and warnings. {analysis.state !== 'snapshot' && STATES[analysis.state] && analysis.state !== 'live' && `The state of this analysis is now: ${STATES[analysis.state][0]}.`}</p>
          <div className="flex flex-wrap gap-2">{button('png', Download, picture('png', savePng), 'Save as PNG', true)}{button('pdf', Printer, picture('pdf', printPicture), 'Print or save as PDF')}</div>
        </section>
        <section aria-label="Data" className="space-y-3 border-t border-ink/10 pt-4">
          <p className="text-[13px] text-ink">The numbers of this version. An exported version is never deleted.</p>
          <div className="flex flex-wrap gap-2">
            {button('csv', Download, file('csv', 'csv'), 'Sites as CSV')}
            {(version.result.rings || version.result.zones) && button('areas', Download, file('areas', 'csv'), `${version.result.zones ? 'Zones' : 'Rings'} as CSV`)}
            {button('geojson', Download, file('geojson', 'geojson'), 'GeoJSON')}
            {version.result.grid && button('geotiff', Download, file('geotiff', 'tif'), 'GeoTIFF')}
            {button('text', Download, file('text', 'txt'), 'Method text for a paper')}
          </div>
        </section>
      </div>
    </Modal>
  )
}
