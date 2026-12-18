import { useQuery } from '@tanstack/react-query'
import { get } from './api'
import { useSession } from './session'
import type { Asset, Category, Character, Grove, Profile, Progression, Quest, Unlock } from './types'

export function useCategories() {
  return useQuery({ queryKey: ['categories'], queryFn: () => get<Category[]>('/categories'), staleTime: 30 * 60_000 })
}

export function useCategoryMap() {
  const { data } = useCategories()
  const byId = new Map<number, Category>()
  const bySlug = new Map<string, Category>()
  for (const c of data ?? []) {
    byId.set(c.id, c)
    bySlug.set(c.slug, c)
  }
  return { byId, bySlug, list: data ?? [] }
}

export function useProfile() {
  const { user } = useSession()
  return useQuery({ queryKey: ['me', 'profile'], queryFn: () => get<Profile>('/me/profile'), enabled: !!user })
}

export function useProgression() {
  return useQuery({ queryKey: ['me', 'progression'], queryFn: () => get<Progression>('/me/progression') })
}

export function useCharacter() {
  return useQuery({ queryKey: ['me', 'character'], queryFn: () => get<Character>('/me/character') })
}

export function useUnlocks() {
  return useQuery({ queryKey: ['me', 'unlocks'], queryFn: () => get<Unlock[]>('/me/unlocks') })
}

export function useAssets() {
  return useQuery({ queryKey: ['assets'], queryFn: () => get<Asset[]>('/avatar-assets'), staleTime: 30 * 60_000 })
}

export function useMyQuests(status = 'ACTIVE') {
  return useQuery({ queryKey: ['me', 'quests', status], queryFn: () => get<Quest[]>(`/me/challenges?status=${status}`) })
}

/** Under the 'me' key, so a completion refreshes it along with the quests. */
export function useGrove(enabled = true) {
  return useQuery({ queryKey: ['me', 'grove'], queryFn: () => get<Grove>('/me/grove'), enabled })
}

export function useUnreadCount() {
  const { user } = useSession()
  return useQuery({
    queryKey: ['me', 'unread'],
    queryFn: () => get<{ count: number }>('/notifications/unread-count').then((r) => r.count),
    enabled: !!user,
    refetchInterval: 60_000,
  })
}
