import { Badge } from '../dashboard/ui.jsx'

const RESULT = { ready: ['Can be imported', 'blue'], exists: ['Already imported', 'green'], imported: ['Imported', 'green'], invalid: ['Cannot be imported', 'red'] }
export const ResultBadge = ({ result }) => <Badge tone={RESULT[result][1]}>{RESULT[result][0]}</Badge>

/** What the API found in one row of an import. */
export function RowNotes({ row }) {
  return (
    <>
      {row.latitude !== null && <span className="block text-ink/70">{row.latitude.toFixed(7)}, {row.longitude.toFixed(7)}</span>}
      {row.site && <span className="block text-ink/70">{row.result === 'exists' ? 'Is already' : 'Now'} {row.site.site_code}</span>}
      {row.errors.map((text) => <span key={text} className="block text-red-700">{text}</span>)}
      {row.warnings.map((text) => <span key={text} className="block text-amber-900">Check: {text}</span>)}
    </>
  )
}
