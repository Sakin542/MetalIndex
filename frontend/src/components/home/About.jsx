import { useEffect, useState } from 'react'
import { Microscope, FlaskConical, Kanban, ClipboardCheck, ShieldCheck, Eye, Check, Plus, ArrowRight } from 'lucide-react'
import Reveal from '../Reveal.jsx'
import AnimatedHeading from '../AnimatedHeading.jsx'
import { LeafSprig } from '../illustrations/Leaf.jsx'
import DataStack from '../illustrations/DataStack.jsx'
import { Card } from './Coverage.jsx'
import WhySection from './WhySection.jsx'

// User roles and what each can do, as listed in the README.
const ROLES = [
  ['Researcher', Microscope, ['Projects', 'Sampling', 'Datasets', 'Statistics', 'GIS', 'Pollution indices', 'Reports', 'Research notebook']],
  ['Lab Analyst', FlaskConical, ['Samples', 'Measurements', 'Laboratory methods', 'Instruments', 'QA/QC', 'Calibration', 'Results']],
  ['Project Manager', Kanban, ['Projects', 'Teams', 'Tasks', 'Approvals', 'Progress', 'Reports']],
  ['Reviewer', ClipboardCheck, ['Review results', 'Comment', 'Request revision', 'Approve analysis', 'Review reports']],
  ['Admin', ShieldCheck, ['System configuration', 'User management', 'Roles & permissions', 'Organizations', 'Standards', 'Audit logs', 'System monitoring']],
  ['Viewer', Eye, ['Authorized projects', 'Dashboards', 'Maps', 'Reports']],
]

// The README's data reproducibility model.
const REPRO = ['Dataset version', 'Methodology version', 'Formula version', 'Reference values', 'Parameters', 'Software version', 'User', 'Timestamp']

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches
const ROLE_MS = 3600

function RoleExplorer() {
  const [active, setActive] = useState(0)
  const [hovering, setHovering] = useState(false)
  const [pinned, setPinned] = useState(false)
  const [name] = ROLES[active]
  const cycling = !hovering && !pinned

  // Step through the roles; hovering pauses, choosing a role stops the cycle.
  useEffect(() => {
    if (!cycling || reducedMotion()) return
    const t = setTimeout(() => setActive((a) => (a + 1) % ROLES.length), ROLE_MS)
    return () => clearTimeout(t)
  }, [cycling, active])

  return (
    <div onMouseEnter={() => setHovering(true)} onMouseLeave={() => setHovering(false)}>
      <Card>
        <p className="mb-3 text-[10px] font-semibold uppercase tracking-[0.18em] text-ink/60">Built for every role</p>
        <div role="tablist" aria-label="User roles" className="flex flex-wrap gap-1.5">
          {ROLES.map(([role, Icon], i) => (
            <button
              key={role}
              role="tab"
              aria-selected={i === active}
              onClick={() => {
                setActive(i)
                setPinned(true)
              }}
              className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[11.5px] font-semibold transition duration-300 ${
                i === active
                  ? 'shine bg-linear-to-r from-leaf-600 to-[#0b7a86] text-white shadow-md shadow-leaf-700/20'
                  : 'bg-white text-ink/70 shadow-sm ring-1 ring-ink/8 hover:-translate-y-0.5 hover:text-ink'
              }`}
            >
              <Icon className="h-3.5 w-3.5" aria-hidden="true" />
              {role}
            </button>
          ))}
        </div>

        <div role="tabpanel" aria-label={`${name} works with`} className="relative mt-4 overflow-hidden rounded-xl bg-[#f1f8ec] p-3.5 ring-1 ring-leaf-500/15">
          <p key={`t-${name}`} className="animate-fade-up text-[12px] text-ink/60">
            A <span className="font-semibold text-ink">{name}</span> works with:
          </p>
          {/* every role's list shares one grid cell, so the panel is always as tall as the longest list and the page never jumps */}
          <div className="mt-2.5 grid">
            {ROLES.map(([roleName, , list], r) => {
              const on = r === active
              return (
                <ul
                  key={on ? `${roleName}-on` : roleName}
                  aria-hidden={!on || undefined}
                  className={`col-start-1 row-start-1 grid grid-cols-2 content-start gap-2 sm:grid-cols-3 ${on ? '' : 'invisible'}`}
                >
                  {list.map((a, i) => (
                    <li
                      key={a}
                      className={`${on ? 'animate-pop' : ''} flex items-center gap-1.5 rounded-lg bg-white px-2.5 py-1.5 text-[12px] font-medium text-ink shadow-sm ring-1 ring-ink/6 transition hover:-translate-y-0.5 hover:shadow-md`}
                      style={{ animationDelay: `${i * 60}ms` }}
                    >
                      <span className="grid h-4 w-4 shrink-0 place-items-center rounded-full bg-leaf-600 text-white">
                        <Check className="h-2.5 w-2.5" strokeWidth={3.5} aria-hidden="true" />
                      </span>
                      {a}
                    </li>
                  ))}
                </ul>
              )
            })}
          </div>
          {/* time until the next role */}
          {cycling && (
            <span
              key={`p-${active}`}
              className="absolute inset-x-0 bottom-0 h-0.5 origin-left bg-linear-to-r from-leaf-600 to-sky motion-reduce:hidden"
              style={{ animation: `progress-fill ${ROLE_MS}ms linear forwards` }}
              aria-hidden="true"
            />
          )}
        </div>
      </Card>
    </div>
  )
}

function ReproModel() {
  const [step, setStep] = useState(REPRO.length + 1)

  // Light the chain up one tag at a time, then the result, then start again.
  useEffect(() => {
    if (reducedMotion()) return
    const t = setTimeout(() => setStep((s) => (s > REPRO.length + 1 ? 0 : s + 1)), step > REPRO.length ? 1800 : 450)
    return () => clearTimeout(t)
  }, [step])

  const done = step > REPRO.length

  return (
    <Card className="mt-5">
      <p className="mb-3 text-[10px] font-semibold uppercase tracking-[0.18em] text-ink/60">Reproducibility model</p>
      <ol className="flex flex-wrap items-center gap-x-1.5 gap-y-2" aria-label="Reproducibility model">
        {REPRO.map((r, i) => {
          const lit = i < step
          return (
            <li key={r} className="flex items-center gap-1.5">
              <span
                className={`rounded-md px-2 py-0.5 text-[11px] font-medium shadow-sm ring-1 transition duration-300 ${
                  lit ? 'bg-leaf-600 text-white ring-leaf-600 shadow-leaf-700/20' : 'bg-white text-ink/80 ring-ink/8'
                } ${i === step - 1 && !done ? 'scale-110' : ''}`}
              >
                {r}
              </span>
              {i < REPRO.length - 1 && <Plus className={`h-3 w-3 transition-colors duration-300 ${lit ? 'text-leaf-600' : 'text-leaf-600/40'}`} aria-hidden="true" />}
            </li>
          )
        })}
        <li className="flex items-center gap-1.5">
          <ArrowRight className={`h-3.5 w-3.5 transition duration-300 ${done ? 'translate-x-1 text-leaf-600' : 'text-leaf-600/40'}`} aria-hidden="true" />
          <span
            className={`bg-linear-to-r from-leaf-600 via-[#0b7a86] to-sky bg-clip-text font-display text-[15px] font-bold text-transparent transition duration-500 ${
              done ? 'scale-105 drop-shadow-[0_0_10px_rgba(74,134,44,0.45)]' : 'opacity-60'
            } inline-block`}
          >
            Reproducible analysis
          </span>
        </li>
      </ol>
    </Card>
  )
}

export default function About() {
  return (
    <section id="about" aria-labelledby="about-heading" className="relative scroll-mt-24 overflow-hidden pb-28 pt-14">
      <div className="pointer-events-none absolute -left-24 top-10 -z-10 h-96 w-96 rounded-full bg-[#cfe8b8] opacity-50 blur-3xl" aria-hidden="true" />
      <div className="pointer-events-none absolute -right-24 bottom-24 -z-10 h-96 w-96 rounded-full bg-[#bfe3f2] opacity-50 blur-3xl" aria-hidden="true" />
      <LeafSprig className="pointer-events-none absolute bottom-16 right-0 hidden h-28 w-24 origin-bottom-right -rotate-12 animate-sway opacity-80 md:block" flip />

      <div className="mx-auto grid max-w-370 gap-10 px-4 sm:px-6 lg:grid-cols-12 lg:items-center lg:gap-14 lg:px-10">
        <Reveal className="lg:col-span-6">
          <div className="flex items-center gap-4">
            <DataStack className="hidden h-16 w-16 shrink-0 sm:block lg:h-20 lg:w-20" />
            <div>
              <p className="text-[10px] font-semibold uppercase tracking-[0.18em] text-leaf-700">About MetalIndex</p>
              <AnimatedHeading
                id="about-heading"
                className="mt-1 font-display text-[28px] font-bold leading-[1.1] text-ink sm:text-[34px]"
                parts={[['Environmental data'], ['→ scientific intelligence', true]]}
              />
            </div>
          </div>
          <p className="mt-5 text-[13px] leading-relaxed text-ink/70">
            Environmental heavy-metal datasets come from many sampling sites, laboratories, instruments, dates and analytical methods.{' '}
            <strong className="font-semibold text-ink">MetalIndex brings them into one structured ecosystem</strong>, transforming raw
            measurements into reproducible, reviewable environmental intelligence.
          </p>
          <p className="mt-3 text-[13px] leading-relaxed text-ink/70">
            It connects researchers, laboratory analysts, field teams, project managers, reviewers, consultants and academic institutions —
            so everyone works from the same validated data, the same methodology and the same audit trail.
          </p>
          <blockquote className="relative mt-5 border-l-2 border-leaf-600 pl-4">
            <span className="absolute -left-1 -top-4 font-display text-5xl leading-none text-leaf-600/15" aria-hidden="true">“</span>
            <p className="font-display text-[15px] font-medium leading-snug text-ink">
              MetalIndex does not assume one formula fits every study — every calculation keeps its method, version and parameters.
            </p>
          </blockquote>
        </Reveal>

        <div className="lg:col-span-6">
          <Reveal delay={100}>
            <RoleExplorer />
            <ReproModel />
          </Reveal>
        </div>
      </div>

      <div className="mx-auto max-w-370 px-4 sm:px-6 lg:px-10">
        <WhySection />
      </div>
    </section>
  )
}
