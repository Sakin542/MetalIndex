import { Link } from 'react-router-dom'
import { examplePhotoOf } from '../../lib/examplePhotos.js'
import { SITE_TYPES } from '../../lib/sites.js'

export const CREDITS_PAGE = '/photo-credits'
const LINK = 'font-semibold text-leaf-700 underline underline-offset-2'
const NEW_TAB = <span className="sr-only"> (opens in a new tab)</span>

export function TypePicture({ photo, className }) {
  return <img src={photo.src} alt={photo.alt} width={photo.width} height={photo.height} loading="lazy" decoding="async" className={`w-full object-cover ${className}`} />
}

/** Author, license and source: has to stand next to every example photo. */
export function PhotoCredit({ photo }) {
  return (
    <>
      Photo: {photo.author}, <a href={photo.license_url} target="_blank" rel="noreferrer" className={LINK}>{photo.license}{NEW_TAB}</a>, <a href={photo.source_url} target="_blank" rel="noreferrer" className={LINK}>Source{NEW_TAB}</a>
    </>
  )
}

/** For a site without photos. The label is on the picture, so that nobody takes it for the site. */
export function ExamplePhoto({ type }) {
  const photo = examplePhotoOf(type)
  if (!photo) return null
  return (
    <figure className="w-full max-w-xs">
      <div className="relative overflow-hidden rounded-xl border border-ink/12">
        <TypePicture photo={photo} className="h-44" />
        <p className="absolute inset-x-0 bottom-0 bg-ink/85 px-3 py-1.5 text-[12.5px] font-semibold text-white">Example of {photo.name}, not this site</p>
      </div>
      <figcaption className="mt-1.5 text-[12px] text-ink/75 wrap-anywhere"><PhotoCredit photo={photo} /></figcaption>
    </figure>
  )
}

/** The site type as radio buttons with example photos. */
export function TypeCards({ name, value, error, onChange }) {
  return (
    <fieldset role="radiogroup" aria-labelledby={`${name}-title`} aria-required="true" aria-invalid={!!error} aria-describedby={error ? `${name}-error` : undefined} className="min-w-0 sm:col-span-2">
      <div className="mb-1.5 flex flex-wrap items-baseline justify-between gap-x-4">
        <span id={`${name}-title`} className="text-[12.5px] font-semibold text-ink">Site type<span className="text-red-500"> *</span></span>
        {/* In a new tab: the form is not saved yet. */}
        <span className="text-[12px] text-ink/75">The photos are examples. <Link to={CREDITS_PAGE} target="_blank" className={LINK}>Photo credits{NEW_TAB}</Link></span>
      </div>
      <div className="grid auto-rows-fr grid-cols-2 gap-3 sm:grid-cols-4 2xl:grid-cols-8">
        {SITE_TYPES.map(([type, label]) => {
          const photo = examplePhotoOf(type)
          return (
            <label key={type} className="flex cursor-pointer flex-col overflow-hidden rounded-xl border border-ink/15 bg-white transition hover:border-leaf-500 has-checked:border-leaf-600 has-checked:bg-mint has-checked:ring-2 has-checked:ring-leaf-600 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-ink">
              {photo ? <TypePicture photo={photo} className="h-24" /> : <span className="grid h-24 place-items-center bg-ink/6 text-[12.5px] text-ink/70">No photo</span>}
              <span className="flex flex-1 items-center gap-2 px-2.5 py-2 text-[12.5px] font-semibold leading-tight text-ink">
                <input type="radio" name={name} value={type} checked={value === type} onChange={() => onChange(type)} aria-labelledby={`${name}-${type}`} className="h-4 min-h-0! w-4 shrink-0 accent-leaf-600 outline-none" />
                <span id={`${name}-${type}`}>{label}</span>
              </span>
            </label>
          )
        })}
      </div>
      {error && <p id={`${name}-error`} className="mt-1 text-[11.5px] text-red-600">{error}</p>}
    </fieldset>
  )
}
