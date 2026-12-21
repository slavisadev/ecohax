import { useQuery } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { Link, Navigate, useLocation, useNavigate, useSearchParams } from 'react-router'
import { Logo } from '../components/Logo'
import { Spinner } from '../components/ui'
import { ApiError, errorMessage, get, post } from '../lib/api'
import { useAuthProviders } from '../lib/queries'
import { useResetSession } from '../lib/session'

/** Sign-in pages: the form on the left, the creek and the fox beside it on wide screens. */
function AuthFrame({ title, intro, children }: { title: string; intro?: string; children: React.ReactNode }) {
  return (
    <div className="grid min-h-svh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
      <div className="flex flex-col px-5 py-6 sm:px-10 lg:px-16 lg:py-10">
        <Link to="/welcome" aria-label="ecohax" className="self-start">
          <Logo />
        </Link>
        <div className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-8">
          <h1 className="m-0 font-display text-4xl font-extrabold tracking-tight">{title}</h1>
          {intro && <p className="mt-2 text-charcoal/70">{intro}</p>}
          <div className="mt-6">{children}</div>
        </div>
      </div>
      <div className="relative hidden overflow-hidden bg-ink lg:block" aria-hidden="true">
        <img src="/landing/creek.webp" alt="" className="absolute inset-0 h-full w-full object-cover" />
        <div className="absolute inset-0 bg-gradient-to-t from-ink via-ink/40 to-ink/10" />
        <img src="/landing/map.webp" alt="" className="bob absolute bottom-40 right-16 w-56" />
        <p className="absolute inset-x-12 bottom-12 m-0 font-display text-5xl font-extrabold leading-none tracking-tight text-white">
          Hack your habits. <span className="text-lime">Level up for real.</span>
        </p>
      </div>
    </div>
  )
}

const GOOGLE_ERRORS: Record<string, string> = {
  google_cancelled: 'Google sign-in was cancelled.',
  google_unverified: 'Google has not verified that email address, so it cannot be used to sign in.',
  google_conflict: 'That email belongs to an account that is linked to a different Google account.',
  account_blocked: 'This account cannot sign in.',
}

/** "Continue with Google", shown only when the server has Google keys. */
function GoogleButton() {
  const providers = useAuthProviders()
  if (!providers.data?.google) return null
  return (
    <>
      <a href="/api/v1/auth/google" className="btn-ghost w-full">
        <svg viewBox="0 0 48 48" className="h-5 w-5" aria-hidden="true">
          <path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.2C12.4 13.6 17.7 9.5 24 9.5z" />
          <path fill="#4285F4" d="M46.6 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.2 5.5-4.8 7.2l7.7 6c4.5-4.2 7-10.3 7-17.7z" />
          <path fill="#FBBC05" d="M10.5 28.6A14.5 14.5 0 0 1 9.7 24c0-1.6.300-3.1.800-4.6l-7.9-6.2A24 24 0 0 0 0 24c0 3.9.900 7.5 2.6 10.8l7.9-6.2z" />
          <path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.7-6c-2.2 1.4-4.9 2.3-8.2 2.3-6.3 0-11.6-4.2-13.5-9.9l-7.9 6.2C6.5 42.6 14.6 48 24 48z" />
        </svg>
        Continue with Google
      </a>
      <div className="my-5 flex items-center gap-3 text-sm text-charcoal/50" role="separator">
        <span className="h-px flex-1 bg-stone" />
        or
        <span className="h-px flex-1 bg-stone" />
      </div>
    </>
  )
}

export function Login() {
  const [login, setLogin] = useState('')
  const [password, setPassword] = useState('')
  const [params] = useSearchParams()
  const outside = params.get('error')
  const [error, setError] = useState<string | null>(outside ? (GOOGLE_ERRORS[outside] ?? 'Google sign-in did not work. Please try again.') : null)
  const [busy, setBusy] = useState(false)
  const reset = useResetSession()
  const navigate = useNavigate()
  const from = (useLocation().state as { from?: string } | null)?.from ?? '/'

  async function submit(e: FormEvent) {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      await post('/auth/login', { login, password })
      await reset()
      navigate(from, { replace: true })
    } catch (err) {
      setError(err instanceof ApiError && err.status === 401 ? 'Wrong username/email or password' : errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthFrame title="Welcome back" intro="Your quests are where you left them.">
      <GoogleButton />
      <form onSubmit={submit} className="flex flex-col gap-4">
        <div>
          <label className="label" htmlFor="login">
            Email or username
          </label>
          <input id="login" className="input" autoComplete="username" value={login} onChange={(e) => setLogin(e.target.value)} required />
        </div>
        <div>
          <label className="label" htmlFor="password">
            Password
          </label>
          <input id="password" type="password" className="input" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
        </div>
        {error && <p className="text-sm font-semibold text-danger" role="alert">{error}</p>}
        <button className="btn-primary" disabled={busy}>
          {busy ? 'Signing in…' : 'Sign in'}
        </button>
      </form>
      <p className="mt-6 text-sm">
        New here?{' '}
        <Link to="/register" className="font-bold text-forest underline">
          Create an account
        </Link>
      </p>
    </AuthFrame>
  )
}

const USERNAME_RULE = { pattern: '[A-Za-z0-9_]{3,24}', title: '3–24 letters, numbers or underscores' }
const ADULT_TEXT = 'I am 18 or older. ecohax is for adults only during the beta.'

export function Register() {
  const [form, setForm] = useState({ email: '', username: '', displayName: '', password: '', adult: false })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const reset = useResetSession()
  const navigate = useNavigate()
  const set = (k: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement>) =>
    setForm((f) => ({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value }))

  async function submit(e: FormEvent) {
    e.preventDefault()
    setBusy(true)
    setError(null)
    setErrors({})
    try {
      await post('/auth/register', {
        ...form,
        displayName: form.displayName || undefined,
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
      })
      await reset()
      navigate('/onboarding', { replace: true })
    } catch (err) {
      if (err instanceof ApiError && err.fields) setErrors(err.fields)
      else setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  const field = (k: 'email' | 'username' | 'displayName' | 'password', label: string, props: React.InputHTMLAttributes<HTMLInputElement>) => (
    <div>
      <label className="label" htmlFor={k}>
        {label}
      </label>
      <input id={k} className="input" value={form[k]} onChange={set(k)} aria-invalid={!!errors[k]} {...props} />
      {errors[k] && <p className="mt-1 text-xs font-semibold text-danger">{errors[k]}</p>}
    </div>
  )

  return (
    <AuthFrame title="Create your hero" intro="Free to play. Takes about a minute.">
      <GoogleButton />
      <form onSubmit={submit} className="flex flex-col gap-4">
        {field('email', 'Email', { type: 'email', autoComplete: 'email', required: true })}
        {field('username', 'Username', { autoComplete: 'username', required: true, ...USERNAME_RULE })}
        {field('displayName', 'Display name (optional)', { maxLength: 40 })}
        {field('password', 'Password', { type: 'password', autoComplete: 'new-password', required: true, minLength: 10 })}
        <label className="flex items-start gap-2 text-sm">
          <input type="checkbox" className="mt-0.5 h-5 w-5 accent-forest" checked={form.adult} onChange={set('adult')} required />
          <span>{ADULT_TEXT}</span>
        </label>
        {errors.adult && <p className="text-xs font-semibold text-danger">{errors.adult}</p>}
        {error && <p className="text-sm font-semibold text-danger" role="alert">{error}</p>}
        <button className="btn-primary" disabled={busy}>
          {busy ? 'Creating…' : 'Create account'}
        </button>
      </form>
      <p className="mt-6 text-sm">
        Already playing?{' '}
        <Link to="/login" className="font-bold text-forest underline">
          Sign in
        </Link>
      </p>
    </AuthFrame>
  )
}

type PendingGoogle = { email: string; suggestedUsername: string; displayName: string | null }
/** What the guest preview shows on this page (/register/google?preview), where no Google sign-in is under way. */
const SAMPLE_GOOGLE: PendingGoogle = { email: 'sam.rivers@example.com', suggestedUsername: 'sam_rivers', displayName: 'Sam Rivers' }

/** Last step for a first-time Google sign-in: pick a username and confirm the age rule. */
export function GoogleRegister() {
  const pending = useQuery({ queryKey: ['auth', 'google', 'pending'], queryFn: () => get<PendingGoogle>('/auth/google/pending'), retry: false, staleTime: Infinity })
  const [username, setUsername] = useState<string | null>(null)
  const [displayName, setDisplayName] = useState<string | null>(null)
  const [adult, setAdult] = useState(false)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const reset = useResetSession()
  const navigate = useNavigate()
  const [params] = useSearchParams()

  if (pending.isPending) return <Spinner />
  const sample = !!pending.error && params.has('preview')
  if (pending.error && !sample) return <Navigate to="/login" replace />
  const google = pending.data ?? SAMPLE_GOOGLE
  const name = username ?? google.suggestedUsername
  const shown = displayName ?? google.displayName ?? ''

  async function submit(e: FormEvent) {
    e.preventDefault()
    if (sample) {
      setError('This is a preview with sample data. Nothing was sent.')
      return
    }
    setBusy(true)
    setError(null)
    setErrors({})
    try {
      await post('/auth/google/complete', {
        adult,
        username: name,
        displayName: shown || undefined,
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
      })
      await reset()
      navigate('/onboarding', { replace: true })
    } catch (err) {
      if (err instanceof ApiError && err.fields) setErrors(err.fields)
      else setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthFrame title="Almost there" intro={`Signing up with Google as ${google.email}.`}>
      <form onSubmit={submit} className="flex flex-col gap-4">
        <div>
          <label className="label" htmlFor="username">
            Username
          </label>
          <input id="username" className="input" autoComplete="username" value={name} onChange={(e) => setUsername(e.target.value)} aria-invalid={!!errors.username} required {...USERNAME_RULE} />
          {errors.username && <p className="mt-1 text-xs font-semibold text-danger">{errors.username}</p>}
        </div>
        <div>
          <label className="label" htmlFor="displayName">
            Display name (optional)
          </label>
          <input id="displayName" className="input" value={shown} onChange={(e) => setDisplayName(e.target.value)} maxLength={40} />
          {errors.displayName && <p className="mt-1 text-xs font-semibold text-danger">{errors.displayName}</p>}
        </div>
        <label className="flex items-start gap-2 text-sm">
          <input type="checkbox" className="mt-0.5 h-5 w-5 accent-forest" checked={adult} onChange={(e) => setAdult(e.target.checked)} required />
          <span>{ADULT_TEXT}</span>
        </label>
        {errors.adult && <p className="text-xs font-semibold text-danger">{errors.adult}</p>}
        {error && <p className="text-sm font-semibold text-danger" role="alert">{error}</p>}
        <button className="btn-primary" disabled={busy}>
          {busy ? 'Creating…' : 'Create account'}
        </button>
      </form>
    </AuthFrame>
  )
}
