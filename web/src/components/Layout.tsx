import { Link, NavLink, Navigate, Outlet, useLocation } from 'react-router'
import { useProfile, useUnreadCount } from '../lib/queries'
import { isModerator, useSession } from '../lib/session'
import { Spinner } from './ui'

const NAV = [
  { to: '/', label: 'Home', icon: 'M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z' },
  { to: '/quests', label: 'Quests', icon: 'M6 3h9l4 4v14H6zM14 3v5h5M9 12h7M9 16h7' },
  { to: '/community', label: 'Community', icon: 'M8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm8 0a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM2 20c0-3 3-5 6-5s6 2 6 5M12 20c0-3 3-5 6-5 2 0 4 1 4 3' },
  { to: '/badges', label: 'Badges', icon: 'M12 2l3 6 6 1-4.5 4.5L18 20l-6-3-6 3 1.5-6.5L3 9l6-1z' },
  { to: '/profile', label: 'Profile', icon: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 4-6 8-6s8 2 8 6' },
]

export function Icon({ d, className = 'h-6 w-6' }: { d: string; className?: string }) {
  return (
    <svg viewBox="0 0 24 24" className={className} fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={d} />
    </svg>
  )
}

/** Signed-in shell: top bar, content, bottom tab bar. Sends new players to onboarding first. */
export function AppShell() {
  const { user, loading } = useSession()
  const profile = useProfile()
  const unread = useUnreadCount()
  const location = useLocation()

  if (loading) return <Spinner />
  if (!user) return <Navigate to="/welcome" replace state={{ from: location.pathname }} />
  if (profile.isPending) return <Spinner />
  if (profile.data && !profile.data.onboarded) return <Navigate to="/onboarding" replace />

  return (
    <div className="mx-auto flex min-h-svh max-w-xl flex-col bg-parchment shadow-xl">
      <header className="sticky top-0 z-30 flex items-center gap-2 bg-forest-dark px-4 py-2 text-white" style={{ paddingTop: 'max(0.5rem, env(safe-area-inset-top))' }}>
        <Link to="/" className="flex items-center gap-2" aria-label="EcoQuest home">
          <img src="/brand/emblem.png" alt="" className="h-8 w-8" />
          <span className="font-display text-lg tracking-wide">EcoQuest</span>
        </Link>
        <span className="flex-1" />
        {isModerator(user) && (
          <Link to="/admin" className="rounded-lg px-2 py-1 font-sub text-sm font-bold text-gold hover:bg-white/10">
            Admin
          </Link>
        )}
        <Link to="/notifications" className="relative rounded-full p-2 hover:bg-white/10" aria-label={`Notifications${unread.data ? `, ${unread.data} unread` : ''}`}>
          <Icon d="M6 16V11a6 6 0 1 1 12 0v5l2 2H4zM10 20a2 2 0 0 0 4 0" />
          {!!unread.data && (
            <span className="absolute -right-0.5 -top-0.5 min-w-5 rounded-full bg-gold px-1 text-center text-xs font-bold text-charcoal">
              {unread.data > 99 ? '99+' : unread.data}
            </span>
          )}
        </Link>
      </header>
      <main className="parchment-texture flex-1 pb-24">
        <Outlet />
      </main>
      <nav
        className="fixed inset-x-0 bottom-0 z-30 mx-auto flex max-w-xl border-t border-stone bg-[#fffaf0] shadow-[0_-2px_10px_rgba(0,0,0,0.08)]"
        style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
        aria-label="Main"
      >
        {NAV.map((n) => (
          <NavLink
            key={n.to}
            to={n.to}
            end={n.to === '/'}
            className={({ isActive }) =>
              `flex flex-1 flex-col items-center gap-0.5 py-2 font-sub text-[11px] font-bold ${isActive ? 'text-forest' : 'text-charcoal/55 hover:text-charcoal'}`
            }
          >
            {({ isActive }) => (
              <>
                <span className={`rounded-full px-3 py-0.5 ${isActive ? 'bg-leaf/25' : ''}`}>
                  <Icon d={n.icon} />
                </span>
                {n.label}
              </>
            )}
          </NavLink>
        ))}
      </nav>
    </div>
  )
}

/** Shell for signed-out pages and onboarding. */
export function PlainShell() {
  return (
    <div className="parchment-texture mx-auto min-h-svh max-w-xl shadow-xl">
      <Outlet />
    </div>
  )
}
