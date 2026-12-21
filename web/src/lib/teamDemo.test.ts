import { describe, expect, it } from 'vitest'
import { COMPANY, FIXTURE, PEOPLE, STAGES, YOU, rate, recommendations, showRate, summarize, type DemoEvent } from './teamDemo'

const today = () => summarize(FIXTURE, COMPANY.today)
const quest = (id = 'you-12-food'): DemoEvent => ({ id, person: YOU, day: COMPANY.today, category: 'food' })

describe('team demo fixture', () => {
  it('is one company of 40 invitees in four departments over 30 days', () => {
    expect(PEOPLE).toHaveLength(40)
    expect([...new Set(PEOPLE.map((p) => p.dept))].sort()).toEqual(['Engineering', 'Finance', 'Operations', 'Sales'])
    expect(Math.max(...FIXTURE.map((e) => e.day))).toBeLessThanOrEqual(COMPANY.days)
    expect(Math.min(...FIXTURE.map((e) => e.day))).toBeGreaterThanOrEqual(1)
    // Nobody acts before joining, and nobody who never joined acts at all.
    for (const e of FIXTURE) expect(PEOPLE[e.person - 1].join, e.id).toBeLessThanOrEqual(e.day)
    expect(new Set(FIXTURE.map((e) => e.id)).size).toBe(FIXTURE.length)
  })

  it('matches the metric definitions on the day the demo opens', () => {
    const s = today()
    expect([s.invited, s.joined, s.active, s.repeat, s.total, s.target]).toEqual([40, 32, 24, 18, 119, 240])
    expect(showRate(rate(s.joined, s.invited))).toBe('80%')
    expect(showRate(rate(s.active, s.invited))).toBe('60%')
    expect(showRate(rate(s.repeat, s.active))).toBe('75%')
    expect(s.percent).toBe(49.6)
    expect(STAGES[s.stage].key).toBe('creek')
    expect(s.next).toEqual({ name: 'Wildlife returns', at: 50, remaining: 1 })
    expect(s.daysLeft).toBe(18)
    expect(s.byCategory.reduce((sum, c) => sum + c.count, 0)).toBe(s.total)
    expect(s.daily.reduce((sum, n) => sum + n, 0)).toBe(s.total)
  })

  it('counts one new action once, however often it arrives', () => {
    const once = summarize([...FIXTURE, quest()], COMPANY.today)
    const twice = summarize([...FIXTURE, quest(), quest()], COMPANY.today)
    for (const s of [once, twice]) {
      expect(s.total).toBe(120)
      expect(s.percent).toBe(50)
      expect(STAGES[s.stage].key).toBe('wildlife')
      expect(s.milestones.filter((m) => m.day === COMPANY.today).map((m) => m.name)).toEqual(['Wildlife returns'])
    }
    // The visitor was already active on other days, so the participation numbers stay put.
    expect([once.active, once.repeat, once.yours]).toEqual([24, 18, 8])
  })

  it('ends as a thriving forest with the real total kept above the target', () => {
    const s = summarize(FIXTURE, COMPANY.days)
    expect([s.invited, s.joined, s.active, s.repeat, s.total]).toEqual([40, 35, 30, 27, 260])
    expect(s.percent).toBe(108.3)
    expect(STAGES[s.stage].key).toBe('forest')
    expect(s.next).toBeNull()
    expect(s.daysLeft).toBe(0)
    expect(s.milestones.every((m) => m.day !== null)).toBe(true)
    expect(s.milestones.map((m) => m.day)).toEqual([...s.milestones.map((m) => m.day)].sort((a, b) => a! - b!))
    expect(summarize([...FIXTURE, quest()], COMPANY.days).total).toBe(261)
  })

  it('never shows a group of fewer than five people on its own', () => {
    const s = summarize(FIXTURE, COMPANY.days)
    expect(s.departments.map((d) => [d.label, d.invited, d.active])).toEqual([
      ['Engineering', 14, 11],
      ['Operations', 12, 9],
      ['Sales + Finance', 14, 10],
    ])
    expect(s.departments.every((d) => d.invited >= 5)).toBe(true)
    expect(s.departments.reduce((sum, d) => sum + d.active, 0)).toBe(s.active)
  })

  it('says "No data" for an empty denominator and survives an empty campaign', () => {
    const s = summarize([], 1)
    expect([s.active, s.repeat, s.total, s.percent, s.stage]).toEqual([0, 0, 0, 0, 0])
    expect(showRate(rate(s.repeat, s.active))).toBe('No data')
    expect(showRate(rate(0, 0))).toBe('No data')
    expect(s.milestones.every((m) => m.day === null)).toBe(true)
    // Five people joined on the first day; none of them has logged anything in this empty list.
    expect(recommendations(s)).toEqual([
      '35 of 40 invited people did not join. Consider a short reminder from team leads in the first week.',
      '5 people joined without logging an action. A first quest that takes two minutes lowers the bar.',
    ])
  })

  it('reads the recommendations off the numbers', () => {
    const lines = recommendations(summarize(FIXTURE, COMPANY.days))
    expect(lines[0]).toMatch(/^Mobility had the fewest actions \(\d+\)/)
    expect(lines).toContain('5 of 40 invited people did not join. Consider a short reminder from team leads in the first week.')
    expect(lines).toContain('5 people joined without logging an action. A first quest that takes two minutes lowers the bar.')
    expect(lines).toContain('90% of active people came back on another day. A follow-up challenge can build on that habit.')
  })
})
