import { useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { useEffect } from 'react'
import { Link } from 'react-router'
import { Empty, ErrorBox, LoadMore, PageHeader, Spinner } from '../components/ui'
import { get, post, qs } from '../lib/api'
import { REACTIONS, TIERS, timeAgo } from '../lib/format'
import type { Notification, Page } from '../lib/types'

function describe(n: Notification): { icon: string; text: string; to?: string } {
  const p = n.payload as Record<string, string | number | undefined>
  const who = String(p.actorName ?? 'Someone')
  const reason = p.reason ? ` Reason: ${p.reason}` : ''
  switch (n.type) {
    case 'LEVEL_UP':
      return { icon: '⬆️', text: `You reached level ${p.level}${p.tier ? ` · ${TIERS[String(p.tier)]?.label ?? p.tier}` : ''}!`, to: '/badges?tab=path' }
    case 'ACHIEVEMENT':
      return { icon: '🏅', text: `New badge: ${p.name}`, to: '/badges' }
    case 'REVIEW_APPROVED':
      return { icon: '✅', text: `“${p.challengeTitle}” was approved: +${p.xp} XP`, to: `/challenges/${p.challengeId}` }
    case 'REVIEW_REJECTED':
      return { icon: '↩️', text: `“${p.challengeTitle}” wasn't approved.${reason}`, to: `/challenges/${p.challengeId}` }
    case 'COMPLETION_REVERSED':
      return { icon: '⚠️', text: `Your completion of “${p.challengeTitle}” was reversed.${reason}`, to: `/challenges/${p.challengeId}` }
    case 'COMMENT':
      return { icon: '💬', text: `${who} commented on your post`, to: `/posts/${p.postId}` }
    case 'COMMENT_REPLY':
      return { icon: '💬', text: `${who} replied to your comment`, to: `/posts/${p.postId}` }
    case 'DISCUSSION_REPLY':
      return { icon: '🗨️', text: `${who} replied in a discussion`, to: `/discussions/${p.topicId}` }
    case 'FOLLOW':
      return { icon: '👋', text: `${who} started following you`, to: p.actorUsername ? `/u/${p.actorUsername}` : undefined }
    case 'REACTION': {
      const r = REACTIONS.find((x) => x.type === p.reaction)
      return { icon: r?.emoji ?? '💚', text: `${who} reacted to your post`, to: `/posts/${p.postId}` }
    }
    case 'MODERATION':
      return { icon: '🛡️', text: `A moderator ${String(p.action ?? '').toLowerCase() === 'restore' ? 'restored' : 'hid'} your ${String(p.targetType ?? 'content').toLowerCase()}.${reason}` }
    default:
      return { icon: '🔔', text: n.type }
  }
}

export default function Notifications() {
  const qc = useQueryClient()
  const list = useInfiniteQuery({
    queryKey: ['me', 'notifications'],
    queryFn: ({ pageParam }) => get<Page<Notification>>(`/notifications${qs({ before: pageParam })}`),
    initialPageParam: undefined as number | undefined,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
  })
  const markAll = useMutation({
    mutationFn: () => post('/notifications/read', {}),
    onSuccess: () => qc.setQueryData(['me', 'unread'], 0),
  })
  const items = list.data?.pages.flatMap((p) => p.items) ?? []
  const hasUnread = items.some((n) => !n.read)

  // Opening the inbox marks everything read; the unread styling stays until the next visit.
  useEffect(() => {
    if (hasUnread && !markAll.isPending && !markAll.isSuccess) markAll.mutate()
  }, [hasUnread, markAll])

  return (
    <div>
      <PageHeader title="Notifications" back="/" />
      <div className="flex flex-col gap-2 p-4">
        {list.isPending ? (
          <Spinner />
        ) : list.error ? (
          <ErrorBox error={list.error} />
        ) : items.length === 0 ? (
          <Empty title="All quiet" img="/brand/emblem.png">
            Level-ups, badges and replies will show up here.
          </Empty>
        ) : (
          items.map((n) => {
            const d = describe(n)
            const body = (
              <>
                <span className="text-2xl">{d.icon}</span>
                <span className="flex-1">
                  <span className="block text-[15px]">{d.text}</span>
                  <span className="text-xs text-charcoal/55">{timeAgo(n.createdAt)}</span>
                </span>
                {!n.read && <span className="h-2.5 w-2.5 rounded-full bg-gold" aria-label="Unread" />}
              </>
            )
            const cls = `card flex items-center gap-3 p-3 ${n.read ? '' : 'border-gold/60 bg-gold/10'}`
            return d.to ? (
              <Link key={n.id} to={d.to} className={`${cls} hover:border-leaf`}>
                {body}
              </Link>
            ) : (
              <div key={n.id} className={cls}>
                {body}
              </div>
            )
          })
        )}
        <LoadMore hasMore={!!list.hasNextPage} loading={list.isFetchingNextPage} onClick={() => list.fetchNextPage()} />
      </div>
    </div>
  )
}
