// The shown map as a picture with title, legend, scale, north arrow, date and all credits, drawn in the browser.
import { markOf, nameOfStatus, nameOfType, OVERLAY_STYLE } from './gis.js'

const INK = '#0f3445'
const FONT = 'Lexend, Arial, sans-serif'
const SCALE = 2 // sharp on paper
const EDGE = 16

/** A round length for the scale bar: [metres, pixels] */
export function scaleBar(metresPerPixel, room = 140) {
  const most = metresPerPixel * room
  const step = 10 ** Math.floor(Math.log10(most))
  const metres = [5, 2, 1].map((n) => n * step).find((n) => n <= most)
  return [metres, metres / metresPerPixel]
}

function drawMark(ctx, { type, status }, x, y, size) {
  const m = markOf(type, status)
  ctx.save()
  ctx.translate(x - size / 2, y - size / 2)
  ctx.scale(size / 30, size / 30)
  const path = new Path2D(m.path)
  ctx.fillStyle = m.fill
  ctx.strokeStyle = m.stroke
  ctx.lineWidth = m.width
  ctx.setLineDash(m.dash ?? [])
  ctx.fill(path)
  ctx.stroke(path)
  ctx.fillStyle = m.ink
  ctx.font = `700 13px ${FONT}`
  ctx.textAlign = 'center'
  ctx.fillText(m.letter, 15, m.low ? 23 : 19.5)
  ctx.restore()
}

function drawCross(ctx, x, y) {
  for (const [color, width] of [['#ffffff', 5], ['#6a3fb0', 2.5]]) {
    ctx.strokeStyle = color
    ctx.lineWidth = width
    ctx.beginPath()
    ctx.moveTo(x - 5, y - 5); ctx.lineTo(x + 5, y + 5); ctx.moveTo(x + 5, y - 5); ctx.lineTo(x - 5, y + 5)
    ctx.stroke()
  }
}

/** Background, layers and drawings, in the order in which they lie on the page. */
function drawPanes(ctx, map, withBase) {
  const frame = map.getContainer().getBoundingClientRect()
  const panes = Object.entries(map.getPanes()).filter(([name]) => !['mapPane', 'markerPane', 'shadowPane', 'tooltipPane', 'popupPane'].includes(name))
    .map(([name, pane]) => [name, pane, Number(getComputedStyle(pane).zIndex) || 0]).sort((a, b) => a[2] - b[2])
  for (const [name, pane] of panes) {
    if (name === 'tilePane' && !withBase) continue
    ctx.globalAlpha = pane.style.opacity === '' ? 1 : Number(pane.style.opacity)
    for (const node of pane.querySelectorAll('img.leaflet-tile, canvas')) {
      const box = node.getBoundingClientRect()
      if ((node.tagName === 'IMG' && !(node.complete && node.naturalWidth)) || !box.width) continue
      ctx.drawImage(node, box.left - frame.left, box.top - frame.top, box.width, box.height)
    }
  }
  ctx.globalAlpha = 1
}

/** Splits text into lines that fit. */
export function wrap(measure, text, width) {
  const lines = ['']
  for (const word of text.split(' ')) {
    const longer = lines.at(-1) ? `${lines.at(-1)} ${word}` : word
    if (lines.at(-1) && measure(longer) > width) lines.push(word)
    else lines[lines.length - 1] = longer
  }
  return lines
}

/** Rows of the legend: { type, status } a site, { color, line } a shape, { cross } a suggested point; all with a label. */
export function legendRows({ marks, overlays, layers }) {
  const kinds = new Map()
  for (const site of [...(marks?.sites ?? []), ...(marks?.clusters ?? []).flatMap((c) => c.sites ?? [])]) kinds.set(`${site.site_type} ${site.site_status}`, { type: site.site_type, status: site.site_status, label: `${nameOfType(site.site_type)}, ${nameOfStatus(site.site_status).toLowerCase()}` })
  return [
    ...kinds.values(),
    ...(marks?.clusters.some((c) => !c.sites) ? [{ count: true, label: 'Several sites and their number' }] : []),
    ...(overlays?.study_areas?.length ? [{ color: OVERLAY_STYLE.study_areas.color, line: true, label: 'Study area' }] : []),
    ...(overlays?.points?.length ? [{ cross: true, label: 'Suggested point of a plan' }] : []),
    ...(overlays?.strata?.length ? [{ color: OVERLAY_STYLE.strata.color, line: true, label: 'Stratum of a plan' }] : []),
    ...(overlays?.exclusions?.length ? [{ color: OVERLAY_STYLE.exclusions.color, line: true, label: 'Exclusion zone of a plan' }] : []),
    ...layers.flatMap(({ layer }) => {
      const line = layer.geometry_type === 'line' || layer.category === 'boundaries'
      const classes = layer.style?.classes ?? []
      return classes.length ? classes.map((c) => ({ color: c.color, line, label: c.label.toLowerCase() === layer.name.toLowerCase() ? c.label : `${layer.name}: ${c.label}` })) : [{ color: layer.style?.color, line, label: layer.name }]
    }),
  ]
}

/** A mark of a legend row of a spatial analysis (lib/spatial.js): { dot, hollow, ring, hatch }. */
function drawSwatch(ctx, row, x, y) {
  ctx.strokeStyle = INK
  ctx.lineWidth = 1
  ctx.setLineDash([])
  if (row.hatch) {
    ctx.strokeRect(x, y - 6, 18, 12)
    ctx.beginPath()
    for (const left of [0, 6, 12]) { ctx.moveTo(x + left, y + 6); ctx.lineTo(x + left + 6, y - 6) }
    ctx.stroke()
    return
  }
  ctx.beginPath()
  ctx.arc(x + 9, y, row.hollow ? 5 : 6.5, 0, 7)
  if (row.hollow) { ctx.strokeStyle = '#b9530f'; ctx.lineWidth = 3 }
  if (row.ring) ctx.lineWidth = 2
  if (row.dot) { ctx.fillStyle = row.color; ctx.fill() }
  ctx.stroke()
}

/** Draws everything below the map; without ctx it only says how high that is. */
function footer(ctx, measure, width, top, rows, credits, date, lines) {
  // As wide as the longest text needs (measured at 11px, drawn at 12px).
  const widest = Math.max(250, ...rows.map((row) => 40 + 1.18 * (measure(row.title ?? row.label) || 0)))
  const columns = Math.max(1, Math.floor((width - 2 * EDGE) / widest))
  const cell = (width - 2 * EDGE) / columns
  const down = Math.ceil(rows.length / columns)
  rows.forEach((row, i) => {
    if (!ctx) return
    const [x, y] = [EDGE + Math.floor(i / down) * cell, top + 16 + (i % down) * 20]
    if (row.type) drawMark(ctx, row, x + 9, y, 17)
    else if (row.dot || row.hollow || row.ring || row.hatch) drawSwatch(ctx, row, x, y)
    else if (row.cross) drawCross(ctx, x + 9, y)
    else if (!row.title) {
      ctx.fillStyle = row.count ? INK : row.color
      if (row.count) { ctx.beginPath(); ctx.arc(x + 9, y, 8, 0, 7); ctx.fill() } else ctx.fillRect(x, y - (row.line ? 1.5 : 6), 18, row.line ? 3 : 12)
    }
    ctx.fillStyle = INK
    ctx.font = `${row.title ? '600 ' : ''}12px ${FONT}`
    let label = row.title ?? row.label
    while (ctx.measureText(label).width > cell - (row.title ? 9 : 34) && label.length > 4) label = `${label.slice(0, -2).trimEnd()}…`
    ctx.fillText(label, row.title ? x : x + 25, y + 4)
  })
  let y = top + 16 + down * 20 + 6
  for (const text of [...lines, `Coordinates: WGS 84. Made on ${date} with MetalIndex.`, `Sources: ${credits.join('; ')}`]) {
    for (const part of wrap(measure, text, width - 2 * EDGE)) {
      if (ctx) { ctx.fillStyle = '#46596a'; ctx.font = `11px ${FONT}`; ctx.fillText(part, EDGE, y) }
      y += 15
    }
  }
  return y - top
}

/**
 * legend: rows instead of those of the layers; lines: text under the legend; labels: [{ lat, lng, text }] on the map.
 * @returns {HTMLCanvasElement}
 */
export function drawPicture({ map, title, subtitle, date, marks, overlays, layers, credits, withBase, legend, lines = [], labels = [] }) {
  const { x: width, y: height } = map.getSize()
  const canvas = document.createElement('canvas')
  const ctx = canvas.getContext('2d')
  const measure = (text) => { ctx.font = `11px ${FONT}`; return ctx.measureText(text).width }
  const rows = legend ?? legendRows({ marks, overlays, layers })
  const head = subtitle ? 62 : 44
  canvas.width = width * SCALE
  canvas.height = (head + height + footer(null, measure, width, 0, rows, credits, date, lines) + 8) * SCALE
  ctx.scale(SCALE, SCALE)
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, width, canvas.height)
  ctx.fillStyle = INK
  ctx.font = `600 20px ${FONT}`
  ctx.fillText(title, EDGE, 29, width - 2 * EDGE)
  ctx.font = `13px ${FONT}`
  if (subtitle) ctx.fillText(subtitle, EDGE, 50, width - 2 * EDGE)

  ctx.save()
  ctx.translate(0, head)
  ctx.beginPath()
  ctx.rect(0, 0, width, height)
  ctx.clip()
  ctx.fillStyle = '#eef3f1'
  ctx.fillRect(0, 0, width, height)
  drawPanes(ctx, map, withBase)
  const at = ({ latitude, longitude }) => map.latLngToContainerPoint([latitude, longitude])
  for (const point of overlays?.points ?? []) { const p = at(point); drawCross(ctx, p.x, p.y) }
  for (const cluster of marks?.clusters ?? []) {
    const p = at(cluster)
    ctx.fillStyle = INK
    ctx.strokeStyle = '#ffffff'
    ctx.lineWidth = 3
    ctx.setLineDash([])
    ctx.beginPath()
    ctx.arc(p.x, p.y, cluster.count < 100 ? 17 : 23, 0, 7)
    ctx.fill()
    ctx.stroke()
    ctx.fillStyle = '#ffffff'
    ctx.font = `600 12.5px ${FONT}`
    ctx.textAlign = 'center'
    ctx.fillText(String(cluster.count), p.x, p.y + 4)
    ctx.textAlign = 'left'
  }
  for (const site of marks?.sites ?? []) { const p = at(site); drawMark(ctx, { type: site.site_type, status: site.site_status }, p.x, p.y, 26) }

  ctx.font = `600 11px ${FONT}`
  ctx.textAlign = 'center'
  ctx.lineWidth = 3
  for (const { lat, lng, text } of labels) {
    const p = map.latLngToContainerPoint([lat, lng])
    ctx.strokeStyle = '#ffffff'
    ctx.strokeText(text, p.x, p.y + 4)
    ctx.fillStyle = INK
    ctx.fillText(text, p.x, p.y + 4)
  }
  ctx.textAlign = 'left'

  // Scale at the middle of the map, where it is measured.
  const middle = map.containerPointToLatLng([width / 2, height / 2])
  const [metres, pixels] = scaleBar(map.distance(middle, map.containerPointToLatLng([width / 2 + 100, height / 2])) / 100)
  ctx.fillStyle = 'rgba(255,255,255,0.9)'
  ctx.fillRect(EDGE - 8, height - 42, pixels + 16, 32)
  ctx.fillStyle = INK
  ctx.font = `600 11px ${FONT}`
  ctx.fillText(metres < 1000 ? `${metres} m` : `${metres / 1000} km`, EDGE, height - 28)
  ctx.fillRect(EDGE, height - 21, pixels, 3)
  ctx.fillRect(EDGE, height - 26, 1.5, 8)
  ctx.fillRect(EDGE + pixels - 1.5, height - 26, 1.5, 8)
  // North is up on this map.
  ctx.fillStyle = 'rgba(255,255,255,0.9)'
  ctx.fillRect(width - 48, 10, 38, 50)
  ctx.fillStyle = INK
  ctx.beginPath()
  ctx.moveTo(width - 29, 14); ctx.lineTo(width - 20, 38); ctx.lineTo(width - 29, 32); ctx.lineTo(width - 38, 38)
  ctx.fill()
  ctx.font = `700 13px ${FONT}`
  ctx.textAlign = 'center'
  ctx.fillText('N', width - 29, 54)
  ctx.restore()

  footer(ctx, measure, width, head + height, rows, credits, date, lines)
  return canvas
}

const fileName = (title) => title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'map'

export async function savePng(canvas, title) {
  const blob = await new Promise((resolve) => { canvas.toBlob(resolve, 'image/png') })
  if (!blob) throw new Error('The picture could not be made.')
  const href = URL.createObjectURL(blob)
  Object.assign(document.createElement('a'), { href, download: `${fileName(title)}.png` }).click()
  setTimeout(() => URL.revokeObjectURL(href), 1000)
}

/** Opens the print window of the browser, where the page can be saved as PDF. */
export async function printPicture(canvas, title) {
  const frame = document.createElement('iframe')
  frame.style.cssText = 'position:fixed;width:0;height:0;border:0'
  document.body.append(frame)
  const page = frame.contentDocument
  const style = page.createElement('style')
  style.textContent = `@page{size:A4 ${canvas.width > canvas.height ? 'landscape' : 'portrait'};margin:10mm}body{margin:0}img{display:block;max-width:100%;max-height:${canvas.width > canvas.height ? '188mm' : '275mm'};margin:auto}`
  page.head.append(style)
  const image = page.createElement('img')
  image.src = canvas.toDataURL('image/png')
  image.alt = title
  page.body.append(image)
  await image.decode()
  const before = document.title
  document.title = fileName(title) // the name of the PDF
  frame.contentWindow.addEventListener('afterprint', () => { document.title = before; frame.remove() })
  frame.contentWindow.focus()
  frame.contentWindow.print()
}
