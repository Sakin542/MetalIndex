import { Database, FlaskConical, FolderKanban, MapPin, SlidersHorizontal, TestTube, Users } from 'lucide-react'
import { timeAgo, useNow } from '../../hooks/useNow.js'

const ICON = { projects: FolderKanban, sites: MapPin, samples: TestTube, measurements: FlaskConical, users: Users, references: SlidersHorizontal, data: Database }

/** Activity entries, newest first, with relative times that keep counting. */
export default function ActivityList({ entries }) {
  const now = useNow()
  return (
    <ul className="divide-y divide-ink/6">
      {entries.map((a) => {
        const Icon = ICON[a.kind] ?? Database
        return (
          <li key={a.id} className="flex items-start gap-3 px-5 py-3">
            <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-mint text-leaf-700">
              <Icon className="h-4 w-4" aria-hidden="true" />
            </span>
            <span className="min-w-0 flex-1">
              <span className="block text-[13px] leading-snug text-ink">{a.text}</span>
              <span className="mt-0.5 block text-[12px] text-ink/60">
                {a.by && `${a.by} · `}
                <time dateTime={a.at} title={new Date(a.at).toLocaleString()}>
                  {timeAgo(a.at, now)}
                </time>
              </span>
            </span>
          </li>
        )
      })}
    </ul>
  )
}
