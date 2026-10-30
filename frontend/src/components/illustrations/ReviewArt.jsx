/** Workflow spot art for "Review & Approval": a checklist clipboard with an approval seal. */
export default function ReviewArt({ className = "", style }) {
  return (
    <svg viewBox="0 0 150 96" className={className} style={style} role="img" aria-label="Clipboard with checked review items and an approval seal">
      {/* soft wash behind, like the painted steps */}
      <ellipse cx="76" cy="60" rx="66" ry="30" fill="#f1ead2" opacity=".8" />
      <ellipse cx="70" cy="66" rx="50" ry="20" fill="#e6efd7" opacity=".9" />

      {/* leaves */}
      <g fill="#4c9a3f">
        <path d="M22 84c-4-16 4-28 18-32 2 14-6 26-18 32z" />
        <path d="M30 86c2-12 12-20 24-20-2 10-12 18-24 20z" fill="#6fb34f" />
        <path d="M128 84c4-16-4-28-18-32-2 14 6 26 18 32z" />
        <path d="M120 86c-2-12-12-20-24-20 2 10 12 18 24 20z" fill="#6fb34f" />
      </g>

      {/* clipboard */}
      <rect x="48" y="16" width="50" height="66" rx="6" fill="#8a5a2e" />
      <rect x="52" y="22" width="42" height="56" rx="3" fill="#fff" />
      <rect x="62" y="12" width="22" height="10" rx="3" fill="#0f3445" />
      <circle cx="73" cy="14" r="2" fill="#9fe3ff" />
      {[34, 46, 58].map((y, i) => (
        <g key={y}>
          <rect x="57" y={y - 4} width="8" height="8" rx="2" fill="#eaf6e2" stroke="#4a862c" strokeWidth="1.2" />
          <path d={`M58.8 ${y}l2 2 3-4`} stroke="#4a862c" strokeWidth="1.6" fill="none" strokeLinecap="round" strokeLinejoin="round" />
          <rect x="69" y={y - 1.5} width={i === 1 ? 16 : 20} height="3" rx="1.5" fill="#c7dbe9" />
        </g>
      ))}
      <rect x="57" y="67" width="28" height="3" rx="1.5" fill="#c7dbe9" />

      {/* approval seal */}
      <g transform="rotate(-12 104 62)">
        <circle cx="104" cy="62" r="15" fill="#4a862c" />
        <circle cx="104" cy="62" r="12" fill="none" stroke="#fff" strokeWidth="1" strokeDasharray="2 1.6" />
        <path d="M97 62l5 5 9-10" stroke="#fff" strokeWidth="3" fill="none" strokeLinecap="round" strokeLinejoin="round" />
      </g>

      {/* reviewer's pen */}
      <g transform="rotate(35 40 40)">
        <rect x="34" y="22" width="6" height="30" rx="2" fill="#1a68c0" />
        <path d="M34 52h6l-3 6z" fill="#f3c7a1" />
        <rect x="34" y="22" width="6" height="5" rx="1" fill="#0f3445" />
      </g>
    </svg>
  )
}
