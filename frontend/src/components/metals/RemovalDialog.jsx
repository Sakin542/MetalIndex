import { countsText, metalName, TARGET_USES } from '../../lib/metals.js'
import { ConfirmDialog } from '../access/ui.jsx'

/** Before target metals leave a project that already has work for them. metals: of the error target_metals_in_use. */
export default function RemovalDialog({ metals, onConfirm, onClose }) {
  return (
    <ConfirmDialog title="Take these metals off the list?" confirmLabel="Save without them" consequences={['Nothing is deleted. Samples, results and transfers stay as they are.', 'Nothing has been saved yet.']} onConfirm={onConfirm} onClose={onClose}>
      <ul className="divide-y divide-ink/8 text-[13px] text-ink">{metals.map((m) => <li key={m.id} className="py-2"><strong>{metalName(m)}</strong>: {countsText(m.uses, TARGET_USES)}</li>)}</ul>
    </ConfirmDialog>
  )
}
