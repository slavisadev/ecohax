import { describe, expect, it } from 'vitest'
import { assetImage, isoDate, pct, tierFor } from './format'

describe('format helpers', () => {
  it('maps levels to the style guide tiers', () => {
    expect([1, 4, 5, 9, 10, 14, 15, 24, 25, 40].map(tierFor)).toEqual([
      'BEGINNER', 'BEGINNER', 'LEARNER', 'LEARNER', 'PRACTITIONER', 'PRACTITIONER', 'CHANGEMAKER', 'CHANGEMAKER', 'ECO_HERO', 'ECO_HERO',
    ])
  })
  it('maps asset keys to brand art', () => {
    expect(assetImage('BACKGROUND', 'bg_water')).toBe('/brand/areas/water.png')
    expect(assetImage('COMPANION', 'cat')).toBe('/brand/companions/cat.png')
    expect(assetImage('BASE', 'nurturer')).toBe('/brand/characters/nurturer.png')
    expect(assetImage('TITLE', 'title_eco_hero')).toBeNull()
  })
  it('clamps progress percentages', () => {
    expect(pct(75, 50, 100)).toBe(50)
    expect(pct(10, 50, 100)).toBe(0)
    expect(pct(500, 50, 100)).toBe(100)
  })
  it('formats local dates', () => {
    expect(isoDate(new Date(2026, 0, 5))).toBe('2026-01-05')
  })
})
