import Reveal from '../Reveal.jsx'
import { LayoutGrid, Database, GitBranch } from 'lucide-react'
import AnimatedHeading from '../AnimatedHeading.jsx'
import monitoring from '../../assets/mockup/f-monitoring.png'
import gis from '../../assets/mockup/f-gis.png'
import indices from '../../assets/mockup/f-indices.png'
import ai from '../../assets/mockup/f-ai.png'
import qa from '../../assets/mockup/f-qa.png'
import report from '../../assets/mockup/f-report.png'
import { BOX, BOX_HOVER, BOX_LIFT } from '../box.js'

// From the README's closing line: One Platform · One Dataset · One Transparent Analytical Workflow.
const ONES = [
  [LayoutGrid, 'Platform', 'Monitoring, GIS, indices, AI/ML, QA/QC and reporting share one workspace.'],
  [Database, 'Dataset', 'Versioned, validated data that every role works from.'],
  [GitBranch, 'Transparent Analytical Workflow', 'Every step and parameter recorded, from sample to report.'],
]

const FEATURES = [
  { title: 'Heavy Metal Monitoring', text: 'Analyze Pb, Cd, As, Cr, Hg and more in water, soil, groundwater and sediment.', img: monitoring },
  { title: 'GIS & Spatial Analysis', text: 'Visualize pollution with maps, heatmaps and hotspot analysis.', img: gis },
  { title: 'Pollution Indices', text: 'HPI, HEI, CF, PLI, EF, Igeo and more with scientific methodologies.', img: indices },
  { title: 'AI/ML Analytics', text: 'Detect anomalies, find patterns, forecast trends and get AI-powered insights.', img: ai },
  { title: 'QA/QC & Validation', text: 'Ensure data quality with validation, standards and laboratory controls.', img: qa },
  { title: 'Scientific Reporting', text: 'Generate professional reports with charts, maps and full analysis.', img: report },
]

export default function Features() {
  return (
    <section id="analysis" aria-labelledby="features-heading" className="relative mx-auto max-w-370 scroll-mt-24 px-4 pt-12 sm:px-6 lg:px-10">
      <Reveal className="mb-8 grid items-center gap-8 lg:grid-cols-12 lg:gap-12">
        {/* left: label + heading */}
        <div className="lg:col-span-6">
          <p className="flex items-center gap-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-leaf-700">
            <span className="h-px w-6 bg-linear-to-r from-leaf-600 to-sky" aria-hidden="true" />
            Platform capabilities
          </p>
          <AnimatedHeading
            id="features-heading"
            className="mt-1.5 font-display text-[26px] font-bold leading-[1.1] text-ink sm:text-[34px]"
            parts={[['Everything your study needs,'], ['in one place', true]]}
          />
          <p className="mt-3 max-w-md text-[13.5px] leading-relaxed text-ink/70">
            Six connected capabilities — so your data never has to leave the platform between sampling and the final report.
          </p>
        </div>

        {/* right: the README's "One Platform · One Dataset · One Transparent Analytical Workflow" */}
        <ol className="relative space-y-4 lg:col-span-6" aria-label="One platform, one dataset, one transparent analytical workflow">
          <span className="absolute bottom-5 left-4.5 top-5 w-0.5 overflow-hidden rounded-full bg-ink/10" aria-hidden="true">
            <span className="block h-full w-full bg-linear-to-b from-leaf-600 via-[#0b7a86] to-sky opacity-60" />
            <span className="animate-travel absolute -left-0.75 h-2 w-2 rounded-full bg-white shadow-[0_0_8px_3px_rgba(25,167,214,0.6)]" />
          </span>
          {ONES.map(([Icon, title, text], i) => (
            <li key={title} className="group relative flex items-start gap-4">
              <span
                className="relative grid h-9 w-9 shrink-0 place-items-center rounded-full bg-linear-to-br from-leaf-500 to-[#0b7a86] text-white shadow-md shadow-leaf-700/25 ring-4 ring-cream transition duration-300 group-hover:scale-110"
                style={{ transitionDelay: `${i * 20}ms` }}
              >
                <Icon className="h-4 w-4" aria-hidden="true" />
              </span>
              <div className="pt-1">
                <p className="font-display text-[16px] font-semibold leading-tight text-ink">
                  <span className="text-leaf-600">One</span> {title}
                </p>
                <p className="mt-0.5 text-[12.5px] leading-relaxed text-ink/65">{text}</p>
              </div>
            </li>
          ))}
        </ol>
      </Reveal>
      <span className="mb-7 block h-px bg-linear-to-r from-transparent via-ink/12 to-transparent" aria-hidden="true" />
      <ul className="grid grid-cols-2 gap-2.5 sm:gap-4 md:grid-cols-3 xl:grid-cols-6 xl:gap-6">
        {FEATURES.map(({ title, text, img }, i) => (
          <Reveal as="li" key={title} delay={i * 70}>
            <article className={`group h-full p-3 sm:p-4 ${BOX} ${BOX_LIFT}`}>
              <div className="mb-2 flex h-11 items-center justify-center sm:mb-3 sm:h-16">
                <img src={img} alt="" className="h-full w-auto mix-blend-multiply transition-transform duration-300 group-hover:scale-110" />
              </div>
              <h3 className="font-display text-[13px] font-semibold leading-snug text-ink sm:text-[15.5px]">{title}</h3>
              <p className="mt-1 text-[11px] leading-relaxed text-ink/75 sm:mt-1.5 sm:text-[13px]">{text}</p>
            </article>
          </Reveal>
        ))}
      </ul>
    </section>
  )
}
