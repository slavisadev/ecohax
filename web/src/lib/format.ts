import type { ChallengeType, Policy } from './types'

export const TIERS: Record<string, { label: string; img: string; range: string }> = {
  BEGINNER: { label: 'Beginner', img: '/brand/tiers/beginner.png', range: 'Levels 1–4' },
  LEARNER: { label: 'Learner', img: '/brand/tiers/learner.png', range: 'Levels 5–9' },
  PRACTITIONER: { label: 'Practitioner', img: '/brand/tiers/practitioner.png', range: 'Levels 10–14' },
  CHANGEMAKER: { label: 'Changemaker', img: '/brand/tiers/changemaker.png', range: 'Levels 15–24' },
  ECO_HERO: { label: 'Eco Hero', img: '/brand/tiers/ecohero.png', range: 'Level 25+' },
}

export function tierFor(level: number): string {
  if (level < 5) return 'BEGINNER'
  if (level < 10) return 'LEARNER'
  if (level < 15) return 'PRACTITIONER'
  if (level < 25) return 'CHANGEMAKER'
  return 'ECO_HERO'
}

export const TYPE_LABEL: Record<ChallengeType, string> = {
  ONE_TIME: 'One-time',
  DAILY: 'Daily',
  WEEKLY: 'Weekly',
  MILESTONE: 'Milestone',
  LEARNING: 'Learning',
  PROJECT: 'Project',
}

export const POLICY_LABEL: Record<Policy, string> = {
  SELF: 'Honour system',
  PHOTO_OPTIONAL: 'Photo optional',
  EVIDENCE_REQUIRED: 'Photo required · reviewed',
}

export const DIFFICULTY_LABEL: Record<string, string> = {
  TRIVIAL: 'Trivial',
  EASY: 'Easy',
  MEDIUM: 'Medium',
  HARD: 'Hard',
  EPIC: 'Epic',
}

/** The heroes a player can pick, each with the companion the artwork pairs it with. Same keys as the BASE rows of avatar_assets. */
export const ARCHETYPES = [
  { key: 'explorer', name: 'The Explorer', blurb: 'Curious and open to new experiences.', companion: 'dog' },
  { key: 'guardian', name: 'The Guardian', blurb: 'Protects what matters.', companion: 'cat' },
  { key: 'innovator', name: 'The Innovator', blurb: 'Finds creative solutions.', companion: 'bird' },
  { key: 'nurturer', name: 'The Nurturer', blurb: 'Cares for people, animals and nature.', companion: 'rabbit' },
  { key: 'pathfinder', name: 'The Pathfinder', blurb: 'Seeks deeper change.', companion: 'turtle' },
  { key: 'riverkeeper', name: 'The Riverkeeper', blurb: 'Keeps every drop where it belongs.', companion: 'otter' },
  { key: 'apiarist', name: 'The Apiarist', blurb: 'Grows food and looks after the pollinators.', companion: 'hedgehog' },
  { key: 'mender', name: 'The Mender', blurb: 'Repairs first, replaces last.', companion: 'owl' },
  { key: 'seed_courier', name: 'The Seed Courier', blurb: 'Travels light and leaves green behind.', companion: 'squirrel' },
]

export const REACTIONS: { type: string; emoji: string; label: string }[] = [
  { type: 'LIKE', emoji: '💚', label: 'Like' },
  { type: 'INSPIRED', emoji: '✨', label: 'Inspired' },
  { type: 'CHEER', emoji: '🎉', label: 'Cheer' },
]

export const REPORT_REASONS = ['SPAM', 'HARASSMENT', 'INAPPROPRIATE', 'MISINFORMATION', 'PRIVACY', 'CHEATING', 'OTHER']

export const TOPIC_KINDS: Record<string, string> = {
  QUESTION: 'Question',
  GUIDE: 'Guide',
  EXPERIENCE: 'Experience',
  LOCAL: 'Local tip',
}

/** The six skill paths have redrawn icons. Their file names carry a content hash, so a cached old icon is never reused. */
const SKILL_ICONS: Record<string, string> = {
  waste: 'waste.45619998',
  water: 'water.df1c367e',
  energy: 'energy.20e7e388',
  food: 'food.0bf0c8b2',
  transport: 'transport.8f1cd49d',
  shopping: 'shopping.fcfd3773',
}
export const categoryIcon = (icon: string) => (SKILL_ICONS[icon] ? `/brand/icons/${SKILL_ICONS[icon]}.webp` : `/brand/icons/${icon}.png`)

/** Asset keys map to the art in public/brand. Heroes and companions are cut out, areas are full scenes. */
export function assetImage(slot: string, key: string | undefined): string | null {
  if (!key) return null
  switch (slot) {
    case 'BASE':
      return `/brand/characters/${key}.webp`
    case 'BACKGROUND':
      return `/brand/areas/${key.replace(/^bg_/, '')}.webp`
    case 'COMPANION':
      return `/brand/companions/${key}.webp`
    default:
      return null
  }
}

/** Head-and-shoulders crop of a hero, for round avatars. */
export const portraitImage = (archetype: string | undefined): string | null => (archetype ? `/brand/portraits/${archetype}.webp` : null)

export const FRAME_STYLE: Record<string, string> = {
  frame_wood: 'ring-4 ring-[#8d6e63]',
  frame_leaf: 'ring-4 ring-[#66bb6a]',
  frame_silver: 'ring-4 ring-[#b0bec5]',
  frame_gold: 'ring-4 ring-[#f9a825]',
  frame_crystal: 'ring-4 ring-[#4fc3f7] shadow-[0_0_18px_rgba(79,195,247,0.8)]',
}

export const RARITY_STYLE: Record<string, string> = {
  COMMON: 'bg-stone text-charcoal',
  RARE: 'bg-sky text-charcoal',
  EPIC: 'bg-[#7e57c2] text-white',
  LEGENDARY: 'bg-gold text-charcoal',
}

export function timeAgo(iso: string): string {
  const s = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000)
  if (s < 60) return 'just now'
  const m = s / 60
  if (m < 60) return `${Math.floor(m)}m ago`
  const h = m / 60
  if (h < 24) return `${Math.floor(h)}h ago`
  const d = h / 24
  if (d < 7) return `${Math.floor(d)}d ago`
  return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: d > 300 ? 'numeric' : undefined })
}

/** Local calendar date as yyyy-mm-dd (not UTC). */
export function isoDate(d: Date): string {
  const p = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`
}

export function pct(value: number, start: number, end: number): number {
  if (end <= start) return 100
  return Math.max(0, Math.min(100, ((value - start) / (end - start)) * 100))
}
