import { Link } from 'react-router-dom'
import { FlaskConical, Microscope } from 'lucide-react'
import { instrumentPath, methodPath } from '../../lib/laboratory.js'
import { fmtDay } from '../../lib/research.js'
import { Empty, Table } from '../dashboard/ui.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { amountText, Comparison, InstrumentState, LabLink, NotSet, ScopeMark, Warning } from './parts.jsx'

/** Which laboratory can measure one metal in one sample type: facts in the order of the names, no ranking. */
export function CapabilityList({ rows, withLaboratory = true }) {
  const { p } = useWorkspace()
  if (!rows.length) return <Empty icon={Microscope} title="No laboratory found">No active laboratory has an approved method for this metal in this sample type.</Empty>
  return (
    <ul className="divide-y divide-ink/8">
      {rows.map(({ laboratory, methods }) => (
        <li key={laboratory.id} className="p-4 sm:p-5">
          {withLaboratory && <h3 className="text-[14.5px] font-semibold text-ink"><LabLink laboratory={laboratory} />{laboratory.city && <span className="font-normal text-ink/70">, {laboratory.city}</span>}</h3>}
          <div className="mt-2">
            <Table
              free heads={['Method', 'Quantification limit', 'Compared with limits', 'Instruments', 'Accreditation']}
              rows={methods.map((m) => [m.version_id, [
                <span key="m"><Link to={methodPath(m.id)} className={LINK}>{m.code}</Link>, version {m.number}<span className="block text-[12px] text-ink/70 wrap-anywhere">{m.name}{m.published && ` (${m.published.method_code})`}{m.technique && `, ${m.technique}`}</span></span>,
                m.performances.length ? <ul key="q" className="space-y-1">{m.performances.map((x) => <li key={x.id}>{amountText(x.quantification_limit, x.unit, p) ?? <NotSet />}{x.instrument && <span className="text-[12px] text-ink/70"> on {x.instrument.name}</span>}</li>)}</ul> : <NotSet key="q" />,
                m.performances.length ? <div key="c" className="space-y-1.5">{m.performances.map((x) => <Comparison key={x.id} value={x.comparison} />)}</div> : <NotSet key="c">Nothing to compare</NotSet>,
                m.instruments.length ? <ul key="i" className="space-y-1.5">{m.instruments.map((i) => <li key={i.id} className="flex flex-col items-start gap-1"><Link to={instrumentPath(i.id)} className={LINK}>{i.name}</Link><InstrumentState value={i.state} />{i.late && <Warning>Calibration late since {fmtDay(i.calibration_due, p)}</Warning>}</li>)}</ul> : <NotSet key="i">None named</NotSet>,
                <ScopeMark key="a" value={m.accreditation} />,
              ]])}
            />
          </div>
        </li>
      ))}
    </ul>
  )
}
export const FactsNote = () => <p className="flex items-start gap-2 px-4 pb-4 text-[12.5px] text-ink/70 sm:px-5"><FlaskConical className="mt-px h-4 w-4 shrink-0" aria-hidden="true" /> Entered by the laboratories. MetalIndex shows the facts and does not rank laboratories.</p>
