import { fmtTime } from '../../lib/research.js'
import { Timeline } from '../access/ui.jsx'
import { Changes } from '../access/logs.jsx'
import { useWorkspace } from '../research/context.js'

/** What happened in a project: who, what and when. changes: with the old and new values. */
export default function ActivityLines({ entries, changes = false }) {
  const { p } = useWorkspace()
  return (
    <Timeline
      entries={entries}
      render={(e) => (
        <>
          {e.reason && <span className="block text-ink/75 wrap-anywhere">Reason: {e.reason}</span>}
          <span className="block text-[12px] text-ink/65">{e.user ?? 'System'} · {fmtTime(e.created_at, p)}</span>
          {changes && <Changes entry={e} />}
        </>
      )}
    />
  )
}
