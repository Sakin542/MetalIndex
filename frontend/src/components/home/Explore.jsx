import { Link } from 'react-router-dom'
import { ArrowRight } from 'lucide-react'
import Reveal from '../Reveal.jsx'
import dashboard from '../../assets/mockup/e-dashboard.png'
import map from '../../assets/mockup/e-map.png'
import samples from '../../assets/mockup/e-samples.png'
import analytics from '../../assets/mockup/e-analytics.png'
import reports from '../../assets/mockup/e-reports.png'
import QaPreview from '../illustrations/QaPreview.jsx'
import { BOX, BOX_HOVER, BOX_LIFT } from '../box.js'

const ITEMS = [
  { title: 'Dashboard', text: 'Key metrics, recent projects, alerts and quick actions.', to: '/#how-it-works', img: dashboard },
  { title: 'GIS Pollution Map', text: 'Explore districts, rivers and satellite images.', to: '/map', img: map },
  { title: 'Sample & Laboratory Data', text: 'Manage samples, results, CSV import and validation.', to: '/#data', img: samples },
  { title: 'Analysis & Statistics', text: 'Charts, comparison tables and index calculation.', to: '/#analysis', img: analytics },
  { title: 'QA/QC & Validation', text: 'Blanks, duplicates, CRMs, calibration and QC charts.', to: '/#data', Art: QaPreview },
  { title: 'Reports', text: 'Download professional reports with charts and maps.', to: '/#reports', img: reports },
]

export default function Explore() {
  return (
    <section id="reports" aria-labelledby="explore-heading" className="relative mt-10 scroll-mt-24 bg-[#e9f6f2]">
      <div className="mx-auto grid max-w-370 gap-6 px-4 pb-8 pt-5 sm:px-6 lg:grid-cols-12 lg:items-center lg:px-10">
        <Reveal className="text-center lg:col-span-3 lg:text-left">
          <p className="text-[11px] font-semibold uppercase tracking-[0.12em] text-ink">Explore</p>
          <h2 id="explore-heading" className="mt-1 font-display text-[22px] font-semibold leading-tight text-ink xl:text-2xl">
            Powerful Features for Better Decisions
          </h2>
          <p className="mx-auto mt-2 max-w-md text-[13px] leading-relaxed text-ink/80 lg:mx-0">
            Everything you need for comprehensive environmental research and analysis.
          </p>
          <Link
            to="/#analysis"
            className="group mt-4 inline-flex items-center gap-2 rounded-full bg-leaf-600 px-5 py-2 text-xs font-semibold text-white shadow-md shadow-leaf-700/25 transition hover:-translate-y-0.5 hover:bg-leaf-700"
          >
            View All Features <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" />
          </Link>
        </Reveal>

        <ul className="grid grid-cols-2 gap-2.5 sm:gap-4 md:grid-cols-3 lg:col-span-9 xl:grid-cols-6">
          {ITEMS.map(({ title, text, to, img, Art }, i) => (
            <Reveal as="li" key={title} delay={i * 80}>
              <Link
                to={to}
                className={`group block h-full overflow-hidden ${BOX} ${BOX_LIFT}`}
              >
                <div className="overflow-hidden px-2 pt-2">
                  {Art ? (
                    <Art className="aspect-170/62 w-full rounded-md transition-transform duration-500 group-hover:scale-105" />
                  ) : (
                    <img src={img} alt={`${title} preview`} className="aspect-170/62 w-full rounded-md object-cover transition-transform duration-500 group-hover:scale-105" />
                  )}
                </div>
                <div className="px-2.5 pb-2.5 pt-2 sm:px-3 sm:pb-3">
                  <h3 className="flex items-center justify-between text-[11.5px] font-semibold text-ink sm:text-[13px]">
                    {title}
                    <ArrowRight className="h-4 w-4 -translate-x-1 text-leaf-600 opacity-0 transition group-hover:translate-x-0 group-hover:opacity-100" />
                  </h3>
                  <p className="mt-0.5 text-[10px] leading-snug text-ink/75 sm:text-[11px]">{text}</p>
                </div>
              </Link>
            </Reveal>
          ))}
        </ul>
      </div>
    </section>
  )
}
