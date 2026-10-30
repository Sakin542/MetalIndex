/** A single stylised leaf, drawn pointing right from (0,0). Use inside an <svg>. */
export function Leaf({ x = 0, y = 0, size = 1, rotate = 0, color = '#4c9a3f', vein = '#2f7a35', opacity = 1 }) {
  return (
    <g transform={`translate(${x} ${y}) rotate(${rotate}) scale(${size})`} opacity={opacity}>
      <path d="M0 0C14-20 46-22 70 0C46 22 14 20 0 0Z" fill={color} />
      <path d="M2 0C24 -2 46 -1 66 0" stroke={vein} strokeWidth="2" fill="none" strokeLinecap="round" />
      <path d="M20 -1l10-8M36 -1l10-9M28 0l10 8M44 0l10 7" stroke={vein} strokeWidth="1.4" strokeLinecap="round" opacity="0.7" />
    </g>
  )
}

/** Standalone leaf sprig as its own svg, for decorating HTML layouts. */
export function LeafSprig({ className = '', flip = false }) {
  return (
    <svg viewBox="0 0 120 140" className={className} aria-hidden="true" style={flip ? { transform: 'scaleX(-1)' } : undefined}>
      <path d="M60 140C58 100 52 60 40 20" stroke="#3d7f37" strokeWidth="3" fill="none" strokeLinecap="round" />
      <Leaf x={56} y={110} rotate={-30} size={0.75} color="#5aa646" />
      <Leaf x={52} y={84} rotate={-150} size={0.7} color="#4c9a3f" />
      <Leaf x={47} y={58} rotate={-40} size={0.62} color="#6fb34f" />
      <Leaf x={43} y={36} rotate={-140} size={0.55} color="#4c9a3f" />
      <Leaf x={40} y={20} rotate={-85} size={0.5} color="#6fb34f" />
    </svg>
  )
}
