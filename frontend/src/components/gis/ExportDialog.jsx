import { useState } from 'react'
import { Download, Loader2, Printer } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { creditsOf, isHidden } from '../../lib/gis.js'
import { GIS_BASES } from '../../lib/mapBases.js'
import { drawPicture, printPicture, savePng } from '../../lib/mapPicture.js'
import { downloadFromApi, Notice } from '../access/ui.jsx'
import { BTN, BTN_GHOST, Field, INPUT, Modal, today } from '../dashboard/ui.jsx'

/** The map as a picture or a page to print, and its sites as a file. The API filters and records the files; a picture is only recorded. */
export default function ExportDialog({ map, name, project, base, layers, zoom, marks, overlays, filters, box, onClose }) {
  const [title, setTitle] = useState(name)
  const [inView, setInView] = useState(true)
  const [busy, setBusy] = useState('')
  const [failure, setFailure] = useState('')
  const background = GIS_BASES[base] ?? GIS_BASES.street
  const withBase = !!background.picture

  const run = (kind, action) => async () => {
    setBusy(kind)
    setFailure('')
    try {
      await action()
    } catch (err) {
      setFailure(err.isAxiosError ? apiError(err).message : 'The picture could not be made. Try the map style "No background".')
    }
    setBusy('')
  }
  const picture = (format, save) => run(format, async () => {
    const shown = layers.filter(({ layer }) => !isHidden(layer, zoom))
    const canvas = drawPicture({ map, title: title.trim() || name, subtitle: '', date: today(), marks, overlays, layers: shown, credits: creditsOf(withBase ? background : {}, shown.map((s) => s.layer)), withBase })
    await api.post('/map/exports', { format, project_id: project || null })
    await save(canvas, title.trim() || name)
  })
  const sites = (format) => run(format, () => downloadFromApi('/sites/export', { ...filters, ...(inView ? { bbox: box } : {}), format }, `sampling-sites.${format}`))
  const Button = ({ kind, icon: Icon, onClick, children, main }) => <button type="button" className={main ? BTN : BTN_GHOST} disabled={!!busy} onClick={onClick}>{busy === kind ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Icon className="h-4 w-4" aria-hidden="true" />} {children}</button>
  return (
    <Modal title="Export the map" onClose={onClose}>
      <div className="space-y-5">
        <Notice>{failure}</Notice>
        <section aria-label="Picture" className="space-y-3">
          <Field label="Title of the picture"><input value={title} maxLength={100} onChange={(e) => setTitle(e.target.value)} className={INPUT} /></Field>
          <p className="text-[12.5px] text-ink/75">What the map shows now, with legend, scale, north arrow, date and all sources.{background.url && !withBase && ' The provider of this background does not allow it in a picture, so it is left out.'}</p>
          <div className="flex flex-wrap gap-2">
            {Button({ kind: 'png', icon: Download, main: true, onClick: picture('png', savePng), children: 'Save as PNG' })}
            {Button({ kind: 'pdf', icon: Printer, onClick: picture('pdf', printPicture), children: 'Print or save as PDF' })}
          </div>
        </section>
        <section aria-label="Sites" className="space-y-3 border-t border-ink/10 pt-4">
          <p className="text-[12.5px] font-semibold text-ink">The sites, with the filters of the map</p>
          <label className="flex cursor-pointer items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={inView} onChange={(e) => setInView(e.target.checked)} /> Only those in the shown part of the map</label>
          <div className="flex flex-wrap gap-2">
            {Button({ kind: 'csv', icon: Download, onClick: sites('csv'), children: 'CSV' })}
            {Button({ kind: 'geojson', icon: Download, onClick: sites('geojson'), children: 'GeoJSON' })}
          </div>
        </section>
      </div>
    </Modal>
  )
}
