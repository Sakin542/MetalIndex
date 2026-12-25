import { useState } from 'react'
import { Quote, Search } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { useApi } from '../../hooks/useApi.js'
import { can } from '../../lib/access.js'
import { fmtNumber } from '../../lib/research.js'
import { BTN, BTN_GHOST, Empty, INPUT, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice } from '../../components/access/ui.jsx'
import { RecordForm } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { CITATIONS } from './modules.jsx'

export default function PapersPage() {
  const { p, user, readOnly } = useWorkspace()
  const [params, setParams] = useSearchParams()
  const query = params.get('query') ?? ''
  const [text, setText] = useState(query)
  const request = useApi(query.length >= 3 ? '/papers' : null, { query })
  const [saving, setSaving] = useState(null)
  const [saved, setSaved] = useState('')
  const mayCite = can(user, 'citations.manage') && !readOnly
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Search} title="Paper search" desc="Finds research papers in OpenAlex, a public catalogue. Only the words you type are sent there." />
      <Notice ok>{saved}</Notice>
      <section className={PANEL} aria-label="Papers">
        <form role="search" onSubmit={(e) => { e.preventDefault(); setSaved(''); setParams({ query: text.trim() }) }} className="flex flex-wrap gap-2 border-b border-ink/8 p-4">
          <input type="search" minLength={3} maxLength={200} required value={text} onChange={(e) => setText(e.target.value)} placeholder="e.g. lead in river sediment Bangladesh" aria-label="Words to search for" className={`${INPUT} min-w-0 flex-1 basis-64`} />
          <button type="submit" className={BTN} disabled={text.trim().length < 3}><Search className="h-4 w-4" aria-hidden="true" /> Search</button>
        </form>
        {query.length < 3 ? <Empty icon={Search} title="Search for a topic">Three letters or more.</Empty> : (
          <Loadable request={request} empty={<Empty icon={Search} title="No papers found">Try fewer or other words.</Empty>}>
            {(papers) => (
              <ol className="divide-y divide-ink/8">
                {papers.map((paper, i) => (
                  <li key={paper.doi ?? i} className="flex flex-wrap items-start gap-x-4 gap-y-2 px-4 py-3.5 sm:px-5">
                    <div className="min-w-0 flex-1 basis-80">
                      <h2 className="text-[14.5px] font-semibold text-ink">{paper.doi ? <a href={`https://doi.org/${encodeURI(paper.doi)}`} target="_blank" rel="noopener noreferrer" className="text-[#0b7a86] hover:underline">{paper.title}</a> : paper.title}</h2>
                      <p className="mt-0.5 text-[13px] text-ink/75">{[paper.authors, paper.journal, paper.year].filter(Boolean).join(' · ')}</p>
                      <p className="text-[12.5px] text-ink/65">Cited {fmtNumber(paper.cited_by, p)} times</p>
                    </div>
                    {mayCite && <button type="button" className={BTN_GHOST} aria-label={`Save as citation: ${paper.title}`} onClick={() => setSaving(paper)}><Quote className="h-4 w-4" aria-hidden="true" /> Save as citation</button>}
                  </li>
                ))}
              </ol>
            )}
          </Loadable>
        )}
      </section>
      {saving && (
        <RecordForm
          config={CITATIONS} preset={{ title: saving.title, authors: saving.authors, publication_year: saving.year, journal: saving.journal, doi: saving.doi }}
          onDone={({ message }) => { setSaving(null); setSaved(message) }} onClose={() => setSaving(null)}
        />
      )}
    </div>
  )
}
