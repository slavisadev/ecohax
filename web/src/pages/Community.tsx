import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { AuthorLine } from '../components/Avatar'
import { CategoryIcon } from '../components/Challenge'
import { Composer, PostCard, Thread } from '../components/Post'
import { MoreMenu, ReportDialog, type ReportTarget } from '../components/Report'
import { ShareDialog } from '../components/Share'
import { Empty, ErrorBox, LoadMore, PageHeader, Spinner, Tabs, useToast } from '../components/ui'
import { del, get, post, qs } from '../lib/api'
import { TOPIC_KINDS, timeAgo } from '../lib/format'
import { useCategories } from '../lib/queries'
import type { Challenge, Comment, Page, Post, Topic, TopicDetail } from '../lib/types'

type Tab = 'following' | 'everyone' | 'discussions'

export default function Community() {
  const [params, setParams] = useSearchParams()
  const tab = (params.get('tab') as Tab) ?? 'following'
  const category = params.get('category') ?? ''
  const categories = useCategories()
  const setParam = (k: string, v: string) => setParams((p) => (v ? p.set(k, v) : p.delete(k), p), { replace: true })

  return (
    <div>
      <PageHeader title="Community">
        <div className="mt-3">
          <Tabs
            value={tab}
            onChange={(v) => setParam('tab', v)}
            options={[
              { value: 'following', label: 'Following' },
              { value: 'everyone', label: 'Discover' },
              { value: 'discussions', label: 'Discussions' },
            ]}
          />
        </div>
      </PageHeader>
      <div className="flex gap-2 overflow-x-auto px-4 pt-3 lg:flex-wrap">
        <button className={!category ? 'chip-active' : 'chip'} onClick={() => setParam('category', '')}>
          All
        </button>
        {categories.data?.map((c) => (
          <button key={c.slug} className={category === c.slug ? 'chip-active' : 'chip'} onClick={() => setParam('category', c.slug)}>
            <CategoryIcon icon={c.icon} size={18} />
            {c.name.split(' ')[0]}
          </button>
        ))}
      </div>
      {tab === 'discussions' ? <Discussions category={category} /> : <Feed scope={tab} category={category} />}
    </div>
  )
}

function Feed({ scope, category }: { scope: 'following' | 'everyone'; category: string }) {
  const [composing, setComposing] = useState(false)
  const feed = useInfiniteQuery({
    queryKey: ['feed', scope, category],
    queryFn: ({ pageParam }) => get<Page<Post>>(`/feed${qs({ scope, category, before: pageParam })}`),
    initialPageParam: undefined as number | undefined,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
  })
  const posts = feed.data?.pages.flatMap((p) => p.items) ?? []

  return (
    <div className="flex flex-col gap-3 p-4">
      <button className="card flex items-center gap-3 p-3 text-left text-charcoal/60 hover:border-leaf" onClick={() => setComposing(true)}>
        <img src="/brand/icons/community.png" alt="" className="h-9 w-9" />
        Share a tip, a win or a question…
      </button>
      {feed.isPending ? (
        <Spinner />
      ) : feed.error ? (
        <ErrorBox error={feed.error} retry={() => feed.refetch()} />
      ) : posts.length === 0 ? (
        <Empty title={scope === 'following' ? 'Your feed is quiet' : 'No posts yet'} img="/brand/icons/community.png">
          {scope === 'following' ? (
            <>
              Follow other adventurers from <Link to="/community?tab=everyone" className="font-bold text-forest underline">Discover</Link> to see their progress here.
            </>
          ) : (
            'Be the first to share!'
          )}
        </Empty>
      ) : (
        posts.map((p) => <PostCard key={p.id} post={p} />)
      )}
      <LoadMore hasMore={!!feed.hasNextPage} loading={feed.isFetchingNextPage} onClick={() => feed.fetchNextPage()} />
      <ShareDialog open={composing} onClose={() => setComposing(false)} />
    </div>
  )
}

export function PostDetail() {
  const id = Number(useParams().id)
  const qc = useQueryClient()
  const toast = useToast()
  const postQ = useQuery({ queryKey: ['posts', id], queryFn: () => get<Post>(`/posts/${id}`) })
  const comments = useQuery({ queryKey: ['posts', id, 'comments'], queryFn: () => get<Comment[]>(`/posts/${id}/comments`) })
  const refresh = () => qc.invalidateQueries({ queryKey: ['posts', id] })
  const remove = useMutation({ mutationFn: (cid: number) => del(`/comments/${cid}`), onSuccess: refresh, onError: toast.error })

  return (
    <div>
      <PageHeader title="Post" back="/community" />
      <div className="flex flex-col gap-3 p-4">
        {postQ.isPending ? (
          <Spinner />
        ) : postQ.error ? (
          <ErrorBox error={postQ.error} />
        ) : (
          <>
            <PostCard post={postQ.data!} detail />
            <section className="card p-4">
              <h2 className="m-0 text-base">Comments</h2>
              {comments.data && comments.data.length === 0 && <p className="mt-2 text-sm text-charcoal/60">No comments yet. Say something kind!</p>}
              {comments.data && (
                <Thread items={comments.data} reportType="COMMENT" onDelete={(cid) => remove.mutate(cid)} onReply={(body, parentId) => post(`/posts/${id}/comments`, { body, parentId }).then(refresh)} />
              )}
              <div className="mt-4">
                <Composer placeholder="Write a comment…" onSubmit={(body) => post(`/posts/${id}/comments`, { body }).then(refresh)} />
              </div>
            </section>
          </>
        )}
      </div>
    </div>
  )
}

function Discussions({ category }: { category: string }) {
  const [kind, setKind] = useState('')
  const topics = useInfiniteQuery({
    queryKey: ['discussions', category, kind],
    queryFn: ({ pageParam }) => get<Page<Topic>>(`/discussions${qs({ category, kind, before: pageParam })}`),
    initialPageParam: undefined as number | undefined,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
  })
  const items = topics.data?.pages.flatMap((p) => p.items) ?? []

  return (
    <div className="flex flex-col gap-3 p-4">
      <div className="flex items-center gap-2 overflow-x-auto lg:flex-wrap">
        <button className={!kind ? 'chip-active' : 'chip'} onClick={() => setKind('')}>
          Any
        </button>
        {Object.entries(TOPIC_KINDS).map(([k, l]) => (
          <button key={k} className={kind === k ? 'chip-active' : 'chip'} onClick={() => setKind(k)}>
            {l}
          </button>
        ))}
      </div>
      <Link to={`/discussions/new${qs({ category })}`} className="btn-primary">
        Start a discussion
      </Link>
      {topics.isPending ? (
        <Spinner />
      ) : topics.error ? (
        <ErrorBox error={topics.error} />
      ) : items.length === 0 ? (
        <Empty title="No discussions yet" img="/brand/icons/advocacy.png">
          Ask a question or share a guide.
        </Empty>
      ) : (
        items.map((t) => (
          <Link key={t.id} to={`/discussions/${t.id}`} className="card flex gap-3 p-3 hover:border-leaf">
            <CategoryIcon icon={t.category.icon} size={36} />
            <div className="min-w-0 flex-1">
              <p className="text-xs font-bold uppercase tracking-wide text-earth">{TOPIC_KINDS[t.kind]}</p>
              <p className="font-sub font-extrabold leading-tight">{t.title}</p>
              <p className="mt-0.5 text-xs text-charcoal/60">
                {t.author.displayName} · {timeAgo(t.lastActivityAt)} · 💬 {t.replyCount}
              </p>
            </div>
          </Link>
        ))
      )}
      <LoadMore hasMore={!!topics.hasNextPage} loading={topics.isFetchingNextPage} onClick={() => topics.fetchNextPage()} />
    </div>
  )
}

export function TopicPage() {
  const id = Number(useParams().id)
  const qc = useQueryClient()
  const toast = useToast()
  const navigate = useNavigate()
  const [report, setReport] = useState<ReportTarget | null>(null)
  const topic = useQuery({ queryKey: ['discussion', id], queryFn: () => get<TopicDetail>(`/discussions/${id}`) })
  const refresh = () => qc.invalidateQueries({ queryKey: ['discussion', id] })
  const removeReply = useMutation({ mutationFn: (rid: number) => del(`/discussion-replies/${rid}`), onSuccess: refresh, onError: toast.error })
  const removeTopic = useMutation({
    mutationFn: () => del(`/discussions/${id}`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['discussions'] })
      navigate('/community?tab=discussions')
    },
    onError: toast.error,
  })

  return (
    <div>
      <PageHeader title="Discussion" back="/community?tab=discussions" />
      <div className="flex flex-col gap-3 p-4">
        {topic.isPending ? (
          <Spinner />
        ) : topic.error ? (
          <ErrorBox error={topic.error} />
        ) : (
          (() => {
            const t = topic.data!.topic
            return (
              <>
                <article className="card p-4">
                  <div className="flex items-start gap-2">
                    <div className="min-w-0 flex-1">
                      <AuthorLine author={t.author} sub={timeAgo(t.createdAt)} />
                    </div>
                    <MoreMenu
                      items={
                        t.mine
                          ? [{ label: 'Delete topic', danger: true, onClick: () => confirm('Delete this discussion?') && removeTopic.mutate() }]
                          : [{ label: 'Report', onClick: () => setReport({ type: 'TOPIC', id: t.id }) }]
                      }
                    />
                  </div>
                  <p className="mt-3 flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-earth">
                    <CategoryIcon icon={t.category.icon} size={18} /> {t.category.name} · {TOPIC_KINDS[t.kind]}
                  </p>
                  <h2 className="mb-2 mt-1 text-xl">{t.title}</h2>
                  <p className="whitespace-pre-wrap">{t.body}</p>
                  {t.challenge && (
                    <Link to={`/challenges/${t.challenge.id}`} className="mt-3 flex items-center justify-between rounded-xl bg-leaf/15 px-3 py-2 text-sm">
                      <span>
                        Quest: <b>{t.challenge.title}</b>
                      </span>
                      <span className="font-bold text-forest">Start this quest ›</span>
                    </Link>
                  )}
                </article>
                <section className="card p-4">
                  <h2 className="m-0 text-base">Replies · {t.replyCount}</h2>
                  <Thread
                    items={topic.data!.replies}
                    reportType="REPLY"
                    onDelete={(rid) => removeReply.mutate(rid)}
                    onReply={(body, parentId) => post(`/discussions/${id}/replies`, { body, parentId }).then(refresh)}
                  />
                  <div className="mt-4">
                    <Composer placeholder="Write a reply…" max={2000} onSubmit={(body) => post(`/discussions/${id}/replies`, { body }).then(refresh)} />
                  </div>
                </section>
              </>
            )
          })()
        )}
      </div>
      <ReportDialog target={report} onClose={() => setReport(null)} />
    </div>
  )
}

export function NewTopic() {
  const [params] = useSearchParams()
  const categories = useCategories()
  const navigate = useNavigate()
  const toast = useToast()
  const challengeId = params.get('challenge')
  const challenge = useQuery({ queryKey: ['challenge', Number(challengeId)], queryFn: () => get<Challenge>(`/challenges/${challengeId}`), enabled: !!challengeId })
  const [form, setForm] = useState({ category: params.get('category') ?? '', kind: 'QUESTION', title: '', body: '' })
  const [busy, setBusy] = useState(false)

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    try {
      const t = await post<Topic>('/discussions', { ...form, challengeId: challengeId ? Number(challengeId) : undefined })
      navigate(`/discussions/${t.id}`, { replace: true })
    } catch (err) {
      toast.error(err)
      setBusy(false)
    }
  }

  return (
    <div>
      <PageHeader title="New discussion" back="/community?tab=discussions" />
      <form onSubmit={submit} className="flex flex-col gap-4 p-4">
        {challenge.data && (
          <p className="rounded-xl bg-leaf/15 px-3 py-2 text-sm">
            About quest: <b>{challenge.data.title}</b>
          </p>
        )}
        <div>
          <label className="label" htmlFor="t-cat">
            Category
          </label>
          <select id="t-cat" className="input" required value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
            <option value="" disabled>
              Choose…
            </option>
            {categories.data?.map((c) => (
              <option key={c.slug} value={c.slug}>
                {c.name}
              </option>
            ))}
          </select>
        </div>
        <fieldset>
          <legend className="label">Kind</legend>
          <div className="flex flex-wrap gap-2">
            {Object.entries(TOPIC_KINDS).map(([k, l]) => (
              <button type="button" key={k} className={form.kind === k ? 'chip-active' : 'chip'} onClick={() => setForm({ ...form, kind: k })}>
                {l}
              </button>
            ))}
          </div>
        </fieldset>
        <div>
          <label className="label" htmlFor="t-title">
            Title
          </label>
          <input id="t-title" className="input" required minLength={5} maxLength={120} value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
        </div>
        <div>
          <label className="label" htmlFor="t-body">
            Details
          </label>
          <textarea id="t-body" className="input" rows={7} required maxLength={4000} value={form.body} onChange={(e) => setForm({ ...form, body: e.target.value })} />
        </div>
        <button className="btn-primary" disabled={busy}>
          Post discussion
        </button>
      </form>
    </div>
  )
}
