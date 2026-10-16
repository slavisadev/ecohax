import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { get, post } from '../lib/api'
import { uploadPhoto } from '../lib/media'
import { useCategories } from '../lib/queries'
import type { Journal, Media, Post } from '../lib/types'
import { Modal, useToast } from './ui'

/** Pick and upload photos; returns finalized media. */
export function PhotoPicker({
  purpose,
  value,
  onChange,
  max = 4,
  label = 'Add photo',
}: {
  purpose: 'EVIDENCE' | 'POST'
  value: Media[]
  onChange: (m: Media[]) => void
  max?: number
  label?: string
}) {
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  const toast = useToast()

  async function pick(files: FileList | null) {
    if (!files?.length) return
    setBusy(true)
    try {
      const added: Media[] = []
      for (const f of Array.from(files).slice(0, max - value.length)) {
        added.push(await uploadPhoto(f, purpose))
      }
      onChange([...value, ...added])
    } catch (e) {
      toast.error(e)
    } finally {
      setBusy(false)
      if (input.current) input.current.value = ''
    }
  }

  return (
    <div className="flex flex-wrap gap-2">
      {value.map((m) => (
        <div key={m.id} className="relative">
          <img src={m.thumbUrl} alt="" className="h-20 w-20 rounded-xl object-cover" />
          <button
            type="button"
            className="absolute -right-1.5 -top-1.5 h-6 w-6 rounded-full bg-charcoal text-xs text-white"
            onClick={() => onChange(value.filter((x) => x.id !== m.id))}
            aria-label="Remove photo"
          >
            ✕
          </button>
        </div>
      ))}
      {value.length < max && (
        <button
          type="button"
          className="flex h-20 w-20 flex-col items-center justify-center rounded-xl border-2 border-dashed border-earth/50 text-xs font-bold text-earth hover:bg-white/60"
          onClick={() => input.current?.click()}
          disabled={busy}
        >
          <span className="text-2xl leading-none">{busy ? '…' : '📷'}</span>
          {busy ? 'Uploading' : label}
        </button>
      )}
      <input ref={input} type="file" accept="image/jpeg,image/png,image/heic,image/webp" multiple={max > 1} hidden onChange={(e) => pick(e.target.files)} />
    </div>
  )
}

/** Opt-in sharing: of a completion (with optional evidence photos) or a free-form progress post. */
export function ShareDialog({
  open,
  onClose,
  completion,
}: {
  open: boolean
  onClose: (posted?: Post) => void
  completion?: { id: number; title: string; evidence: Media[] }
}) {
  const qc = useQueryClient()
  const toast = useToast()
  const categories = useCategories()
  const journals = useQuery({ queryKey: ['me', 'journals'], queryFn: () => get<Journal[]>('/me/journals'), enabled: open })
  const [body, setBody] = useState('')
  const [evidence, setEvidence] = useState<number[]>([])
  const [photos, setPhotos] = useState<Media[]>([])
  const [visibility, setVisibility] = useState<'PUBLIC' | 'FOLLOWERS'>('PUBLIC')
  const [journalId, setJournalId] = useState<string>('')
  const [categoryId, setCategoryId] = useState<string>('')
  const [busy, setBusy] = useState(false)

  async function submit() {
    setBusy(true)
    try {
      const created = await post<Post>('/posts', {
        completionId: completion?.id,
        body: body.trim() || undefined,
        mediaIds: [...evidence, ...photos.map((p) => p.id)],
        visibility,
        journalId: journalId ? Number(journalId) : undefined,
        categoryId: !completion && categoryId ? Number(categoryId) : undefined,
      })
      qc.invalidateQueries({ queryKey: ['feed'] })
      toast.ok('Shared with the community')
      setBody('')
      setPhotos([])
      setEvidence([])
      onClose(created)
    } catch (e) {
      toast.error(e)
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open={open} onClose={() => onClose()} title={completion ? `Share “${completion.title}”` : 'New post'}>
      <div className="flex flex-col gap-3">
        <textarea
          className="input"
          rows={4}
          maxLength={2000}
          placeholder={completion ? 'How did it go? Any tips for others?' : 'Share a tip, a win or a question…'}
          value={body}
          onChange={(e) => setBody(e.target.value)}
          aria-label="Post text"
        />
        {completion && completion.evidence.length > 0 && (
          <div>
            <p className="label">Include your evidence photos?</p>
            <p className="mb-2 text-xs text-charcoal/60">They stay private unless you tick them. Location data is always removed.</p>
            <div className="flex flex-wrap gap-2">
              {completion.evidence.map((m) => {
                const on = evidence.includes(m.id)
                return (
                  <button
                    type="button"
                    key={m.id}
                    onClick={() => setEvidence((e) => (on ? e.filter((x) => x !== m.id) : [...e, m.id]))}
                    className={`overflow-hidden rounded-xl ${on ? 'ring-4 ring-forest' : 'opacity-60'}`}
                    aria-pressed={on}
                  >
                    <img src={m.thumbUrl} alt="" className="h-20 w-20 object-cover" />
                  </button>
                )
              })}
            </div>
          </div>
        )}
        <PhotoPicker purpose="POST" value={photos} onChange={setPhotos} max={4 - evidence.length} />
        {!completion && (
          <select className="input" value={categoryId} onChange={(e) => setCategoryId(e.target.value)} aria-label="Category">
            <option value="">No category</option>
            {categories.data?.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        )}
        {!!journals.data?.length && (
          <select className="input" value={journalId} onChange={(e) => setJournalId(e.target.value)} aria-label="Journal">
            <option value="">Not in a journal</option>
            {journals.data.map((j) => (
              <option key={j.id} value={j.id}>
                📖 {j.title}
              </option>
            ))}
          </select>
        )}
        <div className="flex gap-2">
          {(['PUBLIC', 'FOLLOWERS'] as const).map((v) => (
            <button key={v} type="button" className={visibility === v ? 'chip-active' : 'chip'} onClick={() => setVisibility(v)}>
              {v === 'PUBLIC' ? '🌍 Everyone' : '👥 Followers'}
            </button>
          ))}
        </div>
        <div className="flex gap-2">
          <button className="btn-ghost flex-1" onClick={() => onClose()}>
            Not now
          </button>
          <button className="btn-primary flex-1" onClick={submit} disabled={busy || (!completion && !body.trim())}>
            {busy ? 'Sharing…' : 'Share'}
          </button>
        </div>
      </div>
    </Modal>
  )
}
