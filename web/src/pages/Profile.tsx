import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { CharacterPortrait } from '../components/Avatar'
import { CategoryIcon } from '../components/Challenge'
import { PostCard } from '../components/Post'
import { ReportDialog, type ReportTarget } from '../components/Report'
import { Empty, ErrorBox, LoadMore, Modal, PageHeader, PremiumMark, ProgressBar, Spinner, useToast } from '../components/ui'
import { del, get, patch, post, put, qs } from '../lib/api'
import { useBusinessConfig } from '../lib/business'
import { ARCHETYPES, RARITY_STYLE, TIERS, assetImage, pct, timeAgo } from '../lib/format'
import { useBillingPlans, useCategories, useCategoryMap, useCharacter, useProfile, useProgression, useUnlocks } from '../lib/queries'
import { useResetSession, useSession } from '../lib/session'
import type { Completion, Journal, Page, Post, Progression, PublicProfile, Slot, Stats, UserSummary } from '../lib/types'

export default function MyProfile() {
  const { user } = useSession()
  const character = useCharacter()
  const progression = useProgression()
  const profile = useProfile()
  const billing = useBillingPlans()
  const business = useBusinessConfig()
  const reset = useResetSession()
  const navigate = useNavigate()

  async function logout() {
    await post('/auth/logout')
    await reset()
    navigate('/welcome', { replace: true })
  }

  if (character.isPending || progression.isPending) return <Spinner />
  if (character.error) return <div className="p-4"><ErrorBox error={character.error} /></div>
  const ch = character.data!
  const pr = progression.data!

  return (
    <div>
      <section className="header-band flex flex-col items-center gap-2 px-4 pb-5 pt-5 text-white">
        <CharacterPortrait character={ch} size="md" />
        <p className="mt-1 font-sub text-2xl font-extrabold">{ch.name}</p>
        {profile.data?.premium && <PremiumMark />}
        <p className="-mt-1 text-sm text-white/80">
          @{user?.username}
          {ch.title && <span className="text-gold"> · {ch.title}</span>}
        </p>
        <div className="flex items-center gap-2">
          <img src={TIERS[pr.tier].img} alt="" className="h-9 w-9" />
          <span className="font-sub font-extrabold">
            Level {pr.level} · {TIERS[pr.tier].label}
          </span>
        </div>
        <Link to="/profile/character" className="btn-gold mt-1">
          Customise character
        </Link>
      </section>
      <div className="flex flex-col gap-4 p-4">
        <ProgressSummary progression={pr} />
        <nav className="card divide-y divide-stone/70">
          {[
            [`/u/${user?.username}`, '🌍', 'My public profile'],
            ['/profile/journals', '📖', 'Journals'],
            ['/history', '📜', 'Completion history'],
            ...(billing.data?.enabled || profile.data?.premium ? [['/premium', '⭐', 'Premium']] : []),
            ['/profile/settings', '⚙️', 'Settings & privacy'],
            ...(business.data?.enabled ? [['/business', '🌲', 'For business']] : []),
          ].map(([to, icon, label]) => (
            <Link key={to} to={to} className="flex min-h-12 items-center gap-3 px-4 font-semibold hover:bg-black/5">
              <span>{icon}</span>
              <span className="flex-1">{label}</span>›
            </Link>
          ))}
          <button className="flex min-h-12 w-full items-center gap-3 px-4 text-left font-semibold text-danger hover:bg-black/5" onClick={logout}>
            <span>🚪</span>Sign out
          </button>
        </nav>
        {profile.data?.visibility === 'PRIVATE' && <p className="text-center text-xs text-charcoal/60">Your profile is private: only you can see your progress.</p>}
      </div>
    </div>
  )
}

export function ProgressSummary({ progression: pr }: { progression: Progression }) {
  const { byId } = useCategoryMap()
  return (
    <>
      <section className="card p-4">
        <div className="mb-1 flex justify-between text-sm font-bold">
          <span>{pr.totalXp.toLocaleString()} XP</span>
          <span className="text-charcoal/60">Next level at {pr.nextLevelXp.toLocaleString()}</span>
        </div>
        <ProgressBar value={pct(pr.totalXp, pr.levelStartXp, pr.nextLevelXp)} color="bg-gold" />
        <StatGrid stats={pr.stats} />
      </section>
      <section className="card p-4">
        <h2 className="mb-3 mt-0 text-base">Skills</h2>
        <div className="flex flex-col gap-3">
          {pr.categories.map((c) => {
            const cat = byId.get(c.categoryId)
            return (
              <div key={c.categoryId} className="flex items-center gap-3">
                {cat && <CategoryIcon icon={cat.icon} size={36} />}
                <div className="flex-1">
                  <div className="flex justify-between text-sm">
                    <span className="font-sub font-extrabold">{cat?.name ?? c.slug}</span>
                    <span className="font-bold">Lv {c.level}</span>
                  </div>
                  <ProgressBar value={pct(c.totalXp, c.levelStartXp, c.nextLevelXp)} className="h-2" />
                </div>
              </div>
            )
          })}
        </div>
      </section>
    </>
  )
}

function StatGrid({ stats }: { stats: Stats }) {
  const items: [string, number][] = [
    ['Quests done', stats.completionsTotal],
    ['Best daily streak', stats.bestDailyStreak],
    ['Best weekly streak', stats.bestWeeklyStreak],
    ['Photo quests', stats.photoCompletions],
    ['Posts shared', stats.postsShared],
    ['Comments', stats.commentsWritten],
  ]
  return (
    <dl className="mt-4 grid grid-cols-3 gap-2 text-center">
      {items.map(([l, v]) => (
        <div key={l} className="rounded-xl bg-parchment p-2">
          <dd className="m-0 font-sub text-xl font-extrabold text-forest">{v}</dd>
          <dt className="text-[11px] leading-tight text-charcoal/65">{l}</dt>
        </div>
      ))}
    </dl>
  )
}

export function CharacterEditor() {
  const qc = useQueryClient()
  const toast = useToast()
  const character = useCharacter()
  const unlocks = useUnlocks()
  const categories = useCategories()
  const [slot, setSlot] = useState<Slot>('BASE')
  const [name, setName] = useState<string | null>(null)

  const onSaved = (data: unknown) => {
    qc.setQueryData(['me', 'character'], data)
    qc.invalidateQueries({ queryKey: ['feed'] })
  }
  const equip = useMutation({
    mutationFn: ({ s, key }: { s: Slot; key: string | null }) => put(`/me/character/equipment/${s}`, { assetKey: key }),
    onSuccess: onSaved,
    onError: toast.error,
  })
  const update = useMutation({
    mutationFn: (body: { name?: string; archetype?: string; specializationCategoryId?: number }) => patch('/me/character', body),
    onSuccess: (d) => {
      onSaved(d)
      toast.ok('Saved')
    },
    onError: toast.error,
  })

  if (character.isPending || unlocks.isPending) return <Spinner />
  const ch = character.data!
  const tabs: [Slot, string][] = [
    ['BASE', 'Adventurer'],
    ['BACKGROUND', 'Area'],
    ['COMPANION', 'Companion'],
    ['TITLE', 'Title'],
    ['FRAME', 'Frame'],
  ]
  const options = (unlocks.data ?? []).filter((u) => u.asset.slot === slot)
  const equipped = slot === 'BASE' ? ch.archetype : ch.equipment[slot]

  return (
    <div>
      <PageHeader title="Customise" back="/profile" />
      <div className="sticky top-12 z-20 flex justify-center bg-parchment/95 lg:top-0 py-4 backdrop-blur">
        <div className="flex flex-col items-center">
          <CharacterPortrait character={ch} size="md" />
          <p className="mt-2 font-sub font-extrabold">{ch.name}</p>
          {ch.title && <p className="text-sm text-earth">{ch.title}</p>}
        </div>
      </div>
      <div className="flex gap-1 overflow-x-auto px-4">
        {tabs.map(([s, l]) => (
          <button key={s} className={slot === s ? 'chip-active' : 'chip'} onClick={() => setSlot(s)}>
            {l}
          </button>
        ))}
      </div>
      <div className="grid grid-cols-2 gap-3 p-4 sm:grid-cols-3">
        {options.map((u) => {
          const img = assetImage(u.asset.slot, u.asset.assetKey)
          const on = equipped === u.asset.assetKey
          return (
            <button
              key={u.asset.id}
              disabled={!u.unlocked || equip.isPending || update.isPending}
              onClick={() => (slot === 'BASE' ? update.mutate({ archetype: u.asset.assetKey }) : equip.mutate({ s: slot, key: u.asset.assetKey }))}
              className={`card relative flex flex-col items-center gap-1 p-3 text-center ${on ? 'border-forest ring-2 ring-forest' : ''} ${u.unlocked ? 'hover:border-leaf' : 'opacity-55'}`}
              aria-pressed={on}
            >
              {img ? (
                <img src={img} alt="" className={`h-20 object-contain ${u.unlocked ? '' : 'grayscale'}`} />
              ) : (
                <span className="flex h-20 items-center text-3xl">{slot === 'TITLE' ? '🏷️' : '🖼️'}</span>
              )}
              <span className="font-sub text-sm font-extrabold leading-tight">{u.asset.name}</span>
              <span className={`rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase ${RARITY_STYLE[u.asset.rarity] ?? ''}`}>{u.asset.rarity}</span>
              {!u.unlocked && <span className="text-[11px] text-charcoal/70">🔒 {u.asset.unlockHint}</span>}
              {on && <span className="absolute right-2 top-2 rounded-full bg-forest px-1.5 text-xs text-white">✓</span>}
            </button>
          )
        })}
      </div>
      {slot === 'COMPANION' && ch.equipment.COMPANION && (
        <div className="px-4">
          <button className="btn-ghost w-full" onClick={() => equip.mutate({ s: 'COMPANION', key: null })}>
            Travel without a companion
          </button>
        </div>
      )}
      {slot === 'BASE' && (
        <div className="flex flex-col gap-3 px-4 pb-4">
          <p className="text-center text-sm italic text-charcoal/70">{ARCHETYPES.find((a) => a.key === ch.archetype)?.blurb}</p>
          <div className="flex gap-2">
            <input className="input" maxLength={30} value={name ?? ch.name} onChange={(e) => setName(e.target.value)} aria-label="Adventurer name" />
            <button className="btn-primary" disabled={!name?.trim() || name === ch.name} onClick={() => update.mutate({ name: name!.trim() })}>
              Rename
            </button>
          </div>
          <label className="label" htmlFor="spec">
            Specialisation
          </label>
          <select
            id="spec"
            className="input"
            value={ch.specializationCategoryId ?? ''}
            onChange={(e) => e.target.value && update.mutate({ specializationCategoryId: Number(e.target.value) })}
          >
            <option value="">None</option>
            {categories.data?.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </div>
      )}
    </div>
  )
}

export function Settings() {
  const qc = useQueryClient()
  const toast = useToast()
  const profile = useProfile()
  const reset = useResetSession()
  const navigate = useNavigate()
  const blocks = useQuery({ queryKey: ['me', 'blocks'], queryFn: () => get<UserSummary[]>('/me/blocks') })
  const [form, setForm] = useState<Record<string, string> | null>(null)
  const [deleting, setDeleting] = useState(false)
  const [password, setPassword] = useState('')
  // Accounts made with Google have no password; the server then deletes without one.
  const noPassword = profile.data?.hasPassword === false

  const save = useMutation({
    mutationFn: (body: Record<string, string>) => patch('/me/profile', body),
    onSuccess: (d) => {
      qc.setQueryData(['me', 'profile'], d)
      setForm(null)
      toast.ok('Profile saved')
    },
    onError: toast.error,
  })
  const unblock = useMutation({ mutationFn: (id: number) => del(`/users/${id}/block`), onSuccess: () => blocks.refetch(), onError: toast.error })
  const remove = useMutation({
    mutationFn: () => del('/me', { password }),
    onSuccess: async () => {
      await reset()
      navigate('/welcome', { replace: true })
    },
    onError: toast.error,
  })

  if (profile.isPending) return <Spinner />
  const p = profile.data!
  const f = form ?? { displayName: p.displayName, bio: p.bio ?? '', country: p.country ?? '', timezone: p.timezone, visibility: p.visibility }
  const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>) => setForm({ ...f, [k]: e.target.value })

  return (
    <div>
      <PageHeader title="Settings" back="/profile" />
      <div className="flex flex-col gap-4 p-4">
        <form
          className="card flex flex-col gap-3 p-4"
          onSubmit={(e) => {
            e.preventDefault()
            const { country, ...rest } = f
            save.mutate(country ? { ...rest, country: country.toUpperCase() } : rest)
          }}
        >
          <h2 className="m-0 text-base">Profile</h2>
          <p className="text-xs text-charcoal/60">Signed in as {p.email}</p>
          <div>
            <label className="label" htmlFor="s-name">
              Display name
            </label>
            <input id="s-name" className="input" maxLength={40} required value={f.displayName} onChange={set('displayName')} />
          </div>
          <div>
            <label className="label" htmlFor="s-bio">
              Bio
            </label>
            <textarea id="s-bio" className="input" maxLength={280} rows={3} value={f.bio} onChange={set('bio')} />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="label" htmlFor="s-country">
                Country code
              </label>
              <input id="s-country" className="input uppercase placeholder:normal-case" maxLength={2} pattern="[A-Za-z]{2}" placeholder="e.g. RS" value={f.country} onChange={set('country')} />
            </div>
            <div>
              <label className="label" htmlFor="s-tz">
                Time zone
              </label>
              <input id="s-tz" className="input" value={f.timezone} onChange={set('timezone')} />
            </div>
          </div>
          <fieldset>
            <legend className="label">Profile visibility</legend>
            <div className="flex gap-2">
              {(['PUBLIC', 'PRIVATE'] as const).map((v) => (
                <button type="button" key={v} className={f.visibility === v ? 'chip-active' : 'chip'} onClick={() => setForm({ ...f, visibility: v })}>
                  {v === 'PUBLIC' ? '🌍 Public' : '🔒 Private'}
                </button>
              ))}
            </div>
            <p className="mt-1 text-xs text-charcoal/60">Private hides your level, skills and posts from others. Nothing is shared unless you choose to post it.</p>
          </fieldset>
          <button className="btn-primary" disabled={!form || save.isPending}>
            Save
          </button>
        </form>

        <section className="card p-4">
          <h2 className="m-0 text-base">Blocked users</h2>
          {blocks.data?.length === 0 && <p className="mt-2 text-sm text-charcoal/60">You haven't blocked anyone.</p>}
          {blocks.data?.map((b) => (
            <div key={b.id} className="mt-2 flex items-center justify-between">
              <span>
                {b.displayName} <span className="text-sm text-charcoal/50">@{b.username}</span>
              </span>
              <button className="btn-ghost min-h-9 py-1 text-sm" onClick={() => unblock.mutate(b.id)}>
                Unblock
              </button>
            </div>
          ))}
        </section>

        <section className="card border-danger/40 p-4">
          <h2 className="m-0 text-base text-danger">Delete account</h2>
          <p className="mt-1 text-sm text-charcoal/70">This removes your profile, photos and posts permanently. It cannot be undone.</p>
          <button className="btn-danger mt-3" onClick={() => setDeleting(true)}>
            Delete my account
          </button>
        </section>
      </div>
      <Modal open={deleting} onClose={() => setDeleting(false)} title="Delete your account?">
        {noPassword ? (
          <p className="text-sm">This account signs in with Google, so there is no password to enter. Deleting cannot be undone.</p>
        ) : (
          <>
            <p className="text-sm">Enter your password to confirm.</p>
            <input type="password" className="input mt-2" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} aria-label="Password" />
          </>
        )}
        <div className="mt-4 flex gap-2">
          <button className="btn-ghost flex-1" onClick={() => setDeleting(false)}>
            Cancel
          </button>
          <button className="btn-danger flex-1" disabled={(!noPassword && !password) || remove.isPending} onClick={() => remove.mutate()}>
            Delete forever
          </button>
        </div>
      </Modal>
    </div>
  )
}

export function UserProfile() {
  const username = useParams().username!
  const qc = useQueryClient()
  const toast = useToast()
  const [report, setReport] = useState<ReportTarget | null>(null)
  const profile = useQuery({ queryKey: ['user', username], queryFn: () => get<PublicProfile>(`/users/${username}`) })
  const posts = useInfiniteQuery({
    queryKey: ['posts', 'user', username],
    queryFn: ({ pageParam }) => get<Page<Post>>(`/users/${username}/posts${qs({ before: pageParam })}`),
    initialPageParam: undefined as number | undefined,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
    enabled: !!profile.data && !profile.data.restricted,
  })
  const journals = useQuery({
    queryKey: ['journals', username],
    queryFn: () => get<Journal[]>(`/users/${username}/journals`),
    enabled: !!profile.data && !profile.data.restricted,
  })
  const refresh = () => qc.invalidateQueries({ queryKey: ['user', username] })
  const follow = useMutation({
    mutationFn: (on: boolean) => (on ? post(`/users/${username}/follow`) : del(`/users/${username}/follow`)),
    onSuccess: () => {
      refresh()
      qc.invalidateQueries({ queryKey: ['feed'] })
    },
    onError: toast.error,
  })
  const block = useMutation({
    mutationFn: (on: boolean) => (on ? post(`/users/${profile.data!.user.id}/block`) : del(`/users/${profile.data!.user.id}/block`)),
    onSuccess: () => {
      refresh()
      qc.invalidateQueries({ queryKey: ['feed'] })
      qc.invalidateQueries({ queryKey: ['me', 'blocks'] })
    },
    onError: toast.error,
  })

  if (profile.isPending) return <Spinner />
  if (profile.error) return <div className="p-4"><ErrorBox error={profile.error} /></div>
  const p = profile.data!
  const ch = p.user.character

  return (
    <div>
      <PageHeader title={p.user.displayName} back="/community" />
      <section className="flex flex-col items-center gap-2 p-4">
        {ch && <CharacterPortrait character={ch} size="md" />}
        <p className="font-sub text-xl font-extrabold">{p.user.displayName}</p>
        {p.premium && <PremiumMark className="-mt-1" />}
        <p className="-mt-2 text-sm text-charcoal/60">
          @{p.user.username}
          {ch?.title && <span className="text-earth"> · {ch.title}</span>}
        </p>
        {p.bio && <p className="max-w-sm text-center text-sm">{p.bio}</p>}
        <div className="flex gap-6 text-center text-sm">
          <div>
            <b className="block font-sub text-lg">{p.posts}</b>posts
          </div>
          <div>
            <b className="block font-sub text-lg">{p.followers}</b>followers
          </div>
          <div>
            <b className="block font-sub text-lg">{p.following}</b>following
          </div>
        </div>
        {!p.isMe && (
          <div className="flex w-full max-w-sm gap-2">
            {!p.blockedByMe && (
              <button className={p.isFollowing ? 'btn-ghost flex-1' : 'btn-primary flex-1'} disabled={follow.isPending} onClick={() => follow.mutate(!p.isFollowing)}>
                {p.isFollowing ? 'Following' : 'Follow'}
              </button>
            )}
            <button
              className="btn-ghost"
              onClick={() => (p.blockedByMe || confirm(`Block ${p.user.displayName}? You won't see each other's content.`)) && block.mutate(!p.blockedByMe)}
            >
              {p.blockedByMe ? 'Unblock' : 'Block'}
            </button>
            <button className="btn-ghost" onClick={() => setReport({ type: 'USER', id: p.user.id })} aria-label="Report user">
              ⚑
            </button>
          </div>
        )}
      </section>

      <div className="flex flex-col gap-4 px-4 pb-4">
        {p.restricted ? (
          <Empty title="This profile is private" img="/brand/icons/home.png" />
        ) : (
          <>
            {p.showcase.length > 0 && (
              <section className="card flex justify-center gap-4 p-3">
                {p.showcase.map((a) => (
                  <div key={a.id} className="flex w-20 flex-col items-center text-center">
                    <img src={`/brand/${a.icon}.png`} alt="" className="h-14 w-14 object-contain" />
                    <span className="text-[11px] font-bold leading-tight">{a.name}</span>
                  </div>
                ))}
              </section>
            )}
            {p.progression && <ProgressSummary progression={p.progression} />}
            {!!journals.data?.length && (
              <section>
                <h2 className="mb-2 mt-0 text-base">Journals</h2>
                <div className="flex flex-col gap-2">
                  {journals.data.map((j) => (
                    <JournalRow key={j.id} journal={j} />
                  ))}
                </div>
              </section>
            )}
            <h2 className="m-0 text-base">Posts</h2>
            {posts.data?.pages.flatMap((pg) => pg.items).map((po) => <PostCard key={po.id} post={po} />)}
            {posts.data && posts.data.pages[0].items.length === 0 && <p className="text-sm text-charcoal/60">No posts yet.</p>}
            <LoadMore hasMore={!!posts.hasNextPage} loading={posts.isFetchingNextPage} onClick={() => posts.fetchNextPage()} />
          </>
        )}
      </div>
      <ReportDialog target={report} onClose={() => setReport(null)} />
    </div>
  )
}

function JournalRow({ journal: j }: { journal: Journal }) {
  return (
    <Link to={`/journals/${j.id}`} className="card flex items-center gap-3 p-3 hover:border-leaf">
      {j.category ? <CategoryIcon icon={j.category.icon} size={36} /> : <span className="text-2xl">📖</span>}
      <div className="min-w-0 flex-1">
        <p className="truncate font-sub font-extrabold">{j.title}</p>
        <p className="text-xs text-charcoal/60">
          {j.postCount} entries · started {timeAgo(j.createdAt)}
        </p>
      </div>
      ›
    </Link>
  )
}

export function MyJournals() {
  const qc = useQueryClient()
  const toast = useToast()
  const categories = useCategories()
  const journals = useQuery({ queryKey: ['me', 'journals'], queryFn: () => get<Journal[]>('/me/journals') })
  const [form, setForm] = useState({ title: '', description: '', categoryId: '' })
  const create = useMutation({
    mutationFn: () => post<Journal>('/journals', { title: form.title, description: form.description || undefined, categoryId: form.categoryId ? Number(form.categoryId) : undefined }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['me', 'journals'] })
      setForm({ title: '', description: '', categoryId: '' })
      toast.ok('Journal created')
    },
    onError: toast.error,
  })
  return (
    <div>
      <PageHeader title="Journals" back="/profile" />
      <div className="flex flex-col gap-4 p-4">
        <p className="text-sm text-charcoal/70">A journal groups your posts into a longer story, like “My zero-waste kitchen”. Pick it when you share.</p>
        <form
          className="card flex flex-col gap-3 p-4"
          onSubmit={(e) => {
            e.preventDefault()
            create.mutate()
          }}
        >
          <input className="input" placeholder="Journal title" required maxLength={80} value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} aria-label="Journal title" />
          <textarea className="input" placeholder="What's it about? (optional)" maxLength={500} rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} aria-label="Description" />
          <select className="input" value={form.categoryId} onChange={(e) => setForm({ ...form, categoryId: e.target.value })} aria-label="Category">
            <option value="">Any category</option>
            {categories.data?.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
          <button className="btn-primary" disabled={create.isPending}>
            Create journal
          </button>
        </form>
        {journals.isPending ? <Spinner /> : journals.data?.map((j) => <JournalRow key={j.id} journal={j} />)}
      </div>
    </div>
  )
}

export function JournalPage() {
  const id = Number(useParams().id)
  const journal = useQuery({ queryKey: ['journal', id], queryFn: () => get<Journal>(`/journals/${id}`) })
  const posts = useInfiniteQuery({
    queryKey: ['posts', 'journal', id],
    queryFn: ({ pageParam }) => get<Page<Post>>(`/journals/${id}/posts${qs({ before: pageParam })}`),
    initialPageParam: undefined as number | undefined,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
  })
  const items = posts.data?.pages.flatMap((p) => p.items) ?? []
  return (
    <div>
      <PageHeader title={journal.data?.title ?? 'Journal'} back={journal.data ? `/u/${journal.data.owner.username}` : '/community'} />
      <div className="flex flex-col gap-3 p-4">
        {journal.error && <ErrorBox error={journal.error} />}
        {journal.data?.description && <p className="card p-3 text-sm">{journal.data.description}</p>}
        {posts.isPending ? <Spinner /> : items.length === 0 ? <Empty title="No entries yet" /> : items.map((p) => <PostCard key={p.id} post={p} />)}
        <LoadMore hasMore={!!posts.hasNextPage} loading={posts.isFetchingNextPage} onClick={() => posts.fetchNextPage()} />
      </div>
    </div>
  )
}

export function History() {
  const history = useInfiniteQuery({
    queryKey: ['me', 'completions'],
    queryFn: ({ pageParam }) => get<Page<Completion>>(`/me/completions${qs({ before: pageParam })}`),
    initialPageParam: undefined as number | undefined,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
  })
  const items = history.data?.pages.flatMap((p) => p.items) ?? []
  const label: Record<string, [string, string]> = {
    APPROVED: ['Approved', 'text-forest'],
    PENDING_REVIEW: ['In review', 'text-earth'],
    REJECTED: ['Not approved', 'text-danger'],
    REVERSED: ['Reversed', 'text-danger'],
  }
  return (
    <div>
      <PageHeader title="History" back="/profile" />
      <div className="flex flex-col gap-2 p-4">
        {history.isPending ? (
          <Spinner />
        ) : items.length === 0 ? (
          <Empty title="No completions yet" img="/brand/badges/first_step.png">
            Your finished quests will appear here.
          </Empty>
        ) : (
          items.map((c) => (
            <Link key={c.id} to={`/challenges/${c.challengeId}`} className="card flex items-center gap-3 p-3">
              <div className="min-w-0 flex-1">
                <p className="truncate font-sub font-extrabold">{c.challengeTitle}</p>
                <p className="text-xs text-charcoal/60">
                  {timeAgo(c.submittedAt)} · <span className={`font-bold ${label[c.status]?.[1]}`}>{label[c.status]?.[0] ?? c.status}</span>
                </p>
              </div>
              {c.evidence[0] && <img src={c.evidence[0].thumbUrl} alt="" className="h-10 w-10 rounded-lg object-cover" />}
              <span className={`font-sub text-sm font-extrabold ${c.status === 'APPROVED' ? 'text-forest' : 'text-charcoal/40'}`}>+{c.xpReward}</span>
            </Link>
          ))
        )}
        <LoadMore hasMore={!!history.hasNextPage} loading={history.isFetchingNextPage} onClick={() => history.fetchNextPage()} />
      </div>
    </div>
  )
}
