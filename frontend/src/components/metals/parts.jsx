import { Link } from 'react-router-dom'
import { Archive, BadgeCheck, Building2, CircleHelp, ExternalLink, GitBranch, PencilLine, ShieldCheck } from 'lucide-react'
import { metalPath, metalName, valuesOf } from '../../lib/metals.js'
import { fmtDay } from '../../lib/research.js'
import { Mark } from '../custody/parts.jsx'
import { LINK } from '../research/RecordPage.jsx'

/** The metal as in the periodic table. A form has a dashed border: it is not an element of its own. */
export function MetalTile({ metal, large = false }) {
  const look = metal.type === 'metalloid' ? 'border-[#6a3fb0]/45 bg-[#f6f1fd]' : 'border-leaf-600/40 bg-mint'
  return (
    <span aria-hidden="true" className={`relative grid shrink-0 place-items-center rounded-md border text-ink ${look} ${metal.is_form ? 'border-dashed' : ''} ${large ? 'h-24 w-22' : 'h-12 w-12'}`}>
      {metal.atomic_number && <span className={`absolute left-1.5 top-0.5 tabular-nums text-ink/70 ${large ? 'text-[13px]' : 'text-[9.5px]'}`}>{metal.atomic_number}</span>}
      <span className={`font-display font-semibold leading-none ${large ? (metal.symbol.length > 4 ? 'text-[20px]' : 'text-[34px]') : metal.symbol.length > 3 ? 'text-[12px]' : 'mt-1 text-[18px]'}`}>{metal.symbol}</span>
      {large && metal.atomic_mass && <span className="absolute bottom-1 text-[12px] tabular-nums text-ink/70">{Number(metal.atomic_mass)}</span>}
    </span>
  )
}

/** What kind of metal it is, in words with an icon. */
export function MetalMarks({ metal }) {
  const verified = metal.verified && !metal.is_standard
  return (
    <span className="flex flex-wrap items-center gap-1.5">
      {metal.is_standard ? <Mark icon={ShieldCheck} tone="green">Standard</Mark> : <Mark icon={Building2} tone="blue">Custom</Mark>}
      {!metal.is_standard && (verified ? <Mark icon={BadgeCheck} tone="green">Verified by organization</Mark> : <Mark icon={CircleHelp} tone="orange">Not verified</Mark>)}
      {metal.is_form && <Mark icon={GitBranch}>Form{metal.parent ? ` of ${metal.parent.name.toLowerCase()}` : ''}</Mark>}
      {metal.state === 'draft' && <Mark icon={PencilLine} tone="yellow">Draft</Mark>}
      {metal.state === 'archived' && <Mark icon={Archive}>Archived</Mark>}
    </span>
  )
}

export const Bangla = ({ children, className = '' }) => children && <span lang="bn" className={className}>{children}</span>
export const MetalLink = ({ metal }) => <Link to={metalPath(metal.id)} className={LINK}>{metalName(metal)}</Link>
export const NotSet = () => <span className="text-ink/65">Not set</span>

/** Where a value is from and when it was checked. Without a source it is not verified, whoever wrote it. */
export function Source({ value, p, short = false }) {
  if (!value.source_name) return <span className="inline-flex items-center gap-1 text-[12px] font-semibold text-[#9a4a06]"><CircleHelp className="h-3.5 w-3.5 shrink-0" aria-hidden="true" /> Not verified: no source</span>
  const name = `${value.source_name}${value.source_version && !value.source_name.includes(value.source_version) ? `, ${value.source_version}` : ''}`
  return (
    <span className="block text-[12px] leading-snug text-ink/70 wrap-anywhere">
      {value.source_url ? <a href={value.source_url} target="_blank" rel="noreferrer" className="font-semibold text-[#0b7a86] hover:underline">{name} <ExternalLink className="inline h-3 w-3" aria-hidden="true" /><span className="sr-only"> (opens in a new tab)</span></a> : name}
      {value.checked_on && <>{' '}<span className="whitespace-nowrap">Checked {fmtDay(value.checked_on, p)}</span>{!short && value.checked_by && ` by ${value.checked_by}`}</>}
    </span>
  )
}

/** One kind of value with its source, or "Not set". An IARC group is always shown with the exact form that it is about. */
export function Values({ metal, field, unit, p, short = false }) {
  const values = valuesOf(metal, field)
  if (!values.length) return <NotSet />
  return (
    <span className="block space-y-2">
      {values.map((v) => (
        <span key={v.subject} className="block">
          <span className="block text-ink">{v.subject && <strong className="font-semibold">{v.subject}: </strong>}{v.text}{unit && ` ${unit}`}</span>
          {!short && v.note && <span className="block text-[12.5px] text-ink/75">{v.note}</span>}
          <Source value={v} p={p} short={short} />
        </span>
      ))}
    </span>
  )
}
/** Shown with every role: "essential" is easily read as "harmless". */
export const ESSENTIAL_NOTE = 'An essential metal is needed in small amounts. It can still be harmful at high levels.'
