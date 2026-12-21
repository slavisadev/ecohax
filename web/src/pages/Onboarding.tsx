import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Navigate, useNavigate } from 'react-router'
import { CharacterPortrait } from '../components/Avatar'
import { CategoryIcon } from '../components/Challenge'
import { Logo } from '../components/Logo'
import { Spinner, useToast } from '../components/ui'
import { get, patch, post } from '../lib/api'
import { ARCHETYPES } from '../lib/format'
import { useCategories, useProfile } from '../lib/queries'
import { useSession } from '../lib/session'
import type { Challenge } from '../lib/types'

const QUESTIONS: { key: string; q: string; options: [string, string][] }[] = [
  { key: 'home', q: 'Where do you live?', options: [['apartment', 'Apartment'], ['house', 'House'], ['shared', 'Shared housing']] },
  { key: 'household', q: 'Who do you live with?', options: [['alone', 'Just me'], ['partner', 'Partner or friends'], ['family', 'Family with kids']] },
  { key: 'commute', q: 'How do you usually get around?', options: [['walk', 'On foot'], ['bike', 'Bike'], ['transit', 'Public transport'], ['car', 'Car']] },
  { key: 'diet', q: 'How do you eat?', options: [['omnivore', 'A bit of everything'], ['flexitarian', 'Mostly plants'], ['vegetarian', 'Vegetarian'], ['vegan', 'Vegan']] },
  { key: 'time', q: 'Time you can give each day', options: [['5', '5 minutes'], ['15', '15 minutes'], ['30', '30+ minutes']] },
]

/** Flow A: lifestyle, focus areas, character, first quest. */
export default function Onboarding() {
  const { user, loading } = useSession()
  const profile = useProfile()
  const categories = useCategories()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const toast = useToast()
  const [step, setStep] = useState(0)
  const [lifestyle, setLifestyle] = useState<Record<string, string>>({})
  const [focus, setFocus] = useState<string[]>([])
  const [archetype, setArchetype] = useState('explorer')
  const [name, setName] = useState('')
  const [picks, setPicks] = useState<Challenge[] | null>(null)
  const [busy, setBusy] = useState(false)

  if (loading || profile.isPending) return <Spinner />
  if (!user) return <Navigate to="/welcome" replace />
  if (profile.data?.onboarded && step < 3) return <Navigate to="/" replace />

  const toggleFocus = (slug: string) =>
    setFocus((f) => (f.includes(slug) ? f.filter((x) => x !== slug) : f.length < 3 ? [...f, slug] : f))

  async function finish() {
    setBusy(true)
    try {
      await patch('/me/character', { name: name.trim() || profile.data?.displayName || user!.username, archetype })
      await post('/me/onboarding', { lifestyle, starterCategories: focus })
      const recs = await get<Challenge[]>('/me/recommendations')
      setPicks(recs.slice(0, 3))
      setStep(3)
    } catch (e) {
      toast.error(e)
    } finally {
      setBusy(false)
    }
  }

  async function startFirst(id?: number) {
    setBusy(true)
    try {
      if (id) await post('/me/challenges', { challengeId: id })
      await qc.invalidateQueries({ queryKey: ['me'] })
      navigate(id ? `/challenges/${id}` : '/', { replace: true })
    } catch (e) {
      toast.error(e)
      setBusy(false)
    }
  }

  return (
    <div className="mx-auto flex min-h-svh w-full max-w-2xl flex-col px-5 py-6 lg:py-10">
      <Logo className="mb-6 self-start" />
      <div className="mb-5 flex items-center gap-2" aria-label={`Step ${step + 1} of 4`}>
        {[0, 1, 2, 3].map((i) => (
          <span key={i} className={`h-2 flex-1 rounded-full ${i <= step ? 'bg-forest' : 'bg-stone'}`} />
        ))}
      </div>

      {step === 0 && (
        <>
          <h1 className="mt-0 text-2xl">Tell us about your world</h1>
          <p className="mb-4 text-sm text-charcoal/70">This tailors your first quests. You can skip anything.</p>
          <div className="flex flex-col gap-4">
            {QUESTIONS.map((q) => (
              <fieldset key={q.key}>
                <legend className="label">{q.q}</legend>
                <div className="flex flex-wrap gap-2">
                  {q.options.map(([v, l]) => (
                    <button
                      type="button"
                      key={v}
                      className={lifestyle[q.key] === v ? 'chip-active' : 'chip'}
                      onClick={() => setLifestyle((s) => ({ ...s, [q.key]: v }))}
                    >
                      {l}
                    </button>
                  ))}
                </div>
              </fieldset>
            ))}
          </div>
          <button className="btn-primary mt-auto w-full" onClick={() => setStep(1)}>
            Continue
          </button>
        </>
      )}

      {step === 1 && (
        <>
          <h1 className="mt-0 text-2xl">Choose your paths</h1>
          <p className="mb-4 text-sm text-charcoal/70">Pick 1–3 areas to focus on first. All of them stay open to you.</p>
          {categories.isPending ? (
            <Spinner />
          ) : (
            <div className="grid grid-cols-2 gap-3">
              {categories.data?.map((c) => {
                const on = focus.includes(c.slug)
                return (
                  <button
                    key={c.slug}
                    onClick={() => toggleFocus(c.slug)}
                    aria-pressed={on}
                    className={`card flex flex-col items-center gap-1 p-3 text-center transition ${on ? 'border-forest bg-leaf/20 ring-2 ring-forest' : ''}`}
                  >
                    <CategoryIcon icon={c.icon} size={56} />
                    <span className="font-sub text-sm font-extrabold leading-tight">{c.name}</span>
                  </button>
                )
              })}
            </div>
          )}
          <div className="mt-6 flex gap-2">
            <button className="btn-ghost" onClick={() => setStep(0)}>
              Back
            </button>
            <button className="btn-primary flex-1" disabled={focus.length === 0} onClick={() => setStep(2)}>
              Continue
            </button>
          </div>
        </>
      )}

      {step === 2 && (
        <>
          <h1 className="mt-0 text-2xl">Choose your adventurer</h1>
          <p className="mb-3 text-sm text-charcoal/70">Your character grows as you do. You can change this later.</p>
          <div className="flex justify-center">
            <CharacterPortrait character={{ archetype, equipment: { BACKGROUND: 'bg_nature', COMPANION: 'dog', FRAME: 'frame_wood' } }} size="lg" />
          </div>
          <div className="-mx-5 mt-4 flex snap-x gap-2 overflow-x-auto px-5 pb-2">
            {ARCHETYPES.map((a) => (
              <button
                key={a.key}
                onClick={() => setArchetype(a.key)}
                aria-pressed={archetype === a.key}
                className={`card flex w-28 shrink-0 snap-start flex-col items-center p-2 ${archetype === a.key ? 'border-forest ring-2 ring-forest' : ''}`}
              >
                <img src={`/brand/characters/${a.key}.png`} alt="" className="h-20 object-contain" />
                <span className="font-sub text-xs font-extrabold">{a.name}</span>
              </button>
            ))}
          </div>
          <p className="mt-1 text-center text-sm italic text-charcoal/70">{ARCHETYPES.find((a) => a.key === archetype)?.blurb}</p>
          <label className="label mt-4" htmlFor="char-name">
            Adventurer name
          </label>
          <input id="char-name" className="input" maxLength={30} placeholder={profile.data?.displayName} value={name} onChange={(e) => setName(e.target.value)} />
          <div className="mt-6 flex gap-2">
            <button className="btn-ghost" onClick={() => setStep(1)}>
              Back
            </button>
            <button className="btn-primary flex-1" disabled={busy} onClick={finish}>
              {busy ? 'Saving…' : 'Begin the journey'}
            </button>
          </div>
        </>
      )}

      {step === 3 && (
        <>
          <h1 className="mt-0 text-2xl">Your first quest awaits</h1>
          <p className="mb-4 text-sm text-charcoal/70">Start with something small. Every journey begins with a single step.</p>
          <div className="flex flex-col gap-3">
            {picks?.map((c) => (
              <button key={c.id} className="card flex items-center gap-3 p-3 text-left hover:border-forest" disabled={busy} onClick={() => startFirst(c.id)}>
                <div className="flex-1">
                  <p className="font-sub font-extrabold">{c.title}</p>
                  <p className="text-sm text-charcoal/70">{c.summary}</p>
                </div>
                <span className="rounded-full bg-gold/25 px-2 py-0.5 text-xs font-extrabold">+{c.xpReward} XP</span>
              </button>
            ))}
          </div>
          <button className="btn-ghost mt-6 w-full" disabled={busy} onClick={() => startFirst()}>
            I'll explore on my own
          </button>
        </>
      )}
    </div>
  )
}
