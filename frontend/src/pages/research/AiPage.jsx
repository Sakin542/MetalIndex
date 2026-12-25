import { Link } from 'react-router-dom'
import { AlertTriangle, Bot, Search, TrendingUp } from 'lucide-react'
import { can } from '../../lib/access.js'
import { PageHeader } from '../../components/dashboard/ui.jsx'
import { Section } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'

const WAITING = [
  ['ai.assistant.use', 'Assistant', 'Answers questions about the data of your projects.'], ['ai.summaries.view', 'Summaries', 'Short texts about results, notes and papers.'],
  ['ai.agents.run', 'Agents', 'Work through several steps, e.g. prepare a report.'], ['ai.ocr.use', 'Reading scans', 'Takes values from scanned laboratory sheets.'],
]
const READY = [
  ['ai.predictions.run', 'predictions', TrendingUp, 'Predictions', 'Where the trend of a metal leads.'], ['ai.documents.search', 'papers', Search, 'Paper search', 'Research papers by topic.'], ['anomalies.review', 'anomalies', AlertTriangle, 'Unusual results', 'Results outside the usual range.'],
]

/** Says plainly what does not work yet. */
export default function AiPage() {
  const { user } = useWorkspace()
  const waiting = WAITING.filter(([permission]) => can(user, permission))
  const ready = READY.filter(([permission]) => can(user, permission))
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Bot} title="AI assistant" desc="Not connected yet. No data of your organization is sent to an AI service." />
      <Section title="Waiting for an AI service">
        <p className="px-4 pt-4 text-[13.5px] text-ink/75 sm:px-5">These need a language model of an outside provider. The operator of MetalIndex has to choose one and add its key first.</p>
        <dl className="divide-y divide-ink/8 px-4 pb-2 sm:px-5">
          {waiting.map(([key, name, text]) => <div key={key} className="grid gap-x-6 py-2.5 text-[13.5px] sm:grid-cols-[11rem_1fr]"><dt className="font-semibold text-ink">{name}</dt><dd className="text-ink/75">{text}</dd></div>)}
        </dl>
      </Section>
      {ready.length > 0 && (
        <Section title="Works now, without an AI service">
          <ul className="divide-y divide-ink/8">
            {ready.map(([key, path, Icon, name, text]) => (
              <li key={key}><Link to={`/dashboard/${path}`} className="flex items-center gap-3 px-4 py-3 text-[13.5px] text-ink hover:bg-mint sm:px-5"><Icon className="h-4.5 w-4.5 text-ink/60" aria-hidden="true" /><span><strong className="block">{name}</strong><span className="text-ink/75">{text}</span></span></Link></li>
            ))}
          </ul>
        </Section>
      )}
    </div>
  )
}
