import { useEffect, useRef } from 'react'
import { Eraser } from 'lucide-react'
import { SIDE } from './ui.jsx'

const [W, H] = [1000, 360]

/** Black on white, whatever the theme is. onChange(PNG as a data address, or null when it is empty) */
export default function SignaturePad({ onChange, button = SIDE }) {
  const canvas = useRef(null)
  const last = useRef(null)
  const length = useRef(0)
  const clear = () => {
    const ctx = canvas.current.getContext('2d')
    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, W, H)
    length.current = 0
    onChange(null)
  }
  useEffect(clear, []) // eslint-disable-line react-hooks/exhaustive-deps
  const at = (e) => { const box = canvas.current.getBoundingClientRect(); return [((e.clientX - box.left) * W) / box.width, ((e.clientY - box.top) * H) / box.height] }
  const down = (e) => { e.preventDefault(); canvas.current.setPointerCapture?.(e.pointerId); last.current = at(e) }
  const move = (e) => {
    if (!last.current) return
    const ctx = canvas.current.getContext('2d')
    Object.assign(ctx, { strokeStyle: '#000000', lineWidth: 6, lineCap: 'round', lineJoin: 'round' })
    for (const point of (e.nativeEvent.getCoalescedEvents?.() ?? []).concat(e)) {
      const to = at(point)
      ctx.beginPath()
      ctx.moveTo(...last.current)
      ctx.lineTo(...to)
      ctx.stroke()
      length.current += Math.hypot(to[0] - last.current[0], to[1] - last.current[1])
      last.current = to
    }
  }
  // A dot by accident is not a signature.
  const up = () => { if (last.current) { last.current = null; if (length.current > 80) onChange(canvas.current.toDataURL('image/png')) } }
  return (
    <div className="space-y-2">
      <canvas ref={canvas} width={W} height={H} role="img" aria-label="Sign here with a finger, a pen or the mouse. To write your name instead, choose Type my name." className="block w-full touch-none rounded-xl border-2 border-ink/20 bg-[#fff]" onPointerDown={down} onPointerMove={move} onPointerUp={up} onPointerCancel={up} />
      <button type="button" className={button} onClick={clear}><Eraser className="h-5 w-5" aria-hidden="true" /> Clear and sign again</button>
    </div>
  )
}
