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
