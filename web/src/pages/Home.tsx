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
      <section className="header-band relative overflow-hidden px-4 pb-5 pt-4 text-white">
        <div className="flex items-end gap-4">
          <Link to="/profile/character" aria-label="Customise character">
            <CharacterPortrait character={ch} size="sm" />
          </Link>
          <div className="min-w-0 flex-1 pb-1">
            <p className="truncate font-sub text-xl font-extrabold">{ch.name}</p>
            {ch.title && <p className="text-sm text-gold">{ch.title}</p>}
            <div className="mt-2 flex items-center gap-2">
              <img src={tier.img} alt="" className="h-10 w-10" />
              <div>
                <p className="font-sub text-lg font-extrabold leading-none">Level {pr.level}</p>
                <p className="text-xs text-white/80">{tier.label}</p>
              </div>
            </div>
            <ProgressBar value={pct(pr.totalXp, pr.levelStartXp, pr.nextLevelXp)} color="bg-gold" className="mt-2 bg-white/25" />
            <p className="mt-1 text-xs text-white/85">
              {pr.totalXp - pr.levelStartXp} / {pr.nextLevelXp - pr.levelStartXp} XP to level {pr.level + 1}
            </p>
          </div>
        </div>
      </section>

      <div className="flex flex-col gap-5 p-4">
        <Creekside />

        <section>
          <div className="mb-2 flex items-baseline justify-between">
            <h2 className="m-0 text-lg">Daily quests</h2>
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
            <h2 className="mb-2 mt-0 text-lg">In progress</h2>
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

        <section>
          <h2 className="mb-2 mt-0 text-lg">Your skills</h2>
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
            <h2 className="mb-2 mt-0 text-lg">Suggested next</h2>
            <div className="flex flex-col gap-2">
              {recs.data.map((c) => (
                <ChallengeCard key={c.id} challenge={c} />
              ))}
            </div>
          </section>
        )}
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
