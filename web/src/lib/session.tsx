import { useQuery, useQueryClient } from '@tanstack/react-query'
import { get } from './api'
import type { SessionUser } from './types'

/** The signed-in user, or null. Fetching it also makes the server issue the CSRF cookie. */
export function useSession() {
  const q = useQuery({
    queryKey: ['session'],
    queryFn: () => get<{ user: SessionUser | null }>('/auth/session').then((r) => r.user),
    staleTime: 5 * 60_000,
  })
  return { user: q.data ?? null, loading: q.isPending }
}

export function useResetSession() {
  const qc = useQueryClient()
  return async () => {
    qc.clear()
    await qc.fetchQuery({ queryKey: ['session'], queryFn: () => get<{ user: SessionUser | null }>('/auth/session').then((r) => r.user) })
  }
}

export const isModerator = (u: SessionUser | null) => u?.role === 'MODERATOR' || u?.role === 'ADMIN'
export const isAdmin = (u: SessionUser | null) => u?.role === 'ADMIN'
