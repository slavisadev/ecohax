import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { CategoryIcon } from '../../components/Challenge'
import { ErrorBox, Spinner, useToast } from '../../components/ui'
import { ApiError, get, post, put, qs } from '../../lib/api'
import { DIFFICULTY_LABEL, POLICY_LABEL, TYPE_LABEL } from '../../lib/format'
import { useCategories, useCategoryMap } from '../../lib/queries'
import type { Challenge, ChallengeType, Policy, QuizQuestion } from '../../lib/types'

export function ChallengeList() {
  const [q, setQ] = useState('')
  const [category, setCategory] = useState('')
  const categories = useCategories()
  const { bySlug } = useCategoryMap()
  const list = useQuery({ queryKey: ['admin', 'challenges', category, q], queryFn: () => get<Challenge[]>(`/admin/challenges${qs({ category, q })}`) })
  const statusStyle: Record<string, string> = { PUBLISHED: 'bg-leaf/30', DRAFT: 'bg-gold/30', ARCHIVED: 'bg-stone' }
  return (
    <div className="flex flex-col gap-3">
      <div className="flex gap-2">
        <input className="input" type="search" placeholder="Search" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search challenges" />
        <Link to="/admin/challenges/new" className="btn-primary whitespace-nowrap">
          + New
        </Link>
      </div>
      <select className="input" value={category} onChange={(e) => setCategory(e.target.value)} aria-label="Category">
        <option value="">All categories</option>
        {categories.data?.map((c) => (
          <option key={c.slug} value={c.slug}>
            {c.name}
          </option>
        ))}
      </select>
      {list.isPending ? (
        <Spinner />
      ) : list.error ? (
        <ErrorBox error={list.error} />
      ) : (
        list.data!.map((c) => (
          <Link key={c.id} to={`/admin/challenges/${c.id}`} className="card flex items-center gap-3 p-3 hover:border-leaf">
            {bySlug.get(c.categorySlug) && <CategoryIcon icon={bySlug.get(c.categorySlug)!.icon} size={32} />}
            <div className="min-w-0 flex-1">
              <p className="truncate font-sub font-extrabold">{c.title}</p>
              <p className="text-xs text-charcoal/60">
                {TYPE_LABEL[c.type]} · {c.xpReward} XP · Lv {c.minLevel}+ · v{c.version}
              </p>
            </div>
            <span className={`rounded-full px-2 py-0.5 text-[10px] font-extrabold ${statusStyle[c.status ?? ''] ?? ''}`}>{c.status}</span>
          </Link>
        ))
      )}
    </div>
  )
}

type Form = {
  slug: string
  branchId: number | ''
  title: string
  summary: string
  description: string
  type: ChallengeType
  difficulty: string
  xpReward: number
  verificationPolicy: Policy
  status: string
  minLevel: number
  targetCount: number
  unit: string
  quiz: QuizQuestion[]
  localNote: string
  starter: boolean
  steps: string[]
  prerequisiteIds: string
}

const EMPTY: Form = {
  slug: '',
  branchId: '',
  title: '',
  summary: '',
  description: '',
  type: 'ONE_TIME',
  difficulty: 'EASY',
  xpReward: 20,
  verificationPolicy: 'SELF',
  status: 'DRAFT',
  minLevel: 1,
  targetCount: 1,
  unit: '',
  quiz: [],
  localNote: '',
  starter: false,
  steps: [],
  prerequisiteIds: '',
}

export function ChallengeEditor() {
  const idParam = useParams().id
  const isNew = idParam === 'new'
  const existing = useQuery({ queryKey: ['admin', 'challenge', idParam], queryFn: () => get<Challenge>(`/admin/challenges/${idParam}`), enabled: !isNew })
  if (!isNew && existing.isPending) return <Spinner />
  if (existing.error) return <ErrorBox error={existing.error} />
  const c = existing.data
  const initial: Form = c
    ? {
        ...EMPTY,
        ...c,
        status: c.status ?? 'DRAFT',
        unit: c.unit ?? '',
        localNote: c.localNote ?? '',
        quiz: c.quiz ?? [],
        steps: c.steps.map((s) => s.title),
        prerequisiteIds: c.prerequisiteIds.join(', '),
      }
    : EMPTY
  return <EditorForm key={c?.version ?? 'new'} id={isNew ? null : Number(idParam)} initial={initial} />
}

function EditorForm({ id, initial }: { id: number | null; initial: Form }) {
  const [f, setF] = useState<Form>(initial)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const categories = useCategories()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const toast = useToast()
  const set = <K extends keyof Form>(k: K, v: Form[K]) => setF((x) => ({ ...x, [k]: v }))

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    const body = {
      ...f,
      unit: f.unit || null,
      localNote: f.localNote || null,
      quiz: f.type === 'LEARNING' ? f.quiz : null,
      steps: f.type === 'PROJECT' ? f.steps.filter((s) => s.trim()) : [],
      prerequisiteIds: f.prerequisiteIds
        .split(/[\s,]+/)
        .filter(Boolean)
        .map(Number),
    }
    try {
      const saved = id ? await put<Challenge>(`/admin/challenges/${id}`, body) : await post<Challenge>('/admin/challenges', body)
      qc.invalidateQueries({ queryKey: ['admin'] })
      qc.invalidateQueries({ queryKey: ['challenges'] })
      qc.invalidateQueries({ queryKey: ['challenge', saved.id] })
      toast.ok(`Saved (v${saved.version})`)
      navigate(`/admin/challenges/${saved.id}`, { replace: true })
    } catch (err) {
      if (err instanceof ApiError && err.fields) setErrors(err.fields)
      toast.error(err)
    } finally {
      setBusy(false)
    }
  }

  const text = (k: 'slug' | 'title' | 'summary' | 'unit' | 'prerequisiteIds', label: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
    <div>
      <label className="label" htmlFor={`f-${k}`}>
        {label}
      </label>
      <input id={`f-${k}`} className="input" value={f[k]} onChange={(e) => set(k, e.target.value)} {...props} />
      {errors[k] && <p className="mt-1 text-xs text-danger">{errors[k]}</p>}
    </div>
  )
  const num = (k: 'xpReward' | 'minLevel' | 'targetCount', label: string, max: number) => (
    <div>
      <label className="label" htmlFor={`f-${k}`}>
        {label}
      </label>
      <input id={`f-${k}`} type="number" className="input" min={1} max={max} value={f[k]} onChange={(e) => set(k, Number(e.target.value))} />
    </div>
  )
  const select = <K extends 'type' | 'difficulty' | 'verificationPolicy' | 'status'>(k: K, label: string, options: Record<string, string>) => (
    <div>
      <label className="label" htmlFor={`f-${k}`}>
        {label}
      </label>
      <select id={`f-${k}`} className="input" value={f[k]} onChange={(e) => set(k, e.target.value as Form[K])}>
        {Object.entries(options).map(([v, l]) => (
          <option key={v} value={v}>
            {l}
          </option>
        ))}
      </select>
    </div>
  )

  return (
    <form onSubmit={save} className="flex flex-col gap-3">
      <Link to="/admin/challenges" className="text-sm font-bold text-forest">
        ‹ All challenges
      </Link>
      <h2 className="m-0">{id ? `Edit challenge #${id}` : 'New challenge'}</h2>
      {id && <p className="text-xs text-charcoal/60">Every save creates a new version. Past completions keep the rewards they earned.</p>}
      {text('title', 'Title', { required: true, maxLength: 80 })}
      {text('slug', 'Slug', { required: true, pattern: '[a-z0-9-]{3,60}' })}
      <div>
        <label className="label" htmlFor="f-branch">
          Skill branch
        </label>
        <select id="f-branch" className="input" required value={f.branchId} onChange={(e) => set('branchId', Number(e.target.value))}>
          <option value="" disabled>
            Choose…
          </option>
          {categories.data?.map((c) => (
            <optgroup key={c.id} label={c.name}>
              {c.branches.map((b) => (
                <option key={b.id} value={b.id}>
                  {b.name}
                </option>
              ))}
            </optgroup>
          ))}
        </select>
      </div>
      {text('summary', 'Summary', { required: true, maxLength: 200 })}
      <div>
        <label className="label" htmlFor="f-desc">
          Description
        </label>
        <textarea id="f-desc" className="input" rows={5} required maxLength={2000} value={f.description} onChange={(e) => set('description', e.target.value)} />
      </div>
      <div className="grid grid-cols-2 gap-3">
        {select('type', 'Type', TYPE_LABEL)}
        {select('difficulty', 'Difficulty', DIFFICULTY_LABEL)}
        {select('verificationPolicy', 'Verification', POLICY_LABEL)}
        {select('status', 'Status', { DRAFT: 'Draft', PUBLISHED: 'Published', ARCHIVED: 'Archived' })}
        {num('xpReward', 'XP reward', 1000)}
        {num('minLevel', 'Min level', 100)}
        {num('targetCount', 'Target count', 1000)}
        {text('unit', 'Unit (optional)', { maxLength: 20 })}
      </div>
      {text('prerequisiteIds', 'Prerequisite challenge ids (comma separated)')}
      <div>
        <label className="label" htmlFor="f-note">
          Local note (optional)
        </label>
        <input id="f-note" className="input" maxLength={500} value={f.localNote} onChange={(e) => set('localNote', e.target.value)} />
      </div>
      <label className="flex items-center gap-2 font-semibold">
        <input type="checkbox" className="h-5 w-5 accent-forest" checked={f.starter} onChange={(e) => set('starter', e.target.checked)} />
        Starter quest (suggested during onboarding)
      </label>

      {f.type === 'PROJECT' && (
        <fieldset className="card p-3">
          <legend className="label px-1">Steps</legend>
          {f.steps.map((s, i) => (
            <div key={i} className="mb-2 flex gap-2">
              <input className="input" value={s} onChange={(e) => set('steps', f.steps.map((x, j) => (j === i ? e.target.value : x)))} aria-label={`Step ${i + 1}`} />
              <button type="button" className="btn-ghost" onClick={() => set('steps', f.steps.filter((_, j) => j !== i))} aria-label="Remove step">
                ✕
              </button>
            </div>
          ))}
          <button type="button" className="btn-ghost w-full" onClick={() => set('steps', [...f.steps, ''])}>
            + Add step
          </button>
        </fieldset>
      )}

      {f.type === 'LEARNING' && (
        <fieldset className="card p-3">
          <legend className="label px-1">Quiz (select the correct answer)</legend>
          {f.quiz.map((q, i) => {
            const upd = (nq: QuizQuestion) => set('quiz', f.quiz.map((x, j) => (j === i ? nq : x)))
            return (
              <div key={i} className="mb-4 border-b border-stone pb-3">
                <div className="flex gap-2">
                  <input className="input" placeholder={`Question ${i + 1}`} value={q.q} onChange={(e) => upd({ ...q, q: e.target.value })} />
                  <button type="button" className="btn-ghost" onClick={() => set('quiz', f.quiz.filter((_, j) => j !== i))} aria-label="Remove question">
                    ✕
                  </button>
                </div>
                {q.options.map((o, j) => (
                  <div key={j} className="mt-2 flex items-center gap-2 pl-2">
                    <input type="radio" name={`ans-${i}`} className="accent-forest" checked={q.answer === j} onChange={() => upd({ ...q, answer: j })} aria-label="Correct answer" />
                    <input className="input py-1.5" placeholder={`Option ${j + 1}`} value={o} onChange={(e) => upd({ ...q, options: q.options.map((x, k) => (k === j ? e.target.value : x)) })} />
                  </div>
                ))}
                <button type="button" className="mt-2 text-sm font-bold text-forest" onClick={() => upd({ ...q, options: [...q.options, ''] })}>
                  + option
                </button>
              </div>
            )
          })}
          <button type="button" className="btn-ghost w-full" onClick={() => set('quiz', [...f.quiz, { q: '', options: ['', ''], answer: 0 }])}>
            + Add question
          </button>
        </fieldset>
      )}

      <button className="btn-primary sticky bottom-24" disabled={busy}>
        {busy ? 'Saving…' : 'Save challenge'}
      </button>
    </form>
  )
}
