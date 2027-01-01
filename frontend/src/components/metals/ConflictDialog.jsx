import { useState } from 'react'
import { BTN, BTN_GHOST, Modal } from '../dashboard/ui.jsx'

/**
 * Somebody else saved in the meantime. Shows both versions of everything that differs; nothing is saved here.
 * rows: differences() of lib/metals.js. labelOf(key), show(value, key): how to write them. onApply(keys taken from the other person).
 */
export default function ConflictDialog({ rows, labelOf, show, onApply, onClose }) {
  const [choices, setChoices] = useState(Object.fromEntries(rows.map((r) => [r.key, r.choice])))
  const open = rows.filter((r) => !choices[r.key]).length
  return (
    <Modal
      title="Somebody else saved this in the meantime" wide onClose={onClose}
      footer={(
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose}>Back to my form</button>
          <button type="button" className={BTN} disabled={open > 0} onClick={() => onApply(rows.filter((r) => choices[r.key] === 'theirs').map((r) => r.key))}>Use these choices</button>
        </>
      )}
    >
      <p className="text-[13px] text-ink/75">{rows.length ? 'Choose what to keep. Your form takes it over, and you still have to save it.' : 'They saved the same as you have here. Your form continues from their version.'}</p>
      <div className="mt-3 max-h-[55vh] space-y-3 overflow-y-auto pr-1">
        {rows.map((r) => (
          <fieldset key={r.key} className="rounded-xl border border-ink/12 p-3">
            <legend className="px-1 text-[13px] font-semibold text-ink">{labelOf(r.key)}{r.choice === null && <span className="font-normal text-[#9a4a06]"> (both of you changed it)</span>}</legend>
            <div className="grid gap-2 sm:grid-cols-2">
              {[['theirs', 'Saved now'], ['mine', 'Yours']].map(([side, label]) => (
                <label key={side} className="flex items-start gap-2 rounded-lg border border-ink/12 px-3 py-2 text-[13px] text-ink has-checked:border-leaf-600 has-checked:bg-mint">
                  <input type="radio" name={`choice-${r.key}`} className="mt-0.5 h-4 w-4 shrink-0 accent-leaf-600" checked={choices[r.key] === side} onChange={() => setChoices((all) => ({ ...all, [r.key]: side }))} />
                  <span className="min-w-0 wrap-anywhere"><strong className="block text-[12px] text-ink/70">{label}</strong>{show(r[side], r.key)}</span>
                </label>
              ))}
            </div>
          </fieldset>
        ))}
      </div>
      {open > 0 && <p role="status" className="mt-3 text-[13px] font-semibold text-[#9a4a06]">{open === 1 ? 'One choice is' : `${open} choices are`} still open.</p>}
    </Modal>
  )
}
