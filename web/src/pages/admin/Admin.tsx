import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, NavLink, Navigate, Outlet } from 'react-router'
import { AuthorLine } from '../../components/Avatar'
import { Empty, ErrorBox, LoadMore, Modal, Spinner, useToast } from '../../components/ui'
import { del, get, post, put, qs } from '../../lib/api'
import { useBusinessConfig, type Funnel, type PilotRequestRow } from '../../lib/business'
import { POLICY_LABEL, timeAgo } from '../../lib/format'
import { isAdmin, isModerator, useSession } from '../../lib/session'
import type { AdminSubscription, AdminUser, ModAction, PendingReview, Page, ReportGroup, Role } from '../../lib/types'

export function AdminShell() {
  const { user } = useSession()
  const business = useBusinessConfig()
  if (!isModerator(user)) return <Navigate to="/" replace />
  const tabs = [
    ['/admin/reviews', 'Reviews'],
    ['/admin/reports', 'Reports'],
    ['/admin/actions', 'Log'],
    ...(isAdmin(user)
      ? [
          ['/admin/challenges', 'Challenges'],
          ['/admin/users', 'Users'],
          ['/admin/subscriptions', 'Premium'],
          ...(business.data?.enabled ? [['/admin/business', 'Business']] : []),
        ]
      : []),
  ]
  return (
    <div>
      <div className="header-band px-4 pb-3 pt-3 text-white">
        <div className="flex items-center gap-2">
          <Link to="/" className="text-2xl leading-none" aria-label="Back to app">
            ‹
          </Link>
          <h1 className="m-0 text-xl">Moderation & admin</h1>
        </div>
        <nav className="mt-3 flex gap-1 overflow-x-auto">
          {tabs.map(([to, label]) => (
            <NavLink
              key={to}
              to={to}
              className={({ isActive }) => `rounded-lg px-3 py-1.5 font-sub text-sm font-bold whitespace-nowrap ${isActive ? 'bg-parchment text-forest' : 'text-white/90 hover:bg-white/10'}`}
            >
              {label}
            </NavLink>
          ))}
        </nav>
      </div>
      <div className="p-4">
        <Outlet />
      </div>
    </div>
  )
}

export function ReviewQueue() {
  const qc = useQueryClient()
  const toast = useToast()
  const reviews = useQuery({ queryKey: ['mod', 'reviews'], queryFn: () => get<PendingReview[]>('/moderation/reviews') })
  const [rejecting, setRejecting] = useState<PendingReview | null>(null)
  const [notes, setNotes] = useState('')
  const decide = useMutation({
    mutationFn: ({ id, decision, notes }: { id: number; decision: string; notes?: string }) => post(`/moderation/reviews/${id}`, { decision, notes }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['mod'] })
      setRejecting(null)
      setNotes('')
      toast.ok('Done')
    },
    onError: toast.error,
  })

  if (reviews.isPending) return <Spinner />
  if (reviews.error) return <ErrorBox error={reviews.error} />
  if (!reviews.data!.length) return <Empty title="Review queue is empty" img="/brand/badges/first_step.png" />
  return (
    <div className="flex flex-col gap-3">
      {reviews.data!.map((r) => (
        <article key={r.completionId} className="card p-3">
          <div className="flex justify-between gap-2">
            <Link to={`/challenges/${r.challenge.id}`} className="font-sub font-extrabold">
              {r.challenge.title}
            </Link>
            <span className="text-xs text-charcoal/60">{timeAgo(r.submittedAt)}</span>
          </div>
          <p className="text-xs text-charcoal/60">
            User #{r.userId} · {POLICY_LABEL[r.verificationPolicy]} · +{r.challenge.xpReward} XP
          </p>
          {r.note && <p className="mt-2 rounded-lg bg-parchment p-2 text-sm">“{r.note}”</p>}
          <div className="mt-2 grid grid-cols-3 gap-1">
            {r.evidence.map((m) => (
              <a key={m.id} href={m.url} target="_blank" rel="noreferrer">
                <img src={m.thumbUrl} alt="Evidence" className="aspect-square w-full rounded-lg object-cover" />
              </a>
            ))}
          </div>
          <div className="mt-3 flex gap-2">
            <button className="btn-ghost flex-1" onClick={() => setRejecting(r)} disabled={decide.isPending}>
              Reject
            </button>
            <button className="btn-primary flex-1" onClick={() => decide.mutate({ id: r.completionId, decision: 'APPROVE' })} disabled={decide.isPending}>
              Approve
            </button>
          </div>
        </article>
      ))}
      <Modal open={!!rejecting} onClose={() => setRejecting(null)} title="Reject submission">
        <textarea className="input" rows={3} maxLength={500} placeholder="Tell the player why (they'll see this)" value={notes} onChange={(e) => setNotes(e.target.value)} />
        <button className="btn-danger mt-3 w-full" disabled={decide.isPending} onClick={() => decide.mutate({ id: rejecting!.completionId, decision: 'REJECT', notes: notes || undefined })}>
          Reject
        </button>
      </Modal>
    </div>
  )
}

export function ReportQueue() {
  const qc = useQueryClient()
  const toast = useToast()
  const reports = useQuery({ queryKey: ['mod', 'reports'], queryFn: () => get<ReportGroup[]>('/moderation/reports') })
  const resolve = useMutation({
    mutationFn: (b: { targetType: string; targetId: number; action: string; reason?: string }) => post('/moderation/resolve', b),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['mod'] })
      toast.ok('Resolved')
    },
    onError: toast.error,
  })
  const link = (g: ReportGroup) =>
    g.targetType === 'POST' ? `/posts/${g.targetId}` : g.targetType === 'TOPIC' ? `/discussions/${g.targetId}` : g.targetType === 'USER' && g.author ? `/u/${g.author.username}` : undefined

  if (reports.isPending) return <Spinner />
  if (reports.error) return <ErrorBox error={reports.error} />
  if (!reports.data!.length) return <Empty title="No open reports" img="/brand/icons/nature.png" />
  return (
    <div className="flex flex-col gap-3">
      {reports.data!.map((g) => {
        const act = (action: string) => {
          const reason = action === 'DISMISS' ? undefined : (prompt('Reason (shown to the author, optional)') ?? undefined)
          resolve.mutate({ targetType: g.targetType, targetId: g.targetId, action, reason: reason || undefined })
        }
        const to = link(g)
        return (
          <article key={`${g.targetType}-${g.targetId}`} className="card p-3">
            <div className="flex items-center justify-between">
              <span className="rounded-full bg-danger/15 px-2 py-0.5 text-xs font-extrabold text-danger">
                {g.targetType} · {g.reportCount} report{g.reportCount > 1 ? 's' : ''}
              </span>
              <span className="text-xs text-charcoal/60">{timeAgo(g.firstReportedAt)}</span>
            </div>
            {g.author && (
              <div className="mt-2">
                <AuthorLine author={g.author} />
              </div>
            )}
            {g.excerpt && <p className="mt-2 rounded-lg bg-parchment p-2 text-sm">{g.excerpt}</p>}
            <p className="mt-2 text-xs">
              {Object.entries(g.reasons)
                .map(([k, v]) => `${k.toLowerCase()} ×${v}`)
                .join(', ')}
            </p>
            {g.details.filter(Boolean).map((d, i) => (
              <p key={i} className="text-xs italic text-charcoal/70">
                “{d}”
              </p>
            ))}
            {to && (
              <Link to={to} className="mt-1 inline-block text-xs font-bold text-forest underline">
                View in context
              </Link>
            )}
            <div className="mt-3 flex flex-wrap gap-2">
              <button className="btn-ghost min-h-9 py-1 text-sm" onClick={() => act('DISMISS')} disabled={resolve.isPending}>
                Dismiss
              </button>
              {g.targetType !== 'USER' && (
                <>
                  <button className="btn-ghost min-h-9 py-1 text-sm" onClick={() => act('RESTORE')} disabled={resolve.isPending}>
                    Restore
                  </button>
                  <button className="btn-gold min-h-9 py-1 text-sm" onClick={() => act('HIDE')} disabled={resolve.isPending}>
                    Hide
                  </button>
                  <button className="btn-danger min-h-9 py-1 text-sm" onClick={() => act('REMOVE')} disabled={resolve.isPending}>
                    Remove
                  </button>
                </>
              )}
              <button className="btn-danger min-h-9 py-1 text-sm" onClick={() => confirm('Suspend the author?') && act('SUSPEND_USER')} disabled={resolve.isPending}>
                Suspend user
              </button>
            </div>
          </article>
        )
      })}
    </div>
  )
}

export function ActionLog() {
  const actions = useQuery({ queryKey: ['mod', 'actions'], queryFn: () => get<ModAction[]>('/moderation/actions') })
  if (actions.isPending) return <Spinner />
  if (actions.error) return <ErrorBox error={actions.error} />
  if (!actions.data!.length) return <Empty title="No actions yet" />
  return (
    <ul className="card divide-y divide-stone/70">
      {actions.data!.map((a) => (
        <li key={a.id} className="p-3 text-sm">
          <b>{a.action}</b> {a.targetType.toLowerCase()} #{a.targetId}
          <span className="text-charcoal/60">
            {' '}
            by {a.moderator?.displayName ?? 'system'} · {timeAgo(a.createdAt)}
          </span>
          {a.reason && <p className="text-xs italic text-charcoal/70">{a.reason}</p>}
        </li>
      ))}
    </ul>
  )
}

export function UserAdmin() {
  const { user: me } = useSession()
  const qc = useQueryClient()
  const toast = useToast()
  const [q, setQ] = useState('')
  const users = useQuery({ queryKey: ['admin', 'users', q], queryFn: () => get<AdminUser[]>(`/admin/users${qs({ q })}`) })
  const role = useMutation({
    mutationFn: ({ id, role }: { id: number; role: Role }) => put(`/admin/users/${id}/role`, { role }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'users'] }),
    onError: toast.error,
  })
  const status = useMutation({
    mutationFn: ({ id, suspend }: { id: number; suspend: boolean }) => post(`/moderation/users/${id}/${suspend ? 'suspend' : 'unsuspend'}`, { reason: null }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'users'] }),
    onError: toast.error,
  })
  const remove = useMutation({
    mutationFn: (id: number) => del(`/admin/users/${id}`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['admin', 'users'] })
      toast.ok('Account deleted')
    },
    onError: toast.error,
  })
  return (
    <div className="flex flex-col gap-3">
      <input className="input" type="search" placeholder="Search username or email" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search users" />
      {users.isPending ? (
        <Spinner />
      ) : users.error ? (
        <ErrorBox error={users.error} />
      ) : (
        users.data!.map((u) => (
          <div key={u.id} className="card flex flex-wrap items-center gap-2 p-3">
            <div className="min-w-0 flex-1">
              <Link to={`/u/${u.username}`} className="font-sub font-extrabold">
                {u.displayName} <span className="text-sm font-normal text-charcoal/60">@{u.username}</span>
              </Link>
              <p className="truncate text-xs text-charcoal/60">
                {u.email} · joined {timeAgo(u.createdAt)} · <span className={u.status === 'ACTIVE' ? '' : 'font-bold text-danger'}>{u.status}</span>
              </p>
            </div>
            <select className="input w-auto py-1.5" value={u.role} onChange={(e) => role.mutate({ id: u.id, role: e.target.value as Role })} aria-label={`Role for ${u.username}`}>
              <option value="USER">User</option>
              <option value="MODERATOR">Moderator</option>
              <option value="ADMIN">Admin</option>
            </select>
            <button className={u.status === 'SUSPENDED' ? 'btn-ghost min-h-9 py-1 text-sm' : 'btn-danger min-h-9 py-1 text-sm'} onClick={() => status.mutate({ id: u.id, suspend: u.status !== 'SUSPENDED' })}>
              {u.status === 'SUSPENDED' ? 'Unsuspend' : 'Suspend'}
            </button>
            {u.id !== me?.id && u.role !== 'ADMIN' && (
              <button
                className="btn-ghost min-h-9 py-1 text-sm text-danger"
                disabled={remove.isPending}
                onClick={() => confirm(`Permanently delete @${u.username}? Their profile, photos and posts are removed. This cannot be undone.`) && remove.mutate(u.id)}
              >
                Delete
              </button>
            )}
          </div>
        ))
      )}
    </div>
  )
}

const SUB_STATUS: Record<AdminSubscription['status'], string> = {
  APPROVAL_PENDING: 'Checkout not finished',
  ACTIVE: 'Active',
  SUSPENDED: 'Payment failed',
  CANCELLED: 'Cancelled',
  EXPIRED: 'Expired',
}

/** Premium subscriptions as PayPal last reported them, newest first. */
export function SubscriptionAdmin() {
  const [status, setStatus] = useState('ACTIVE')
  const subs = useQuery({
    queryKey: ['admin', 'subscriptions', status],
    queryFn: () => get<Page<AdminSubscription>>(`/admin/billing/subscriptions${qs({ status, limit: 50 })}`),
  })
  const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString() : 'none')
  return (
    <div className="flex flex-col gap-3">
      <label className="label" htmlFor="sub-status">
        Status
      </label>
      <select id="sub-status" className="input -mt-2 max-w-xs" value={status} onChange={(e) => setStatus(e.target.value)}>
        <option value="">All</option>
        {Object.entries(SUB_STATUS).map(([value, label]) => (
          <option key={value} value={value}>
            {label}
          </option>
        ))}
      </select>
      {subs.isPending ? (
        <Spinner />
      ) : subs.error ? (
        <ErrorBox error={subs.error} />
      ) : !subs.data!.items.length ? (
        <Empty title="No subscriptions here" />
      ) : (
        <ul className="card divide-y divide-stone/70">
          {subs.data!.items.map((s) => (
            <li key={s.id} className="p-3 text-sm">
              <Link to={`/u/${s.username}`} className="font-bold text-forest">
                @{s.username}
              </Link>{' '}
              · {s.plan} · <b>{SUB_STATUS[s.status]}</b>
              {s.env === 'sandbox' && <span className="ml-2 rounded bg-stone px-1.5 py-0.5 text-xs font-bold">TEST</span>}
              <p className="text-xs text-charcoal/70">
                Started {date(s.startedAt)} · paid until {date(s.currentPeriodEnd)} · total paid{' '}
                {new Intl.NumberFormat('en-US', { style: 'currency', currency: s.currency }).format(s.totalPaidCents / 100)} · PayPal {s.paypalSubscriptionId}
              </p>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

const FUNNEL_STEPS: [keyof Funnel['steps'], string][] = [
  ['business_view', 'Saw the business page'],
  ['demo_start', 'Opened the team demo'],
  ['demo_forest_change', 'Grew the demo forest'],
  ['demo_report_preview', 'Opened the demo report'],
  ['pilot_cta', 'Clicked "Request a pilot"'],
  ['pilot_request', 'Sent a request'],
]

/** Pilot requests from /business and how many visitors reached each step on the way. */
export function BusinessAdmin() {
  const funnel = useQuery({ queryKey: ['admin', 'business', 'funnel'], queryFn: () => get<Funnel>('/admin/business/funnel?days=30') })
  const requests = useInfiniteQuery({
    queryKey: ['admin', 'business', 'requests'],
    queryFn: ({ pageParam }) => get<Page<PilotRequestRow>>(`/admin/business/pilot-requests${qs({ before: pageParam, limit: 50 })}`),
    initialPageParam: undefined as number | undefined,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
  })
  const rows = requests.data?.pages.flatMap((p) => p.items) ?? []
  return (
    <div className="flex flex-col gap-4">
      <section aria-labelledby="funnel-title">
        <h2 id="funnel-title" className="mb-1 text-lg">
          Visitors, last 30 days
        </h2>
        <p className="mb-3 text-sm text-charcoal/70">One visitor counts once a day per step. Visitors who ask not to be tracked are not counted.</p>
        {funnel.isPending ? (
          <Spinner />
        ) : funnel.error ? (
          <ErrorBox error={funnel.error} />
        ) : (
          <dl className="m-0 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            {FUNNEL_STEPS.map(([step, label]) => (
              <div key={step} className="card p-3">
                <dd className="m-0 font-sub text-3xl font-extrabold tracking-tight">{funnel.data.steps[step] ?? 0}</dd>
                <dt className="text-xs text-charcoal/70">{label}</dt>
              </div>
            ))}
          </dl>
        )}
      </section>
      <section aria-labelledby="requests-title">
        <h2 id="requests-title" className="mb-3 text-lg">
          Pilot requests{funnel.data ? ` · ${funnel.data.requests} in 30 days` : ''}
        </h2>
        {requests.isPending ? (
          <Spinner />
        ) : requests.error ? (
          <ErrorBox error={requests.error} />
        ) : !rows.length ? (
          <Empty title="No requests yet" />
        ) : (
          <ul className="card divide-y divide-stone/70">
            {rows.map((r) => (
              <li key={r.id} className="p-3 text-sm">
                <b>{r.company}</b> · {r.teamSize} people{r.preferredStart ? ` · start ${r.preferredStart}` : ''}
                <p className="text-charcoal/80">
                  {r.name} ·{' '}
                  <a href={`mailto:${r.email}`} className="font-bold text-forest">
                    {r.email}
                  </a>
                </p>
                <p className="text-xs text-charcoal/60">Sent {new Date(r.createdAt).toLocaleString()}</p>
              </li>
            ))}
          </ul>
        )}
        <div className="mt-3">
          <LoadMore hasMore={!!requests.hasNextPage} loading={requests.isFetchingNextPage} onClick={() => void requests.fetchNextPage()} />
        </div>
      </section>
    </div>
  )
}
