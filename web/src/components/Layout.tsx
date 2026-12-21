import { Link, NavLink, Navigate, Outlet, useLocation } from 'react-router'
import { useBusinessConfig } from '../lib/business'
import { pct } from '../lib/format'
import { useBillingPlans, useCharacter, useProfile, useProgression, useUnreadCount } from '../lib/queries'
import { isModerator, useSession } from '../lib/session'
import { Logo } from './Logo'
import { ProgressBar, Spinner } from './ui'

const NAV = [
  { to: '/', label: 'Home', icon: 'M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z' },
  { to: '/quests', label: 'Quests', icon: 'M6 3h9l4 4v14H6zM14 3v5h5M9 12h7M9 16h7' },
  { to: '/community', label: 'Community', icon: 'M8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm8 0a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM2 20c0-3 3-5 6-5s6 2 6 5M12 20c0-3 3-5 6-5 2 0 4 1 4 3' },
  { to: '/badges', label: 'Badges', icon: 'M12 2l3 6 6 1-4.5 4.5L18 20l-6-3-6 3 1.5-6.5L3 9l6-1z' },
  { to: '/profile', label: 'Profile', icon: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 4-6 8-6s8 2 8 6' },
]
const BELL = 'M6 16V11a6 6 0 1 1 12 0v5l2 2H4zM10 20a2 2 0 0 0 4 0'
const SPARK = 'M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2z'
const COMPASS = 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM15.5 8.5l-2 5-5 2 2-5z'
const SHIELD = 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z'

export function Icon({ d, className = 'h-6 w-6' }: { d: string; className?: string }) {
  return (
    <svg viewBox="0 0 24 24" className={className} fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={d} />
    </svg>
  )
}

const sideLink = ({ isActive }: { isActive: boolean }) =>
  `flex items-center gap-3 rounded-xl px-3 py-2.5 font-sub font-bold transition ${isActive ? 'bg-lime text-ink' : 'text-white/75 hover:bg-white/10 hover:text-white'}`

/** Signed-in shell: a sidebar on wide screens, a top bar and bottom tabs on phones. Sends new players to onboarding first. */
export function AppShell() {
  const { user, loading } = useSession()
  const profile = useProfile()
  const unread = useUnreadCount()
  const billing = useBillingPlans()
  const business = useBusinessConfig()
  const location = useLocation()

  if (loading) return <Spinner />
  if (!user) return <Navigate to="/welcome" replace state={{ from: location.pathname }} />
  if (profile.isPending) return <Spinner />
  if (profile.data && !profile.data.onboarded) return <Navigate to="/onboarding" replace />

  // Dashboards and grids use the full width, feeds keep a reading width, everything else sits in between.
  const path = location.pathname
  const width =
    path === '/' || path.startsWith('/admin') || path === '/badges'
      ? 'max-w-6xl'
      : /^\/(community|notifications|posts|discussions|journals)(\/|$)/.test(path)
        ? 'max-w-3xl'
        : 'max-w-4xl'
  const unreadLabel = unread.data ? (unread.data > 99 ? '99+' : unread.data) : null
  // A guest of the preview gets a way back to the map of screens, and sees Premium even while payments are closed.
  const guest = !!profile.data?.guest
  const premiumLink = billing.data?.enabled || guest

  return (
    <div className="min-h-svh bg-parchment lg:pl-64">
      <aside className="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col gap-1 bg-ink px-4 py-5 text-white lg:flex">
        <Link to="/" className="mb-5 px-2" aria-label="ecohax home">
          <Logo tone="dark" />
        </Link>
        <nav className="flex flex-col gap-1" aria-label="Main">
          {NAV.map((n) => (
            <NavLink key={n.to} to={n.to} end={n.to === '/'} className={sideLink}>
              <Icon d={n.icon} className="h-5 w-5" />
              {n.label}
            </NavLink>
          ))}
          <NavLink to="/notifications" className={sideLink}>
            <Icon d={BELL} className="h-5 w-5" />
            Notifications
            {unreadLabel && <span className="ml-auto min-w-6 rounded-full bg-gold px-1.5 text-center text-xs font-bold text-charcoal">{unreadLabel}</span>}
          </NavLink>
          {premiumLink && (
            <NavLink to="/premium" className={sideLink}>
              <Icon d={SPARK} className="h-5 w-5" />
              Premium
            </NavLink>
          )}
          {guest && (
            <Link to="/guest-welcome" className="mt-2 flex items-center gap-3 rounded-xl border border-lime/40 px-3 py-2.5 font-sub font-bold text-lime transition hover:bg-white/10">
              <Icon d={COMPASS} className="h-5 w-5" />
              Guest preview
            </Link>
          )}
          {isModerator(user) && (
            <NavLink to="/admin" className={sideLink}>
              <Icon d={SHIELD} className="h-5 w-5" />
              Admin
            </NavLink>
          )}
        </nav>
        <span className="flex-1" />
        {business.data?.enabled && (
          <Link to="/business" className="rounded-xl px-3 py-2 font-sub text-sm font-bold text-white/60 transition hover:bg-white/10 hover:text-white">
            For business
          </Link>
        )}
        <SidebarPlayer />
      </aside>

      <header className="sticky top-0 z-30 flex items-center gap-2 bg-ink px-4 py-2 text-white lg:hidden" style={{ paddingTop: 'max(0.5rem, env(safe-area-inset-top))' }}>
        <Link to="/" aria-label="ecohax home">
          <Logo tone="dark" size="sm" />
        </Link>
        <span className="flex-1" />
        {guest && (
          <Link to="/guest-welcome" className="rounded-full border border-lime/40 px-2.5 py-1 font-sub text-sm font-bold text-lime hover:bg-white/10">
            All screens
          </Link>
        )}
        {premiumLink && (
          <Link to="/premium" className="rounded-full px-2.5 py-1 font-sub text-sm font-bold text-lime hover:bg-white/10">
            Premium
          </Link>
        )}
        {isModerator(user) && (
          <Link to="/admin" className="rounded-full px-2.5 py-1 font-sub text-sm font-bold text-gold hover:bg-white/10">
            Admin
          </Link>
        )}
        <Link to="/notifications" className="relative rounded-full p-2 hover:bg-white/10" aria-label={`Notifications${unread.data ? `, ${unread.data} unread` : ''}`}>
          <Icon d={BELL} />
          {unreadLabel && <span className="absolute -right-0.5 -top-0.5 min-w-5 rounded-full bg-gold px-1 text-center text-xs font-bold text-charcoal">{unreadLabel}</span>}
        </Link>
      </header>

      <main className="pb-24 lg:pb-12">
        <div className={`mx-auto w-full ${width} lg:px-8 lg:pt-8`}>
          <Outlet />
        </div>
      </main>

      <nav
        className="fixed inset-x-0 bottom-0 z-30 flex border-t border-stone bg-white/95 shadow-[0_-2px_10px_rgba(0,0,0,0.06)] backdrop-blur lg:hidden"
        style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
        aria-label="Main"
      >
        <div className="mx-auto flex w-full max-w-2xl">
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
        </div>
      </nav>
    </div>
  )
}

/** Name, level and progress to the next level at the foot of the sidebar. */
function SidebarPlayer() {
  const character = useCharacter()
  const progression = useProgression()
  const ch = character.data
  const pr = progression.data
  if (!ch || !pr) return null
  return (
    <Link to="/profile" className="rounded-2xl bg-white/[0.07] p-3 transition hover:bg-white/[0.12]">
      <p className="truncate font-sub font-extrabold">{ch.name}</p>
      <p className="text-xs text-white/65">
        Level {pr.level} · {pr.totalXp} XP
      </p>
      <ProgressBar value={pct(pr.totalXp, pr.levelStartXp, pr.nextLevelXp)} color="bg-lime" className="mt-2 h-1.5 bg-white/15" />
    </Link>
  )
}

/** Shell for signed-out pages and onboarding: full width, each page lays itself out. */
export function PlainShell() {
  return (
    <div className="min-h-svh bg-parchment">
      <Outlet />
    </div>
  )
}
