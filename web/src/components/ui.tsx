import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'
import { Link } from 'react-router'
import { errorMessage } from '../lib/api'

export function Spinner({ label = 'Loading' }: { label?: string }) {
  return (
    <div className="flex items-center justify-center py-10" role="status" aria-label={label}>
      <div className="h-8 w-8 animate-spin rounded-full border-4 border-leaf/30 border-t-forest" />
    </div>
  )
}

export function ErrorBox({ error, retry }: { error: unknown; retry?: () => void }) {
  return (
    <div className="card border-danger/40 bg-red-50 p-4 text-sm text-danger" role="alert">
      <p>{errorMessage(error)}</p>
      {retry && (
        <button className="mt-2 font-bold underline" onClick={retry}>
          Try again
        </button>
      )}
    </div>
  )
}

export function Empty({ title, children, img }: { title: string; children?: ReactNode; img?: string }) {
  return (
    <div className="card flex flex-col items-center gap-2 p-6 text-center">
      {img && <img src={img} alt="" className="h-16 w-16 object-contain opacity-90" />}
      <p className="font-sub text-lg font-extrabold">{title}</p>
      {children && <div className="text-sm text-charcoal/70">{children}</div>}
    </div>
  )
}

/** Page title band in the style guide's forest-green header. */
export function PageHeader({ title, back, children }: { title: string; back?: string; children?: ReactNode }) {
  return (
    <div className="header-band px-4 pb-4 pt-3 text-white">
      <div className="flex items-center gap-2">
        {back && (
          <Link to={back} className="-ml-1 rounded-full p-1 text-2xl leading-none hover:bg-white/10" aria-label="Back">
            ‹
          </Link>
        )}
        <h1 className="m-0 flex-1 text-xl">{title}</h1>
      </div>
      {children}
    </div>
  )
}

/** Shown next to the name of a player with a running Premium subscription. */
export function PremiumMark({ className = '' }: { className?: string }) {
  return (
    <span className={`inline-flex items-center gap-1 rounded-full bg-gold px-2 py-0.5 font-sub text-xs font-extrabold text-ink ${className}`}>
      <span aria-hidden="true">★</span>Premium
    </span>
  )
}

export function ProgressBar({ value, color = 'bg-leaf', className = '' }: { value: number; color?: string; className?: string }) {
  return (
    <div
      className={`h-3 overflow-hidden rounded-full bg-charcoal/15 ${className}`}
      role="progressbar"
      aria-valuenow={Math.round(value)}
      aria-valuemin={0}
      aria-valuemax={100}
    >
      <div className={`h-full rounded-full ${color} transition-[width] duration-700`} style={{ width: `${value}%` }} />
    </div>
  )
}

export function Modal({ open, onClose, title, children }: { open: boolean; onClose: () => void; title?: string; children: ReactNode }) {
  const ref = useRef<HTMLDialogElement>(null)
  useEffect(() => {
    const d = ref.current
    if (!d) return
    if (open && !d.open) d.showModal()
    if (!open && d.open) d.close()
  }, [open])
  return (
    <dialog
      ref={ref}
      onClose={onClose}
      onClick={(e) => e.target === ref.current && onClose()}
      className="m-auto w-[min(92vw,440px)] rounded-2xl border-0 bg-parchment p-0 text-charcoal shadow-2xl backdrop:bg-charcoal/60"
    >
      {open && (
        <div className="p-5">
          {title && <h2 className="mt-0 mb-3 text-lg">{title}</h2>}
          {children}
        </div>
      )}
    </dialog>
  )
}

type Toast = { id: number; text: string; tone: 'ok' | 'error' }
const ToastContext = createContext<(text: string, tone?: 'ok' | 'error') => void>(() => {})

export function ToastProvider({ children }: { children: ReactNode }) {
  const [toasts, setToasts] = useState<Toast[]>([])
  const push = useCallback((text: string, tone: 'ok' | 'error' = 'ok') => {
    const id = Date.now() + Math.random()
    setToasts((t) => [...t, { id, text, tone }])
    setTimeout(() => setToasts((t) => t.filter((x) => x.id !== id)), 3500)
  }, [])
  return (
    <ToastContext.Provider value={push}>
      {children}
      <div className="pointer-events-none fixed inset-x-0 bottom-24 z-50 flex flex-col items-center gap-2 px-4" aria-live="polite">
        {toasts.map((t) => (
          <div
            key={t.id}
            className={`max-w-md rounded-xl px-4 py-2.5 text-sm font-semibold shadow-lg ${t.tone === 'error' ? 'bg-danger text-white' : 'bg-charcoal text-white'}`}
          >
            {t.text}
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  )
}

export function useToast() {
  const push = useContext(ToastContext)
  return {
    ok: (text: string) => push(text, 'ok'),
    error: (e: unknown) => push(errorMessage(e), 'error'),
  }
}

export function Tabs<T extends string>({ value, options, onChange }: { value: T; options: { value: T; label: string }[]; onChange: (v: T) => void }) {
  return (
    <div className="flex gap-1 rounded-xl bg-black/20 p-1" role="tablist">
      {options.map((o) => (
        <button
          key={o.value}
          role="tab"
          aria-selected={value === o.value}
          onClick={() => onChange(o.value)}
          className={`flex-1 rounded-lg px-2 py-1.5 font-sub text-sm font-bold transition ${value === o.value ? 'bg-parchment text-forest' : 'text-white/90 hover:bg-white/10'}`}
        >
          {o.label}
        </button>
      ))}
    </div>
  )
}

export function LoadMore({ hasMore, loading, onClick }: { hasMore: boolean; loading: boolean; onClick: () => void }) {
  if (!hasMore) return null
  return (
    <button className="btn-ghost w-full" onClick={onClick} disabled={loading}>
      {loading ? 'Loading…' : 'Load more'}
    </button>
  )
}
