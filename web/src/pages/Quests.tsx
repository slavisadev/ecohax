import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { CategoryIcon, ChallengeCard } from '../components/Challenge'
import { Empty, ErrorBox, PageHeader, ProgressBar, Spinner, Tabs } from '../components/ui'
import { get, qs } from '../lib/api'
import { TYPE_LABEL, pct } from '../lib/format'
import { useCategories, useMyQuests, useProgression } from '../lib/queries'
import type { Challenge, ChallengeType } from '../lib/types'

export default function Quests() {
  const [params, setParams] = useSearchParams()
  const tab = (params.get('tab') as 'explore' | 'mine') ?? 'explore'
  return (
    <div>
      <PageHeader title="Quests">
        <div className="mt-3">
          <Tabs
            value={tab}
            onChange={(v) => setParams((p) => (p.set('tab', v), p), { replace: true })}
            options={[
              { value: 'explore', label: 'Skill paths' },
              { value: 'mine', label: 'My quests' },
            ]}
          />
        </div>
      </PageHeader>
      {tab === 'explore' ? <Explore /> : <Mine />}
    </div>
  )
}

function Explore() {
  const [params, setParams] = useSearchParams()
  const categories = useCategories()
  const progression = useProgression()
  const [q, setQ] = useState('')
  const [type, setType] = useState<ChallengeType | ''>('')
  const category = params.get('category') ?? categories.data?.[0]?.slug ?? ''
  const searching = q.trim().length >= 2

  const challenges = useQuery({
    queryKey: ['challenges', searching ? '' : category, type, searching ? q.trim() : ''],
    queryFn: () => get<Challenge[]>(`/challenges${qs({ category: searching ? undefined : category, type, q: searching ? q.trim() : undefined })}`),
    enabled: !!category || searching,
  })
  const mine = useMyQuests('ALL')
  const startedIds = new Set((mine.data ?? []).filter((m) => m.status === 'ACTIVE').map((m) => m.challenge.id))
  const doneIds = new Set((mine.data ?? []).filter((m) => m.status === 'COMPLETED').map((m) => m.challenge.id))

  const cat = categories.data?.find((c) => c.slug === category)
  const catProgress = progression.data?.categories.find((c) => c.slug === category)
  const level = progression.data?.level ?? 1

  if (categories.isPending) return <Spinner />
  if (categories.error) return <div className="p-4"><ErrorBox error={categories.error} /></div>

  const status = (c: Challenge) =>
    doneIds.has(c.id) ? (
      <span className="font-sub text-xs font-extrabold text-forest">✓ Done</span>
    ) : startedIds.has(c.id) ? (
      <span className="font-sub text-xs font-extrabold text-sky-700">Active</span>
    ) : undefined

  return (
    <div className="flex flex-col gap-4 p-4">
      <input className="input" type="search" placeholder="Search all quests…" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search quests" />

      {!searching && (
        <div className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
          {categories.data!.map((c) => (
            <button
              key={c.slug}
              onClick={() => setParams((p) => (p.set('category', c.slug), p), { replace: true })}
              className={`flex w-20 shrink-0 flex-col items-center gap-1 rounded-2xl p-2 transition ${c.slug === category ? 'bg-forest/15 ring-2 ring-forest' : 'hover:bg-black/5'}`}
              aria-pressed={c.slug === category}
            >
              <CategoryIcon icon={c.icon} size={48} />
              <span className="text-center font-sub text-[11px] font-extrabold leading-tight">{c.name.split(' ')[0]}</span>
            </button>
          ))}
        </div>
      )}

      <div className="flex gap-2 overflow-x-auto lg:flex-wrap">
        {(['', 'DAILY', 'WEEKLY', 'ONE_TIME', 'MILESTONE', 'LEARNING', 'PROJECT'] as const).map((t) => (
          <button key={t} className={type === t ? 'chip-active' : 'chip'} onClick={() => setType(t)}>
            {t ? TYPE_LABEL[t] : 'All types'}
          </button>
        ))}
      </div>

      {!searching && cat && (
        <div className="card flex items-center gap-3 p-3">
          <CategoryIcon icon={cat.icon} size={52} />
          <div className="flex-1">
            <p className="font-sub font-extrabold">{cat.name}</p>
            <p className="text-xs text-charcoal/70">{cat.description}</p>
            {catProgress && (
              <div className="mt-1.5 flex items-center gap-2">
                <span className="text-xs font-bold">Lv {catProgress.level}</span>
                <ProgressBar value={pct(catProgress.totalXp, catProgress.levelStartXp, catProgress.nextLevelXp)} className="h-2 flex-1" />
              </div>
            )}
          </div>
        </div>
      )}

      {challenges.isPending ? (
        <Spinner />
      ) : challenges.error ? (
        <ErrorBox error={challenges.error} retry={() => challenges.refetch()} />
      ) : challenges.data!.length === 0 ? (
        <Empty title="No quests found" img="/brand/emblem.png">
          Try another filter.
        </Empty>
      ) : searching || !cat ? (
        <div className="flex flex-col gap-2">
          {challenges.data!.map((c) => (
            <ChallengeCard key={c.id} challenge={c} right={status(c)} locked={c.minLevel > level ? `Level ${c.minLevel}` : undefined} />
          ))}
        </div>
      ) : (
        // Skill tree: one path per branch, ordered by level requirement.
        cat.branches.map((b) => {
          const list = challenges.data!.filter((c) => c.branchId === b.id).sort((x, y) => x.minLevel - y.minLevel || x.xpReward - y.xpReward)
          if (!list.length) return null
          return (
            <section key={b.id}>
              <h3 className="m-0 font-sub text-base">{b.name}</h3>
              <p className="mb-2 text-xs text-charcoal/65">{b.description}</p>
              <ol className="relative flex flex-col gap-2 border-l-4 border-dotted border-leaf/60 pl-4">
                {list.map((c) => (
                  <li key={c.id} className="relative">
                    <span
                      className={`absolute -left-[27px] top-1/2 h-4 w-4 -translate-y-1/2 rounded-full border-2 border-parchment ${doneIds.has(c.id) ? 'bg-forest' : c.minLevel > level ? 'bg-stone' : 'bg-gold'}`}
                    />
                    <ChallengeCard challenge={c} right={status(c)} locked={c.minLevel > level ? `Level ${c.minLevel}` : undefined} />
                  </li>
                ))}
              </ol>
            </section>
          )
        })
      )}
    </div>
  )
}

function Mine() {
  const [status, setStatus] = useState<'ACTIVE' | 'COMPLETED' | 'ABANDONED'>('ACTIVE')
  const quests = useMyQuests(status)
  return (
    <div className="flex flex-col gap-3 p-4">
      <div className="flex gap-2">
        {(['ACTIVE', 'COMPLETED', 'ABANDONED'] as const).map((s) => (
          <button key={s} className={status === s ? 'chip-active' : 'chip'} onClick={() => setStatus(s)}>
            {s.charAt(0) + s.slice(1).toLowerCase()}
          </button>
        ))}
        <span className="flex-1" />
        <Link to="/history" className="self-center text-sm font-bold text-forest underline">
          History
        </Link>
      </div>
      {quests.isPending ? (
        <Spinner />
      ) : quests.error ? (
        <ErrorBox error={quests.error} />
      ) : quests.data!.length === 0 ? (
        <Empty title={status === 'ACTIVE' ? 'No active quests' : 'Nothing here yet'} img="/brand/icons/nature.png">
          {status === 'ACTIVE' && 'Pick a skill path and start your first quest.'}
        </Empty>
      ) : (
        quests.data!.map((q) => (
          <ChallengeCard
            key={q.challenge.id}
            challenge={q.challenge}
            right={
              q.periodCompletionStatus === 'PENDING_REVIEW' ? (
                <span className="text-xs font-bold text-earth">In review</span>
              ) : q.periodCompletionStatus === 'APPROVED' ? (
                <span className="text-xs font-bold text-forest">✓ {q.challenge.type === 'DAILY' ? 'Today' : q.challenge.type === 'WEEKLY' ? 'This week' : 'Done'}</span>
              ) : q.target > 1 ? (
                <span className="font-sub text-sm font-extrabold text-forest">
                  {q.progress}/{q.target}
                </span>
              ) : undefined
            }
          />
        ))
      )}
    </div>
  )
}
