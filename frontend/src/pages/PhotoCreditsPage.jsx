import { BOX } from '../components/box.js'
import { PhotoCredit, TypePicture } from '../components/site/ExamplePhoto.jsx'
import { CREDITS } from '../lib/examplePhotos.js'

/** Every example photo of a site type, with what its license asks for. */
export default function PhotoCreditsPage() {
  return (
    <section aria-labelledby="credits-title" className="mx-auto max-w-6xl px-4 pb-20 pt-8 sm:px-6 sm:pb-28 sm:pt-10">
      <h1 id="credits-title" className="font-display text-[22px] font-semibold text-ink">Photo credits</h1>
      <p className="mt-2 max-w-3xl text-[13.5px] leading-relaxed text-ink/80">These photos show examples of site types, not registered sampling sites. They were resized and their metadata was removed.</p>
      <p className="mt-1 max-w-3xl text-[13.5px] leading-relaxed text-ink/80">The photos keep their own Creative Commons licenses. The MIT License of MetalIndex does not apply to them.</p>
      <ul className="mt-6 grid auto-rows-fr gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {CREDITS.map((photo) => (
          <li key={photo.file} className={`flex flex-col overflow-hidden ${BOX}`}>
            <TypePicture photo={photo} className="h-44" />
            <div className="flex flex-1 flex-col gap-1 p-4 text-[13px] text-ink/80 wrap-anywhere">
              <p className="text-[12px] font-semibold text-leaf-700">{photo.group}, {photo.label}</p>
              <h2 className="text-[14px] font-semibold leading-snug text-ink">{photo.title}</h2>
              <p>{[photo.place, photo.date_taken].filter(Boolean).join(', ')}</p>
              <p className="mt-auto border-t border-ink/10 pt-2"><PhotoCredit photo={photo} />. {photo.changes}.</p>
            </div>
          </li>
        ))}
      </ul>
    </section>
  )
}
