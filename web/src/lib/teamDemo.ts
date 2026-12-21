/**
 * The team demo at /business/demo: one fictional company, built from a fixed list of events.
 * The forest, the organizer view and the report are all computed from that list by `summarize`,
 * so they cannot disagree. Nothing here talks to the server.
 */

export type Category = 'food' | 'waste' | 'energy' | 'mobility'
export type DemoEvent = { id: string; person: number; day: number; category: Category }

export const COMPANY = { name: 'Mossgate Works', days: 30, target: 240, today: 12 }
export const CATEGORIES: { key: Category; label: string; icon: string }[] = [
  { key: 'food', label: 'Food', icon: 'food' },
  { key: 'waste', label: 'Waste', icon: 'waste' },
  { key: 'energy', label: 'Energy', icon: 'energy' },
  { key: 'mobility', label: 'Mobility', icon: 'transport' },
]
/** Six states of the shared forest, by share of the target. */
export const STAGES = [
  { at: 0, key: 'clearing', name: 'A quiet clearing', text: 'The valley is waiting for its first actions.' },
  { at: 10, key: 'saplings', name: 'Saplings planted', text: 'The first saplings stand in the meadow.' },
  { at: 25, key: 'creek', name: 'The creek runs', text: 'The mist lifts and water runs through the valley again.' },
  { at: 50, key: 'wildlife', name: 'Wildlife returns', text: 'An otter, a hedgehog and a rabbit have moved in.' },
  { at: 75, key: 'cottage', name: 'The cottage appears', text: 'The ranger cottage comes out of the mist.' },
  { at: 100, key: 'forest', name: 'A thriving forest', text: 'The saplings are fruit trees and the whole valley is alive.' },
] as const
/** Groups with fewer people than this are never shown on their own. */
export const MIN_GROUP = 5
/** The visitor plays this invitee in the employee view. */
export const YOU = 1

type Person = { id: number; dept: string; join: number | null }

// Department, day joined (0 = never), actions up to today, actions after today.
const ROSTER: [string, number, number, number][] = [
  ['Operations', 1, 7, 7], // the visitor
  ['Operations', 1, 9, 10], ['Operations', 2, 7, 7], ['Operations', 3, 5, 5], ['Operations', 4, 4, 4], ['Operations', 5, 3, 2],
  ['Operations', 6, 1, 2], ['Operations', 9, 1, 2], ['Operations', 2, 0, 4], ['Operations', 10, 0, 0], ['Operations', 0, 0, 0], ['Operations', 0, 0, 0],
  ['Engineering', 1, 9, 10], ['Engineering', 2, 9, 10], ['Engineering', 1, 7, 7], ['Engineering', 3, 7, 7], ['Engineering', 2, 5, 5],
  ['Engineering', 4, 5, 5], ['Engineering', 5, 3, 2], ['Engineering', 6, 1, 3], ['Engineering', 8, 1, 0], ['Engineering', 3, 0, 5],
  ['Engineering', 7, 0, 0], ['Engineering', 9, 0, 0], ['Engineering', 15, 0, 3], ['Engineering', 0, 0, 0],
  ['Sales', 1, 9, 10], ['Sales', 2, 7, 7], ['Sales', 4, 5, 5], ['Sales', 6, 3, 2], ['Sales', 7, 1, 1],
  ['Sales', 5, 0, 3], ['Sales', 8, 0, 0], ['Sales', 13, 0, 2], ['Sales', 18, 0, 0], ['Sales', 0, 0, 0],
  ['Finance', 2, 9, 10], ['Finance', 3, 1, 0], ['Finance', 6, 0, 1], ['Finance', 0, 0, 0],
]
// Four in ten actions are food, three waste, two energy, one mobility.
const MIX: Category[] = ['food', 'waste', 'food', 'energy', 'waste', 'food', 'mobility', 'waste', 'energy', 'food']

export const PEOPLE: Person[] = ROSTER.map(([dept, join], i) => ({ id: i + 1, dept, join: join || null }))

/** `count` different days between `from` and `to`, spread evenly. */
function spread(from: number, to: number, count: number, person: number): number[] {
  const span = to - from + 1
  const phase = ((person * 7) % 10) / 10
  return Array.from({ length: count }, (_, n) => from + Math.floor(((n + phase) * span) / count))
}

/** Every action of the 30 days, in the order it happened. */
export const FIXTURE: DemoEvent[] = ROSTER.flatMap(([, join, before, after], i) => {
  const person = i + 1
  // The visitor has nothing logged today yet, so their demo quest is today's first.
  const early = spread(join, person === YOU ? COMPANY.today - 1 : COMPANY.today, before, person)
  const late = spread(Math.max(join, COMPANY.today + 1), COMPANY.days, after, person)
  return [...early, ...late].map((day, n) => ({ id: `p${person}-${n}`, person, day, category: MIX[(person * 3 + n * 7) % MIX.length] }))
}).sort((a, b) => a.day - b.day)

export type GroupRow = { label: string; invited: number; active: number; merged: boolean }
export type Summary = {
  day: number
  daysLeft: number
  invited: number
  joined: number
  active: number
  repeat: number
  total: number
  target: number
  /** Share of the target, not capped, one decimal. */
  percent: number
  stage: number
  next: { name: string; at: number; remaining: number } | null
  byCategory: { key: Category; label: string; icon: string; count: number }[]
  departments: GroupRow[]
  daily: number[]
  milestones: { name: string; at: number; day: number | null }[]
  yours: number
}

/** A share as a whole percentage, or null when there is nothing to divide by. */
export function rate(part: number, whole: number): number | null {
  return whole > 0 ? Math.round((part / whole) * 100) : null
}

export const showRate = (value: number | null) => (value === null ? 'No data' : `${value}%`)

/** Actions needed to reach a share of the target. */
const needed = (at: number, target: number) => Math.ceil((at * target) / 100)

/**
 * Small groups are folded together, and if that is still too few people, into the smallest other group.
 * A hidden row next to a company total would give the group away by subtraction.
 */
function groups(people: Person[], active: Set<number>): GroupRow[] {
  const rows = new Map<string, GroupRow>()
  for (const p of people) {
    const row = rows.get(p.dept) ?? { label: p.dept, invited: 0, active: 0, merged: false }
    row.invited++
    if (active.has(p.id)) row.active++
    rows.set(p.dept, row)
  }
  const merge = (a: GroupRow, b: GroupRow): GroupRow => ({ label: `${a.label} + ${b.label}`, invited: a.invited + b.invited, active: a.active + b.active, merged: true })
  const shown = [...rows.values()].filter((r) => r.invited >= MIN_GROUP).sort((a, b) => b.invited - a.invited)
  const small = [...rows.values()].filter((r) => r.invited < MIN_GROUP)
  if (!small.length) return shown
  let bucket = small.reduce(merge)
  if (bucket.invited < MIN_GROUP && shown.length) bucket = merge(shown.pop()!, bucket)
  return bucket.invited >= MIN_GROUP ? [...shown, bucket] : shown
}

/** Everything the forest, the dashboard and the report show, as of the end of `day`. An event id counts once. */
export function summarize(events: DemoEvent[], day: number, people: Person[] = PEOPLE, target: number = COMPANY.target): Summary {
  const seen = new Map<string, DemoEvent>()
  for (const e of events) if (e.day <= day && !seen.has(e.id)) seen.set(e.id, e)
  const counted = [...seen.values()].sort((a, b) => a.day - b.day)

  const daysOf = new Map<number, Set<number>>()
  for (const e of counted) daysOf.set(e.person, (daysOf.get(e.person) ?? new Set()).add(e.day))
  const active = new Set(daysOf.keys())
  const total = counted.length
  const reached = (at: number) => total >= needed(at, target)
  const stage = STAGES.reduce((last, s, i) => (reached(s.at) ? i : last), 0)
  const next = STAGES[stage + 1]
  const daily = Array.from({ length: day }, (_, i) => counted.filter((e) => e.day === i + 1).length)

  return {
    day,
    daysLeft: COMPANY.days - day,
    invited: people.length,
    joined: people.filter((p) => p.join !== null && p.join <= day).length,
    active: active.size,
    repeat: [...daysOf.values()].filter((days) => days.size >= 2).length,
    total,
    target,
    percent: target > 0 ? Math.round((total / target) * 1000) / 10 : 0,
    stage,
    next: next ? { name: next.name, at: next.at, remaining: needed(next.at, target) - total } : null,
    byCategory: CATEGORIES.map((c) => ({ ...c, count: counted.filter((e) => e.category === c.key).length })),
    departments: groups(people, active),
    daily,
    milestones: STAGES.slice(1).map((s) => ({ name: s.name, at: s.at, day: reached(s.at) ? counted[needed(s.at, target) - 1].day : null })),
    yours: counted.filter((e) => e.person === YOU).length,
  }
}

/** Suggestions for the report, each one read off the numbers. */
export function recommendations(s: Summary): string[] {
  const out: string[] = []
  const quietest = [...s.byCategory].sort((a, b) => a.count - b.count)[0]
  if (s.total > 0) out.push(`${quietest.label} had the fewest actions (${quietest.count}). Next time, add a ${quietest.label.toLowerCase()} quest that also works for people at home.`)
  if (s.invited > s.joined) out.push(`${s.invited - s.joined} of ${s.invited} invited people did not join. Consider a short reminder from team leads in the first week.`)
  if (s.joined > s.active) out.push(`${s.joined - s.active} people joined without logging an action. A first quest that takes two minutes lowers the bar.`)
  const repeat = rate(s.repeat, s.active)
  if (repeat !== null && repeat >= 75) out.push(`${repeat}% of active people came back on another day. A follow-up challenge can build on that habit.`)
  return out
}
