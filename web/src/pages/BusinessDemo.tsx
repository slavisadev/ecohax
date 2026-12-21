import { useEffect, useRef, useState } from 'react'
import { Link, Navigate } from 'react-router'
import { CategoryIcon } from '../components/Challenge'
import { Logo } from '../components/Logo'
import { TeamForest } from '../components/TeamForest'
import { ProgressBar, Spinner } from '../components/ui'
import { track, useBusinessConfig } from '../lib/business'
import { COMPANY, FIXTURE, MIN_GROUP, STAGES, YOU, rate, recommendations, showRate, summarize, type Category, type DemoEvent, type Summary } from '../lib/teamDemo'

type View = 'employee' | 'organizer' | 'report'
const VIEWS: { key: View; label: string }[] = [
  { key: 'employee', label: 'Employee' },
  { key: 'organizer', label: 'Organizer' },
  { key: 'report', label: 'Report' },
]
const QUESTS: { category: Category; icon: string; title: string; remote: string }[] = [
  { category: 'food', icon: 'food', title: 'Eat a plant-based lunch', remote: 'Works in the canteen and at home.' },
  { category: 'waste', icon: 'waste', title: 'Bring your own cup or bottle', remote: 'At home: skip one single-use package.' },
  { category: 'energy', icon: 'energy', title: 'Switch off screens and lights when you leave', remote: 'At home: the same, at the end of your work day.' },
  { category: 'mobility', icon: 'transport', title: 'Make one trip on foot, by bike or by public transport', remote: 'Working from home: run one errand without the car.' },
]
const count = (n: number, one: string, many = `${one}s`) => `${n} ${n === 1 ? one : many}`

/** The team demo: a made-up company in the browser. Nothing a visitor does here is sent to the game. */
export default function BusinessDemo() {
  const config = useBusinessConfig()
  const enabled = config.data?.enabled
  const [day, setDay] = useState(COMPANY.today)
  const [mine, setMine] = useState<DemoEvent[]>([])
  const [view, setView] = useState<View>('employee')
  const [notice, setNotice] = useState('')
  const [seenReport, setSeenReport] = useState(false)
  // Each funnel step is reported once per visit, also after a reset.
  const told = useRef({ forest: false, report: false })

  useEffect(() => {
    if (enabled) track('demo_start')
  }, [enabled])

  if (config.isPending) return <Spinner />
  if (!enabled) return <Navigate to="/welcome" replace />

  const s = summarize([...FIXTURE, ...mine], day)
  const final = day === COMPANY.days
  const done = (category: Category) => mine.some((e) => e.category === category && e.day === day)

  function forestChanged(before: Summary, after: Summary, lead: string) {
    if (after.stage === before.stage) return
    setNotice(`${lead} ${STAGES[after.stage].name}. ${STAGES[after.stage].text}`)
    if (!told.current.forest) {
      told.current.forest = true
      track('demo_forest_change')
    }
  }
  function complete(category: Category) {
    const events = [...mine, { id: `you-${day}-${category}`, person: YOU, day, category }]
    setMine(events)
    const after = summarize([...FIXTURE, ...events], day)
    if (after.stage === s.stage) setNotice(`Counted. The team is at ${count(after.total, 'action')}.`)
    forestChanged(s, after, 'Milestone reached:')
  }
  function finish() {
    setDay(COMPANY.days)
    forestChanged(s, summarize([...FIXTURE, ...mine], COMPANY.days), `Day ${COMPANY.days}:`)
  }
  function show(next: View) {
    setView(next)
    if (next === 'report') {
      setSeenReport(true)
      if (!told.current.report) {
        told.current.report = true
        track('demo_report_preview')
      }
    }
  }
  function reset() {
    setDay(COMPANY.today)
    setMine([])
    setView('employee')
    setSeenReport(false)
    setNotice('The demo is back at the start.')
  }

  const guide = seenReport
    ? 'That is the whole challenge: actions, a forest and a report.'
    : final
      ? 'Next: open the report to see what the organizer receives at the end.'
      : mine.length
        ? 'Next: look at the organizer view, or jump to the final day.'
        : 'Start here: mark one quest as done. The team is one action from the next milestone.'

  return (
    <div className="min-h-svh bg-parchment text-charcoal">
      <header className="bg-ink text-white">
        <nav className="mx-auto flex max-w-6xl items-center gap-2 px-4 py-3 lg:px-8" aria-label="Site">
          <Link to="/business" aria-label="ecohax for business">
            <Logo tone="dark" size="sm" />
          </Link>
          <span className="hidden rounded-full border border-white/25 px-2.5 py-0.5 font-sub text-xs font-bold uppercase tracking-wider whitespace-nowrap text-white/85 sm:block">Team demo</span>
          <span className="flex-1" />
          <Link to="/business#pilot" onClick={() => track('pilot_cta')} className="btn-lime min-h-10 px-4 py-1.5 whitespace-nowrap">
            Request a pilot
          </Link>
        </nav>
      </header>

      <main className="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-5 lg:px-8 lg:py-8">
        <div className="flex flex-wrap items-end gap-x-6 gap-y-2">
          <div>
            <p className="m-0 w-fit rounded-full border border-gold/60 bg-gold/15 px-3 py-1 font-sub text-xs font-bold uppercase tracking-wider">Sample company · fictional data</p>
            <h1 className="m-0 mt-2 text-3xl lg:text-4xl">{COMPANY.name}: Restore the Forest</h1>
            <p className="mt-1 text-charcoal/75">
              {s.invited} people invited, four departments, {COMPANY.days} days.{' '}
              <b>
                {final ? `Day ${COMPANY.days}, the final day.` : `Day ${day} of ${COMPANY.days}.`}
              </b>
            </p>
          </div>
          <span className="flex-1" />
          <div className="flex flex-wrap gap-2">
            {!final && (
              <button className="btn-ghost min-h-10 py-1.5" onClick={finish}>
                Jump to the final day
              </button>
            )}
            <button className="btn-ghost min-h-10 py-1.5" onClick={reset}>
              Reset demo
            </button>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-3 rounded-2xl bg-ink p-2 pl-4 text-white">
          <p className="m-0 min-w-0 flex-1 basis-64 text-sm text-white/85">{guide}</p>
          <div className="flex gap-1 rounded-full bg-white/10 p-1" role="group" aria-label="View">
            {VIEWS.map((v) => (
              <button
                key={v.key}
                aria-pressed={view === v.key}
                onClick={() => show(v.key)}
                className={`min-h-10 rounded-full px-4 font-sub text-sm font-bold transition ${view === v.key ? 'bg-lime text-ink' : 'text-white/85 hover:bg-white/10'}`}
              >
                {v.label}
              </button>
            ))}
          </div>
        </div>

        <p role="status" aria-live="polite" className={notice ? 'm-0 rounded-2xl border border-leaf/60 bg-leaf/15 px-4 py-3 font-sub font-bold text-forest-dark' : 'sr-only'}>
          {notice}
        </p>

        {view === 'employee' && <EmployeeView s={s} done={done} complete={complete} />}
        {view === 'organizer' && <OrganizerView s={s} />}
        {view === 'report' && <ReportView s={s} final={final} />}

        {seenReport && (
          <section className="header-band flex flex-wrap items-center gap-4 rounded-3xl p-6 text-white">
            <img src="/landing/guest/trophy.webp" alt="" className="w-20" />
            <div className="min-w-0 flex-1 basis-64">
              <h2 className="m-0 text-2xl">Run this with your own team.</h2>
              <p className="mt-1 text-white/80">A founding pilot is 30 days for up to 50 employees. We set it up with you.</p>
            </div>
            <Link to="/business#pilot" onClick={() => track('pilot_cta')} className="btn-lime px-6 py-3">
              Request a pilot
            </Link>
          </section>
        )}
        <p className="text-sm text-charcoal/60">Everything on this page is sample data for a company that does not exist. Nothing you do here is saved, posted or counted in the game.</p>
      </main>
    </div>
  )
}

/** Progress of the team toward its target: the real total, with the bar stopping at 100%. */
function TeamProgress({ s }: { s: Summary }) {
  return (
    <div>
      <p className="m-0 font-sub text-lg font-extrabold">
        {s.total} of {s.target} actions · {s.percent}%
      </p>
      <ProgressBar value={Math.min(100, s.percent)} className="mt-2 h-3" />
      <p className="mt-2 text-sm text-charcoal/75">
        {s.next ? `${count(s.next.remaining, 'action')} to the next milestone: ${s.next.name}.` : 'Target reached. The forest is complete.'}{' '}
        {s.daysLeft ? `${count(s.daysLeft, 'day')} left.` : 'This is the last day.'}
      </p>
    </div>
  )
}

function EmployeeView({ s, done, complete }: { s: Summary; done: (c: Category) => boolean; complete: (c: Category) => void }) {
  return (
    <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
      <section className="card overflow-hidden" aria-labelledby="forest-title">
        <TeamForest stage={s.stage} className="rounded-none" />
        <div className="p-5">
          <h2 id="forest-title" className="m-0 text-xl">
            The team forest: {STAGES[s.stage].name}
          </h2>
          <p className="mb-3 mt-1 text-sm text-charcoal/75">{STAGES[s.stage].text}</p>
          <TeamProgress s={s} />
        </div>
      </section>
      <section className="card p-5" aria-labelledby="quests-title">
        <h2 id="quests-title" className="m-0 text-xl">
          Today's team quests
        </h2>
        <p className="mt-1 text-sm text-charcoal/75">You are playing one employee. Do a quest in real life, then mark it as done.</p>
        <ul className="m-0 mt-3 flex list-none flex-col gap-2 p-0">
          {QUESTS.map((q) => (
            <li key={q.category} className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-3 rounded-xl border border-stone/80 p-3 sm:grid-cols-[auto_minmax(0,1fr)_auto]">
              <CategoryIcon icon={q.icon} size={44} />
              <div>
                <p className="m-0 font-sub font-extrabold leading-tight">{q.title}</p>
                <p className="m-0 mt-0.5 text-xs text-charcoal/65">{q.remote}</p>
              </div>
              {done(q.category) ? (
                <span className="col-span-2 rounded-full bg-leaf/25 px-3 py-2 text-center font-sub text-sm font-bold text-forest-dark sm:col-span-1">Done ✓</span>
              ) : (
                <button className="btn-primary col-span-2 min-h-10 px-4 py-1.5 text-sm sm:col-span-1" onClick={() => complete(q.category)} aria-label={`Mark as done: ${q.title}`}>
                  Mark as done
                </button>
              )}
            </li>
          ))}
        </ul>
        <p className="mt-4 text-sm">
          Your contribution: <b>{count(s.yours, 'action')}</b> of the team's {s.total}.
        </p>
        <p className="mt-2 text-xs text-charcoal/65">In a real challenge the same action also earns XP in your personal game. This demo awards nothing.</p>
      </section>
    </div>
  )
}

function Tile({ value, label, note }: { value: string | number; label: string; note?: string }) {
  return (
    <div className="card p-4">
      <dd className="m-0 font-display text-4xl font-extrabold tracking-tight text-forest">{value}</dd>
      <dt className="font-sub font-bold">{label}</dt>
      {note && <p className="m-0 mt-0.5 text-xs text-charcoal/65">{note}</p>}
    </div>
  )
}

function Participation({ s }: { s: Summary }) {
  return (
    <dl className="m-0 grid grid-cols-2 gap-3 lg:grid-cols-4">
      <Tile value={s.invited} label="Invited" />
      <Tile value={s.joined} label="Joined" note={`${showRate(rate(s.joined, s.invited))} of invited`} />
      <Tile value={s.active} label="Active" note={`${showRate(rate(s.active, s.invited))} of invited`} />
      <Tile value={s.repeat} label="Repeat" note={`${showRate(rate(s.repeat, s.active))} of active`} />
    </dl>
  )
}

/** Horizontal bars with the number written out, so nothing depends on reading the bar. */
function Bars({ rows }: { rows: { label: string; value: number; max: number; text: string }[] }) {
  return (
    <ul className="m-0 flex list-none flex-col gap-2.5 p-0">
      {rows.map((r) => (
        <li key={r.label}>
          <p className="m-0 flex justify-between gap-3 text-sm">
            <span className="font-semibold">{r.label}</span>
            <span className="text-charcoal/75">{r.text}</span>
          </p>
          <div className="mt-1 h-2.5 overflow-hidden rounded-full bg-stone/60" aria-hidden="true">
            <div className="h-full rounded-full bg-leaf" style={{ width: `${r.max > 0 ? (r.value / r.max) * 100 : 0}%` }} />
          </div>
        </li>
      ))}
    </ul>
  )
}

function ByCategory({ s }: { s: Summary }) {
  const max = Math.max(...s.byCategory.map((c) => c.count))
  return <Bars rows={s.byCategory.map((c) => ({ label: c.label, value: c.count, max, text: count(c.count, 'action') }))} />
}

function Departments({ s }: { s: Summary }) {
  return (
    <>
      <Bars rows={s.departments.map((d) => ({ label: d.label, value: d.active, max: d.invited, text: `${showRate(rate(d.active, d.invited))} active · ${d.active} of ${d.invited}` }))} />
      {s.departments.some((d) => d.merged) && <p className="mt-3 text-xs text-charcoal/65">Groups of fewer than {MIN_GROUP} people are merged with another group, so nobody can be singled out.</p>}
    </>
  )
}

function Trend({ s }: { s: Summary }) {
  const max = Math.max(1, ...s.daily)
  const best = s.daily.indexOf(Math.max(...s.daily)) + 1
  return (
    <div>
      <div className="flex h-28 items-end gap-px" role="img" aria-label={`Actions per day over ${count(s.day, 'day')}. The busiest was day ${best} with ${count(s.daily[best - 1], 'action')}.`}>
        {s.daily.map((n, i) => (
          <span key={i} className="flex-1 rounded-t bg-leaf" style={{ height: `${Math.max(3, (n / max) * 100)}%` }} />
        ))}
      </div>
      <p className="m-0 mt-1 flex justify-between text-xs text-charcoal/65">
        <span>Day 1</span>
        <span>Day {s.day}</span>
      </p>
    </div>
  )
}

function OrganizerView({ s }: { s: Summary }) {
  return (
    <div className="flex flex-col gap-4">
      <p className="m-0 text-sm text-charcoal/75">This is what the organizer sees during the challenge: totals for the whole team. No names, no individual results, no ranking of colleagues.</p>
      <Participation s={s} />
      <div className="grid gap-4 lg:grid-cols-2">
        <section className="card p-5" aria-labelledby="org-progress">
          <h2 id="org-progress" className="m-0 mb-3 text-xl">
            Team forest: {STAGES[s.stage].name}
          </h2>
          <TeamProgress s={s} />
        </section>
        <section className="card p-5" aria-labelledby="org-trend">
          <h2 id="org-trend" className="m-0 mb-3 text-xl">
            Actions per day
          </h2>
          <Trend s={s} />
        </section>
        <section className="card p-5" aria-labelledby="org-category">
          <h2 id="org-category" className="m-0 mb-3 text-xl">
            Actions by path
          </h2>
          <ByCategory s={s} />
        </section>
        <section className="card p-5" aria-labelledby="org-dept">
          <h2 id="org-dept" className="m-0 mb-3 text-xl">
            Departments by active share
          </h2>
          <Departments s={s} />
        </section>
      </div>
    </div>
  )
}

function ReportView({ s, final }: { s: Summary; final: boolean }) {
  const h2 = 'm-0 mb-3 mt-7 text-xl'
  return (
    <article className="card mx-auto w-full max-w-3xl p-6 sm:p-10">
      <p className="eyebrow text-forest">{final ? 'Final report' : `Interim report · day ${s.day} of ${COMPANY.days}`}</p>
      <h2 className="m-0 mt-2 text-3xl">{COMPANY.name}: Restore the Forest</h2>
      <p className="mt-1 text-sm text-charcoal/75">
        A {COMPANY.days}-day team challenge. Sample report for a fictional company.
        {!final && ' The challenge is still running; jump to the final day to see the finished report.'}
      </p>

      <h3 className={h2}>Participation</h3>
      <Participation s={s} />

      <h3 className={h2}>Result</h3>
      <p className="m-0">
        The team logged <b>{count(s.total, 'action')}</b> toward a target of {s.target}, which is <b>{s.percent}%</b>. The forest {final ? 'ended' : 'is'} at stage {s.stage + 1} of {STAGES.length}: {STAGES[s.stage].name}.
      </p>

      <h3 className={h2}>Milestones</h3>
      <ul className="m-0 list-none divide-y divide-stone/70 p-0">
        {s.milestones.map((m) => (
          <li key={m.name} className="flex justify-between gap-3 py-2">
            <span>
              {m.name} <span className="text-charcoal/60">({m.at}%)</span>
            </span>
            <span className={m.day ? 'font-semibold' : 'text-charcoal/60'}>{m.day ? `Day ${m.day}` : 'Not reached yet'}</span>
          </li>
        ))}
      </ul>

      <h3 className={h2}>Actions by path</h3>
      <ByCategory s={s} />

      <h3 className={h2}>Departments by active share</h3>
      <Departments s={s} />

      <h3 className={h2}>Actions per day</h3>
      <Trend s={s} />

      <h3 className={h2}>Recommendations</h3>
      <ul className="m-0 flex list-disc flex-col gap-1.5 pl-5">
        {recommendations(s).map((line) => (
          <li key={line}>{line}</li>
        ))}
      </ul>

      <h3 className={h2}>How to read this report</h3>
      <ul className="m-0 flex list-disc flex-col gap-1.5 pl-5 text-sm text-charcoal/75">
        <li>Invited: distinct people who were sent an invitation. Joined: those who accepted it.</li>
        <li>Active: joined and logged at least one action. Repeat: active on at least two different days.</li>
        <li>Actions are self-reported by the people who did them and are not checked one by one.</li>
        <li>The report does not state emissions savings, trees planted or audited ESG results.</li>
        <li>No individual results are shown, and groups of fewer than {MIN_GROUP} people are merged.</li>
      </ul>
    </article>
  )
}
