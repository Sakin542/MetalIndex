import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowUp, ChevronRight, Database, Lightbulb, Globe2 } from 'lucide-react'
import Logo from './Logo.jsx'
import leafLeft from '../assets/mockup/footer-leaf-l.png'
import leafRight from '../assets/mockup/footer-leaf-r.png'

// Every link points at a real homepage section or page.
const EXPLORE = [
  ['How it works', '/#how-it-works'],
  ['Map', '/map'],
  ['Data', '/data'],
  ['Analysis', '/#analysis'],
  ['Reports', '/#reports'],
  ['About', '/#about'],
]

const CAPABILITIES = [
  ['Heavy metal monitoring', '/#analysis'],
  ['Pollution indices', '/#data'],
  ['GIS & spatial analysis', '/map'],
  ['Statistics & AI/ML', '/#analysis'],
  ['QA/QC & validation', '/#analysis'],
  ['Scientific reporting', '/#reports'],
]

const TAGLINE = [
  ['Better Data', 'Validated with QA/QC', Database, 'bg-linear-to-br from-sky to-[#1a68c0]'],
  ['Better Decisions', 'Indices, statistics & GIS', Lightbulb, 'bg-linear-to-br from-[#3fb6a8] to-[#0b7a86]'],
  ['A Cleaner Planet', 'Evidence for environmental action', Globe2, 'bg-linear-to-br from-[#8fd05f] to-leaf-700'],
]

const ACCOUNT = [
  ['Login', '/login'],
  ['Register', '/register'],
]


function FooterColumn({ title, links }) {
  return (
    <nav aria-label={title}>
      <h3 className="mb-2 text-[10px] font-semibold uppercase tracking-[0.16em] text-[#9fe3ff] sm:mb-3 sm:text-[11px]">{title}</h3>
      <ul className="space-y-1.5 sm:space-y-2">
        {links.map(([label, to]) => (
          <li key={label}>
            <Link to={to} className="group inline-flex items-center gap-1 text-[12.5px] text-white/75 sm:text-sm transition hover:text-white">
              <ChevronRight className="h-3.5 w-3.5 -translate-x-1 text-[#8fd05f] opacity-0 transition group-hover:translate-x-0 group-hover:opacity-100" aria-hidden="true" />
              <span className="-ml-4 transition-[margin] group-hover:ml-0">{label}</span>
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  )
}


const LINES = ['Measure Pollution.', 'Analyze Data.', 'Map Impact.', 'Build Scientific Intelligence.']

const BUBBLES = [
  { left: '8%', size: 10, dur: 9, delay: 0 },
  { left: '18%', size: 6, dur: 7, delay: 2 },
  { left: '31%', size: 12, dur: 11, delay: 4 },
  { left: '44%', size: 7, dur: 8, delay: 1 },
  { left: '57%', size: 9, dur: 10, delay: 5 },
  { left: '68%', size: 5, dur: 7, delay: 3 },
  { left: '79%', size: 11, dur: 12, delay: 0.5 },
  { left: '91%', size: 7, dur: 9, delay: 6 },
]

/** Seamless wave: starts and ends at the same height with matching slope, so two copies tile. */
const WAVE = 'M0 32Q360 0 720 32T1440 32V64H0Z'

function WaveLayer({ className, fill, opacity, offset = 0 }) {
  return (
    <div className={`absolute bottom-0 left-0 flex w-[200%] ${className}`} style={{ transform: `translateY(${offset}px)` }}>
      {[0, 1].map((k) => (
        <svg key={k} viewBox="0 0 1440 64" preserveAspectRatio="none" className="h-full w-1/2" aria-hidden="true">
          <path d={WAVE} fill={fill} fillOpacity={opacity} />
        </svg>
      ))}
    </div>
  )
}

function Typewriter() {
  const [line, setLine] = useState(0)
  const [len, setLen] = useState(0)
  const [deleting, setDeleting] = useState(false)

  useEffect(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setLen(LINES[0].length)
      return
    }
    const full = LINES[line]
    let delay = deleting ? 35 : 75
    if (!deleting && len === full.length) delay = 1600
    const t = setTimeout(() => {
      if (!deleting && len === full.length) setDeleting(true)
      else if (deleting && len === 0) {
        setDeleting(false)
        setLine((l) => (l + 1) % LINES.length)
      } else setLen((n) => n + (deleting ? -1 : 1))
    }, delay)
    return () => clearTimeout(t)
  }, [len, deleting, line])

  return (
    <p className="h-5 font-mono text-[11.5px] text-sky sm:text-[13px]" aria-label={LINES.join(' ')}>
      <span aria-hidden="true">
        {LINES[line].slice(0, len)}
        <span className="ml-0.5 inline-block h-3.5 w-0.5 translate-y-0.5 animate-blink bg-sky" />
      </span>
    </p>
  )
}

export default function Footer() {
  return (
    <footer className="relative z-10 -mt-10 sm:-mt-16">
      {/* animated waves (transparent above, so they sit over the page's last section) */}
      <div className="relative h-10 overflow-hidden sm:h-16" aria-hidden="true">
        <WaveLayer className="h-12 animate-wave-slow" fill="#013847" opacity={0.25} offset={-8} />
        <WaveLayer className="h-10 animate-wave [animation-direction:reverse]" fill="#013847" opacity={0.5} offset={-2} />
        <WaveLayer className="h-8 animate-wave-fast" fill="#013847" opacity={1} />
      </div>

      <div className="relative overflow-hidden bg-deep text-white">
        {/* rising bubbles */}
        <div className="pointer-events-none absolute inset-0" aria-hidden="true">
          {BUBBLES.map((b, i) => (
            <span
              key={i}
              className="bubble"
              style={{ left: b.left, width: b.size, height: b.size, animationDuration: `${b.dur}s`, animationDelay: `${b.delay}s` }}
            />
          ))}
        </div>

        {/* swaying corner leaves from the mockup */}
        <img src={leafLeft} alt="" aria-hidden="true" className="pointer-events-none absolute bottom-0 left-0 w-14 origin-bottom-left animate-sway mask-[radial-gradient(ellipse_at_bottom_left,#000_60%,transparent_75%)] sm:w-17.5" />
        <img
          src={leafRight}
          alt=""
          aria-hidden="true"
          className="pointer-events-none absolute bottom-0 right-0 w-14 origin-bottom-right animate-sway mask-[radial-gradient(ellipse_at_bottom_right,#000_60%,transparent_75%)] [animation-delay:-2.5s] sm:w-16.5"
        />

        {/* main columns */}
        <div className="relative mx-auto grid max-w-370 grid-cols-2 gap-x-4 gap-y-7 px-4 pb-7 pt-4 sm:gap-10 sm:px-6 sm:pb-10 sm:pt-6 md:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1.2fr_1.3fr] lg:px-10 xl:px-16">
          <div className="col-span-2 max-w-sm md:col-span-1">
            <Logo light />
            <p className="mt-3 text-[12px] leading-relaxed text-white/70 sm:mt-4 sm:text-sm">
              A research-oriented platform to collect, validate, analyze, map and report environmental heavy-metal data — with
              transparent, reproducible calculations.
            </p>
            <div className="mt-3">
              <Typewriter />
            </div>
          </div>

          <FooterColumn title="Explore" links={EXPLORE} />
          <FooterColumn title="Capabilities" links={CAPABILITIES} />

          <div className="col-span-2 flex flex-wrap items-start justify-between gap-4 md:col-span-1 md:block">
            <FooterColumn title="Account" links={ACCOUNT} />

            {/* tagline as a mini timeline */}
            <div className="relative w-fit overflow-hidden rounded-lg md:mt-4 bg-white/6 px-2.5 py-2 ring-1 ring-white/12 backdrop-blur">
              <div className="pointer-events-none absolute -right-5 -top-5 h-12 w-12 animate-glow rounded-full bg-[#8fd05f]/25 blur-2xl" aria-hidden="true" />
              <ol className="relative space-y-1.5" aria-label="Better Data, Better Decisions, A Cleaner Planet">
                {/* connecting line with a travelling pulse */}
                <span className="absolute bottom-2.5 left-2.5 top-2.5 w-px rounded-full bg-linear-to-b from-sky via-[#3fb6a8] to-[#8fd05f] opacity-60" aria-hidden="true">
                  <span className="animate-travel absolute -left-0.5 h-1.25 w-1.25 rounded-full bg-white shadow-[0_0_10px_3px_rgba(159,227,255,0.8)]" />
                </span>
                {TAGLINE.map(([line, note, Icon, tone], i) => (
                  <li key={line} aria-hidden="true" className="group relative flex items-center gap-1.5">
                    <span className={`relative grid h-5 w-5 shrink-0 place-items-center rounded-full text-white shadow-md ring-2 ring-deep transition duration-300 group-hover:scale-110 ${tone}`}>
                      <Icon className="h-2.5 w-2.5" />
                    </span>
                    <span className="min-w-0 rounded-md px-1 py-px transition group-hover:bg-white/8">
                      <span
                        className="block animate-shimmer bg-[linear-gradient(90deg,#fff_0%,#fff_40%,#9fe3ff_50%,#fff_60%,#fff_100%)] bg-size-[200%_100%] bg-clip-text font-display text-[11.5px] font-semibold leading-tight text-transparent motion-reduce:bg-none motion-reduce:text-white"
                        style={{ animationDelay: `${i * -2}s` }}
                      >
                        {line}
                      </span>
                      <span className="block whitespace-nowrap text-[9px] leading-tight text-white/50">{note}</span>
                    </span>
                  </li>
                ))}
              </ol>
            </div>
          </div>
        </div>

        <div className="relative mx-auto flex max-w-370 flex-col items-center justify-between gap-1.5 border-t border-white/10 px-4 py-3 text-center text-[10px] text-white/55 sm:gap-3 sm:py-4 sm:text-[11px] sm:flex-row sm:px-6 sm:text-left lg:px-10 xl:px-16">
          <span>© {new Date().getFullYear()} MetalIndex · Heavy Metal Pollution Analysis &amp; Environmental Intelligence Platform</span>
          <span className="flex items-center gap-1.5">
            <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-[#8fd05f]" aria-hidden="true" />
            Development status: Active
          </span>
          <Link to="/photo-credits" className="text-white/75 underline underline-offset-2 transition hover:text-white">Photo credits</Link>
          <button
            type="button"
            onClick={() => window.scrollTo({ top: 0, behavior: 'smooth' })}
            className="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-white/10 text-white transition hover:-translate-y-0.5 hover:bg-leaf-600"
            aria-label="Back to top"
          >
            <ArrowUp className="h-3.5 w-3.5" />
          </button>
        </div>
      </div>
    </footer>
  )
}
