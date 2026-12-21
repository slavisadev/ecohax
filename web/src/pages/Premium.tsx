import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef, useState } from 'react'
import { useSearchParams } from 'react-router'
import { ErrorBox, Modal, PageHeader, Spinner, useToast } from '../components/ui'
import { post } from '../lib/api'
import { useBillingPlans, useMyBilling, useProfile, type BillingPlan, type MyBilling } from '../lib/queries'

const money = (cents: number, currency: string) =>
  new Intl.NumberFormat('en-US', { style: 'currency', currency, minimumFractionDigits: cents % 100 ? 2 : 0 }).format(cents / 100)
const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'long', year: 'numeric' }) : null)

/** PayPal only ever sends the player to its own checkout. */
function isPayPalUrl(url: string): boolean {
  try {
    const u = new URL(url)
    return u.protocol === 'https:' && (u.hostname === 'paypal.com' || u.hostname.endsWith('.paypal.com'))
  } catch {
    return false
  }
}

/** The plans as a guest of the preview sees them while payments are closed. Same as the server's billing_plans. */
const PREVIEW_PLANS: BillingPlan[] = [
  { slug: 'sprout', name: 'Sprout', priceCents: 300, currency: 'USD', interval: 'month' },
  { slug: 'grove', name: 'Grove', priceCents: 500, currency: 'USD', interval: 'month' },
  { slug: 'canopy', name: 'Canopy', priceCents: 1000, currency: 'USD', interval: 'month' },
]

/** Premium: a monthly subscription paid through PayPal. */
export default function Premium() {
  const plans = useBillingPlans()
  const mine = useMyBilling()
  const profile = useProfile()
  const qc = useQueryClient()
  const toast = useToast()
  const [params, setParams] = useSearchParams()
  const [confirmCancel, setConfirmCancel] = useState(false)
  const handled = useRef(false)

  const sync = useMutation({
    mutationFn: () => post<MyBilling>('/me/billing/sync'),
    onSuccess: (data) => {
      qc.setQueryData(['me', 'billing'], data)
      void qc.invalidateQueries({ queryKey: ['me', 'profile'] })
    },
  })
  const subscribe = useMutation({
    mutationFn: (plan: string) => post<{ approveUrl: string }>('/me/billing/subscriptions', { plan }),
    onSuccess: ({ approveUrl }) => {
      if (isPayPalUrl(approveUrl)) window.location.assign(approveUrl)
      else toast.error(new Error('PayPal did not return a checkout link. Please try again.'))
    },
    onError: toast.error,
  })
  const cancel = useMutation({
    mutationFn: () => post<MyBilling>('/me/billing/cancel'),
    onSuccess: (data) => {
      qc.setQueryData(['me', 'billing'], data)
      setConfirmCancel(false)
      toast.ok('Subscription cancelled')
    },
    onError: toast.error,
  })

  // How the player came back from PayPal's checkout, kept after the address bar is cleaned.
  const [back] = useState(() => params.get('paypal'))
  const returned = back === 'return'
  // Back from PayPal: ask the server what PayPal says, then clean the address bar.
  useEffect(() => {
    if (!back || handled.current) return
    handled.current = true
    if (back === 'return') sync.mutate()
    setParams({}, { replace: true })
  }, [back, setParams, sync])

  if (plans.isPending || mine.isPending) return <Spinner />
  const sub = mine.data?.subscription ?? null
  const premium = mine.data?.premium ?? false
  const live = sub && (sub.status === 'ACTIVE' || sub.status === 'SUSPENDED' || (sub.status === 'CANCELLED' && premium))
  // Payments closed: a guest of the preview still sees the plans, with buttons that do nothing.
  const preview = !plans.data?.enabled && !!profile.data?.guest
  const offered = plans.data?.enabled ? plans.data.plans : preview ? PREVIEW_PLANS : null

  return (
    <div>
      <PageHeader title="Premium" back="/profile">
        <p className="mt-2 max-w-xl text-sm text-white/80">ecohax is free to play. Premium is a monthly subscription that keeps the game running and puts a Premium mark on your profile.</p>
      </PageHeader>
      <div className="flex flex-col gap-4 p-4">
        {mine.error && <ErrorBox error={mine.error} retry={() => void mine.refetch()} />}
        {back === 'cancel' && <p className="card p-4 text-sm">Checkout was cancelled. Nothing was charged.</p>}
        {sync.isPending && (
          <p className="card p-4 text-sm" role="status">
            Checking your payment with PayPal…
          </p>
        )}
        {sync.error && <ErrorBox error={sync.error} retry={() => sync.mutate()} />}

        {live && sub ? (
          <section className="card p-5" aria-labelledby="sub-title">
            <h2 id="sub-title" className="m-0 text-xl">
              {sub.planName} · {money(sub.priceCents, sub.currency)} a month
            </h2>
            <p className="mt-2 text-sm text-charcoal/75">
              {sub.status === 'ACTIVE' && (sub.currentPeriodEnd ? `Active. Next payment on ${day(sub.currentPeriodEnd)}.` : 'Active.')}
              {sub.status === 'SUSPENDED' && 'PayPal could not take the last payment. Check your PayPal account to keep Premium.'}
              {sub.status === 'CANCELLED' && `Cancelled. Premium stays on until ${day(sub.currentPeriodEnd)}, and you will not be charged again.`}
            </p>
            {(sub.status === 'ACTIVE' || sub.status === 'SUSPENDED') && (
              <button className="btn-ghost mt-4" onClick={() => setConfirmCancel(true)}>
                Cancel subscription
              </button>
            )}
          </section>
        ) : returned && !sync.isPending && !sync.error ? (
          <section className="card p-5">
            <p className="m-0 text-sm text-charcoal/75">PayPal has not confirmed the subscription yet. If you finished the checkout, check again in a moment before you start a new one.</p>
            <button className="btn-ghost mt-3" onClick={() => sync.mutate()}>
              Check again
            </button>
          </section>
        ) : null}

        {!offered ? (
          !live && <p className="card p-5 text-sm text-charcoal/75">Premium is not open yet.</p>
        ) : (
          (!live || sub?.status === 'CANCELLED') && (
            <section aria-labelledby="plans-title">
              <h2 id="plans-title" className="mb-1 mt-2 text-lg">
                Pick a plan
              </h2>
              <p className="mb-3 text-sm text-charcoal/70">All three plans give the same Premium. Choose the amount that suits you. Billed monthly through PayPal, cancel any time.</p>
              {preview && (
                <p className="mb-3 rounded-xl border border-gold/60 bg-gold/15 p-3 text-sm" role="note">
                  Guest preview: payments are not open yet, so these buttons do nothing.
                </p>
              )}
              <ul className="m-0 grid list-none gap-3 p-0 sm:grid-cols-3">
                {offered.map((p: BillingPlan) => (
                  <li key={p.slug} className="card flex flex-col items-start gap-1 p-5">
                    <h3 className="m-0 text-lg">{p.name}</h3>
                    <p className="m-0 font-sub text-4xl font-extrabold tracking-tight">
                      {money(p.priceCents, p.currency)}
                      <span className="text-base font-bold text-charcoal/60"> / month</span>
                    </p>
                    <button className="btn-primary mt-3 w-full" disabled={preview || subscribe.isPending} onClick={() => subscribe.mutate(p.slug)}>
                      {subscribe.isPending && subscribe.variables === p.slug ? 'Opening PayPal…' : 'Subscribe with PayPal'}
                    </button>
                  </li>
                ))}
              </ul>
            </section>
          )
        )}
      </div>

      <Modal open={confirmCancel} onClose={() => setConfirmCancel(false)} title="Cancel Premium?">
        <p className="text-sm text-charcoal/75">
          You will not be charged again.{sub?.currentPeriodEnd ? ` Premium stays on until ${day(sub.currentPeriodEnd)}.` : ''}
        </p>
        <div className="mt-4 flex gap-2">
          <button className="btn-ghost flex-1" onClick={() => setConfirmCancel(false)}>
            Keep it
          </button>
          <button className="btn-danger flex-1" disabled={cancel.isPending} onClick={() => cancel.mutate()}>
            {cancel.isPending ? 'Cancelling…' : 'Cancel subscription'}
          </button>
        </div>
      </Modal>
    </div>
  )
}
