/** Small preview of a QA/QC screen: a control chart with limits and batch status. No real data. */
export default function QaPreview({ className = '' }) {
  const pts = [34, 30, 36, 28, 33, 31, 37, 29, 32]
  return (
    <svg viewBox="0 0 170 62" className={className} role="img" aria-label="QA/QC & Validation preview">
      <rect width="170" height="62" fill="#f4f8fb" />
      <rect x="0.5" y="0.5" width="169" height="61" rx="3" fill="#fff" stroke="#dce8f1" />
      <rect x="0.5" y="0.5" width="169" height="8" rx="3" fill="#0f3445" />
      <circle cx="6" cy="4.5" r="1.4" fill="#f26b3a" />
      <circle cx="10.5" cy="4.5" r="1.4" fill="#f7c23b" />
      <circle cx="15" cy="4.5" r="1.4" fill="#5fb84a" />

      {/* control chart */}
      <rect x="6" y="13" width="104" height="44" rx="2" fill="#f7fbf4" stroke="#e1eedb" />
      <path d="M10 22h96" stroke="#e5462b" strokeWidth="0.8" strokeDasharray="2 2" />
      <path d="M10 32h96" stroke="#4a862c" strokeWidth="0.8" />
      <path d="M10 42h96" stroke="#e5462b" strokeWidth="0.8" strokeDasharray="2 2" />
      <polyline points={pts.map((y, i) => `${14 + i * 11},${y}`).join(' ')} fill="none" stroke="#1a68c0" strokeWidth="1.3" strokeLinejoin="round" />
      {pts.map((y, i) => (
        <circle key={i} cx={14 + i * 11} cy={y} r="1.6" fill="#fff" stroke="#1a68c0" strokeWidth="1" />
      ))}
      <rect x="10" y="48" width="18" height="3" rx="1.5" fill="#c7dbe9" />
      <rect x="32" y="48" width="12" height="3" rx="1.5" fill="#c7dbe9" />

      {/* batch status */}
      {[
        [18, '#5fb84a', '#eaf6e2'],
        [29, '#5fb84a', '#eaf6e2'],
        [40, '#f2a12f', '#fdf1de'],
      ].map(([y, c, bg]) => (
        <g key={y}>
          <rect x="115" y={y - 5} width="49" height="9" rx="2" fill={bg} />
          <circle cx="120" cy={y - 0.5} r="2" fill={c} />
          <rect x="125" y={y - 1.5} width="28" height="2.5" rx="1.2" fill="#0f3445" opacity=".35" />
        </g>
      ))}
      <path d="M118 52l2.5 2.5 4.5-5" stroke="#4a862c" strokeWidth="1.6" fill="none" strokeLinecap="round" strokeLinejoin="round" />
      <rect x="128" y="50" width="30" height="3" rx="1.5" fill="#c7dbe9" />
    </svg>
  )
}
