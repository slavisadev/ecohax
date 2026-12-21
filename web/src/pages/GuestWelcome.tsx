import { useQuery } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Logo } from '../components/Logo'
import { Spinner } from '../components/ui'
import { errorMessage, get, post } from '../lib/api'
import { useGuestAccess, useProfile } from '../lib/queries'
import { useResetSession, useSession } from '../lib/session'
import type { Challenge, Page, Post, Topic } from '../lib/types'

type Screen = { name: string; to: string | null; note?: string }
type Group = { title: string; intro: string; screens: Screen[] }

/** One quest of each kind, so every variant of the quest page can be opened. */
const QUEST_KINDS: { name: string; pick: (c: Challenge) => boolean }[] = [
  { name: 'Daily quest', pick: (c) => c.type === 'DAILY' && c.verificationPolicy === 'SELF' },
  { name: 'Weekly quest, logged by day', pick: (c) => c.type === 'WEEKLY' },
  { name: 'One-time quest', pick: (c) => c.type === 'ONE_TIME' && c.verificationPolicy !== 'EVIDENCE_REQUIRED' },
  { name: 'Quest that needs a photo', pick: (c) => c.verificationPolicy === 'EVIDENCE_REQUIRED' },
  { name: 'Lesson with a quiz', pick: (c) => c.type === 'LEARNING' },
  { name: 'Project with steps', pick: (c) => c.type === 'PROJECT' },
  { name: 'Milestone', pick: (c) => c.type === 'MILESTONE' },
]

/** Keeps search engines away from the page while it is open. */
function useNoIndex() {
  useEffect(() => {
    const meta = document.createElement('meta')
    meta.name = 'robots'
    meta.content = 'noindex, nofollow'
    document.head.appendChild(meta)
    return () => meta.remove()
  }, [])
}

/**
 * Guest preview for designers and testers: one tap gives a throwaway account, and the page then lists every screen.
 * The server decides whether the preview is open (GUEST_ACCESS).
 */
export default function GuestWelcome() {
  const access = useGuestAccess()
  const { user, loading } = useSession()
  const profile = useProfile()
  const reset = useResetSession()
  const navigate = useNavigate()
  const [busy, setBusy] = useState<'played' | 'fresh' | 'leave' | null>(null)
  const [error, setError] = useState<string | null>(null)
  useNoIndex()

  if (access.isPending || loading || (user && profile.isPending)) return <Spinner />
  const open = access.data?.enabled ?? false
  const guest = !!user && !!profile.data?.guest

  async function enter(played: boolean) {
    setBusy(played ? 'played' : 'fresh')
    setError(null)
    try {
      await post('/auth/guest', { played, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone })
      await reset()
      // A guest from zero meets onboarding first, like a new player.
      if (!played) navigate('/onboarding')
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setBusy(null)
    }
  }

  async function leave() {
    setBusy('leave')
    try {
      await post('/auth/logout')
      await reset()
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setBusy(null)
    }
  }

  return (
    <div className="bg-parchment text-charcoal">
      <header className="relative isolate overflow-hidden bg-ink text-white">
        <picture>
          <source media="(min-width: 768px)" srcSet="/landing/creek.webp" />
          <img src="/landing/creek-960.webp" alt="" className="absolute inset-0 -z-20 h-full w-full object-cover" />
        </picture>
        <div className="absolute inset-0 -z-10 bg-gradient-to-b from-ink/85 via-ink/75 to-ink lg:bg-gradient-to-r lg:from-ink lg:via-ink/85 lg:to-ink/40" />
        <div className="mx-auto flex max-w-7xl items-center gap-3 px-5 py-4 lg:px-10 lg:py-6">
          <Logo tone="dark" />
          <span className="rounded-full border border-lime/50 px-3 py-1 font-sub text-xs font-bold uppercase tracking-widest text-lime">Guest preview</span>
        </div>

        <div className="mx-auto grid max-w-7xl gap-8 px-5 pb-14 pt-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,0.85fr)] lg:items-center lg:gap-16 lg:px-10 lg:pb-20 lg:pt-10">
          <div>
            {!open ? (
              <>
                <h1 className="m-0 font-display text-[clamp(2.25rem,6.5vw,4.25rem)] font-extrabold leading-[0.95] tracking-tight">The guest preview is closed.</h1>
                <p className="mt-5 max-w-xl text-lg text-white/85">It was open for a limited time. You can still play ecohax with a free account.</p>
                <div className="mt-8 flex flex-wrap gap-3">
                  <Link to="/welcome" className="btn-lime px-7 py-3 text-lg">
                    Go to ecohax
                  </Link>
                </div>
              </>
            ) : guest ? (
              <>
                <p className="eyebrow text-lime">You are in</p>
                <h1 className="m-0 mt-4 font-display text-[clamp(2.25rem,6.5vw,4.25rem)] font-extrabold leading-[0.95] tracking-tight">
                  Hello, {profile.data?.displayName}.<span className="block text-lime">Every screen is below.</span>
                </h1>
                <p className="mt-5 max-w-xl text-lg text-white/85">
                  {profile.data?.onboarded
                    ? 'This guest has already played a little, so the game screens have something to show.'
                    : 'This guest starts from zero. Until onboarding is finished, every game screen leads there first.'}
                </p>
                <div className="mt-8 flex flex-wrap gap-3">
                  <Link to={profile.data?.onboarded ? '/' : '/onboarding'} className="btn-lime px-7 py-3 text-lg">
                    {profile.data?.onboarded ? 'Open the game' : 'Start onboarding'}
                  </Link>
                  <button className="btn-glass px-6 py-3 text-lg" disabled={busy !== null} onClick={() => void enter(!profile.data?.onboarded)}>
                    {busy === 'played' || busy === 'fresh' ? 'Creating…' : profile.data?.onboarded ? 'New guest from zero' : 'New played-in guest'}
                  </button>
                  <button className="rounded-full px-4 py-3 font-sub font-bold text-white/80 hover:bg-white/10" disabled={busy !== null} onClick={() => void leave()}>
                    Leave the preview
                  </button>
                </div>
              </>
            ) : (
              <>
                <p className="eyebrow text-lime">For designers and testers</p>
                <h1 className="m-0 mt-4 font-display text-[clamp(2.25rem,6.5vw,4.25rem)] font-extrabold leading-[0.95] tracking-tight">
                  Look around.<span className="block text-lime">No sign-up needed.</span>
                </h1>
                <p className="mt-5 max-w-xl text-lg text-white/85">
                  One tap gives you a throwaway guest account and a map of every screen in ecohax. Play, post and change things freely: it is a real account in the real game.
                </p>
                <div className="mt-8 flex flex-wrap gap-3">
                  <button className="btn-lime px-7 py-3 text-lg" disabled={busy !== null} onClick={() => void enter(true)}>
                    {busy === 'played' ? 'Creating your guest…' : 'Enter as a guest'}
                  </button>
                  <button className="btn-glass px-6 py-3 text-lg" disabled={busy !== null} onClick={() => void enter(false)}>
                    {busy === 'fresh' ? 'Creating your guest…' : 'Start from zero'}
                  </button>
                </div>
                <p className="mt-4 max-w-xl text-sm text-white/65">
                  "Enter as a guest" skips onboarding and starts with a few quests done. "Start from zero" is the first run of a new player, onboarding included.
                </p>
                {user && (
                  <p className="mt-4 max-w-xl rounded-2xl border border-gold/50 bg-gold/10 p-3 text-sm text-white/90">
                    You are signed in as {user.username}. Entering as a guest signs that account out on this device.
                  </p>
                )}
              </>
            )}
            {error && (
              <p className="mt-4 text-sm font-semibold text-gold" role="alert">
                {error}
              </p>
            )}
          </div>

          {open && (
            <ul className="glass m-0 flex list-none flex-col gap-4 p-5 text-sm text-white/85 sm:p-6">
              {[
                ['/landing/guest/wave.webp', 'A fresh account each time', 'Every entry makes a new guest. Nobody can sign in to it again, so open a new one whenever you want a clean start.'],
                ['/landing/guest/map.webp', 'Phone and desktop', 'Below 1024 px the game has a top bar and bottom tabs. From 1024 px up it has a sidebar and wider pages.'],
                ['/landing/guest/hourglass.webp', 'Public and temporary', 'What a guest posts shows up in the community. Guest accounts are deleted after 14 days, so keep personal details out.'],
              ].map(([img, title, text]) => (
                <li key={title} className="flex items-center gap-4">
                  <img src={img} alt="" width={64} height={64} className="h-14 w-14 flex-none object-contain" />
                  <div>
                    <p className="m-0 font-sub text-base font-extrabold text-white">{title}</p>
                    <p className="m-0 mt-0.5">{text}</p>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </div>
      </header>

      {open && guest && <ScreenMap onboarded={!!profile.data?.onboarded} username={user!.username} />}
    </div>
  )
}

/** Every screen of the web app, grouped the way a player meets them. */
function ScreenMap({ onboarded, username }: { onboarded: boolean; username: string }) {
  const quests = useQuery({ queryKey: ['guest', 'quests'], queryFn: () => get<Challenge[]>('/challenges'), staleTime: Infinity })
  const feed = useQuery({ queryKey: ['guest', 'feed'], queryFn: () => get<Page<Post>>('/feed?scope=everyone&limit=50'), staleTime: Infinity })
  const topics = useQuery({ queryKey: ['guest', 'topics'], queryFn: () => get<Page<Topic>>('/discussions'), staleTime: Infinity })

  const posts = feed.data?.items ?? []
  const post = posts.find((p) => p.commentCount > 0) ?? posts[0]
  const withPhoto = posts.find((p) => p.media.length > 0)
  const journal = posts.find((p) => p.journal)?.journal
  const other = posts.find((p) => p.author.username !== username)?.author
  const topic = topics.data?.items[0]
  const missing = 'Nothing to link to yet'

  const groups: Group[] = [
    {
      title: 'Before sign-in',
      intro: 'What a visitor sees. These open here even though you are signed in as a guest.',
      screens: [
        { name: 'Front page', to: '/welcome?preview' },
        { name: 'Log in', to: '/login' },
        { name: 'Sign up', to: '/register' },
        { name: 'Sign up with Google, last step', to: '/register/google?preview', note: 'Sample data. The form is not sent.' },
      ],
    },
    {
      title: 'First run',
      intro: 'Shown once, right after sign-up.',
      screens: [
        onboarded
          ? { name: 'Onboarding', to: null, note: 'Already done for this guest. Use "New guest from zero" above to see it.' }
          : { name: 'Onboarding', to: '/onboarding', note: 'Lifestyle, focus areas, hero, first quest' },
      ],
    },
    {
      title: 'Play',
      intro: 'The daily loop: pick quests, do them, watch the hero and the grove grow.',
      screens: [
        { name: 'Home', to: '/', note: 'Grove, today, progress' },
        { name: 'Quests', to: '/quests', note: 'Catalog with filters and search' },
        ...QUEST_KINDS.map(({ name, pick }) => {
          const c = quests.data?.find(pick)
          return { name, to: c ? `/challenges/${c.id}` : null, note: c ? c.title : quests.isPending ? 'Loading…' : missing }
        }),
        { name: 'History', to: '/history', note: 'Everything completed so far' },
        { name: 'Badges', to: '/badges' },
        { name: 'Titles', to: '/badges?tab=titles' },
        { name: 'Level path', to: '/badges?tab=path' },
      ],
    },
    {
      title: 'Community',
      intro: 'Posts, journals and discussions of other players.',
      screens: [
        { name: 'Following feed', to: '/community', note: 'Empty until the guest follows somebody' },
        { name: 'Discover feed', to: '/community?tab=everyone' },
        { name: 'Discussions', to: '/community?tab=discussions' },
        { name: 'Post with comments', to: post ? `/posts/${post.id}` : null, note: post ? `By ${post.author.displayName}` : missing },
        { name: 'Post with a photo', to: withPhoto ? `/posts/${withPhoto.id}` : null, note: withPhoto ? `By ${withPhoto.author.displayName}` : 'No recent post has a photo. Add one in Community to see it.' },
        { name: 'Discussion', to: topic ? `/discussions/${topic.id}` : null, note: topic ? topic.title : missing },
        { name: 'New discussion', to: '/discussions/new' },
        { name: 'Journal', to: journal ? `/journals/${journal.id}` : null, note: journal ? journal.title : missing },
        { name: 'Another player', to: other ? `/u/${other.username}` : null, note: other ? other.displayName : missing },
        { name: 'Your public profile', to: `/u/${username}`, note: 'As other players see this guest' },
      ],
    },
    {
      title: 'You',
      intro: 'The player and the account.',
      screens: [
        { name: 'Profile', to: '/profile' },
        { name: 'Hero editor', to: '/profile/character', note: 'Look, gear, name' },
        { name: 'Settings', to: '/profile/settings', note: 'Profile, privacy, blocked players, delete account' },
        { name: 'My journals', to: '/profile/journals' },
        { name: 'Notifications', to: '/notifications' },
        { name: 'Premium', to: '/premium', note: 'Plans shown as a preview. Payments are not open.' },
      ],
    },
  ]

  return (
    <main className="mx-auto max-w-7xl px-5 py-10 lg:px-10 lg:py-14">
      <h2 className="m-0 font-display text-3xl font-extrabold tracking-tight lg:text-4xl">All screens</h2>
      <p className="mt-2 max-w-2xl text-charcoal/70">
        Each link opens the real screen. Inside the game, the "Guest preview" link in the menu brings you back here.
      </p>
      <div className="mt-8 flex flex-col gap-10">
        {groups.map((g) => (
          <section key={g.title} aria-labelledby={`map-${g.title}`}>
            <h3 id={`map-${g.title}`} className="m-0 font-display text-2xl font-extrabold tracking-tight">
              {g.title}
            </h3>
            <p className="mt-1 text-sm text-charcoal/65">{g.intro}</p>
            <ul className="m-0 mt-4 grid list-none gap-3 p-0 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
              {g.screens.map((s) => (
                <li key={s.name}>
                  {s.to ? (
                    <Link to={s.to} className="card flex h-full flex-col gap-1 p-4 transition hover:-translate-y-0.5 hover:border-forest">
                      <span className="font-sub font-extrabold">{s.name}</span>
                      {s.note && <span className="text-sm text-charcoal/65">{s.note}</span>}
                      <span className="mt-auto pt-2 font-mono text-xs text-forest">{s.to}</span>
                    </Link>
                  ) : (
                    <div className="flex h-full flex-col gap-1 rounded-2xl border border-dashed border-stone p-4 text-charcoal/60">
                      <span className="font-sub font-extrabold">{s.name}</span>
                      {s.note && <span className="text-sm">{s.note}</span>}
                    </div>
                  )}
                </li>
              ))}
            </ul>
          </section>
        ))}
        <section className="rounded-2xl border border-stone bg-white/60 p-5 text-sm text-charcoal/75">
          <h3 className="m-0 font-sub text-base font-extrabold text-charcoal">Not in the preview</h3>
          <p className="m-0 mt-1">
            The admin and moderation pages show real players and can delete things, so they need a staff account. The PayPal checkout is not open yet.
          </p>
        </section>
      </div>
    </main>
  )
}
