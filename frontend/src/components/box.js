// Shared box theme, matching the capability cards: soft cream surface, hairline border, gentle shadow.
export const BOX = 'rounded-xl border border-ink/10 bg-[#fdfef5] shadow-[0_6px_20px_-14px_rgba(15,52,69,0.35)] transition duration-300'

// Hover for boxes: green border and deeper shadow; small boxes also lift.
export const BOX_HOVER = 'hover:border-leaf-500/40 hover:shadow-[0_20px_40px_-18px_rgba(15,52,69,0.4)]'
export const BOX_LIFT = `${BOX_HOVER} hover:-translate-y-1.5`
