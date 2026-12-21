import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Link, Navigate, useLocation } from 'react-router'
import { Logo } from '../components/Logo'
import { TeamForest } from '../components/TeamForest'
import { Spinner } from '../components/ui'
import { ApiError, post } from '../lib/api'
import { offerPrice, requestKey, track, useBusinessConfig, type PilotOffer } from '../lib/business'
import { useSession } from '../lib/session'
import { Section } from './Landing'

const INCLUDED = [
  ['Setup', 'We set the challenge up with you: dates, quests and the team target.'],
  ['A private challenge', 'Only the people you invite can join and see the forest.'],
  ['Launch copy', 'An announcement and two reminders you can send in your own name.'],
  ['The shared forest', 'One valley that grows with every action the team logs.'],
  ['A final report', 'Participation, actions by path, milestones and what to try next.'],
]
const YEAR = new Date().getFullYear()
const FAQS = [
  ['What do employees actually do?', 'They pick small real-life quests, such as a plant-based lunch, a trip without the car or switching things off at the end of the day. They do one, tick it off, and the shared forest grows. A quest takes a few minutes.'],
  ['Do they need to install anything?', 'No. ecohax runs in the browser on a phone or a computer. Players are adults, 18 and over.'],
  ['What does the employer see?', 'Totals only: how many people joined, how many took part, how many came back, and actions by path. Never who did what. Groups of fewer than five people are merged with another group.'],
  ['How do you check that people did the quests?', 'Mostly we do not. Quests run on trust and the report says so. We do not claim verified emissions savings or audited ESG results.'],
  ['Is the forest real?', 'It is a picture of the progress your team makes together. No trees are planted on your behalf.'],
  ['What about remote teams?', 'Every path has quests that work from home.'],
  ['How do we pay?', 'Not on this page. Send the request, we reply by email, and we agree the scope and the start date with you before anything is paid.'],
  ['Why is it called a pilot?', 'You would be one of the first companies to run it. We set it up by hand, stay close during the 30 days and ask for your feedback at the end.'],
]

/** The page for employers: what the 30-day team challenge is, what it costs, and a form to ask for a pilot. */
export default function Business() {
  const config = useBusinessConfig()
  const { user } = useSession()
  const { hash } = useLocation()
  const enabled = config.data?.enabled

  useEffect(() => {
    if (enabled) track('business_view')
  }, [enabled])
  // The team demo links to /business#pilot; the router does not scroll to an anchor by itself.
  useEffect(() => {
    if (enabled && hash) document.getElementById(hash.slice(1))?.scrollIntoView?.()
  }, [enabled, hash])

  if (config.isPending) return <Spinner />
  if (!config.data?.enabled) return <Navigate to="/welcome" replace />
  const offer = config.data.pilot
  const cta = () => track('pilot_cta')

  return (
    <div className="bg-parchment text-charcoal">
      <header className="relative isolate overflow-hidden bg-ink text-white">
        <picture>
          <source media="(min-width: 768px)" srcSet="/landing/creek.webp" />
          <img src="/landing/creek-960.webp" alt="" className="absolute inset-0 -z-20 h-full w-full object-cover" fetchPriority="high" />
        </picture>
        <div className="absolute inset-0 -z-10 bg-gradient-to-b from-ink/90 via-ink/80 to-ink" />

        <nav className="mx-auto flex max-w-7xl items-center gap-2 px-5 py-4 lg:px-10 lg:py-6" aria-label="Site">
          <Link to={user ? '/' : '/welcome'} aria-label={user ? 'ecohax, back to the game' : 'ecohax, the game for players'}>
            <Logo tone="dark" />
          </Link>
          <span className="rounded-full border border-white/25 px-2.5 py-0.5 font-sub text-xs font-bold uppercase tracking-wider text-white/85">Business</span>
          <span className="flex-1" />
          <Link to="/business/demo" className="hidden rounded-full px-4 py-2 font-sub font-bold text-white/90 hover:bg-white/10 sm:block">
            Team demo
          </Link>
          <a href="#pilot" onClick={cta} className="btn-lime hidden min-h-10 px-4 py-1.5 sm:inline-flex">
            Request a pilot
          </a>
        </nav>

        <div className="mx-auto grid max-w-7xl gap-10 px-5 pb-14 pt-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-center lg:gap-14 lg:px-10 lg:pb-24 lg:pt-12">
          <div>
            <p className="eyebrow rise text-lime">A 30-day team challenge · founding pilot</p>
            <h1 className="rise rise-2 m-0 mt-4 font-display text-[clamp(2.4rem,6vw,4.25rem)] font-extrabold leading-[0.98] tracking-tight">
              Grow a forest together <span className="text-lime lg:block">in {offer.days} days.</span>
            </h1>
            <p className="rise rise-3 mt-6 max-w-xl text-lg text-white/85 lg:text-xl">
              Your team picks small sustainability quests and does them in real life. Every action grows one shared forest. At the end you get a report on how many people took part.
            </p>
            <div className="rise rise-3 mt-8 flex flex-wrap gap-3">
              <Link to="/business/demo" className="btn-lime px-7 py-3 text-lg">
                Try the team demo
              </Link>
              <a href="#pilot" onClick={cta} className="btn-glass px-6 py-3 text-lg">
                Request a pilot
              </a>
            </div>
            <p className="mt-5 text-sm text-white/70">The demo takes about two minutes. No sign-up.</p>
          </div>
          <figure className="m-0">
            <TeamForest stage={3} className="shadow-2xl ring-1 ring-white/15" />
            <figcaption className="mt-3 text-sm text-white/70">The shared forest halfway to the team target. Picture from the demo, with sample data.</figcaption>
          </figure>
        </div>
      </header>

      <Section id="challenge" eyebrow="The challenge" title="Real actions, one shared forest.">
        <ol className="m-0 grid list-none gap-5 p-0 md:grid-cols-3">
          {[
            { img: '/landing/map.webp', title: 'Everyone picks quests', text: 'Food, waste, energy and mobility. Small things a person can do today, at the office or at home.' },
            { img: '/landing/sapling.webp', title: 'Each action grows the forest', text: 'The valley starts as a quiet clearing. Saplings, the creek, wildlife and a cottage appear as the team gets closer to its target.' },
            { img: '/landing/gold.webp', title: 'The team sees its progress', text: 'One number everyone shares: actions done, the next milestone and the days left. No leaderboard of colleagues.' },
          ].map((s, i) => (
            <li key={s.title} className="card relative overflow-hidden p-6 lg:p-8">
              <span className="font-display text-7xl font-extrabold leading-none text-forest/15" aria-hidden="true">
                {i + 1}
              </span>
              <img src={s.img} alt="" loading="lazy" className="absolute right-4 top-4 h-24 w-24 object-contain" />
              <h3 className="m-0 mt-4 text-2xl">{s.title}</h3>
              <p className="mt-2 text-charcoal/75">{s.text}</p>
            </li>
          ))}
        </ol>
        <p className="mt-6 max-w-2xl text-charcoal/75">Each employee also keeps a personal game with a hero, levels and badges. That part of ecohax is free and stays theirs after the challenge.</p>
      </Section>

      <Section dark id="organizer" eyebrow="For the organizer" title="What you receive." intro="You see how the team is doing as a whole, during the challenge and in a report at the end.">
        <div className="grid gap-5 lg:grid-cols-2">
          <ul className="m-0 grid list-none gap-3 p-0">
            {[
              ['Participation', 'How many of the invited people joined, took part, and came back on another day.'],
              ['Actions by path', 'Where the team was most active: food, waste, energy or mobility.'],
              ['Milestones', 'When the forest reached each stage, and the trend day by day.'],
              ['Departments', 'Compared by the share of people who took part. Small groups are merged.'],
              ['Recommendations', 'What to keep and what to change if you run it again.'],
            ].map(([title, text]) => (
              <li key={title} className="rounded-2xl border border-white/10 bg-white/[0.05] p-4">
                <h3 className="m-0 text-lg text-lime">{title}</h3>
                <p className="mt-1 text-white/75">{text}</p>
              </li>
            ))}
          </ul>
          <div className="rounded-3xl border border-white/10 bg-white/[0.05] p-6">
            <p className="eyebrow text-white/60">Sample report · fictional company</p>
            <dl className="mt-4 grid grid-cols-2 gap-4">
              {[
                ['40', 'invited'],
                ['35', 'joined'],
                ['30', 'took part'],
                ['27', 'came back'],
              ].map(([value, label]) => (
                <div key={label} className="rounded-2xl bg-ink/60 p-4">
                  <dd className="m-0 font-display text-4xl font-extrabold text-lime">{value}</dd>
                  <dt className="text-sm text-white/70">{label}</dt>
                </div>
              ))}
            </dl>
            <p className="mt-4 text-sm text-white/70">These are the numbers of the made-up company in the demo, not of a customer.</p>
            <Link to="/business/demo" className="btn-glass mt-5">
              See the report in the demo
            </Link>
          </div>
        </div>
      </Section>

      <Section id="pricing" eyebrow="Pricing" title="One founding pilot.">
        <div className="card grid gap-8 p-6 sm:p-8 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)] lg:p-10">
          <div>
            <p className="chip border-gold/60 bg-gold/15">Pilot offer</p>
            <p className="m-0 mt-4 font-display text-6xl font-extrabold tracking-tight text-forest">{offerPrice(offer)}</p>
            <p className="mt-2 font-sub text-lg font-bold">
              {offer.days} days · up to {offer.seats} employees
            </p>
            <p className="mt-3 text-charcoal/75">One price for the whole challenge. A larger team? Put the size in the request and we will reply with a price.</p>
            <a href="#pilot" onClick={cta} className="btn-primary mt-6 px-7 py-3 text-lg">
              Request a pilot
            </a>
            <p className="mt-3 text-sm text-charcoal/65">No online payment. We reply by email.</p>
          </div>
          <ul className="m-0 grid list-none content-start gap-4 p-0">
            {INCLUDED.map(([title, text]) => (
              <li key={title} className="flex gap-3">
                <span className="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-leaf/25 font-bold text-forest" aria-hidden="true">
                  ✓
                </span>
                <p className="m-0">
                  <b className="font-sub">{title}.</b> <span className="text-charcoal/75">{text}</span>
                </p>
              </li>
            ))}
          </ul>
        </div>
      </Section>

      <Section dark id="privacy" eyebrow="Privacy" title="Totals for the employer. Nothing about one person.">
        <ul className="m-0 grid list-none gap-4 p-0 md:grid-cols-2">
          {[
            ['Joining is a choice', 'Nobody is signed up for them. Before joining, each person sees exactly what the employer will see.'],
            ['No individual results', 'The organizer sees totals and shares. There are no names, no rankings of colleagues and no personal activity lists.'],
            ['Small groups are merged', 'A department with fewer than five people is never shown on its own.'],
            ['Self-reported, and labeled so', 'Actions are logged by the people who did them. The report says that, and makes no claim about measured emissions.'],
          ].map(([title, text]) => (
            <li key={title} className="rounded-2xl border border-white/10 bg-white/[0.05] p-5">
              <h3 className="m-0 text-xl">{title}</h3>
              <p className="mt-2 text-white/75">{text}</p>
            </li>
          ))}
        </ul>
      </Section>

      <Section id="faq" eyebrow="Questions" title="Before you ask.">
        <div className="grid gap-3 lg:grid-cols-2">
          {FAQS.map(([q, a]) => (
            <details key={q} className="card group p-5">
              <summary className="cursor-pointer list-none font-sub text-lg font-bold marker:hidden">
                <span className="mr-2 inline-block text-forest transition group-open:rotate-90 motion-reduce:transition-none" aria-hidden="true">
                  ›
                </span>
                {q}
              </summary>
              <p className="mt-3 text-charcoal/75">{a}</p>
            </details>
          ))}
        </div>
      </Section>

      <section id="pilot" className="scroll-mt-4 bg-ink text-white">
        <div className="mx-auto grid max-w-7xl gap-10 px-5 py-16 lg:grid-cols-2 lg:gap-16 lg:px-10 lg:py-24">
          <div>
            <p className="eyebrow text-lime">Request a pilot</p>
            <h2 className="m-0 mt-3 font-display text-4xl font-extrabold leading-[1.05] tracking-tight lg:text-5xl">Tell us about your team.</h2>
            <p className="mt-4 max-w-lg text-lg text-white/75">We read every request ourselves and reply by email to agree the dates and the scope. Sending this form does not commit you to anything.</p>
            <img src="/landing/guest/map.webp" alt="" loading="lazy" className="mt-8 hidden w-44 lg:block" />
          </div>
          <PilotForm offer={offer} />
        </div>
      </section>

      <footer className="bg-ink text-white">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-3 border-t border-white/10 px-5 py-8 text-sm text-white/60 lg:px-10">
          <Logo tone="dark" size="sm" />
          <Link to={user ? '/' : '/welcome'} className="underline hover:text-white">
            {user ? 'Back to the game' : 'ecohax for players'}
          </Link>
          <span className="flex-1" />
          <span>© {YEAR} ecohax</span>
        </div>
      </footer>
    </div>
  )
}

type Fields = { name: string; email: string; company: string; teamSize: string; preferredStart: string }
const EMPTY: Fields = { name: '', email: '', company: '', teamSize: '', preferredStart: '' }

/** What can be said without asking the server. The server checks everything again. */
function check(f: Fields): Partial<Record<keyof Fields, string>> {
  const errors: Partial<Record<keyof Fields, string>> = {}
  if (!f.name.trim()) errors.name = 'Tell us your name'
  if (!f.email.trim()) errors.email = 'Add your work email'
  else if (!/^\S+@\S+\.\S+$/.test(f.email.trim())) errors.email = 'That does not look like an email address'
  if (!f.company.trim()) errors.company = 'Add your company'
  if (!/^\d+$/.test(f.teamSize.trim())) errors.teamSize = 'How many people would take part?'
  return errors
}

/** The pilot request form. It says "saved" only after the server has stored the request. */
export function PilotForm({ offer }: { offer: PilotOffer }) {
  const [fields, setFields] = useState<Fields>(EMPTY)
  const [errors, setErrors] = useState<Partial<Record<keyof Fields, string>>>({})
  const [state, setState] = useState<'idle' | 'sending' | 'saved'>('idle')
  const [failure, setFailure] = useState<string | null>(null)
  // One key per filled-in form: a second click or a retry after a lost answer is the same request.
  const key = useRef(requestKey())
  const sending = useRef(false)
  const [today] = useState(() => new Date().toISOString().slice(0, 10))
  const done = useRef<HTMLDivElement>(null)

  useEffect(() => {
    if (state === 'saved') done.current?.focus()
  }, [state])

  async function submit(e: FormEvent) {
    e.preventDefault()
    if (sending.current) return
    const found = check(fields)
    setErrors(found)
    setFailure(null)
    const first = (Object.keys(EMPTY) as (keyof Fields)[]).find((k) => found[k])
    if (first) {
      document.getElementById(`pilot-${first}`)?.focus()
      return
    }
    sending.current = true
    setState('sending')
    try {
      await post('/business/pilot-requests', {
        name: fields.name,
        email: fields.email,
        company: fields.company,
        teamSize: Number(fields.teamSize),
        preferredStart: fields.preferredStart || null,
        requestKey: key.current,
      })
      setState('saved')
    } catch (err) {
      setState('idle')
      if (err instanceof ApiError && err.fields && Object.keys(err.fields).some((k) => k in EMPTY)) setErrors(err.fields)
      else setFailure(err instanceof ApiError && err.status < 500 ? err.message : 'Your request was not saved. Check your connection and try again.')
    } finally {
      sending.current = false
    }
  }

  if (state === 'saved') {
    return (
      <div ref={done} tabIndex={-1} role="status" className="rounded-3xl border border-lime/40 bg-white/[0.06] p-8 outline-none">
        <img src="/landing/guest/trophy.webp" alt="" className="w-28" />
        <h3 className="m-0 mt-4 text-2xl text-lime">Request saved.</h3>
        <p className="mt-2 text-white/80">Thank you. We will reply by email to the address you gave. Nothing has been charged and nothing is booked yet.</p>
        <Link to="/business/demo" className="btn-glass mt-5">
          Open the team demo
        </Link>
      </div>
    )
  }

  const field = (name: keyof Fields, label: string, props: React.InputHTMLAttributes<HTMLInputElement>, hint?: string) => (
    <div>
      <label htmlFor={`pilot-${name}`} className="mb-1 block font-sub text-sm font-bold text-white/85">
        {label}
      </label>
      <input
        id={`pilot-${name}`}
        name={name}
        className="input text-charcoal"
        value={fields[name]}
        onChange={(e) => setFields({ ...fields, [name]: e.target.value })}
        aria-invalid={errors[name] ? true : undefined}
        aria-describedby={errors[name] ? `pilot-${name}-error` : hint ? `pilot-${name}-hint` : undefined}
        {...props}
      />
      {errors[name] ? (
        <p id={`pilot-${name}-error`} className="mt-1 text-sm font-semibold text-[#ffb4a8]">
          {errors[name]}
        </p>
      ) : (
        hint && (
          <p id={`pilot-${name}-hint`} className="mt-1 text-sm text-white/60">
            {hint}
          </p>
        )
      )}
    </div>
  )

  return (
    <form onSubmit={submit} noValidate className="flex flex-col gap-4 rounded-3xl border border-white/10 bg-white/[0.06] p-6 sm:p-8" aria-label="Request a pilot">
      {field('name', 'Your name', { autoComplete: 'name', maxLength: 100 })}
      {field('email', 'Work email', { type: 'email', autoComplete: 'email', inputMode: 'email', maxLength: 254 })}
      {field('company', 'Company', { autoComplete: 'organization', maxLength: 120 })}
      <div className="grid gap-4 sm:grid-cols-2">
        {field('teamSize', 'Team size', { inputMode: 'numeric', maxLength: 5 }, `The pilot price covers up to ${offer.seats} people`)}
        {field('preferredStart', 'Preferred start (optional)', { type: 'date', min: today })}
      </div>
      {failure && (
        <p role="alert" className="rounded-xl border border-[#ffb4a8]/50 bg-danger/20 p-3 text-sm">
          {failure}
        </p>
      )}
      <button type="submit" className="btn-lime mt-1 px-7 py-3 text-lg" disabled={state === 'sending'}>
        {state === 'sending' ? 'Sending…' : failure ? 'Try again' : 'Send request'}
      </button>
      <p className="text-sm text-white/60">We use these details only to answer your request. No payment is taken here.</p>
    </form>
  )
}
