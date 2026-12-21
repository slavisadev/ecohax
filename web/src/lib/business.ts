import { useQuery } from '@tanstack/react-query'
import { get, post } from './api'

export type PilotOffer = { price: number; currency: string; days: number; seats: number }
export type BusinessConfig = { enabled: false } | { enabled: true; pilot: PilotOffer }
/** Steps of the business funnel a page can report. A saved pilot request is counted by the server itself. */
export type FunnelStep = 'business_view' | 'demo_start' | 'demo_forest_change' | 'demo_report_preview' | 'pilot_cta'

export type PilotRequestRow = { id: number; name: string; email: string; company: string; teamSize: number; preferredStart: string | null; createdAt: string }
export type Funnel = { days: number; steps: Record<FunnelStep | 'pilot_request', number>; requests: number }

/** Whether the business pages are open on this server, and the pilot offer they show. */
export function useBusinessConfig() {
  return useQuery({
    queryKey: ['business', 'config'],
    queryFn: () => get<BusinessConfig>('/business/config').catch((): BusinessConfig => ({ enabled: false })),
    staleTime: 10 * 60_000,
  })
}

/** Counts one funnel step. Only the step name is sent, and a failed count is not the visitor's problem. */
export function track(step: FunnelStep): void {
  post('/business/events', { event: step }).catch(() => {})
}

export const offerPrice = (offer: PilotOffer) => new Intl.NumberFormat('en-IE', { style: 'currency', currency: offer.currency, maximumFractionDigits: 0 }).format(offer.price)

/** A key that names one filled-in form, so a request sent twice is saved once. */
export function requestKey(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(16))
  return [...bytes].map((b) => b.toString(16).padStart(2, '0')).join('')
}
