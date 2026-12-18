import { describe, expect, it } from 'vitest'
import { GROVE_ART, groveQuests, groveSound, groveState, groveText, milestoneText } from './grove'

describe('grove state', () => {
  it('grows the fox and the plant at 2 and 5 habits', () => {
    const scene = [0, 1, 2, 3, 4, 5, 6, 7].map((n) => `${groveState(n).fox}+${groveState(n).plant}`)
    expect(scene).toEqual([
      'scout+seed', 'scout+seed', 'map+sapling', 'map+sapling', 'map+sapling', 'joy+fruit', 'joy+fruit', 'joy+fruit',
    ])
  })
  it('lights the medals at 1, 3 and 6 habits', () => {
    const earned = [0, 1, 2, 3, 4, 5, 6, 7].map((n) => groveState(n).medals.filter((m) => m.earned).map((m) => m.art).join())
    expect(earned).toEqual(['', 'bronze', 'bronze', 'bronze,silver', 'bronze,silver', 'bronze,silver', 'bronze,silver,gold', 'bronze,silver,gold'])
  })
  it('names the next milestone and stops at six', () => {
    expect([0, 1, 2, 3, 4, 5, 6, 7].map((n) => groveState(n).next)).toEqual([1, 2, 3, 5, 5, 6, null, null])
    expect([-3, 2.9, 7, Number.NaN].map((n) => groveState(n).count)).toEqual([0, 2, 6, 0])
  })
  it('announces the next milestone in English and in Serbian', () => {
    expect(milestoneText(groveState(0), 'en')).toBe('Your first habit earns the acorn medal.')
    expect(milestoneText(groveState(3), 'en')).toBe('Two more habits and the tree bears fruit.')
    expect(milestoneText(groveState(4), 'en')).toBe('One more habit and the tree bears fruit.')
    expect(milestoneText(groveState(6), 'en')).toBe('All six complete. Which one will you repeat tomorrow?')
    expect(milestoneText(groveState(1), 'sr')).toBe('Još jedna navika i nići će mladica.')
    expect(milestoneText(groveState(3), 'sr')).toBe('Još dve navike i drvo će roditi.')
    expect(milestoneText(groveState(6), 'sr')).toBe('Svih šest je gotovo. Šta ćeš sutra ponoviti?')
  })
})

describe('grove sound', () => {
  it('plays nothing unless the count rises', () => {
    expect(groveSound(2, 2)).toBeNull()
    expect(groveSound(3, 2)).toBeNull()
  })
  it('prefers a medal to growth and growth to a plain completion', () => {
    expect([1, 2, 3, 4, 5, 6].map((n) => groveSound(n - 1, n))).toEqual(['badge', 'grow', 'badge', 'complete', 'grow', 'badge'])
    expect(groveSound(1, 3)).toBe('badge')
    expect(groveSound(3, 5)).toBe('grow')
  })
})

describe('grove quests', () => {
  it('has six habits with art and both languages', () => {
    const en = groveQuests('en')
    const sr = groveQuests('sr')
    expect(en.map((q) => q.key)).toEqual(['grove-water', 'grove-bike', 'grove-food', 'grove-bag', 'grove-light', 'grove-plant'])
    for (const q of en) expect(GROVE_ART[q.icon]).toBeDefined()
    expect(en[0].title).toBe('Refill station')
    expect(sr[2].title).toBe('Šta ima u frižideru?')
    expect(Object.keys(groveText('sr').labels)).toEqual(en.map((q) => q.icon))
  })
})
