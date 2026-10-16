import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { del, put } from '../lib/api'
import { REACTIONS, timeAgo } from '../lib/format'
import type { Author, Post } from '../lib/types'
import { AuthorLine } from './Avatar'
import { CategoryIcon, XpPill } from './Challenge'
import { MoreMenu, ReportDialog, type ReportTarget } from './Report'
import { useToast } from './ui'

export function PostCard({ post, detail = false }: { post: Post; detail?: boolean }) {
  const qc = useQueryClient()
  const toast = useToast()
  const navigate = useNavigate()
  const [report, setReport] = useState<ReportTarget | null>(null)
  // A reaction returns the updated post; keep it until the parent hands us a fresher copy.
  const [override, setOverride] = useState<{ src: Post; val: Post } | null>(null)
  const p = override?.src === post ? override.val : post

  const react = useMutation({
    mutationFn: (type: string | null) => (type === null ? del<Post>(`/posts/${p.id}/reactions`) : put<Post>(`/posts/${p.id}/reactions`, { type })),
    onSuccess: (updated) => setOverride({ src: post, val: updated }),
    onError: toast.error,
  })

  const remove = useMutation({
    mutationFn: () => del(`/posts/${p.id}`),
    onSuccess: () => {
      toast.ok('Post deleted')
      qc.invalidateQueries({ queryKey: ['feed'] })
      qc.invalidateQueries({ queryKey: ['posts'] })
      if (detail) navigate('/community')
    },
    onError: toast.error,
  })

  return (
    <article className="card overflow-hidden">
      <div className="flex items-start gap-2 p-3 pb-2">
        <div className="min-w-0 flex-1">
          <AuthorLine author={p.author} sub={timeAgo(p.createdAt)} />
        </div>
        <MoreMenu
          items={
            p.mine
              ? [{ label: 'Delete post', danger: true, onClick: () => confirm('Delete this post?') && remove.mutate() }]
              : [{ label: 'Report post', onClick: () => setReport({ type: 'POST', id: p.id }) }]
          }
        />
      </div>

      {p.challenge && (
        <Link to={`/challenges/${p.challenge.id}`} className="mx-3 mb-2 flex items-center gap-2 rounded-xl bg-leaf/15 px-3 py-2 text-sm">
          {p.category && <CategoryIcon icon={p.category.icon} size={28} />}
          <span className="min-w-0 flex-1">
            <span className="block text-xs text-charcoal/60">Completed a quest</span>
            <span className="block truncate font-sub font-extrabold">{p.challenge.title}</span>
          </span>
          {p.xpEarned != null && <XpPill xp={p.xpEarned} />}
        </Link>
      )}
      {!p.challenge && p.category && (
        <p className="mx-3 mb-2 flex items-center gap-1.5 text-xs font-bold text-charcoal/60">
          <CategoryIcon icon={p.category.icon} size={20} />
          {p.category.name}
        </p>
      )}
      {p.journal && (
        <Link to={`/journals/${p.journal.id}`} className="mx-3 mb-2 block text-xs font-bold text-earth">
          📖 {p.journal.title}
        </Link>
      )}

      {p.body && (
        <Link to={detail ? '#' : `/posts/${p.id}`} className={`block px-3 pb-2 whitespace-pre-wrap ${detail ? 'pointer-events-none' : ''}`}>
          {p.body}
        </Link>
      )}

      {p.media.length > 0 && (
        <div className={`grid gap-0.5 ${p.media.length > 1 ? 'grid-cols-2' : ''}`}>
          {p.media.map((m) => (
            <a key={m.id} href={m.url} target="_blank" rel="noreferrer">
              <img
                src={detail ? m.url : m.thumbUrl}
                alt=""
                loading="lazy"
                className={`w-full bg-stone object-cover ${p.media.length > 1 ? 'aspect-square' : 'max-h-[28rem]'}`}
              />
            </a>
          ))}
        </div>
      )}

      <div className="flex items-center gap-1 border-t border-stone/70 px-2 py-1.5">
        {REACTIONS.map((r) => (
          <button
            key={r.type}
            disabled={react.isPending}
            onClick={() => react.mutate(p.myReaction === r.type ? null : r.type)}
            className={`rounded-full px-2.5 py-1 text-sm transition ${p.myReaction === r.type ? 'bg-leaf/30 font-bold' : 'hover:bg-black/5'}`}
            aria-pressed={p.myReaction === r.type}
            aria-label={r.label}
            title={r.label}
          >
            {r.emoji}
          </button>
        ))}
        <span className="ml-1 text-sm text-charcoal/60">{p.reactionCount > 0 && p.reactionCount}</span>
        <span className="flex-1" />
        {!detail && (
          <Link to={`/posts/${p.id}`} className="rounded-full px-3 py-1 text-sm font-semibold text-charcoal/70 hover:bg-black/5">
            💬 {p.commentCount}
          </Link>
        )}
      </div>
      <ReportDialog target={report} onClose={() => setReport(null)} />
    </article>
  )
}

export type ThreadItem = { id: number; parentId: number | null; author: Author; body: string; createdAt: string; mine: boolean }

/** Two-level threaded comments shared by posts and discussions. */
export function Thread({
  items,
  onReply,
  onDelete,
  reportType,
}: {
  items: ThreadItem[]
  onReply: (body: string, parentId: number | null) => Promise<unknown>
  onDelete: (id: number) => void
  reportType: 'COMMENT' | 'REPLY'
}) {
  const [replyTo, setReplyTo] = useState<number | null>(null)
  const [report, setReport] = useState<ReportTarget | null>(null)
  const roots = items.filter((i) => i.parentId === null || !items.some((x) => x.id === i.parentId))
  const children = (id: number) => items.filter((i) => i.parentId === id)

  const renderItem = (c: ThreadItem, nested: boolean) => (
    <div key={c.id} className={nested ? 'ml-10 mt-2' : 'mt-3'}>
      <div className="flex items-start gap-2">
        <div className="min-w-0 flex-1">
          <AuthorLine author={c.author} sub={timeAgo(c.createdAt)} />
          <p className="mt-1 whitespace-pre-wrap pl-[50px] text-[15px]">{c.body}</p>
          {!nested && (
            <button className="ml-[50px] mt-1 text-xs font-bold text-forest" onClick={() => setReplyTo(replyTo === c.id ? null : c.id)}>
              Reply
            </button>
          )}
        </div>
        <MoreMenu
          items={
            c.mine
              ? [{ label: 'Delete', danger: true, onClick: () => confirm('Delete this?') && onDelete(c.id) }]
              : [{ label: 'Report', onClick: () => setReport({ type: reportType, id: c.id }) }]
          }
        />
      </div>
      {children(c.id).map((r) => renderItem(r, true))}
      {replyTo === c.id && (
        <div className="ml-10 mt-2">
          <Composer placeholder={`Reply to ${c.author.displayName}…`} onSubmit={(b) => onReply(b, c.id).then(() => setReplyTo(null))} autoFocus />
        </div>
      )}
    </div>
  )

  return (
    <div>
      {roots.map((c) => renderItem(c, false))}
      <ReportDialog target={report} onClose={() => setReport(null)} />
    </div>
  )
}

export function Composer({ placeholder, onSubmit, autoFocus, max = 1000 }: { placeholder: string; onSubmit: (body: string) => Promise<unknown>; autoFocus?: boolean; max?: number }) {
  const [body, setBody] = useState('')
  const [busy, setBusy] = useState(false)
  const toast = useToast()
  return (
    <form
      className="flex items-end gap-2"
      onSubmit={async (e) => {
        e.preventDefault()
        if (!body.trim()) return
        setBusy(true)
        try {
          await onSubmit(body.trim())
          setBody('')
        } catch (err) {
          toast.error(err)
        } finally {
          setBusy(false)
        }
      }}
    >
      <textarea
        className="input min-h-11 resize-none"
        rows={body.length > 60 ? 3 : 1}
        placeholder={placeholder}
        value={body}
        maxLength={max}
        autoFocus={autoFocus}
        onChange={(e) => setBody(e.target.value)}
        aria-label={placeholder}
      />
      <button className="btn-primary" disabled={busy || !body.trim()}>
        Send
      </button>
    </form>
  )
}
