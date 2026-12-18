import quests from './grove-quests.json'

/** The Creekside grove: a keepsake that grows with the number of distinct grove habits a player has done. */

/** On unless the build sets VITE_GROVE=0. */
export const GROVE_ENABLED = import.meta.env.VITE_GROVE !== '0'

export type GroveLang = 'en' | 'sr'
export type GroveSound = 'badge' | 'grow' | 'complete'

export const GROVE_SIZE = quests.length

/** Runtime paths and pixel sizes of the art in public/grove. */
export const GROVE_ART = {
  creek: { src: '/grove/art/creek.webp', w: 1040, h: 585 },
  scout: { src: '/grove/art/scout.webp', w: 288, h: 288 },
  map: { src: '/grove/art/map.webp', w: 288, h: 288 },
  joy: { src: '/grove/art/joy.webp', w: 298, h: 288 },
  seed: { src: '/grove/art/seed.webp', w: 288, h: 288 },
  sapling: { src: '/grove/art/sapling.webp', w: 288, h: 288 },
  fruit: { src: '/grove/art/fruit.webp', w: 278, h: 288 },
  bronze: { src: '/grove/art/bronze.webp', w: 128, h: 128 },
  silver: { src: '/grove/art/silver.webp', w: 128, h: 128 },
  gold: { src: '/grove/art/gold.webp', w: 128, h: 128 },
  water: { src: '/grove/art/water.webp', w: 127, h: 128 },
  bike: { src: '/grove/art/bike.webp', w: 129, h: 128 },
  food: { src: '/grove/art/food.webp', w: 128, h: 128 },
  bag: { src: '/grove/art/bag.webp', w: 128, h: 128 },
  light: { src: '/grove/art/light.webp', w: 124, h: 128 },
  plant: { src: '/grove/art/plant.webp', w: 132, h: 128 },
} as const
export type GroveArt = keyof typeof GROVE_ART

const FOX = ['scout', 'map', 'joy'] as const
const PLANT = ['seed', 'sapling', 'fruit'] as const
const MEDALS = [
  { art: 'bronze', at: 1 },
  { art: 'silver', at: 3 },
  { art: 'gold', at: 6 },
] as const
/** Counts at which something new appears: acorn medal, sapling, oak leaf medal, fruit, tree medal. */
const MILESTONES = [1, 2, 3, 5, 6] as const

export type GroveState = {
  count: number
  stage: 0 | 1 | 2
  fox: (typeof FOX)[number]
  plant: (typeof PLANT)[number]
  medals: { art: (typeof MEDALS)[number]['art']; at: number; earned: boolean }[]
  next: (typeof MILESTONES)[number] | null
}

/** Everything the scene shows, from the number of habits done. The grove never shrinks on a missed day. */
export function groveState(done: number): GroveState {
  const count = Math.max(0, Math.min(GROVE_SIZE, Math.floor(done) || 0))
  const stage = count >= 5 ? 2 : count >= 2 ? 1 : 0
  return {
    count,
    stage,
    fox: FOX[stage],
    plant: PLANT[stage],
    medals: MEDALS.map((m) => ({ ...m, earned: count >= m.at })),
    next: MILESTONES.find((m) => m > count) ?? null,
  }
}

/** The one sound for a rise from `from` to `to` habits: a medal beats growth, growth beats a plain completion. */
export function groveSound(from: number, to: number): GroveSound | null {
  if (to <= from) return null
  const reached = (marks: number[]) => marks.some((m) => m > from && m <= to)
  if (reached([1, 3, 6])) return 'badge'
  if (reached([2, 5])) return 'grow'
  return 'complete'
}

export type GroveQuest = { key: string; icon: GroveArt; title: string; text: string }

export function groveQuests(lang: GroveLang): GroveQuest[] {
  return quests.map((q) => ({ key: q.id, icon: q.icon as GroveArt, title: q[lang][0], text: q[lang][1] }))
}

const TEXT = {
  en: {
    heading: 'Grow your grove',
    status: (n: number) => `Creekside • ${n}/${GROVE_SIZE}`,
    tip: 'Choose any habit. Your tree grows at 2 and 5.',
    allDone: 'All six complete. Which one will you repeat tomorrow?',
    milestone: {
      1: () => 'Your first habit earns the acorn medal.',
      2: () => 'One more habit and a sapling sprouts.',
      3: () => 'One more habit earns the oak leaf medal.',
      5: (left: number) => (left > 1 ? 'Two more habits and the tree bears fruit.' : 'One more habit and the tree bears fruit.'),
      6: () => 'One more habit earns the tree medal.',
    },
    scene: [
      'A fox scout sits by the creek next to a seedling in a pot.',
      'The fox reads a map next to a young sapling.',
      'The fox jumps for joy next to a tree full of fruit.',
    ],
    medals: { bronze: 'Acorn medal', silver: 'Oak leaf medal', gold: 'Tree medal' },
    earned: 'earned',
    locked: (at: number) => (at === 1 ? 'after 1 habit' : `after ${at} habits`),
    labels: { water: 'Water', bike: 'Travel', food: 'Food', bag: 'Bag', light: 'Light', plant: 'Plant' },
    done: 'done',
    open: 'not done yet',
    tryNext: 'Try next:',
    soundOn: 'Turn grove sounds on',
    soundOff: 'Turn grove sounds off',
    hide: 'Hide the grove scene',
    show: 'Show the grove scene',
    otherLang: 'Prikaži gaj na srpskom',
    otherLangCode: 'SR',
    failed: 'The grove could not load.',
    retry: 'Try again',
  },
  sr: {
    heading: 'Tvoj mali gaj',
    status: (n: number) => `Kraj potoka • ${n}/${GROVE_SIZE}`,
    tip: 'Izaberi bilo koju naviku. Drvo raste posle 2. i 5. zadatka.',
    allDone: 'Svih šest je gotovo. Šta ćeš sutra ponoviti?',
    milestone: {
      1: () => 'Prva navika donosi medalju sa žirom.',
      2: () => 'Još jedna navika i nići će mladica.',
      3: () => 'Još jedna navika donosi medalju sa hrastovim listom.',
      5: (left: number) => (left > 1 ? 'Još dve navike i drvo će roditi.' : 'Još jedna navika i drvo će roditi.'),
      6: () => 'Još jedna navika donosi medalju sa drvetom.',
    },
    scene: [
      'Lisac izviđač sedi kraj potoka pored klice u saksiji.',
      'Lisac čita mapu pored mlade sadnice.',
      'Lisac skače od radosti pored drveta punog plodova.',
    ],
    medals: { bronze: 'Medalja sa žirom', silver: 'Medalja sa hrastovim listom', gold: 'Medalja sa drvetom' },
    earned: 'osvojena',
    locked: (at: number) => (at === 1 ? 'posle prve navike' : `posle ${at}. navike`),
    labels: { water: 'Voda', bike: 'Put', food: 'Hrana', bag: 'Torba', light: 'Svetlo', plant: 'Biljka' },
    done: 'urađeno',
    open: 'još nije urađeno',
    tryNext: 'Probaj sledeće:',
    soundOn: 'Uključi zvuke gaja',
    soundOff: 'Isključi zvuke gaja',
    hide: 'Sakrij prizor gaja',
    show: 'Prikaži prizor gaja',
    otherLang: 'Show the grove in English',
    otherLangCode: 'EN',
    failed: 'Gaj nije mogao da se učita.',
    retry: 'Pokušaj ponovo',
  },
}

export const groveText = (lang: GroveLang) => TEXT[lang]

/** What the next habit brings, or the invitation to repeat once all six are done. */
export function milestoneText(state: GroveState, lang: GroveLang): string {
  const t = TEXT[lang]
  return state.next === null ? t.allDone : t.milestone[state.next](state.next - state.count)
}
