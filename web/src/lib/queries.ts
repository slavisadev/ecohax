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

export type BillingPlan = { slug: string; name: string; priceCents: number; currency: string; interval: string }
export type BillingPlans = { enabled: boolean; plans: BillingPlan[] }
export type MyBilling = {
  enabled: boolean
  premium: boolean
  subscription: null | {
    plan: string
    planName: string
    priceCents: number
    currency: string
    status: 'APPROVAL_PENDING' | 'ACTIVE' | 'SUSPENDED' | 'CANCELLED' | 'EXPIRED'
    startedAt: string | null
    currentPeriodEnd: string | null
    cancelled: boolean
  }
}

/** Premium plans. Off (and hidden everywhere) until the server has its PayPal keys. */
export function useBillingPlans() {
  return useQuery({
    queryKey: ['billing', 'plans'],
    queryFn: () => get<BillingPlans>('/billing/plans').catch((): BillingPlans => ({ enabled: false, plans: [] })),
    staleTime: 10 * 60_000,
  })
}

export function useMyBilling() {
  return useQuery({ queryKey: ['me', 'billing'], queryFn: () => get<MyBilling>('/me/billing') })
}

/** Which outside sign-in options the server has keys for. */
export function useAuthProviders() {
  return useQuery({
    queryKey: ['auth', 'providers'],
    queryFn: () => get<{ google: boolean }>('/auth/providers').catch(() => ({ google: false })),
    staleTime: 10 * 60_000,
  })
}

/** Whether the guest preview (/guest-welcome) is open on this server. */
export function useGuestAccess() {
  return useQuery({
    queryKey: ['auth', 'guest'],
    queryFn: () => get<{ enabled: boolean }>('/auth/guest').catch(() => ({ enabled: false })),
    staleTime: 10 * 60_000,
  })
}
