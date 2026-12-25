import { useEffect, useRef, useState } from 'react'
import { Link, Navigate, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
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
  Loader2,
  MailCheck,
  ShieldAlert,
} from 'lucide-react'
import { acceptInvitation, forgotPassword, joinOrganization, login, logout, lookupInvitation, register, resendVerification, resetPassword, useAuth, verifyEmail } from '../auth.js'
import { apiError } from '../lib/api.js'
import { passwordProblem } from '../lib/password.js'
import { useCountries } from '../data/countries.js'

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

function PasswordInput({ id, name, value, onChange, onBlur, error, autoComplete, describedBy }) {
  const [show, setShow] = useState(false)
  return (
    <div className="relative">
      <input
        id={id}
        name={name || id}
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

function SubmitButton({ children, loading, type = 'submit', onClick }) {
  return (
    <button
      type={type}
      onClick={onClick}
      disabled={loading}
      aria-busy={loading}
      className="shine group mt-5 flex w-full items-center justify-center gap-2 rounded-full bg-linear-to-r from-leaf-600 to-leaf-700 py-3 font-display text-[15px] sm:mt-6 sm:text-base font-semibold text-white shadow-lg shadow-leaf-700/30 transition hover:-translate-y-0.5 hover:shadow-xl disabled:cursor-wait disabled:opacity-80 disabled:hover:translate-y-0"
    >
      {children}
      {loading ? (
        <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
      ) : (
        <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" aria-hidden="true" />
      )}
    </button>
  )
}

/** Success / error message from the API, announced to screen readers. */
function Alert({ kind = 'error', children }) {
  if (!children) return null
  const error = kind === 'error'
  const Icon = error ? AlertCircle : CheckCircle2
  return (
    <div
      role={error ? 'alert' : 'status'}
      className={`mt-4 flex items-start gap-2 rounded-xl px-3.5 py-2.5 text-[12.5px] leading-snug sm:text-[13px] ${
        error ? 'bg-red-50 text-red-700 ring-1 ring-red-200' : 'bg-mint text-leaf-700 ring-1 ring-leaf-500/25'
      }`}
    >
      <Icon className="mt-px h-4 w-4 shrink-0" aria-hidden="true" />
      <span>{children}</span>
    </div>
  )
}

function strength(pw) {
  let s = 0
  if (pw.length >= 12) s++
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

// Every role a visitor may ask for. Administrator is given by administrators only.
const ROLES = [
  ['viewer', 'Viewer', 'Reads approved projects, results, maps and reports.'],
  ['lab_analyst', 'Laboratory Analyst', 'Enters laboratory results and QA/QC.'],
  ['researcher', 'Researcher', 'Records sampling, runs analyses and writes reports.'],
  ['project_manager', 'Project Manager', 'Plans projects and approves data and reports.'],
]

const EMPTY = { name: '', email: '', password: '', confirm: '', organization: '', department: '', country: '' }

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

function validate(v) {
  const e = {}
  if (!v.name.trim()) e.name = 'Enter your full name.'
  if (!v.email.trim()) e.email = 'Enter your email address.'
  else if (!EMAIL_RE.test(v.email)) e.email = 'Enter a valid email address.'
  const pw = passwordProblem(v.password)
  if (pw) e.password = pw
  if (!v.confirm) e.confirm = 'Confirm your password.'
  else if (v.confirm !== v.password) e.confirm = 'Passwords do not match.'
  if (!v.organization.trim()) e.organization = 'Enter your organization or institution.'
  if (!v.country) e.country = 'Select your country.'
  return e
}

// API field names -> form field names.
const SERVER_FIELD = { password_confirmation: 'confirm' }
const fromServer = (errors) => Object.fromEntries(Object.entries(errors).map(([k, v]) => [SERVER_FIELD[k] || k, v]))

function RegisterForm() {
  const countries = useCountries()
  const [values, setValues] = useState({ ...EMPTY, requested_role: '' })
  const [touched, setTouched] = useState({})
  const [submitted, setSubmitted] = useState(false)
  const [serverErrors, setServerErrors] = useState({})
  const [failure, setFailure] = useState('')
  const [busy, setBusy] = useState(false)
  const navigate = useNavigate()

  const role = ROLES.find(([value]) => value === values.requested_role)
  const check = () => ({ ...validate(values), ...(role ? {} : { requested_role: 'Select your role.' }) })
  const errors = { ...serverErrors, ...check() }
  const show = (k) => (touched[k] || submitted ? errors[k] : undefined)
  const bind = (k) => ({
    id: k,
    name: k,
    value: values[k],
    onChange: (e) => {
      setValues((v) => ({ ...v, [k]: e.target.value }))
      setServerErrors(({ [k]: _drop, ...rest }) => rest)
    },
    onBlur: () => setTouched((t) => ({ ...t, [k]: true })),
    'aria-invalid': !!show(k),
    'aria-describedby': show(k) ? `${k}-error` : `${k}-hint`,
  })
  const pw = strength(values.password)

  return (
    <form
      noValidate
      className="mt-4 sm:mt-5"
      onSubmit={async (e) => {
        e.preventDefault()
        setSubmitted(true)
        setFailure('')
        const clientErrors = check()
        if (Object.keys(clientErrors).length) {
          document.getElementById(Object.keys(clientErrors)[0])?.focus()
          return
        }
        setBusy(true)
        try {
          const { name, email, password, confirm, organization, department, country, requested_role } = values
          const result = await register({ name, email, password, password_confirmation: confirm, organization, department, country, requested_role })
          navigate(result.data.authenticated ? '/dashboard' : '/login', {
            replace: true,
            state: { notice: result.message },
          })
        } catch (err) {
          const { message, errors: fieldErrors } = apiError(err)
          const mapped = fromServer(fieldErrors)
          setServerErrors(mapped)
          setFailure(Object.keys(mapped).length ? 'Please correct the highlighted fields.' : message)
          const first = Object.keys(mapped)[0]
          if (first) document.getElementById(first)?.focus()
        } finally {
          setBusy(false)
        }
      }}
    >
      <Alert>{failure}</Alert>
      <GroupTitle n={1}>Account details</GroupTitle>
      <div className="grid gap-x-4 gap-y-3 sm:grid-cols-2 sm:gap-y-3.5">
        <Field id="name" label="Full Name" icon={User} error={show('name')}>
          <input type="text" autoComplete="name" required placeholder="Jane Doe" className={inputClass(show('name'))} {...bind('name')} />
        </Field>

        <Field id="email" label="Email Address" icon={Mail} error={show('email')}>
          <input type="email" autoComplete="email" required placeholder="name@institution.edu" className={inputClass(show('email'))} {...bind('email')} />
        </Field>

        <Field id="password" label="Password" icon={Lock} error={show('password')} hint="At least 12 characters with upper- and lower-case letters, a number and a symbol.">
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

        <Field id="department" label="Department" icon={FlaskConical} optional error={show('department')} hint="e.g. Environmental Science, Chemistry.">
          <input type="text" list="department-options" className={inputClass(show('department'))} {...bind('department')} />
          <datalist id="department-options">
            {DEPARTMENTS.map((d) => <option key={d} value={d} />)}
          </datalist>
        </Field>

        <Field id="country" label="Country" icon={Globe} error={show('country')}>
          <Select error={show('country')} placeholder="Select your country" filled={!!values.country} autoComplete="country" {...bind('country')}>
            {countries.map(([code, name]) => <option key={code} value={code} className="text-ink">{name}</option>)}
          </Select>
        </Field>

        <Field
          id="requested_role"
          label="Role"
          icon={UserCog}
          error={show('requested_role')}
          hint={role && `${role[2]}${role[0] === 'viewer' ? '' : ' An administrator approves this role.'}`}
        >
          <Select error={show('requested_role')} placeholder="Select your role" filled={!!role} {...bind('requested_role')}>
            {ROLES.map(([value, label]) => <option key={value} value={value} className="text-ink">{label}</option>)}
          </Select>
        </Field>
      </div>

      <SubmitButton loading={busy}>Create Account</SubmitButton>

    </form>
  )
}

/** onDone: stay on this page after the login, e.g. to accept an invitation. */
function LoginForm({ email = '', onDone }) {
  const navigate = useNavigate()
  const location = useLocation()
  const [values, setValues] = useState({ email, password: '', remember: false })
  const [failure, setFailure] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const notice = location.state?.notice
  const warning = location.state?.warning

  const change = (k) => (e) => {
    const value = e.target.type === 'checkbox' ? e.target.checked : e.target.value
    setValues((v) => ({ ...v, [k]: value }))
    setFieldErrors({})
  }

  return (
    <form
      noValidate
      className="mt-5 space-y-3 sm:mt-8 sm:space-y-4"
      onSubmit={async (e) => {
        e.preventDefault()
        setFailure('')
        const errs = {}
        if (!EMAIL_RE.test(values.email.trim())) errs.email = 'Enter a valid email address.'
        if (!values.password) errs.password = 'Enter your password.'
        if (Object.keys(errs).length) {
          setFieldErrors(errs)
          document.getElementById(Object.keys(errs)[0])?.focus()
          return
        }
        setBusy(true)
        try {
          await login({ ...values, email: values.email.trim() })
          if (onDone) onDone()
          else navigate(location.state?.from || '/dashboard', { replace: true })
        } catch (err) {
          const { message, status } = apiError(err)
          // Credentials errors stay generic: never hint which field was wrong.
          setFailure(status === 422 ? 'These credentials do not match our records.' : message)
        } finally {
          setBusy(false)
        }
      }}
    >
      {notice && !failure && <Alert kind="success">{notice}</Alert>}
      <Alert>{failure || warning}</Alert>
      <Field id="email" label="Email Address" icon={Mail} error={fieldErrors.email}>
        <input
          id="email"
          name="email"
          type="email"
          autoComplete="email"
          required
          placeholder="name@institution.edu"
          value={values.email}
          onChange={change('email')}
          aria-invalid={!!fieldErrors.email}
          className={inputClass(fieldErrors.email)}
        />
      </Field>
      <Field id="password" label="Password" icon={Lock} error={fieldErrors.password}>
        <PasswordInput id="password" value={values.password} onChange={change('password')} error={fieldErrors.password} autoComplete="current-password" />
      </Field>
      <div className="flex items-center justify-between text-[12px] sm:text-[13px]">
        <label className="flex cursor-pointer items-center gap-2 text-ink-soft">
          <input type="checkbox" checked={values.remember} onChange={change('remember')} className="h-4 w-4 rounded border-ink/25 accent-leaf-600" />
          Remember me
        </label>
        <Link to="/forgot-password" className="font-semibold text-leaf-700 hover:underline">
          Forgot password?
        </Link>
      </div>
      <SubmitButton loading={busy}>Login</SubmitButton>
    </form>
  )
}

function ForgotPasswordForm() {
  const [email, setEmail] = useState('')
  const [error, setError] = useState('')
  const [sent, setSent] = useState('')
  const [busy, setBusy] = useState(false)

  return (
    <form
      noValidate
      className="mt-5 space-y-3 sm:mt-8 sm:space-y-4"
      onSubmit={async (e) => {
        e.preventDefault()
        setSent('')
        if (!EMAIL_RE.test(email.trim())) {
          setError('Enter a valid email address.')
          return
        }
        setError('')
        setBusy(true)
        try {
          setSent((await forgotPassword(email.trim())).message)
        } catch (err) {
          setError(apiError(err).message)
        } finally {
          setBusy(false)
        }
      }}
    >
      <Alert kind="success">{sent}</Alert>
      <Field id="email" label="Email Address" icon={Mail} error={error}>
        <input
          id="email"
          type="email"
          autoComplete="email"
          required
          placeholder="name@institution.edu"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          aria-invalid={!!error}
          className={inputClass(error)}
        />
      </Field>
      <SubmitButton loading={busy}>Send Reset Link</SubmitButton>
    </form>
  )
}

function ResetPasswordForm() {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const token = params.get('token') || ''
  const email = params.get('email') || ''
  const [values, setValues] = useState({ password: '', confirm: '' })
  const [errors, setErrors] = useState({})
  const [failure, setFailure] = useState('')
  const [busy, setBusy] = useState(false)
  const pw = strength(values.password)

  if (!token || !email) {
    return (
      <>
        <Alert>This password reset link is incomplete. Please request a new one.</Alert>
        <Link to="/forgot-password" className="mt-5 block text-center font-semibold text-leaf-700 hover:underline">
          Request a new reset link
        </Link>
      </>
    )
  }

  const change = (k) => (e) => {
    setValues((v) => ({ ...v, [k]: e.target.value }))
    setErrors({})
  }

  return (
    <form
      noValidate
      className="mt-5 space-y-3 sm:mt-8 sm:space-y-4"
      onSubmit={async (e) => {
        e.preventDefault()
        setFailure('')
        const errs = {}
        const problem = passwordProblem(values.password)
        if (problem) errs.password = problem
        if (values.confirm !== values.password) errs.confirm = 'Passwords do not match.'
        if (Object.keys(errs).length) {
          setErrors(errs)
          return
        }
        setBusy(true)
        try {
          const result = await resetPassword({ token, email, password: values.password, password_confirmation: values.confirm })
          navigate('/login', { replace: true, state: { notice: result.message } })
        } catch (err) {
          const { message, errors: fieldErrors } = apiError(err)
          const mapped = fromServer(fieldErrors)
          setErrors(mapped)
          setFailure(mapped.token || mapped.email || (mapped.password ? '' : message))
        } finally {
          setBusy(false)
        }
      }}
    >
      <Alert>{failure}</Alert>
      <p className="rounded-xl bg-mint/70 px-3.5 py-2.5 text-[12px] text-ink/70">
        Resetting the password for <strong className="text-ink">{email}</strong>
      </p>
      <Field id="password" label="New Password" icon={Lock} error={errors.password} hint="At least 12 characters with upper- and lower-case letters, a number and a symbol.">
        <PasswordInput id="password" value={values.password} onChange={change('password')} error={errors.password} autoComplete="new-password" />
        <div className="mt-2 grid grid-cols-4 gap-1" aria-hidden="true">
          {[1, 2, 3, 4].map((n) => (
            <span key={n} className={`h-1.5 rounded-full transition-colors ${pw >= n ? STRENGTH[pw][1] : 'bg-ink/10'}`} />
          ))}
        </div>
      </Field>
      <Field id="confirm" label="Confirm New Password" icon={LockKeyhole} error={errors.confirm}>
        <PasswordInput id="confirm" value={values.confirm} onChange={change('confirm')} error={errors.confirm} autoComplete="new-password" />
      </Field>
      <SubmitButton loading={busy}>Reset Password</SubmitButton>
      {failure && (
        <Link to="/forgot-password" className="block text-center text-[13px] font-semibold text-leaf-700 hover:underline">
          Request a new reset link
        </Link>
      )}
    </form>
  )
}

function VerifyEmailPanel() {
  const [params] = useSearchParams()
  const { user } = useAuth()
  const [state, setState] = useState({ phase: 'verifying', message: '' })
  const [resend, setResend] = useState({ busy: false, message: '', error: '' })
  const started = useRef(false)

  useEffect(() => {
    // Strict Mode runs effects twice in development; verify only once.
    if (started.current) return
    started.current = true
    const link = Object.fromEntries(['id', 'hash', 'expires', 'signature'].map((k) => [k, params.get(k)]))
    if (Object.values(link).some((v) => !v)) {
      setState({ phase: 'error', message: 'This verification link is incomplete. Request a new verification email.' })
      return
    }
    verifyEmail(link, params.get('change') === '1')
      .then((r) => setState({ phase: 'done', message: r.message }))
      .catch((err) => setState({ phase: 'error', message: apiError(err).message }))
  }, [params])

  const sendAgain = async () => {
    setResend({ busy: true, message: '', error: '' })
    try {
      setResend({ busy: false, message: (await resendVerification()).message, error: '' })
    } catch (err) {
      setResend({ busy: false, message: '', error: apiError(err).message })
    }
  }

  if (state.phase === 'verifying') {
    return (
      <p className="mt-6 flex items-center justify-center gap-2 text-[14px] text-ink-soft" role="status">
        <Loader2 className="h-5 w-5 animate-spin text-leaf-600" aria-hidden="true" /> Verifying your email address...
      </p>
    )
  }

  const ok = state.phase === 'done'
  const Icon = ok ? MailCheck : ShieldAlert
  return (
    <div className="mt-5 text-center">
      <span className={`mx-auto grid h-14 w-14 place-items-center rounded-full ${ok ? 'bg-mint text-leaf-700' : 'bg-red-50 text-red-600'}`}>
        <Icon className="h-7 w-7" aria-hidden="true" />
      </span>
      <p className={`mt-4 text-[14px] ${ok ? 'text-ink' : 'text-red-700'}`} role={ok ? 'status' : 'alert'}>{state.message}</p>
      <div className="mt-6 flex flex-col items-center gap-3">
        <Link
          to={user ? '/dashboard' : '/login'}
          className="inline-flex items-center gap-2 rounded-full bg-linear-to-r from-leaf-600 to-leaf-700 px-6 py-2.5 font-semibold text-white shadow-lg shadow-leaf-700/30"
        >
          {user ? 'Go to dashboard' : 'Log in'} <ArrowRight className="h-4 w-4" aria-hidden="true" />
        </Link>
        {!ok && user && !user.emailVerified && (
          <button type="button" onClick={sendAgain} disabled={resend.busy} className="text-[13px] font-semibold text-leaf-700 hover:underline disabled:opacity-60">
            {resend.busy ? 'Sending...' : 'Send a new verification email'}
          </button>
        )}
        <Alert kind="success">{resend.message}</Alert>
        <Alert>{resend.error}</Alert>
      </div>
    </div>
  )
}

/** For people who already have an account: log in here if needed, then join. The token never leaves this page. */
function JoinOrganization({ token, invitation }) {
  const { user } = useAuth()
  const navigate = useNavigate()
  const [failure, setFailure] = useState('')
  const [busy, setBusy] = useState(false)
  const { email, organization, role_label: role } = invitation
  const other = user && user.email.toLowerCase() !== email.toLowerCase()

  const run = async (action) => {
    setBusy(true)
    setFailure('')
    try {
      await action()
    } catch (err) {
      setFailure(apiError(err).message)
    }
    setBusy(false)
  }

  return (
    <div className="mt-5 space-y-4">
      <p className="rounded-xl bg-mint/70 px-3.5 py-2.5 text-[13px] text-ink/75">
        <strong className="break-all text-ink">{email}</strong> is invited to <strong className="text-ink">{organization}</strong> as <strong className="text-ink">{role}</strong>.
      </p>
      <Alert>{failure}</Alert>
      {!user && (
        <>
          <p className="text-[13px] text-ink-soft">You have a MetalIndex account. Log in to accept.</p>
          <LoginForm email={email} onDone={() => {}} />
        </>
      )}
      {other && (
        <>
          <p className="text-[13px] text-ink-soft">This invitation was sent to another email address. You are logged in as <strong className="break-all text-ink">{user.email}</strong>.</p>
          <SubmitButton type="button" loading={busy} onClick={() => run(logout)}>Log out and use the other account</SubmitButton>
        </>
      )}
      {user && !other && (
        <SubmitButton type="button" loading={busy} onClick={() => run(async () => navigate(`/dashboard/organizations/${await joinOrganization(token)}`, { replace: true }))}>
          {`Join ${organization}`}
        </SubmitButton>
      )}
    </div>
  )
}

function AcceptInvitationForm() {
  // The token sits in the #fragment, which browsers never send to a server.
  // Read it once, then remove it from the address bar and history.
  const { hash } = useLocation()
  const [token] = useState(() => new URLSearchParams(hash.slice(1)).get('token') || '')
  const navigate = useNavigate()
  const countries = useCountries()
  const [invitation, setInvitation] = useState(null)
  const [invalid, setInvalid] = useState(token ? '' : 'This invitation link is incomplete. Copy the whole link from the email.')
  const [values, setValues] = useState({ ...EMPTY })
  const [errors, setErrors] = useState({})
  const [failure, setFailure] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    if (!token) return
    window.history.replaceState(window.history.state, '', window.location.pathname)
    lookupInvitation(token)
      .then(setInvitation)
      .catch((err) => setInvalid(apiError(err).message))
  }, [token])

  if (invalid) {
    return (
      <>
        <Alert>{invalid}</Alert>
        <Link to="/login" className="mt-5 block text-center font-semibold text-leaf-700 hover:underline">Go to login</Link>
      </>
    )
  }
  if (!invitation) {
    return (
      <p className="mt-6 flex items-center justify-center gap-2 text-[14px] text-ink-soft" role="status">
        <Loader2 className="h-5 w-5 animate-spin text-leaf-600" aria-hidden="true" /> Checking your invitation...
      </p>
    )
  }

  if (invitation.organization && invitation.has_account) return <JoinOrganization token={token} invitation={invitation} />

  const bind = (k) => ({
    id: k,
    name: k,
    value: values[k],
    onChange: (e) => {
      setValues((v) => ({ ...v, [k]: e.target.value }))
      setErrors(({ [k]: _drop, ...rest }) => rest)
    },
    'aria-invalid': !!errors[k],
  })

  return (
    <form
      noValidate
      className="mt-5 space-y-3 sm:space-y-4"
      onSubmit={async (e) => {
        e.preventDefault()
        setFailure('')
        const errs = validate({ ...values, email: invitation.email })
        setErrors(errs)
        if (Object.keys(errs).length) {
          document.getElementById(Object.keys(errs)[0])?.focus()
          return
        }
        setBusy(true)
        try {
          const { name, password, confirm, organization, department, country } = values
          await acceptInvitation({ token, name, password, password_confirmation: confirm, organization, department, country })
          navigate('/dashboard', { replace: true })
        } catch (err) {
          const { message, errors: fieldErrors } = apiError(err)
          setErrors(fromServer(fieldErrors))
          setFailure(Object.keys(fieldErrors).length ? 'Please correct the highlighted fields.' : message)
          setBusy(false)
        }
      }}
    >
      <Alert>{failure}</Alert>
      <p className="rounded-xl bg-mint/70 px-3.5 py-2.5 text-[12.5px] text-ink/75">
        <strong className="break-all text-ink">{invitation.email}</strong> joins {invitation.organization && <><strong className="text-ink">{invitation.organization}</strong> </>}as <strong className="text-ink">{invitation.role_label}</strong>.
      </p>
      <Field id="name" label="Full Name" icon={User} error={errors.name}>
        <input type="text" autoComplete="name" className={inputClass(errors.name)} {...bind('name')} />
      </Field>
      <Field id="password" label="Password" icon={Lock} error={errors.password} hint="At least 12 characters with upper- and lower-case letters, a number and a symbol.">
        <PasswordInput {...bind('password')} error={errors.password} autoComplete="new-password" />
      </Field>
      <Field id="confirm" label="Confirm Password" icon={LockKeyhole} error={errors.confirm}>
        <PasswordInput {...bind('confirm')} error={errors.confirm} autoComplete="new-password" />
      </Field>
      <Field id="organization" label="Organization / Institution" icon={Building2} error={errors.organization}>
        <input type="text" autoComplete="organization" className={inputClass(errors.organization)} {...bind('organization')} />
      </Field>
      <Field id="department" label="Department" icon={FlaskConical} optional error={errors.department}>
        <input type="text" className={inputClass(errors.department)} {...bind('department')} />
      </Field>
      <Field id="country" label="Country" icon={Globe} error={errors.country}>
        <Select error={errors.country} placeholder="Select your country" filled={!!values.country} autoComplete="country" {...bind('country')}>
          {countries.map(([code, name]) => <option key={code} value={code} className="text-ink">{name}</option>)}
        </Select>
      </Field>
      <SubmitButton loading={busy}>Create Account</SubmitButton>
    </form>
  )
}

const COPY = {
  login: ['Welcome back', 'Log in to continue your environmental research.'],
  register: ['Create your account', 'Join MetalIndex and start analyzing heavy-metal pollution data.'],
  forgot: ['Forgot your password?', "Enter your account's email address and we'll send you a link to choose a new password."],
  reset: ['Choose a new password', 'Your new password replaces the old one and signs out your other sessions.'],
  invite: ['Accept your invitation', 'One more step and you can start working.'],
  verify: ['Email verification', 'Confirming the email address of your MetalIndex account.'],
}

export default function AuthPage({ mode }) {
  const isLogin = mode === 'login'
  const compact = mode !== 'register'
  const { status, user } = useAuth()
  const [title, subtitle] = COPY[mode]

  // Signed-in users have no business on the login / register pages.
  if (status === 'ready' && user && (mode === 'login' || mode === 'register')) return <Navigate to="/dashboard" replace />

  return (
    <section className={`relative flex flex-col justify-center overflow-hidden ${compact ? 'min-h-[calc(100svh-4rem)] sm:min-h-[calc(100svh-4.5rem)]' : ''}`}>
      <div className="absolute inset-0 -z-10 bg-[linear-gradient(180deg,#eef6ef,#f3e8cc)]" aria-hidden="true" />
      <div className="pointer-events-none absolute left-1/4 top-10 -z-10 h-80 w-80 rounded-full bg-[#cfe8b8] opacity-60 blur-3xl" aria-hidden="true" />
      {/* extra glows so the space around the card feels designed on small screens */}
      <div className="pointer-events-none absolute -left-16 top-1/3 -z-10 h-56 w-56 animate-glow rounded-full bg-[#cfe8b8] blur-3xl" aria-hidden="true" />
      <div className="pointer-events-none absolute -right-16 bottom-1/4 -z-10 h-56 w-56 animate-glow rounded-full bg-[#bfe3f2] blur-3xl [animation-delay:-2.5s]" aria-hidden="true" />

      <div className={`mx-auto w-full px-4 pb-20 pt-8 sm:px-4 sm:py-16 sm:pb-24 ${compact ? 'max-w-md' : 'max-w-2xl'}`}>
        {/* gradient border */}
        <div className="animate-fade-up rounded-[22px] bg-linear-to-br sm:rounded-[28px] from-leaf-400/60 via-white to-sky/50 p-px shadow-[0_30px_80px_-30px_rgba(15,52,69,0.5)]">
          <div className="overflow-hidden rounded-[21px] bg-white sm:rounded-[27px]">

            <div className="flex flex-col justify-center px-5 py-7 sm:p-8">
              <h1 className="font-display text-[25px] font-bold text-ink sm:text-[26px]">{title}</h1>
              <p className="mt-1 text-[12px] text-ink-soft sm:text-[13px]">{subtitle}</p>

              {mode === 'login' && <LoginForm />}
              {mode === 'register' && <RegisterForm />}
              {mode === 'forgot' && <ForgotPasswordForm />}
              {mode === 'reset' && <ResetPasswordForm />}
              {mode === 'invite' && <AcceptInvitationForm />}
              {mode === 'verify' && <VerifyEmailPanel />}

              {mode !== 'verify' && mode !== 'invite' && (
                <p className="mt-4 text-center text-[12px] text-ink-soft sm:mt-5 sm:text-[13px]">
                  {isLogin ? "Don't have an account? " : mode === 'register' ? 'Already registered? ' : 'Remembered it? '}
                  <Link to={isLogin ? '/register' : '/login'} className="font-semibold text-leaf-700 hover:underline">
                    {isLogin ? 'Register' : 'Login'}
                  </Link>
                </p>
              )}
            </div>
          </div>
        </div>
      </div>
    </section>
  )
}
