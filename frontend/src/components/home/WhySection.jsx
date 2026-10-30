import { Layers, BookOpenCheck, Sparkles, FileCheck2 } from 'lucide-react'
import Reveal from '../Reveal.jsx'
import AnimatedHeading from '../AnimatedHeading.jsx'

// Paragraphs drawn from the README's overview, methodology, AI/ML and reporting sections.
const POINTS = [
  [
    Layers,
    'One home for scattered data',
    'Heavy-metal datasets are collected across many sampling sites, laboratories, instruments, dates and analytical methods. MetalIndex brings them into one structured workspace, from field sampling and chain of custody through laboratory measurements and validation.',
  ],
  [
    BookOpenCheck,
    'Methodology you can defend',
    'Pollution-index formulas vary between publications and standards, so MetalIndex never assumes one is universal. Each result keeps its formula, version, reference and background values, weights and thresholds — making every calculation auditable and reproducible.',
  ],
  [
    Sparkles,
    'AI that assists, not decides',
    'Anomaly detection, trend analysis and forecasting help surface unusual concentrations and patterns. Every automated flag stays reviewable by researchers, and forecasts are always kept clearly separate from observed measurements.',
  ],
  [
    FileCheck2,
    'From analysis to publication',
    'Review and approval workflows, a research notebook and a citation manager carry findings through to publication-ready reports — with charts, maps, tables and references exported as PDF, Excel, CSV or JSON.',
  ],
]

/** "Why MetalIndex" block, shown inside the About section. */
export default function WhySection() {
  return (
    <div className="mt-16 border-t border-ink/10 pt-12">
      <div className="grid gap-8 lg:grid-cols-12 lg:gap-12">
        <Reveal className="lg:col-span-4">
          <p className="text-[10px] font-semibold uppercase tracking-[0.18em] text-leaf-700">Why MetalIndex</p>
          <AnimatedHeading
            as="h3"
            id="why-heading"
            className="mt-1 font-display text-[26px] font-bold leading-[1.1] text-ink sm:text-[30px]"
            parts={[['From raw measurements'], ['to trusted findings', true]]}
          />
          <p className="mt-4 text-[13px] leading-relaxed text-ink/70">
            Environmental research depends on data that can be traced, checked and repeated. MetalIndex is built around scientific
            transparency, data integrity and reproducibility — so the path from a water sample to a published conclusion is clear at
            every step.
          </p>
          <p className="mt-3 text-[13px] leading-relaxed text-ink/70">
            Every measurement can be followed back through QA/QC — field and laboratory blanks, duplicates, certified reference materials
            and instrument calibration — to its sample, its sampling site and its chain of custody.
          </p>
          <p className="mt-3 text-[13px] leading-relaxed text-ink/70">
            Datasets are versioned, locked and archived, and every change is captured in an audit trail — so an earlier analysis can always
            be compared, reviewed or reproduced exactly as it was first run.
          </p>
        </Reveal>

        <ul className="grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:col-span-8">
          {POINTS.map(([Icon, title, text], i) => (
            <Reveal as="li" key={title} delay={i * 90} className="group relative pt-5">
              {/* gradient top rule that fills on hover */}
              <span className="absolute inset-x-0 top-0 h-px bg-ink/10" aria-hidden="true" />
              <span
                className="absolute left-0 top-0 h-0.5 w-10 rounded-full bg-linear-to-r from-leaf-600 to-sky transition-all duration-500 group-hover:w-full"
                aria-hidden="true"
              />
              <div className="flex items-center gap-3">
                <span className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-linear-to-br from-leaf-500/15 to-sky/15 text-leaf-700 transition duration-300 group-hover:scale-110 group-hover:from-leaf-600 group-hover:to-[#0b7a86] group-hover:text-white">
                  <Icon className="h-4.5 w-4.5" aria-hidden="true" />
                </span>
                <h4 className="font-display text-[16px] font-semibold leading-tight text-ink">{title}</h4>
              </div>
              <p className="mt-3 text-[13px] leading-relaxed text-ink/70">{text}</p>
            </Reveal>
          ))}
        </ul>
      </div>
    </div>
  )
}
