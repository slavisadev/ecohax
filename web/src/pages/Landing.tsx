import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, Navigate, useSearchParams } from 'react-router'
import { Logo } from '../components/Logo'
import { get } from '../lib/api'
import { useBusinessConfig } from '../lib/business'
import { ARCHETYPES, TIERS, categoryIcon } from '../lib/format'
import { groveState } from '../lib/grove'
import { useCategories } from '../lib/queries'
import { useSession } from '../lib/session'
import type { Challenge } from '../lib/types'

/** Three real daily quests with their real XP. Level 2 starts at 50 XP. */
const DEMO = [
  { title: 'No Disposable Bottles Today', path: 'Waste', xp: 10, icon: '/landing/water.webp' },
  { title: 'Leave the Car', path: 'Mobility', xp: 10, icon: '/landing/bike.webp' },
  { title: 'Lights Out', path: 'Energy', xp: 5, icon: '/landing/light.webp' },
]
const LEVEL_2_XP = 50
/** What the grove does at one, two and three habits, as in the game. */
const DEMO_NOTE = [
  'Tick a quest and see what happens.',
  'First habit done: the acorn medal is yours.',
  'Two habits: a sapling sprouts and the fox finds its map.',
  'Three habits: the oak leaf medal. Halfway to level 2.',
]
const YEAR = new Date().getFullYear()
const MEDAL_NAME = { bronze: 'Acorn medal', silver: 'Oak leaf medal', gold: 'Tree medal' }
const BADGES = ['first_step', 'week_streak', 'water_saver', 'low_waste', 'plant_powered', 'nature_lover', 'community_hero', 'climate_champion']

/** The public front page. */
export function Welcome() {
  const { user } = useSession()
  // The guest preview links here with ?preview, so a signed-in guest can see the page too.
  const [params] = useSearchParams()
  if (user && !params.has('preview')) return <Navigate to="/" replace />
  return (
    <div className="bg-parchment text-charcoal">
      <Hero />
      <HowItWorks />
      <SkillPaths />
      <Heroes />
      <GroveStory />
      <Ladder />
      <Together />
      <Closing />
    </div>
  )
}

function Hero() {
  const business = useBusinessConfig().data?.enabled
  return (
    <header className="relative isolate overflow-hidden bg-ink text-white">
      <picture>
        <source media="(min-width: 768px)" srcSet="/landing/creek.webp" />
        <img src="/landing/creek-960.webp" alt="" className="absolute inset-0 -z-20 h-full w-full object-cover" fetchPriority="high" />
      </picture>
      <div className="absolute inset-0 -z-10 bg-gradient-to-b from-ink/85 via-ink/70 to-ink lg:bg-gradient-to-r lg:from-ink lg:via-ink/80 lg:to-ink/30" />

      <nav className="mx-auto flex max-w-7xl items-center gap-3 px-5 py-4 lg:px-10 lg:py-6" aria-label="Site">
        <Link to="/welcome" aria-label="ecohax">
          <Logo tone="dark" />
        </Link>
        <span className="flex-1" />
        {business && (
          <Link to="/business" className="hidden rounded-full px-4 py-2 font-sub font-bold text-white/90 hover:bg-white/10 sm:block">
            For business
          </Link>
        )}
        <Link to="/login" className="rounded-full px-4 py-2 font-sub font-bold text-white/90 hover:bg-white/10">
          Log in
        </Link>
        <Link to="/register" className="btn-lime min-h-10 px-4 py-1.5">
          Start free
        </Link>
      </nav>
      {/* The top row has no room for a third link on a phone. */}
      {business && (
        <Link to="/business" className="mx-5 flex min-h-11 items-center justify-between gap-3 rounded-2xl border border-white/15 bg-white/10 px-4 py-2 text-sm text-white/85 sm:hidden">
          <span>
            <b className="font-sub text-white">For business</b> · a 30-day team challenge
          </span>
          <span aria-hidden="true">›</span>
        </Link>
      )}

      <div className="mx-auto grid max-w-7xl gap-10 px-5 pb-14 pt-8 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)] lg:items-center lg:gap-16 lg:px-10 lg:pb-24 lg:pt-14">
        <div>
          <p className="eyebrow rise text-lime">The eco-habit game</p>
          <h1 className="rise rise-2 m-0 mt-4 font-display text-[clamp(2.5rem,7.5vw,5rem)] font-extrabold leading-[0.95] tracking-tight">
            Hack your habits.
            <span className="block text-lime">Level up for real.</span>
          </h1>
          <p className="rise rise-3 mt-6 max-w-xl text-lg text-white/85 lg:text-xl">
            ecohax turns everyday green habits into quests. Do one in real life, tick it off, earn XP, and watch your hero and your grove grow.
          </p>
          <div className="rise rise-3 mt-8 flex flex-wrap gap-3">
            <Link to="/register" className="btn-lime px-7 py-3 text-lg">
              Start free
            </Link>
            <Link to="/login" className="btn-glass px-6 py-3 text-lg">
              I have an account
            </Link>
          </div>
          <dl className="mt-10 grid max-w-xl grid-cols-4 gap-3">
            {[
              ['72', 'quests'],
              ['6', 'skill paths'],
              ['60', 'levels'],
              ['30', 'badges'],
            ].map(([n, label]) => (
              <div key={label} className="border-l-2 border-lime/60 pl-3">
                <dd className="m-0 font-display text-3xl font-extrabold leading-none lg:text-4xl">{n}</dd>
                <dt className="mt-1 text-sm text-white/70">{label}</dt>
              </div>
            ))}
          </dl>
        </div>
        <Demo />
      </div>
    </header>
  )
}

/** A hands-on taste of the loop: tick a quest, the bar fills, the grove answers. Nothing leaves the page. */
export function Demo() {
  const [done, setDone] = useState<boolean[]>([false, false, false])
  const count = done.filter(Boolean).length
  const xp = DEMO.reduce((sum, q, i) => sum + (done[i] ? q.xp : 0), 0)
  // The same rules as the grove in the game, so the demo cannot drift from it.
  const scene = groveState(count)
  const medals = scene.medals.map((m) => ({ ...m, name: MEDAL_NAME[m.art] }))
  return (
    <section className="glass rise rise-2 p-5 sm:p-6" aria-labelledby="demo-title">
      <div className="flex items-baseline justify-between gap-3">
        <h2 id="demo-title" className="m-0 font-display text-2xl">
          Try it
        </h2>
        <span className="text-xs text-white/60">Demo. Nothing is saved.</span>
      </div>

      <div className="mt-4 flex items-center gap-2 rounded-2xl bg-white/[0.06] p-3 sm:gap-4">
        <img key={scene.fox} src={`/landing/${scene.fox}.webp`} alt="" width={96} height={96} className="grove-pop h-20 w-20 object-contain sm:h-24 sm:w-24" />
        <img key={scene.plant} src={`/landing/${scene.plant}.webp`} alt="" width={80} height={80} className="grove-pop h-16 w-16 object-contain sm:h-20 sm:w-20" />
        <div className="ml-auto flex gap-1.5">
          {medals.map((m) => (
            <img key={m.art} src={`/landing/${m.art}.webp`} alt={`${m.name}${m.earned ? ', earned' : ', not yet earned'}`} width={40} height={40} className={`h-8 w-8 transition duration-500 sm:h-10 sm:w-10 ${m.earned ? '' : 'opacity-25 grayscale'}`} />
          ))}
        </div>
      </div>

      <ul className="m-0 mt-3 flex list-none flex-col gap-2 p-0">
        {DEMO.map((q, i) => (
          <li key={q.title}>
            <button
              type="button"
              aria-pressed={done[i]}
              onClick={() => setDone((d) => d.map((v, j) => (j === i ? !v : v)))}
              className={`flex w-full items-center gap-3 rounded-2xl border p-3 text-left transition ${done[i] ? 'border-lime/50 bg-lime/10' : 'border-white/15 bg-white/[0.04] hover:bg-white/10'}`}
            >
              <img src={q.icon} alt="" width={40} height={40} className="h-10 w-10 object-contain" />
              <span className="min-w-0 flex-1">
                <span className={`block truncate font-sub font-bold ${done[i] ? 'text-white/60 line-through' : ''}`}>{q.title}</span>
                <span className="block text-xs text-white/60">
                  {q.path} · daily · +{q.xp} XP
                </span>
              </span>
              <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full border-2 font-bold ${done[i] ? 'border-lime bg-lime text-ink' : 'border-white/50'}`} aria-hidden="true">
                {done[i] ? '✓' : ''}
              </span>
            </button>
          </li>
        ))}
      </ul>

      <div className="mt-4">
        <div className="flex items-baseline justify-between font-sub text-sm font-bold">
          <span>Level 1</span>
          <span className="text-white/70">
            {xp} / {LEVEL_2_XP} XP
          </span>
        </div>
        <div className="mt-1.5 h-3 overflow-hidden rounded-full bg-white/15" role="progressbar" aria-label="XP to level 2" aria-valuenow={xp} aria-valuemin={0} aria-valuemax={LEVEL_2_XP}>
          <div className="h-full rounded-full bg-lime transition-[width] duration-700" style={{ width: `${(xp / LEVEL_2_XP) * 100}%` }} />
        </div>
      </div>

      <p className="mt-3 min-h-10 text-sm text-white/85" aria-live="polite">
        {DEMO_NOTE[count]}
      </p>
      <Link to="/register" className={`w-full ${count === 3 ? 'btn-lime' : 'btn-glass'}`}>
        Create your hero and keep it
      </Link>
    </section>
  )
}

export function Section({ eyebrow, title, intro, children, dark = false, id }: { eyebrow: string; title: string; intro?: string; children: React.ReactNode; dark?: boolean; id?: string }) {
  return (
    <section id={id} className={dark ? 'bg-ink text-white' : ''}>
      <div className="mx-auto max-w-7xl px-5 py-16 lg:px-10 lg:py-24">
        <p className={`eyebrow ${dark ? 'text-lime' : 'text-forest'}`}>{eyebrow}</p>
        <h2 className="m-0 mt-3 max-w-3xl font-display text-4xl font-extrabold leading-[1.05] tracking-tight lg:text-5xl">{title}</h2>
        {intro && <p className={`mt-4 max-w-2xl text-lg ${dark ? 'text-white/75' : 'text-charcoal/75'}`}>{intro}</p>}
        <div className="mt-10">{children}</div>
      </div>
    </section>
  )
}

function HowItWorks() {
  const steps = [
    { img: '/landing/map.webp', title: 'Pick a quest', text: 'From quick dailies to week-long projects. Start with the paths that fit your life.' },
    { img: '/landing/bike.webp', title: 'Do it for real', text: 'Out in the world, not on the screen. Most quests run on trust: tick it off when it is done. Some invite a photo.' },
    { img: '/landing/gold.webp', title: 'Level up', text: 'Every quest pays XP. Climb the levels, grow your skills and unlock badges, titles and companions.' },
  ]
  return (
    <Section eyebrow="How it works" title="Three moves. Repeat.">
      <ol className="m-0 grid list-none gap-5 p-0 md:grid-cols-3">
        {steps.map((s, i) => (
          <li key={s.title} className="card relative overflow-hidden p-6 lg:p-8">
            <span className="font-display text-7xl font-extrabold leading-none text-forest/15" aria-hidden="true">
              {i + 1}
            </span>
            <img src={s.img} alt="" loading="lazy" className="absolute right-4 top-4 h-24 w-24 object-contain" />
            <h3 className="m-0 mt-4 text-2xl">{s.title}</h3>
            <p className="mt-2 text-charcoal/75">{s.text}</p>
          </li>
        ))}
      </ol>
    </Section>
  )
}

function SkillPaths() {
  const categories = useCategories()
  const quests = useQuery({ queryKey: ['landing', 'challenges'], queryFn: () => get<Challenge[]>('/challenges?limit=100'), staleTime: 30 * 60_000 })
  const counts = new Map<string, number>()
  for (const c of quests.data ?? []) counts.set(c.categorySlug, (counts.get(c.categorySlug) ?? 0) + 1)
  const list = (categories.data ?? []).filter((c) => c.active)
  if (categories.isError || (!categories.isPending && list.length === 0)) return null
  return (
    <Section eyebrow="Skill paths" title="Six paths to get good at." intro="Each path has its own level. Play the ones that fit your life and leave the rest.">
      <ul className="m-0 grid list-none gap-4 p-0 sm:grid-cols-2 lg:grid-cols-3">
        {list.map((c) => (
          <li key={c.slug} className="card flex gap-4 p-5" style={{ borderTop: `4px solid ${c.color}` }}>
            <img src={categoryIcon(c.icon)} alt="" loading="lazy" width={64} height={64} className="h-16 w-16 shrink-0 object-contain" />
            <div className="min-w-0">
              <h3 className="m-0 text-xl leading-tight">{c.name}</h3>
              <p className="mt-1 text-sm text-charcoal/75">{c.description}</p>
              {counts.get(c.slug) && <p className="mt-2 font-sub text-sm font-bold text-forest">{counts.get(c.slug)} quests</p>}
            </div>
          </li>
        ))}
      </ul>
    </Section>
  )
}

function Heroes() {
  return (
    <Section dark eyebrow="Your hero" title="Pick who you play as." intro="Nine heroes, nine companions. Your hero levels up with you and gets a new look as you earn areas, frames and titles.">
      <ul className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 lg:grid-cols-5">
        {ARCHETYPES.map((a) => (
          <li key={a.key} className="rounded-3xl border border-white/10 bg-gradient-to-b from-white/[0.09] to-white/[0.02] p-4 text-center transition hover:border-lime/50">
            <img src={`/brand/characters/${a.key}.webp`} alt="" loading="lazy" className="mx-auto h-44 object-contain drop-shadow-xl" />
            <h3 className="m-0 mt-3 text-lg">{a.name}</h3>
            <p className="mt-1 text-sm text-white/70">{a.blurb}</p>
            <img src={`/brand/companions/${a.companion}.webp`} alt="" loading="lazy" width={44} height={44} className="mx-auto mt-3 h-11 w-11 rounded-full bg-white/10 object-contain p-1" />
          </li>
        ))}
      </ul>
      <Link to="/register" className="btn-lime mt-10 px-7 py-3 text-lg">
        Choose your hero
      </Link>
    </Section>
  )
}

function GroveStory() {
  const rows = [
    { img: '/landing/bronze.webp', text: 'One habit earns the acorn medal.' },
    { img: '/landing/sapling.webp', text: 'Two, and a sapling sprouts while the fox finds its map.' },
    { img: '/landing/fruit.webp', text: 'Five grow a fruit tree.' },
    { img: '/landing/gold.webp', text: 'All six earn the tree medal.' },
  ]
  return (
    <section className="bg-parchment-dark">
      <div className="mx-auto grid max-w-7xl gap-10 px-5 py-16 lg:grid-cols-2 lg:items-center lg:gap-16 lg:px-10 lg:py-24">
        <div className="relative overflow-hidden rounded-3xl shadow-2xl">
          <img src="/landing/creek-960.webp" alt="A quiet creek at the edge of a forest" loading="lazy" width={960} height={540} className="block w-full" />
          <img src="/landing/fruit.webp" alt="" loading="lazy" className="absolute bottom-[10%] left-[14%] w-[24%]" />
          <img src="/landing/joy.webp" alt="" loading="lazy" className="bob absolute bottom-[6%] right-[14%] w-[28%]" />
        </div>
        <div>
          <p className="eyebrow text-forest">Your grove</p>
          <h2 className="m-0 mt-3 font-display text-4xl font-extrabold leading-[1.05] tracking-tight lg:text-5xl">A creekside grove that grows when you do.</h2>
          <p className="mt-4 text-lg text-charcoal/75">Six everyday habits feed a small grove on your home screen, kept by a fox. It never wilts: miss a day and it simply waits for you.</p>
          <ul className="m-0 mt-6 flex list-none flex-col gap-3 p-0">
            {rows.map((r) => (
              <li key={r.text} className="flex items-center gap-3">
                <img src={r.img} alt="" loading="lazy" className="h-11 w-11 shrink-0 object-contain" />
                <span className="font-sub text-lg font-bold">{r.text}</span>
              </li>
            ))}
          </ul>
        </div>
      </div>
    </section>
  )
}

function Ladder() {
  return (
    <Section eyebrow="The climb" title="From Beginner to Eco Hero." intro="Sixty levels in five tiers, with badges for streaks, firsts and whole paths along the way.">
      <ol className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 lg:grid-cols-5">
        {Object.values(TIERS).map((t) => (
          <li key={t.label} className="card flex flex-col items-center gap-1 p-5 text-center">
            <img src={t.img} alt="" loading="lazy" width={72} height={72} className="h-[72px] w-[72px] object-contain" />
            <h3 className="m-0 mt-1 text-lg">{t.label}</h3>
            <p className="m-0 text-sm text-charcoal/65">{t.range}</p>
          </li>
        ))}
      </ol>
      <ul className="m-0 mt-8 flex list-none flex-wrap items-center gap-3 p-0" aria-label="Some of the badges">
        {BADGES.map((b) => (
          <li key={b}>
            <img src={`/brand/badges/${b}.png`} alt="" loading="lazy" width={64} height={58} className="h-14 w-auto object-contain" />
          </li>
        ))}
        <li className="font-sub font-bold text-charcoal/65">and more to earn</li>
      </ul>
    </Section>
  )
}

function Together() {
  const cards = [
    { title: 'Posts', text: 'Share a finished quest, with a photo if you like, and cheer on what others did.' },
    { title: 'Journals', text: 'Keep a running story of a bigger change, like a balcony garden or a car-free month.' },
    { title: 'Discussions', text: 'Ask how others handle the hard parts and trade what works where you live.' },
  ]
  return (
    <Section eyebrow="Community" title="Play solo. Share if you feel like it." intro="Everything works on your own, and your profile can stay private. The community is there when you want company.">
      <ul className="m-0 grid list-none gap-5 p-0 md:grid-cols-3">
        {cards.map((c) => (
          <li key={c.title} className="card p-6">
            <h3 className="m-0 text-2xl">{c.title}</h3>
            <p className="mt-2 text-charcoal/75">{c.text}</p>
          </li>
        ))}
      </ul>
    </Section>
  )
}

function Closing() {
  const business = useBusinessConfig().data?.enabled
  return (
    <footer className="bg-ink text-white">
      <div className="mx-auto max-w-7xl px-5 py-16 lg:px-10 lg:py-24">
        <div className="relative overflow-hidden rounded-[2rem] bg-gradient-to-br from-forest to-forest-dark p-8 sm:p-12 lg:p-16">
          <img src="/landing/joy.webp" alt="" loading="lazy" className="pointer-events-none absolute -bottom-6 right-2 hidden w-64 sm:block lg:right-12 lg:w-80" />
          <h2 className="m-0 max-w-2xl font-display text-4xl font-extrabold leading-[1.05] tracking-tight lg:text-6xl">Your first quest is waiting.</h2>
          <p className="mt-4 max-w-xl text-lg text-white/85">Make a hero, pick a path and tick off one small thing today.</p>
          <div className="mt-8 flex flex-wrap gap-3">
            <Link to="/register" className="btn-lime px-7 py-3 text-lg">
              Start free
            </Link>
            <Link to="/login" className="btn-glass px-6 py-3 text-lg">
              Log in
            </Link>
          </div>
        </div>
        <div className="mt-12 flex flex-wrap items-center gap-x-6 gap-y-3 text-sm text-white/60">
          <Logo tone="dark" size="sm" />
          <span>In beta. For adults, 18 and over.</span>
          {business && (
            <Link to="/business" className="underline hover:text-white">
              For business
            </Link>
          )}
          <span className="flex-1" />
          <span>© {YEAR} ecohax</span>
        </div>
      </div>
    </footer>
  )
}
