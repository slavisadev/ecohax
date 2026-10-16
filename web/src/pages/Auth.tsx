import { useState, type FormEvent } from 'react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router'
import { ApiError, errorMessage, post } from '../lib/api'
import { useResetSession, useSession } from '../lib/session'

export function Welcome() {
  const { user } = useSession()
  if (user) return <Navigate to="/" replace />
  return (
    <div className="flex min-h-svh flex-col">
      <div className="relative">
        <img src="/brand/hero.png" alt="" className="h-72 w-full object-cover" />
        <div className="absolute inset-0 bg-gradient-to-b from-transparent via-transparent to-parchment" />
        <img src="/brand/logo.png" alt="EcoQuest" className="absolute left-1/2 top-6 w-64 -translate-x-1/2 drop-shadow-xl" />
      </div>
      <div className="flex flex-1 flex-col gap-5 px-6 pb-10">
        <div className="text-center">
          <p className="font-display text-2xl text-forest">Small habits. A brighter tomorrow.</p>
          <p className="mt-2 text-charcoal/75">
            A solo-first ecological habit RPG. Complete real-world quests, level up your adventurer and unlock new lands.
          </p>
        </div>
        <ul className="grid grid-cols-3 gap-3 text-center text-xs font-bold">
          {[
            ['/brand/icons/nature.png', 'Real quests'],
            ['/brand/tiers/practitioner.png', 'Level up'],
            ['/brand/icons/community.png', 'Share if you like'],
          ].map(([img, label]) => (
            <li key={label} className="card flex flex-col items-center gap-1 p-3">
              <img src={img} alt="" className="h-12 w-12 object-contain" />
              {label}
            </li>
          ))}
        </ul>
        <div className="mt-auto flex flex-col gap-3">
          <Link to="/register" className="btn-primary text-lg">
            Begin your quest
          </Link>
          <Link to="/login" className="btn-ghost">
            I already have an account
          </Link>
        </div>
      </div>
    </div>
  )
}

function AuthFrame({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div className="flex min-h-svh flex-col px-6 py-8">
      <Link to="/welcome" className="mx-auto">
        <img src="/brand/logo.png" alt="EcoQuest" className="w-48" />
      </Link>
      <h1 className="mb-4 mt-6 text-center text-2xl">{title}</h1>
      {children}
    </div>
  )
}

export function Login() {
  const [login, setLogin] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState<string | null>(null)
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
    <AuthFrame title="Welcome back, adventurer">
      <form onSubmit={submit} className="card flex flex-col gap-4 p-5">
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
      <p className="mt-4 text-center text-sm">
        New here?{' '}
        <Link to="/register" className="font-bold text-forest underline">
          Create an account
        </Link>
      </p>
    </AuthFrame>
  )
}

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
    <AuthFrame title="Create your adventurer">
      <form onSubmit={submit} className="card flex flex-col gap-4 p-5">
        {field('email', 'Email', { type: 'email', autoComplete: 'email', required: true })}
        {field('username', 'Username', { autoComplete: 'username', required: true, pattern: '[A-Za-z0-9_]{3,24}', title: '3–24 letters, numbers or underscores' })}
        {field('displayName', 'Display name (optional)', { maxLength: 40 })}
        {field('password', 'Password', { type: 'password', autoComplete: 'new-password', required: true, minLength: 10 })}
        <label className="flex items-start gap-2 text-sm">
          <input type="checkbox" className="mt-0.5 h-5 w-5 accent-forest" checked={form.adult} onChange={set('adult')} required />
          <span>I am 18 or older. EcoQuest is for adults only during the beta.</span>
        </label>
        {errors.adult && <p className="text-xs font-semibold text-danger">{errors.adult}</p>}
        {error && <p className="text-sm font-semibold text-danger" role="alert">{error}</p>}
        <button className="btn-primary" disabled={busy}>
          {busy ? 'Creating…' : 'Create account'}
        </button>
      </form>
      <p className="mt-4 text-center text-sm">
        Already playing?{' '}
        <Link to="/login" className="font-bold text-forest underline">
          Sign in
        </Link>
      </p>
    </AuthFrame>
  )
}
