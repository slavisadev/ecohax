import { describe, expect, it } from 'vitest'
import { ARCHETYPES, assetImage, categoryIcon, isoDate, pct, portraitImage, tierFor } from './format'

// Paths of the hero art in public/, found at build time without loading the files.
const ART = Object.keys(import.meta.glob('../../public/brand/{characters,portraits,companions}/*.webp', { query: '?url' }))
const ICONS = Object.keys(import.meta.glob('../../public/brand/icons/*.{webp,png}', { query: '?url' }))

describe('format helpers', () => {
  it('maps levels to the style guide tiers', () => {
    expect([1, 4, 5, 9, 10, 14, 15, 24, 25, 40].map(tierFor)).toEqual([
      'BEGINNER', 'BEGINNER', 'LEARNER', 'LEARNER', 'PRACTITIONER', 'PRACTITIONER', 'CHANGEMAKER', 'CHANGEMAKER', 'ECO_HERO', 'ECO_HERO',
    ])
  })
  it('maps asset keys to brand art', () => {
    expect(assetImage('BACKGROUND', 'bg_water')).toBe('/brand/areas/water.webp')
    expect(assetImage('COMPANION', 'cat')).toBe('/brand/companions/cat.webp')
    expect(assetImage('BASE', 'nurturer')).toBe('/brand/characters/nurturer.webp')
    expect(assetImage('TITLE', 'title_eco_hero')).toBeNull()
    expect(portraitImage('seed_courier')).toBe('/brand/portraits/seed_courier.webp')
    expect(portraitImage(undefined)).toBeNull()
  })
  it('has art on disk for every hero, portrait and paired companion', () => {
    expect(ARCHETYPES).toHaveLength(9)
    for (const a of ARCHETYPES) {
      for (const url of [assetImage('BASE', a.key), portraitImage(a.key), assetImage('COMPANION', a.companion)]) {
        expect(ART, String(url)).toContain(`../../public${url}`)
      }
    }
  })
  it('has an icon on disk for every skill path and every other category key', () => {
    for (const key of ['waste', 'water', 'energy', 'food', 'transport', 'shopping']) {
      expect(categoryIcon(key)).toMatch(new RegExp(`^/brand/icons/${key}\\.[0-9a-f]{8}\\.webp$`))
      expect(ICONS, key).toContain(`../../public${categoryIcon(key)}`)
    }
    for (const key of ['advocacy', 'community', 'digital', 'home', 'nature', 'wellbeing']) {
      expect(categoryIcon(key)).toBe(`/brand/icons/${key}.png`)
      expect(ICONS, key).toContain(`../../public${categoryIcon(key)}`)
    }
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
