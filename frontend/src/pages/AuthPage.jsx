import { useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import {
  Eye,
  EyeOff,
  CheckCircle2,
  AlertCircle,
  ChevronDown,
  User,
  Mail,
  Lock,
  LockKeyhole,
  Building2,
  FlaskConical,
  UserCog,
  Globe,
  ArrowRight,
} from 'lucide-react'
import { LeafSprig } from '../components/illustrations/Leaf.jsx'
import { signIn } from '../auth.js'

// Self-service roles from the README (Admin accounts are created by administrators, not via sign-up).
const ROLES = [
  ['researcher', 'Researcher'],
  ['lab_analyst', 'Laboratory Analyst'],
  ['project_manager', 'Project Manager'],
  ['reviewer', 'Reviewer'],
  ['viewer', 'Viewer'],
]

const DEPARTMENTS = [
  'Environmental Science',
  'Environmental Engineering',
  'Chemistry',
  'Analytical Chemistry',
  'Geology',
  'Soil Science',
  'Hydrology',
  'Geography / GIS',
  'Public Health',
  'Toxicology',
]

// ISO 3166-1 alpha-2 codes; names come from the browser so they stay localized and current.
const REGION_CODES =
  'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW'.split(' ')

function useCountries() {
  return useMemo(() => {
    const names = new Intl.DisplayNames([navigator.language || 'en'], { type: 'region' })
    return REGION_CODES.map((code) => [code, names.of(code)]).sort((a, b) => a[1].localeCompare(b[1]))
  }, [])
}

const inputClass = (error) =>
  `peer w-full rounded-lg border bg-[#fbfdf8] py-2.5 pl-9.5 pr-3 text-[13.5px] text-ink sm:rounded-xl sm:py-2.5 sm:pl-10 sm:pr-4 sm:text-sm outline-none transition placeholder:text-ink/35 hover:border-ink/25 focus:bg-white focus:ring-4 ${
    error ? 'border-red-400 focus:border-red-500 focus:ring-red-500/15' : 'border-ink/12 focus:border-leaf-500 focus:ring-leaf-500/15'
  }`

function Field({ id, label, hint, error, optional, icon: Icon, children }) {
  return (
    <div className="group/field">
      <label htmlFor={id} className="mb-1 flex items-baseline justify-between text-[12px] font-semibold text-ink sm:text-[12.5px]">
        {label}
        {optional && <span className="rounded-full bg-mint px-2 py-0.5 text-[10px] font-medium text-ink/60">Optional</span>}
      </label>
      <div className="relative">
        {Icon && (
          <Icon
            className={`pointer-events-none absolute left-3 top-5.25 z-10 h-4 w-4 -translate-y-1/2 sm:left-3.5 transition-colors ${
              error ? 'text-red-500' : 'text-ink/40 group-focus-within/field:text-leaf-600'
            }`}
            aria-hidden="true"
          />
        )}
        {children}
      </div>
      {error ? (
        <p id={`${id}-error`} className="mt-1 flex items-center gap-1 text-[11px] text-red-600">
          <AlertCircle className="h-3.5 w-3.5" aria-hidden="true" /> {error}
        </p>
      ) : (
        hint && <p id={`${id}-hint`} className="mt-1 text-[11px] text-ink/55">{hint}</p>
      )}
    </div>
  )
}

function PasswordInput({ id, value, onChange, onBlur, error, autoComplete, describedBy }) {
  const [show, setShow] = useState(false)
  return (
    <div className="relative">
      <input
        id={id}
        name={id}
        type={show ? 'text' : 'password'}
        value={value}
        onChange={onChange}
        onBlur={onBlur}
        autoComplete={autoComplete}
        required
        aria-invalid={!!error}
        aria-describedby={describedBy}
        className={`${inputClass(error)} pr-12`}
      />
      <button
        type="button"
        onClick={() => setShow((s) => !s)}
        aria-label={show ? 'Hide password' : 'Show password'}
        className="absolute right-1.5 top-1/2 grid h-8 w-8 -translate-y-1/2 place-items-center rounded-lg text-ink/60 transition hover:bg-mint hover:text-ink"
      >
        {show ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
      </button>
    </div>
  )
}

function Select({ error, placeholder, filled, children, ...props }) {
  return (
    <div className="relative">
      <select required className={`${inputClass(error)} appearance-none pr-10 ${filled ? '' : 'text-ink/40'}`} {...props}>
        <option value="" disabled>{placeholder}</option>
        {children}
      </select>
      <ChevronDown className="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink/60" aria-hidden="true" />
    </div>
  )
}

function GroupTitle({ n, children }) {
  return (
    <div className="mb-2 mt-4 flex items-center gap-2.5 first:mt-0 sm:mb-2.5 sm:mt-5">
      <span className="grid h-5 w-5 place-items-center rounded-full bg-linear-to-br from-leaf-500 to-leaf-700 text-[10px] font-bold text-white shadow-sm">{n}</span>
      <h2 className="text-[10px] font-semibold uppercase tracking-[0.14em] text-ink">{children}</h2>
      <span className="h-px flex-1 bg-linear-to-r from-ink/15 to-transparent" aria-hidden="true" />
    </div>
  )
}

function SubmitButton({ children }) {
  return (
    <button
      type="submit"
      className="shine group mt-5 flex w-full items-center justify-center gap-2 rounded-full bg-linear-to-r from-leaf-600 to-leaf-700 py-3 font-display text-[15px] sm:mt-6 sm:text-base font-semibold text-white shadow-lg shadow-leaf-700/30 transition hover:-translate-y-0.5 hover:shadow-xl"
    >
      {children}
      <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" aria-hidden="true" />
    </button>
  )
}

function strength(pw) {
  let s = 0
  if (pw.length >= 8) s++
  if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) s++
  if (/\d/.test(pw)) s++
  if (/[^A-Za-z0-9]/.test(pw)) s++
  return s
}

const STRENGTH = [
  ['', 'bg-ink/10'],
  ['Weak', 'bg-red-400'],
  ['Fair', 'bg-amber-400'],
  ['Good', 'bg-leaf-400'],
  ['Strong', 'bg-leaf-600'],
]

const EMPTY = { name: '', email: '', password: '', confirm: '', organization: '', department: '', role: '', country: '' }

function validate(v) {
  const e = {}
  if (!v.name.trim()) e.name = 'Enter your full name.'
  if (!v.email.trim()) e.email = 'Enter your email address.'
  else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email)) e.email = 'Enter a valid email address.'
  if (!v.password) e.password = 'Create a password.'
  else if (v.password.length < 8) e.password = 'Use at least 8 characters.'
  if (!v.confirm) e.confirm = 'Confirm your password.'
  else if (v.confirm !== v.password) e.confirm = 'Passwords do not match.'
  if (!v.organization.trim()) e.organization = 'Enter your organization or institution.'
  if (!v.role) e.role = 'Select your research role.'
  if (!v.country) e.country = 'Select your country.'
  return e
}

function RegisterForm() {
  const countries = useCountries()
  const [values, setValues] = useState(EMPTY)
  const [touched, setTouched] = useState({})
  const [submitted, setSubmitted] = useState(false)
  const navigate = useNavigate()

  const errors = validate(values)
  const show = (k) => (touched[k] || submitted ? errors[k] : undefined)
  const bind = (k) => ({
    id: k,
    name: k,
    value: values[k],
    onChange: (e) => setValues((v) => ({ ...v, [k]: e.target.value })),
    onBlur: () => setTouched((t) => ({ ...t, [k]: true })),
    'aria-invalid': !!show(k),
    'aria-describedby': show(k) ? `${k}-error` : `${k}-hint`,
  })
  const pw = strength(values.password)

  return (
    <form
      noValidate
      className="mt-4 sm:mt-5"
      onSubmit={(e) => {
        e.preventDefault()
        setSubmitted(true)
        if (Object.keys(errors).length === 0) {
          signIn(values)
          navigate('/dashboard')
        }
        else document.getElementById(Object.keys(errors)[0])?.focus()
      }}
    >
      <GroupTitle n={1}>Account details</GroupTitle>
      <div className="grid gap-x-4 gap-y-3 sm:grid-cols-2 sm:gap-y-3.5">
        <Field id="name" label="Full Name" icon={User} error={show('name')}>
          <input type="text" autoComplete="name" required placeholder="Jane Doe" className={inputClass(show('name'))} {...bind('name')} />
        </Field>

        <Field id="email" label="Email Address" icon={Mail} error={show('email')}>
          <input type="email" autoComplete="email" required placeholder="name@institution.edu" className={inputClass(show('email'))} {...bind('email')} />
        </Field>

        <Field id="password" label="Password" icon={Lock} error={show('password')} hint="At least 8 characters. Mix cases, numbers and symbols.">
          <PasswordInput {...bind('password')} error={show('password')} autoComplete="new-password" describedBy={show('password') ? 'password-error' : 'password-hint password-strength'} />
          <div id="password-strength" className="mt-2 flex items-center gap-2" aria-live="polite">
            <div className="grid flex-1 grid-cols-4 gap-1" aria-hidden="true">
              {[1, 2, 3, 4].map((n) => (
                <span key={n} className={`h-1.5 rounded-full transition-colors ${pw >= n ? STRENGTH[pw][1] : 'bg-ink/10'}`} />
              ))}
            </div>
            {values.password && <span className="w-12 text-right text-[11px] font-medium text-ink/60">{STRENGTH[pw][0]}</span>}
          </div>
        </Field>

        <Field id="confirm" label="Confirm Password" icon={LockKeyhole} error={show('confirm')}>
          <PasswordInput {...bind('confirm')} error={show('confirm')} autoComplete="new-password" describedBy={show('confirm') ? 'confirm-error' : undefined} />
          {!show('confirm') && values.confirm && values.confirm === values.password && (
            <p className="mt-1.5 flex items-center gap-1 text-xs text-leaf-700">
              <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" /> Passwords match
            </p>
          )}
        </Field>
      </div>

      <GroupTitle n={2}>Research profile</GroupTitle>
      <div className="grid gap-x-4 gap-y-3 sm:grid-cols-2 sm:gap-y-3.5">
        <Field id="organization" label="Organization / Institution" icon={Building2} error={show('organization')} hint="University, laboratory or organization.">
          <input type="text" autoComplete="organization" required className={inputClass(show('organization'))} {...bind('organization')} />
        </Field>

        <Field id="department" label="Department" icon={FlaskConical} optional hint="e.g. Environmental Science, Chemistry.">
          <input type="text" list="department-options" className={inputClass(false)} {...bind('department')} />
          <datalist id="department-options">
            {DEPARTMENTS.map((d) => <option key={d} value={d} />)}
          </datalist>
        </Field>

        <Field id="role" label="Research Role" icon={UserCog} error={show('role')}>
          <Select error={show('role')} placeholder="Select your role" filled={!!values.role} {...bind('role')}>
            {ROLES.map(([v, l]) => <option key={v} value={v} className="text-ink">{l}</option>)}
          </Select>
        </Field>

        <Field id="country" label="Country" icon={Globe} error={show('country')}>
          <Select error={show('country')} placeholder="Select your country" filled={!!values.country} autoComplete="country" {...bind('country')}>
            {countries.map(([code, name]) => <option key={code} value={code} className="text-ink">{name}</option>)}
          </Select>
        </Field>
      </div>

      <SubmitButton>Create Account</SubmitButton>

    </form>
  )
}

function LoginForm() {
  const navigate = useNavigate()
  return (
    <form
      className="mt-5 space-y-3 sm:mt-8 sm:space-y-4"
      onSubmit={(e) => {
        e.preventDefault()
        const email = new FormData(e.currentTarget).get('email')
        signIn({ email })
        navigate('/dashboard')
      }}
    >
      <Field id="email" label="Email Address" icon={Mail}>
        <input id="email" name="email" type="email" autoComplete="email" required placeholder="name@institution.edu" className={inputClass(false)} />
      </Field>
      <Field id="password" label="Password" icon={Lock}>
        <PasswordInput id="password" autoComplete="current-password" required />
      </Field>
      <SubmitButton>Login</SubmitButton>
    </form>
  )
}

export default function AuthPage({ mode }) {
  const isLogin = mode === 'login'

  return (
    <section className={`relative flex flex-col justify-center overflow-hidden ${isLogin ? 'min-h-[calc(100svh-4rem)] sm:min-h-[calc(100svh-4.5rem)]' : ''}`}>
      <div className="absolute inset-0 -z-10 bg-[linear-gradient(180deg,#eef6ef,#f3e8cc)]" aria-hidden="true" />
      <div className="pointer-events-none absolute left-1/4 top-10 -z-10 h-80 w-80 rounded-full bg-[#cfe8b8] opacity-60 blur-3xl" aria-hidden="true" />
      {/* extra glows so the space around the card feels designed on small screens */}
      <div className="pointer-events-none absolute -left-16 top-1/3 -z-10 h-56 w-56 animate-glow rounded-full bg-[#cfe8b8] blur-3xl" aria-hidden="true" />
      <div className="pointer-events-none absolute -right-16 bottom-1/4 -z-10 h-56 w-56 animate-glow rounded-full bg-[#bfe3f2] blur-3xl [animation-delay:-2.5s]" aria-hidden="true" />
      <LeafSprig className="pointer-events-none absolute -bottom-4 -left-6 hidden h-64 w-52 origin-bottom-left sm:block rotate-12 animate-sway opacity-80" />
      <LeafSprig className="pointer-events-none absolute -bottom-4 -right-6 hidden h-64 w-52 origin-bottom-right sm:block -rotate-12 animate-sway opacity-80 [animation-delay:-2s]" flip />

      <div className={`mx-auto w-full px-4 pb-20 pt-8 sm:px-4 sm:py-16 sm:pb-24 ${isLogin ? 'max-w-md' : 'max-w-2xl'}`}>
        {/* gradient border */}
        <div className="animate-fade-up rounded-[22px] bg-linear-to-br sm:rounded-[28px] from-leaf-400/60 via-white to-sky/50 p-px shadow-[0_30px_80px_-30px_rgba(15,52,69,0.5)]">
          <div className="overflow-hidden rounded-[21px] bg-white sm:rounded-[27px]">

            <div className="flex flex-col justify-center px-5 py-7 sm:p-8">
              <h1 className="font-display text-[25px] font-bold text-ink sm:text-[26px]">{isLogin ? 'Welcome back' : 'Create your account'}</h1>
              <p className="mt-1 text-[12px] text-ink-soft sm:text-[13px]">
                {isLogin ? 'Log in to continue your environmental research.' : 'Join MetalIndex and start analyzing heavy-metal pollution data.'}
              </p>

              {isLogin ? <LoginForm /> : <RegisterForm />}

              <p className="mt-4 text-center text-[12px] text-ink-soft sm:mt-5 sm:text-[13px]">
                {isLogin ? "Don't have an account? " : 'Already registered? '}
                <Link to={isLogin ? '/register' : '/login'} className="font-semibold text-leaf-700 hover:underline">
                  {isLogin ? 'Register' : 'Login'}
                </Link>
              </p>
            </div>
          </div>
        </div>
      </div>
    </section>
  )
}
