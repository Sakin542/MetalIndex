import { Link } from 'react-router-dom'
import { ArrowRight, Play, Microscope, FlaskConical, Footprints, Building2, Kanban, ClipboardCheck, Briefcase, GraduationCap } from 'lucide-react'
import { RotatingHeadline } from './AnimatedHeadline.jsx'
import { LeafSprig } from '../illustrations/Leaf.jsx'
import HeroBackdrop from '../illustrations/HeroBackdrop.jsx'
import SkyDecor from '../illustrations/SkyDecor.jsx'
import ElementTrio from '../illustrations/ElementTrio.jsx'
import DataStack from '../illustrations/DataStack.jsx'
import { DropLens, PinGlobe, AtomLeaf, TestTubes } from '../illustrations/SpotArt.jsx'

// Who the platform connects, as listed in the README.
const AUDIENCES = [
  ['Environmental researchers', Microscope],
  ['Laboratory analysts', FlaskConical],
  ['Field teams', Footprints],
  ['Research organizations', Building2],
  ['Project managers', Kanban],
  ['Reviewers', ClipboardCheck],
  ['Environmental consultants', Briefcase],
  ['Academic institutions', GraduationCap],
]

function AudienceTicker() {
  const pill = ([name, Icon], key, hidden) => (
    <li
      key={key}
      aria-hidden={hidden || undefined}
      className={`group inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white/80 px-3 py-1.5 text-xs font-medium text-ink shadow-sm ring-1 ring-ink/8 transition hover:bg-leaf-600 hover:text-white hover:ring-leaf-600 ${hidden ? 'motion-reduce:hidden' : ''}`}
    >
      <Icon className="h-3.5 w-3.5 text-leaf-600 transition group-hover:text-white" aria-hidden="true" />
      {name}
    </li>
  )
  return (
    <div className="animate-fade-up mt-6 w-full min-w-0" style={step(3)}>
      <p className="mb-2 text-[10.5px] font-semibold uppercase tracking-[0.14em] text-leaf-700">Made for</p>
      <div className="marquee relative w-full max-w-full overflow-hidden mask-[linear-gradient(to_right,transparent,#000_8%,#000_92%,transparent)] motion-reduce:mask-none">
        <ul className="marquee-track flex w-max gap-2 py-1 motion-reduce:w-auto motion-reduce:flex-wrap motion-reduce:justify-center" aria-label="Made for">
          {AUDIENCES.map((a) => pill(a, a[0]))}
          {/* duplicate set makes the loop seamless */}
          {AUDIENCES.map((a) => pill(a, `dup-${a[0]}`, true))}
        </ul>
      </div>
    </div>
  )
}

const CLOUDS = [
  { top: '8%', w: 150, dur: 80, delay: -10 },
  { top: '22%', w: 100, dur: 65, delay: -40 },
  { top: '4%', w: 120, dur: 95, delay: -70 },
]

// The README's default metals, drifting softly behind the copy.
const SYMBOLS = [
  { s: 'Pb', left: '6%', size: 34, dur: 16, delay: 0 },
  { s: 'Cd', left: '22%', size: 28, dur: 19, delay: -6 },
  { s: 'Hg', left: '36%', size: 30, dur: 17, delay: -11 },
  { s: 'As', left: '14%', size: 26, dur: 21, delay: -15 },
  { s: 'Cr', left: '30%', size: 24, dur: 18, delay: -3 },
  { s: 'Ni', left: '42%', size: 26, dur: 22, delay: -9 },
]


/** Key phrase with a highlighter stroke that draws in, staggered by `i`. */
function Mark({ i, children }) {
  return (
    <span className="marker font-semibold text-ink" style={{ animationDelay: `${700 + i * 260}ms` }}>
      {children}
    </span>
  )
}

const step = (i) => ({ animationDelay: `${120 + i * 120}ms` })

export default function Hero() {
  return (
    <section className="relative isolate overflow-hidden bg-[linear-gradient(180deg,#cbe8dd_0%,#dcefdc_22%,#f3f4d9_58%,#efe2c2_84%,#ecd29f_100%)]">
      {/* ambient layer */}
      <div className="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
        {/* glows first, so the scene and decorations paint above them */}
        <div className="absolute -left-20 top-10 h-96 w-130 animate-glow rounded-full bg-[#fffbe0] blur-3xl" />
        {/* soft glow behind the copy keeps text readable over the scene */}
        <div className="absolute left-1/2 top-[38%] h-[70%] w-[min(900px,95%)] -translate-x-1/2 -translate-y-1/2 rounded-full bg-[#fbf9e8]/80 blur-3xl" />
        {/* periodic-table grid backdrop */}
        <HeroBackdrop className="absolute inset-x-0 bottom-0 h-full w-full" />
        {/* sun and clouds in the top corners */}
        <SkyDecor />
        {/* side illustrations fill the open space on wide screens */}
        <div className="absolute left-[5%] top-[44%] hidden animate-float xl:block 2xl:left-[9%]">
          <ElementTrio className="h-32 w-32 drop-shadow-[0_14px_24px_rgba(15,52,69,0.18)]" />
        </div>
        <div className="absolute right-[5%] top-[40%] hidden animate-float-slow xl:block 2xl:right-[9%]" style={{ animationDelay: '-3s' }}>
          <DataStack className="h-32 w-32 drop-shadow-[0_14px_24px_rgba(15,52,69,0.18)]" />
        </div>
        {/* more spot illustrations on very wide screens */}
        {[
          [DropLens, 'left-[14%] top-[20%]', '-1s', 'animate-float-slow'],
          [AtomLeaf, 'left-[13%] top-[68%]', '-2.2s', 'animate-float'],
          [PinGlobe, 'right-[14%] top-[22%]', '-0.6s', 'animate-float'],
          [TestTubes, 'right-[13%] top-[66%]', '-3.4s', 'animate-float-slow'],
        ].map(([Art, pos, delay, anim]) => (
          <div key={pos} className={`absolute hidden 2xl:block ${pos} ${anim}`} style={{ animationDelay: delay }}>
            <Art className="h-22 w-22 drop-shadow-[0_12px_20px_rgba(15,52,69,0.16)]" />
          </div>
        ))}
        {/* birds gliding near the clouds */}
        {[
          ['left-[24%] top-[14%] w-7', '0s'],
          ['left-[27%] top-[19%] w-5', '-1.5s'],
          ['right-[25%] top-[22%] w-6', '-3s'],
        ].map(([pos, delay]) => (
          <svg key={pos} viewBox="0 0 40 16" className={`absolute hidden animate-float lg:block ${pos}`} style={{ animationDelay: delay }} aria-hidden="true">
            <path d="M2 10q9-9 18 0q9-9 18 0" stroke="#0f3445" strokeOpacity="0.55" strokeWidth="2.4" fill="none" strokeLinecap="round" />
          </svg>
        ))}
        {CLOUDS.map((c, i) => (
          <div
            key={i}
            className="absolute left-0 h-8 animate-cloud rounded-full bg-white/75 blur-[3px]"
            style={{ top: c.top, width: c.w, animationDuration: `${c.dur}s`, animationDelay: `${c.delay}s` }}
          />
        ))}
        {SYMBOLS.map((m) => (
          <span
            key={m.s}
            className="symbol hidden sm:grid"
            style={{ left: m.left, width: m.size + 10, height: m.size + 10, fontSize: m.size * 0.5, animationDuration: `${m.dur}s`, animationDelay: `${m.delay}s` }}
          >
            {m.s}
          </span>
        ))}
      </div>

      <div className="relative mx-auto max-w-4xl px-4 pb-14 pt-20 sm:px-6 sm:pt-12 lg:pb-20 lg:pt-16">
        {/* Copy */}
        <div className="relative z-10 min-w-0 text-center">
          <RotatingHeadline className="animate-fade-up font-display text-[42px] font-bold leading-[1.05] tracking-tight text-ink sm:text-6xl xl:text-[64px]" />

          <p className="animate-fade-up mx-auto mt-6 max-w-2xl text-[15.5px] leading-[1.75] text-ink/80 sm:text-[17px] xl:text-lg" style={step(2)}>
            Turn field samples and laboratory measurements into <Mark i={0}>transparent, reproducible</Mark> environmental intelligence —
            checked with <Mark i={1}>QA/QC</Mark>, scored with <Mark i={2}>versioned pollution indices</Mark>, mapped with{' '}
            <Mark i={3}>GIS</Mark> and ready for <Mark i={4}>scientific reporting</Mark>.
          </p>


          <AudienceTicker />
          <div className="animate-fade-up mt-7 flex flex-col items-center justify-center gap-4 sm:flex-row" style={step(4)}>
            <Link
              to="/register"
              className="shine group inline-flex w-full items-center justify-center gap-3 whitespace-nowrap rounded-full bg-leaf-600 px-8 py-3.5 font-display text-lg font-semibold text-white shadow-lg shadow-leaf-700/30 transition hover:-translate-y-0.5 hover:bg-leaf-700 hover:shadow-xl sm:w-auto"
            >
              <ArrowRight className="h-5 w-5 transition-transform group-hover:translate-x-1" />
              Get Started
            </Link>
            <a
              href="#projects"
              className="group inline-flex w-full items-center justify-center gap-3 whitespace-nowrap rounded-full border-2 border-leaf-600 bg-white/80 px-8 py-3 font-display text-lg font-semibold text-ink backdrop-blur transition hover:-translate-y-0.5 hover:bg-white sm:w-auto"
            >
              <span className="relative grid h-5 w-5 place-items-center">
                <span className="absolute inset-0 animate-ping rounded-full bg-leaf-500/30" />
                <Play className="relative h-5 w-5 fill-ink transition-transform group-hover:scale-110" />
              </span>
              Explore Platform
            </a>
          </div>
        </div>
      </div>

      {/* foliage + ground line */}
      <LeafSprig className="pointer-events-none absolute -bottom-3 -right-8 hidden h-44 w-36 origin-bottom-right -rotate-12 animate-sway [animation-delay:-2s] lg:block" flip />
      <LeafSprig className="pointer-events-none absolute -bottom-3 -left-8 hidden h-44 w-36 origin-bottom-left rotate-24 animate-sway lg:block" />
      <div className="absolute inset-x-0 bottom-0 hidden h-1.5 bg-[#275254] lg:block" aria-hidden="true" />
    </section>
  )
}
