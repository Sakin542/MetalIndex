import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowRight } from 'lucide-react'
import Reveal from '../Reveal.jsx'
import field from '../../assets/mockup/w-field.png'
import lab from '../../assets/mockup/w-lab.png'
import data from '../../assets/mockup/w-data.png'
import analysis from '../../assets/mockup/w-analysis.png'
import reports from '../../assets/mockup/w-reports.png'
import ReviewArt from '../illustrations/ReviewArt.jsx'
import { BOX, BOX_HOVER, BOX_LIFT } from '../box.js'

const STEPS = [
  { title: 'Field Sampling', text: 'Collect samples with GPS & metadata.', img: field, alt: 'Field technician collecting a water sample from a stream' },
  { title: 'Lab Analysis', text: 'Test for heavy metals and get results.', img: lab, alt: 'Scientist pipetting samples next to a microscope' },
  { title: 'Data Processing', text: 'Validate, clean and manage data.', img: data, alt: 'Database and monitor showing data charts' },
  { title: 'Advanced Analysis', text: 'Indices, statistics, GIS & AI/ML.', img: analysis, alt: 'Laptop showing a pollution heatmap' },
  { title: 'Review & Approval', text: 'Comment, revise and approve results.', Art: ReviewArt },
  { title: 'Reports & Insights', text: 'Visualize, interpret and share.', img: reports, alt: 'Stack of reports with charts' },
]

export default function Workflow() {
  const [active, setActive] = useState(0)
  const [paused, setPaused] = useState(false)

  // Step through the workflow; hovering a step pauses on it.
  useEffect(() => {
    if (paused || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
    const t = setInterval(() => setActive((a) => (a + 1) % STEPS.length), 2200)
    return () => clearInterval(t)
  }, [paused])

  return (
    <section id="how-it-works" aria-labelledby="workflow-heading" className="mx-auto grid max-w-370 scroll-mt-24 gap-6 px-4 pt-6 sm:px-6 lg:grid-cols-12 lg:items-center lg:px-10">
      <Reveal className="text-center lg:col-span-3 lg:text-left">
        <p className="text-[11px] font-semibold uppercase tracking-[0.12em] text-ink">Our Workflow</p>
        <h2 id="workflow-heading" className="mt-1 font-display text-[24px] font-semibold leading-tight text-ink xl:text-[26px]">
          From Field Sampling to Scientific Intelligence
        </h2>
        <p className="mx-auto mt-3 max-w-md text-[13px] leading-relaxed text-ink/80 lg:mx-0">
          MetalIndex connects field data, laboratory results, advanced analytics and reporting — giving you complete environmental
          intelligence in one platform.
        </p>
        <Link
          to="/#about"
          className="group mt-4 inline-flex items-center gap-2 rounded-full bg-leaf-600 px-6 py-2.5 text-sm font-semibold text-white shadow-md shadow-leaf-700/25 transition hover:-translate-y-0.5 hover:bg-leaf-700"
        >
          Learn More <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" />
        </Link>
      </Reveal>

      <div
        className={`relative overflow-hidden px-3 pb-5 pt-4 sm:px-6 sm:pb-6 sm:pt-5 lg:col-span-9 ${BOX} ${BOX_HOVER}`}
        onMouseLeave={() => setPaused(false)}
      >
        <ol className="grid grid-cols-2 gap-x-3 gap-y-6 sm:gap-8 md:grid-cols-3 xl:grid-cols-6 xl:gap-8">
          {STEPS.map(({ title, text, img, alt, Art }, i) => {
            const on = i === active
            return (
              <Reveal as="li" key={title} delay={i * 90} className="relative">
                <div
                  className="group cursor-default"
                  onMouseEnter={() => {
                    setPaused(true)
                    setActive(i)
                  }}
                >
                  <div className="relative flex h-16 items-center justify-center sm:h-24">
                    {/* soft spotlight behind the active step */}
                    <span
                      className={`absolute inset-x-4 bottom-1 h-6 rounded-full bg-leaf-500/30 blur-xl transition-opacity duration-700 ${on ? 'opacity-100' : 'opacity-0'}`}
                      aria-hidden="true"
                    />
                    {Art ? (
                      <Art className="relative h-full w-auto max-w-full animate-float" style={{ animationDelay: `${i * -1.2}s` }} />
                    ) : (
                      <img
                        src={img}
                        alt={alt}
                        className="relative h-full w-auto max-w-full animate-float object-contain mix-blend-multiply"
                        style={{ animationDelay: `${i * -1.2}s` }}
                      />
                    )}
                  </div>
                  <h3
                    className={`mt-2 flex items-start justify-center gap-1.5 font-display text-[12.5px] font-semibold leading-tight sm:gap-2 sm:text-[15px] transition-colors duration-500 sm:justify-start ${
                      on ? 'text-leaf-700' : 'text-ink'
                    }`}
                  >
                    <span className="relative mt-px grid h-5.5 w-5.5 shrink-0 place-items-center">
                      {on && <span className="absolute inset-0 animate-ping rounded-full bg-leaf-500/50" aria-hidden="true" />}
                      <span
                        className={`relative grid h-5.5 w-5.5 place-items-center rounded-full text-[11px] font-bold text-white transition duration-500 ${
                          on ? 'scale-110 bg-linear-to-br from-leaf-500 to-[#0b7a86] shadow-md shadow-leaf-700/30' : 'bg-leaf-600'
                        }`}
                      >
                        {i + 1}
                      </span>
                    </span>
                    <span>{title}</span>
                  </h3>
                  <p className={`mt-1 text-center text-[10.5px] leading-snug transition-colors duration-500 sm:pl-7.5 sm:text-left sm:text-xs ${on ? 'text-ink' : 'text-ink/70'}`}>{text}</p>
                </div>
                {i < STEPS.length - 1 && (
                  <ArrowRight
                    className={`absolute -right-6.5 top-10 hidden h-4 w-4 animate-nudge transition-colors duration-500 xl:block ${on ? 'text-leaf-600' : 'text-ink/40'}`}
                    style={{ animationDelay: `${i * 0.25}s` }}
                    aria-hidden="true"
                  />
                )}
              </Reveal>
            )
          })}
        </ol>

        {/* progress through the workflow */}
        <div className="absolute inset-x-0 bottom-0 h-1 bg-ink/5" aria-hidden="true">
          <div
            className="h-full rounded-r-full bg-linear-to-r from-leaf-600 via-[#0b7a86] to-sky transition-[width] duration-700 ease-out"
            style={{ width: `${((active + 1) / STEPS.length) * 100}%` }}
          />
        </div>
      </div>
    </section>
  )
}
