import { Link } from 'react-router-dom'
import { ArrowRight, Factory, HeartPulse, Map as MapIcon } from 'lucide-react'
import Reveal from '../Reveal.jsx'
import AnimatedHeading from '../AnimatedHeading.jsx'
import { BOX, BOX_LIFT } from '../box.js'
import { DEFAULT_REFERENCES, METAL_NAME } from '../../data/reference.js'

// Common sources and health effects as described in the WHO fact sheets and IARC classifications.
const METALS = [
  ['Pb', 'Battery recycling, old paint and pipes', 'Harms the brain development of children; raises blood pressure and damages kidneys'],
  ['As', 'Natural groundwater, tube wells, pesticides', 'Skin changes; cancer of the skin, bladder and lungs'],
  ['Cd', 'Phosphate fertilizer, batteries, tobacco smoke', 'Damages kidneys and weakens bones'],
  ['Cr', 'Leather tanning, electroplating, dyes', 'Chromium(VI) irritates the skin and causes lung cancer when inhaled'],
  ['Hg', 'Gold mining, coal burning, contaminated fish', 'Harms the nervous system and unborn children'],
  ['Ni', 'Stainless steel, plating, batteries', 'Skin allergy; inhaled nickel compounds cause lung cancer'],
  ['Cu', 'Water pipes, mining, fungicides', 'Too much causes nausea and stomach pain, and can damage the liver'],
]

export default function MetalsSection() {
  return (
    <section id="metals" aria-labelledby="metals-heading" className="mx-auto max-w-370 scroll-mt-24 px-4 pt-10 sm:px-6 lg:px-10">
      <Reveal className="mb-6 max-w-2xl">
        <AnimatedHeading id="metals-heading" className="font-display text-[26px] font-bold leading-[1.1] text-ink sm:text-[34px]" parts={[['Know your metals,'], ['know the risk', true]]} />
        <p className="mt-3 text-[13.5px] leading-relaxed text-ink/75">Where the most common toxic metals come from, what they do to people, and how much drinking water may contain.</p>
      </Reveal>
      <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {METALS.map(([symbol, source, effect], i) => (
          <Reveal as="li" key={symbol} delay={(i % 4) * 60} className={`flex flex-col p-4 ${BOX} ${BOX_LIFT}`}>
            <div className="flex items-center gap-3">
              <span className="grid h-12 w-12 shrink-0 place-items-center rounded-lg bg-leaf-600 font-display text-xl font-semibold text-white" aria-hidden="true">{symbol}</span>
              <h3 className="font-display text-[19px] font-semibold text-ink">{METAL_NAME[symbol]}</h3>
            </div>
            <dl className="mt-3 flex-1 space-y-2 text-[12.5px] leading-snug text-ink/85">
              <div className="flex gap-2"><dt><Factory className="mt-px h-4 w-4 text-[#0b7a86]" aria-hidden="true" /><span className="sr-only">Sources</span></dt><dd>{source}</dd></div>
              <div className="flex gap-2"><dt><HeartPulse className="mt-px h-4 w-4 text-[#c4561c]" aria-hidden="true" /><span className="sr-only">Health effects</span></dt><dd>{effect}</dd></div>
            </dl>
            <p className="mt-3 border-t border-ink/10 pt-2.5 text-[12px] text-ink/75">Limit in drinking water <strong className="float-right text-[13px] text-ink">{DEFAULT_REFERENCES.water.values[symbol]} mg/L</strong></p>
          </Reveal>
        ))}
        <Reveal as="li" delay={180} className="flex flex-col justify-between gap-4 rounded-xl bg-deep p-5 text-white">
          <div>
            <MapIcon className="h-7 w-7 text-[#8fd05f]" aria-hidden="true" />
            <h3 className="mt-3 font-display text-[21px] font-semibold leading-tight">See Bangladesh on the map</h3>
            <p className="mt-2 text-[12.5px] leading-relaxed text-white/80">Districts, rivers, satellite images and measuring tools.</p>
          </div>
          <Link to="/map" className="group inline-flex w-fit items-center gap-2 rounded-full bg-leaf-600 px-5 py-2.5 text-[13px] font-semibold text-white transition hover:bg-leaf-700">
            Open the map <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" aria-hidden="true" />
          </Link>
        </Reveal>
      </ul>
      <p className="mt-3 text-[11px] text-ink/65">Limits: WHO Guidelines for Drinking-water Quality. Health effects: WHO fact sheets and IARC. <Link to="/data" className="font-semibold text-leaf-700 underline">See all metals and limits</Link></p>
    </section>
  )
}
