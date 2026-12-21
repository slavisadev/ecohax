import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { CharacterPortrait } from '../components/Avatar'
import { CategoryIcon, ChallengeCard, XpPill } from '../components/Challenge'
import { Creekside } from '../components/Creekside'
import { RewardModal } from '../components/RewardModal'
import { ErrorBox, ProgressBar, Spinner, useToast } from '../components/ui'
import { get } from '../lib/api'
import { TIERS, pct } from '../lib/format'
import { useCategoryMap, useCharacter, useMyQuests, useProgression } from '../lib/queries'
import { useSubmitCompletion } from '../lib/quests'
import type { AwardResult, Challenge, Quest } from '../lib/types'

export default function Home() {
  const character = useCharacter()
  const progression = useProgression()
  const quests = useMyQuests()
  const recs = useQuery({ queryKey: ['me', 'recommendations'], queryFn: () => get<Challenge[]>('/me/recommendations') })
  const { byId } = useCategoryMap()
  const [award, setAward] = useState<AwardResult | null>(null)

  if (character.isPending || progression.isPending) return <Spinner />
  if (character.error || progression.error) return <div className="p-4"><ErrorBox error={character.error ?? progression.error} /></div>
  const ch = character.data!
  const pr = progression.data!
  const tier = TIERS[pr.tier]
  const active = quests.data ?? []
  const today = active.filter((q) => q.challenge.type === 'DAILY')
  const ongoing = active.filter((q) => q.challenge.type !== 'DAILY')
  const doneToday = today.filter((q) => q.periodCompletionStatus === 'APPROVED').length

  return (
    <div>
      <section className="header-band relative isolate overflow-hidden px-4 pb-5 pt-4 text-white lg:p-8">
        <img src="/landing/creek-960.webp" alt="" className="absolute inset-y-0 right-0 -z-10 hidden h-full w-3/5 object-cover opacity-20 [mask-image:linear-gradient(to_right,transparent,black_60%)] lg:block" />
        <div className="flex flex-col gap-5 lg:flex-row lg:items-end lg:gap-8">
          <div className="flex min-w-0 flex-1 items-end gap-4 lg:gap-6">
            <Link to="/profile/character" aria-label="Customise character">
              <span className="block lg:hidden">
                <CharacterPortrait character={ch} size="sm" />
              </span>
              <span className="hidden lg:block">
                <CharacterPortrait character={ch} size="md" />
              </span>
            </Link>
            <div className="min-w-0 flex-1 pb-1">
              <p className="truncate font-sub text-xl font-extrabold lg:text-4xl">{ch.name}</p>
              {ch.title && <p className="text-sm text-gold lg:text-base">{ch.title}</p>}
              <div className="mt-2 flex items-center gap-2 lg:mt-4">
                <img src={tier.img} alt="" className="h-10 w-10 lg:h-12 lg:w-12" />
                <div>
                  <p className="font-sub text-lg font-extrabold leading-none lg:text-2xl">Level {pr.level}</p>
                  <p className="text-xs text-white/80 lg:text-sm">{tier.label}</p>
                </div>
              </div>
              <ProgressBar value={pct(pr.totalXp, pr.levelStartXp, pr.nextLevelXp)} color="bg-lime" className="mt-2 max-w-md bg-white/20 lg:mt-3" />
              <p className="mt-1 text-xs text-white/85 lg:text-sm">
                {pr.totalXp - pr.levelStartXp} / {pr.nextLevelXp - pr.levelStartXp} XP to level {pr.level + 1}
              </p>
            </div>
          </div>
          <dl className="m-0 grid grid-cols-3 gap-2 lg:w-96 lg:gap-3">
            {[
              ['Today', today.length ? `${doneToday}/${today.length}` : '0'],
              ['Best streak', `${pr.stats.bestDailyStreak}d`],
              ['Quests done', String(pr.stats.completionsTotal)],
            ].map(([label, value]) => (
              <div key={label} className="rounded-2xl border border-white/10 bg-white/[0.08] px-3 py-2.5 backdrop-blur lg:px-4 lg:py-4">
                <dd className="m-0 font-sub text-2xl font-extrabold leading-none lg:text-3xl">{value}</dd>
                <dt className="mt-1 text-xs text-white/70 lg:text-sm">{label}</dt>
              </div>
            ))}
          </dl>
        </div>
      </section>

      <div className="grid gap-5 p-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-6 lg:px-0 lg:py-6">
        <div className="flex min-w-0 flex-col gap-5">
          <Creekside />

          <section>
            <div className="mb-2 flex items-baseline justify-between">
              <h2 className="m-0 text-lg lg:text-xl">Daily quests</h2>
              {today.length > 0 && (
                <span className="text-sm font-bold text-charcoal/60">
                  {doneToday}/{today.length} done
                </span>
              )}
            </div>
            {quests.isPending ? (
              <Spinner />
            ) : today.length === 0 ? (
              <Link to="/quests" className="card block p-4 text-center text-sm">
                No daily habits yet. <span className="font-bold text-forest underline">Find one to start</span>
              </Link>
            ) : (
              <div className="card divide-y divide-stone/70">
                {today.map((q) => (
                  <DailyRow key={q.challenge.id} quest={q} onAward={setAward} />
                ))}
              </div>
            )}
          </section>

          {ongoing.length > 0 && (
            <section>
              <h2 className="mb-2 mt-0 text-lg lg:text-xl">In progress</h2>
              <div className="flex flex-col gap-2">
                {ongoing.map((q) => (
                  <ChallengeCard
                    key={q.challenge.id}
                    challenge={q.challenge}
                    right={
                      q.periodCompletionStatus === 'PENDING_REVIEW' ? (
                        <span className="text-xs font-bold text-earth">In review</span>
                      ) : q.target > 1 ? (
                        <span className="font-sub text-sm font-extrabold text-forest">
                          {q.progress}/{q.target}
                        </span>
                      ) : (
                        <XpPill xp={q.challenge.xpReward} />
                      )
                    }
                  />
                ))}
              </div>
            </section>
          )}
        </div>

        <div className="flex min-w-0 flex-col gap-5">
          <section>
            <h2 className="mb-2 mt-0 text-lg lg:text-xl">Your skills</h2>
            <div className="grid grid-cols-3 gap-2">
              {pr.categories.map((c) => {
                const cat = byId.get(c.categoryId)
                return (
                  <Link key={c.categoryId} to={`/quests?category=${c.slug}`} className="card flex flex-col items-center gap-1 p-2 text-center">
                    {cat && <CategoryIcon icon={cat.icon} size={44} />}
                    <span className="w-full truncate font-sub text-xs font-extrabold">{cat?.name.split(' ')[0] ?? c.slug}</span>
                    <span className="text-xs text-charcoal/60">Lv {c.level}</span>
                    <ProgressBar value={pct(c.totalXp, c.levelStartXp, c.nextLevelXp)} className="h-1.5 w-full" />
                  </Link>
                )
              })}
            </div>
          </section>

          {recs.data && recs.data.length > 0 && (
            <section>
              <h2 className="mb-2 mt-0 text-lg lg:text-xl">Suggested next</h2>
              <div className="flex flex-col gap-2">
                {recs.data.map((c) => (
                  <ChallengeCard key={c.id} challenge={c} />
                ))}
              </div>
            </section>
          )}
        </div>
      </div>
      <RewardModal award={award} onClose={() => setAward(null)} />
    </div>
  )
}

function DailyRow({ quest, onAward }: { quest: Quest; onAward: (a: AwardResult) => void }) {
  const submit = useSubmitCompletion(quest.challenge.id)
  const toast = useToast()
  const done = quest.periodCompletionStatus === 'APPROVED'
  const pending = quest.periodCompletionStatus === 'PENDING_REVIEW'
  // Only honour-system dailies can be ticked off from here; the rest go through the detail screen.
  const quick = quest.challenge.verificationPolicy === 'SELF' && quest.canSubmit

  return (
    <div className="flex items-center gap-3 p-3">
      <Link to={`/challenges/${quest.challenge.id}`} className="min-w-0 flex-1">
        <p className={`truncate font-sub font-bold ${done ? 'text-charcoal/50 line-through' : ''}`}>{quest.challenge.title}</p>
        <p className="text-xs text-charcoal/60">
          +{quest.challenge.xpReward} XP{quest.streak > 0 && ` · 🔥 ${quest.streak} day streak`}
          {pending && ' · in review'}
        </p>
      </Link>
      {quick ? (
        <button
          className="h-9 w-9 rounded-full border-2 border-forest text-forest transition hover:bg-leaf/20"
          aria-label={`Complete ${quest.challenge.title}`}
          disabled={submit.isPending}
          onClick={() =>
            submit.mutate(
              {},
              {
                onSuccess: (c) => c.award && onAward(c.award),
                onError: toast.error,
              },
            )
          }
        />
      ) : done ? (
        <span className="flex h-9 w-9 items-center justify-center rounded-full bg-forest text-white" aria-label="Done">
          ✓
        </span>
      ) : (
        <Link to={`/challenges/${quest.challenge.id}`} className="font-sub text-sm font-bold text-forest">
          Open
        </Link>
      )}
    </div>
  )
}
