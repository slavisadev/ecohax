import { useMutation, useQueries, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { CategoryIcon, XpPill } from '../components/Challenge'
import { RewardModal } from '../components/RewardModal'
import { PhotoPicker, ShareDialog } from '../components/Share'
import { ErrorBox, PageHeader, ProgressBar, Spinner, useToast } from '../components/ui'
import { ApiError, del, get, post, put } from '../lib/api'
import { DIFFICULTY_LABEL, POLICY_LABEL, TYPE_LABEL, isoDate } from '../lib/format'
import { useCategoryMap, useProgression } from '../lib/queries'
import { useSubmitCompletion } from '../lib/quests'
import type { AwardResult, Challenge, Completion, Media, Quest } from '../lib/types'

export default function ChallengeDetail() {
  const id = Number(useParams().id)
  const qc = useQueryClient()
  const toast = useToast()
  const { byId } = useCategoryMap()
  const progression = useProgression()

  const challenge = useQuery({ queryKey: ['challenge', id], queryFn: () => get<Challenge>(`/challenges/${id}`) })
  const quest = useQuery({
    queryKey: ['quest', id],
    queryFn: () =>
      get<Quest>(`/me/challenges/${id}`).catch((e) => {
        if (e instanceof ApiError && e.status === 404) return null
        throw e
      }),
  })
  const prereqs = useQueries({
    queries: (challenge.data?.prerequisiteIds ?? []).map((pid) => ({
      queryKey: ['challenge', pid],
      queryFn: () => get<Challenge>(`/challenges/${pid}`),
    })),
  })

  const setQuest = (q: Quest) => {
    qc.setQueryData(['quest', id], q)
    qc.invalidateQueries({ queryKey: ['me', 'quests'] })
  }
  const start = useMutation({ mutationFn: () => post<Quest>('/me/challenges', { challengeId: id }), onSuccess: setQuest, onError: toast.error })
  const abandon = useMutation({
    mutationFn: () => del(`/me/challenges/${id}`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['quest', id] })
      qc.invalidateQueries({ queryKey: ['me', 'quests'] })
    },
    onError: toast.error,
  })

  if (challenge.isPending || quest.isPending) return <Spinner />
  if (challenge.error) return <div className="p-4"><ErrorBox error={challenge.error} /></div>
  const c = challenge.data!
  const q = quest.data
  const cat = byId.get(c.categoryId)
  const level = progression.data?.level ?? 1
  const active = q?.status === 'ACTIVE'

  return (
    <div>
      <PageHeader title={c.title} back="/quests">
        <div className="mt-2 flex flex-wrap items-center gap-2 text-xs">
          {cat && (
            <Link to={`/quests?category=${cat.slug}`} className="flex items-center gap-1 rounded-full bg-white/15 px-2 py-0.5 font-bold">
              <CategoryIcon icon={cat.icon} size={18} /> {cat.name}
            </Link>
          )}
          <span className="rounded-full bg-white/15 px-2 py-0.5 font-bold">{TYPE_LABEL[c.type]}</span>
          <span className="rounded-full bg-white/15 px-2 py-0.5 font-bold">{DIFFICULTY_LABEL[c.difficulty]}</span>
          <span className="rounded-full bg-gold px-2 py-0.5 font-extrabold text-charcoal">+{c.xpReward} XP</span>
        </div>
      </PageHeader>

      <div className="flex flex-col gap-4 p-4">
        <section className="card p-4">
          <p className="font-sub font-bold">{c.summary}</p>
          <p className="mt-2 whitespace-pre-wrap text-[15px] text-charcoal/85">{c.description}</p>
          {c.targetCount > 1 && c.type !== 'PROJECT' && (
            <p className="mt-3 text-sm">
              <b>Goal:</b> {c.targetCount} {c.unit ?? (c.type === 'WEEKLY' ? 'days this week' : 'times')}
            </p>
          )}
          <p className="mt-2 text-sm">
            <b>Verification:</b> {POLICY_LABEL[c.verificationPolicy]}
          </p>
          {c.localNote && <p className="mt-3 rounded-xl bg-sky/15 p-3 text-sm">📍 {c.localNote}</p>}
          {prereqs.length > 0 && (
            <div className="mt-3 text-sm">
              <b>Complete first:</b>{' '}
              {prereqs.map((p, i) => (
                <span key={c.prerequisiteIds[i]}>
                  {i > 0 && ', '}
                  <Link to={`/challenges/${c.prerequisiteIds[i]}`} className="font-semibold text-forest underline">
                    {p.data?.title ?? '…'}
                  </Link>
                </span>
              ))}
            </div>
          )}
        </section>

        {!q || q.status === 'ABANDONED' ? (
          c.minLevel > level ? (
            <div className="card p-4 text-center font-sub font-bold text-earth">🔒 Reach level {c.minLevel} to unlock this quest</div>
          ) : (
            <button className="btn-primary text-lg" onClick={() => start.mutate()} disabled={start.isPending}>
              {q ? 'Restart quest' : 'Start quest'}
            </button>
          )
        ) : (
          <>
            {active && <Tracker quest={q} onChange={setQuest} />}
            <CompletionPanel quest={q} />
          </>
        )}

        <Link
          to={`/discussions/new?category=${c.categorySlug}&challenge=${c.id}`}
          className="card flex items-center gap-3 p-3 text-sm hover:border-leaf"
        >
          <img src="/brand/icons/community.png" alt="" className="h-9 w-9" />
          <span className="flex-1">
            <b className="font-sub">Ask or share tips</b>
            <span className="block text-charcoal/65">Start a discussion about this quest</span>
          </span>
          ›
        </Link>

        {active && (
          <button className="self-center text-sm font-semibold text-charcoal/50 underline" onClick={() => confirm('Abandon this quest? Your XP is kept.') && abandon.mutate()}>
            Abandon quest
          </button>
        )}
      </div>
    </div>
  )
}

/** Progress tracking for multi-day quests: day logs (weekly, milestone) and steps (project). */
function Tracker({ quest, onChange }: { quest: Quest; onChange: (q: Quest) => void }) {
  const toast = useToast()
  const id = quest.challenge.id
  const type = quest.challenge.type
  const [amount, setAmount] = useState(1)
  const log = useMutation({
    mutationFn: ({ date, value }: { date: string; value?: number }) => post<Quest>(`/me/challenges/${id}/logs`, { date, value }),
    onSuccess: onChange,
    onError: toast.error,
  })
  const unlog = useMutation({ mutationFn: (date: string) => del<Quest>(`/me/challenges/${id}/logs/${date}`), onSuccess: onChange, onError: toast.error })
  const step = useMutation({
    mutationFn: ({ stepId, done }: { stepId: number; done: boolean }) =>
      done ? put<Quest>(`/me/challenges/${id}/steps/${stepId}`) : del<Quest>(`/me/challenges/${id}/steps/${stepId}`),
    onSuccess: onChange,
    onError: toast.error,
  })

  if (type === 'PROJECT') {
    return (
      <section className="card p-4">
        <h2 className="mb-2 mt-0 text-base">
          Steps · {quest.progress}/{quest.target}
        </h2>
        <ProgressBar value={(quest.progress / Math.max(1, quest.target)) * 100} className="mb-3" />
        <ul className="flex flex-col gap-1">
          {quest.challenge.steps.map((s) => {
            const done = quest.stepsDone.includes(s.id)
            return (
              <li key={s.id}>
                <label className="flex min-h-11 items-center gap-3 rounded-lg px-1 hover:bg-black/5">
                  <input
                    type="checkbox"
                    className="h-5 w-5 accent-forest"
                    checked={done}
                    disabled={step.isPending || quest.periodCompletionStatus === 'APPROVED'}
                    onChange={() => step.mutate({ stepId: s.id, done: !done })}
                  />
                  <span className={done ? 'text-charcoal/50 line-through' : ''}>{s.title}</span>
                </label>
              </li>
            )
          })}
        </ul>
      </section>
    )
  }

  if (type !== 'WEEKLY' && type !== 'MILESTONE') return null

  // The server accepts logs for today and the previous 6 days.
  const days = Array.from({ length: 7 }, (_, i) => {
    const d = new Date()
    d.setDate(d.getDate() - (6 - i))
    return d
  })
  const logged = new Set(quest.loggedDates)
  const today = isoDate(new Date())

  return (
    <section className="card p-4">
      <h2 className="mb-1 mt-0 text-base">
        {type === 'WEEKLY' ? 'This week' : 'Progress'} · {quest.progress}/{quest.target} {quest.challenge.unit ?? ''}
      </h2>
      <ProgressBar value={(quest.progress / Math.max(1, quest.target)) * 100} className="mb-3" />
      {type === 'WEEKLY' && <p className="mb-2 text-xs text-charcoal/60">Weeks run Monday to Sunday. Tap a day to log or unlog it.</p>}
      <div className="grid grid-cols-7 gap-1">
        {days.map((d) => {
          const key = isoDate(d)
          const on = logged.has(key)
          return (
            <button
              key={key}
              disabled={log.isPending || unlog.isPending}
              onClick={() => (on ? unlog.mutate(key) : log.mutate({ date: key, value: type === 'MILESTONE' ? amount : 1 }))}
              className={`flex flex-col items-center rounded-xl py-2 text-xs font-bold transition ${on ? 'bg-forest text-white' : 'bg-white ring-1 ring-stone hover:bg-leaf/15'} ${key === today ? 'outline-2 outline-gold' : ''}`}
              aria-pressed={on}
              aria-label={`${d.toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'short' })}${on ? ', logged' : ''}`}
            >
              <span className="uppercase opacity-80">{d.toLocaleDateString(undefined, { weekday: 'narrow' })}</span>
              <span className="text-base">{d.getDate()}</span>
            </button>
          )
        })}
      </div>
      {type === 'MILESTONE' && (
        <div className="mt-3 flex items-center gap-2">
          <label className="text-sm font-bold" htmlFor="amount">
            Amount per log
          </label>
          <input id="amount" type="number" min={1} max={50} className="input w-20" value={amount} onChange={(e) => setAmount(Math.max(1, Math.min(50, Number(e.target.value) || 1)))} />
        </div>
      )}
    </section>
  )
}

function CompletionPanel({ quest }: { quest: Quest }) {
  const c = quest.challenge
  const submit = useSubmitCompletion(c.id)
  const toast = useToast()
  const [note, setNote] = useState('')
  const [photos, setPhotos] = useState<Media[]>([])
  const [answers, setAnswers] = useState<(number | undefined)[]>([])
  const [award, setAward] = useState<AwardResult | null>(null)
  const [shareOf, setShareOf] = useState<{ id: number; evidence: Media[] } | null>(null)
  const [last, setLast] = useState<Completion | null>(null)

  const status = quest.periodCompletionStatus
  const quiz = c.type === 'LEARNING' ? (c.quiz ?? []) : []
  const needsPhoto = c.verificationPolicy === 'EVIDENCE_REQUIRED'
  const quizReady = quiz.every((_, i) => answers[i] !== undefined)

  function onSubmit() {
    submit.mutate(
      { note: note.trim() || undefined, mediaIds: photos.map((p) => p.id), quizAnswers: quiz.length ? (answers as number[]) : undefined },
      {
        onSuccess: (done) => {
          setLast(done)
          setNote('')
          setPhotos([])
          setAnswers([])
          if (done.status === 'APPROVED' && done.award) setAward(done.award)
          else if (done.status === 'PENDING_REVIEW') toast.ok('Submitted! A reviewer will check your evidence soon.')
        },
        onError: toast.error,
      },
    )
  }

  const statusCard =
    status === 'APPROVED' ? (
      <div className="card flex items-center gap-3 border-forest/40 bg-leaf/15 p-4">
        <span className="flex h-10 w-10 items-center justify-center rounded-full bg-forest text-xl text-white">✓</span>
        <div className="flex-1">
          <p className="font-sub font-extrabold">{c.type === 'DAILY' ? 'Done for today' : c.type === 'WEEKLY' ? 'Done for this week' : 'Quest complete'}</p>
          {quest.streak > 0 && <p className="text-sm">🔥 {quest.streak} {c.type === 'WEEKLY' ? 'week' : 'day'} streak</p>}
        </div>
        {quest.periodCompletionId && (
          <button
            className="btn-gold"
            onClick={async () => {
              const id = quest.periodCompletionId!
              const page = await get<{ items: Completion[] }>('/me/completions?limit=50').catch(() => null)
              setShareOf({ id, evidence: page?.items.find((x) => x.id === id)?.evidence ?? [] })
            }}
          >
            Share
          </button>
        )}
      </div>
    ) : status === 'PENDING_REVIEW' ? (
      <div className="card border-gold/50 bg-gold/10 p-4">
        <p className="font-sub font-extrabold">⏳ Waiting for review</p>
        <p className="text-sm text-charcoal/70">Your evidence is with a reviewer. XP is awarded once it's approved.</p>
      </div>
    ) : null

  return (
    <>
      {status === 'REJECTED' && (
        <div className="card border-danger/40 bg-red-50 p-3 text-sm">Your last submission wasn't approved. Check your notifications for the reason, then try again.</div>
      )}
      {statusCard}
      {quest.status === 'ACTIVE' && (!status || status === 'REJECTED') && (
        <section className="card flex flex-col gap-3 p-4">
          <h2 className="m-0 text-base">{quiz.length ? 'Knowledge check' : 'Complete quest'}</h2>
          {quiz.map((qq, i) => (
            <fieldset key={i}>
              <legend className="mb-1 font-semibold">
                {i + 1}. {qq.q}
              </legend>
              <div className="flex flex-col gap-1">
                {qq.options.map((o, j) => (
                  <label key={j} className={`flex min-h-11 items-center gap-2 rounded-xl px-3 ring-1 ${answers[i] === j ? 'bg-leaf/20 ring-forest' : 'bg-white ring-stone'}`}>
                    <input type="radio" name={`q${i}`} className="accent-forest" checked={answers[i] === j} onChange={() => setAnswers((a) => Object.assign([...a], { [i]: j }))} />
                    {o}
                  </label>
                ))}
              </div>
            </fieldset>
          ))}
          {c.verificationPolicy !== 'SELF' && (
            <div>
              <p className="label">{needsPhoto ? 'Photo evidence (required)' : 'Photo (optional)'}</p>
              <p className="mb-2 text-xs text-charcoal/60">Evidence photos are private. Location and camera data are removed.</p>
              <PhotoPicker purpose="EVIDENCE" value={photos} onChange={setPhotos} max={3} />
            </div>
          )}
          <textarea className="input" rows={2} maxLength={500} placeholder="Add a note (optional)" value={note} onChange={(e) => setNote(e.target.value)} aria-label="Note" />
          {!quest.canSubmit && quest.blockedReason && <p className="text-sm font-semibold text-earth">{quest.blockedReason}</p>}
          <button
            className="btn-primary text-lg"
            disabled={submit.isPending || !quest.canSubmit || (needsPhoto && photos.length === 0) || !quizReady}
            onClick={onSubmit}
          >
            {submit.isPending ? 'Submitting…' : (
              <>
                Complete <XpPill xp={c.xpReward} />
              </>
            )}
          </button>
        </section>
      )}
      <RewardModal
        award={award}
        onClose={() => setAward(null)}
        onShare={
          last
            ? () => {
                setAward(null)
                setShareOf(last)
              }
            : undefined
        }
      />
      <ShareDialog
        open={!!shareOf}
        onClose={() => setShareOf(null)}
        completion={shareOf ? { id: shareOf.id, title: c.title, evidence: shareOf.evidence } : undefined}
      />
    </>
  )
}
