import { STAGES } from '../lib/teamDemo'

type Sprite = { src: string; x: number; y: number; w: number; from: number; until?: number }

// Positions are percentages of the creek picture; each sprite stands on its bottom centre.
const SAPLINGS: [number, number, number][] = [
  [31, 66, 1],
  [39, 73, 1],
  [46, 63, 1],
  [35, 58, 2],
  [43, 68, 2],
]
const SPRITES: Sprite[] = [
  ...SAPLINGS.map(([x, y, from]) => ({ src: '/landing/sapling.webp', x, y, w: 7, from, until: 4 })),
  ...SAPLINGS.map(([x, y]) => ({ src: '/landing/fruit.webp', x, y, w: 11, from: 5 })),
  { src: '/brand/companions/otter.webp', x: 63, y: 84, w: 7, from: 3 },
  { src: '/brand/companions/hedgehog.webp', x: 52, y: 78, w: 6, from: 3 },
  { src: '/brand/companions/rabbit.webp', x: 40, y: 62, w: 6, from: 3 },
  { src: '/brand/companions/squirrel.webp', x: 57, y: 60, w: 6, from: 5 },
  { src: '/brand/companions/owl.webp', x: 72, y: 30, w: 6, from: 5 },
  { src: '/landing/guest/wave.webp', x: 32, y: 99, w: 13, from: 0, until: 0 },
  { src: '/landing/guest/map.webp', x: 32, y: 99, w: 13, from: 1, until: 4 },
  { src: '/landing/guest/trophy.webp', x: 32, y: 99, w: 13, from: 5 },
]
// Parts of the valley that stay under mist until the team reaches them.
const MIST = [
  { label: 'Creek', stage: 2, area: 'left-[30%] -right-[12%] top-[46%] -bottom-[14%]' },
  { label: 'Cottage', stage: 4, area: 'left-[46%] -right-[12%] -top-[14%] bottom-[34%]' },
]
const SATURATION = [0.45, 0.65, 0.8, 0.9, 1, 1.12]

/** The shared forest of a team challenge in one of its six states. Phones see the right three quarters of the picture. */
export function TeamForest({ stage, className = '' }: { stage: number; className?: string }) {
  return (
    <div
      role="img"
      aria-label={`Team forest, stage ${stage + 1} of ${STAGES.length}: ${STAGES[stage].name}`}
      data-stage={STAGES[stage].key}
      className={`relative aspect-[4/3] overflow-hidden rounded-3xl bg-ink sm:aspect-[1672/941] ${className}`}
    >
      <div className="absolute inset-y-0 right-0 aspect-[1672/941]">
        <img
          src="/landing/creek.webp"
          alt=""
          className="h-full w-full object-cover transition-[filter] duration-700 motion-reduce:transition-none"
          style={{ filter: `saturate(${SATURATION[stage]})` }}
        />
        {MIST.map((m) => (
          <div
            key={m.label}
            className={`absolute ${m.area} flex items-center justify-center bg-[radial-gradient(closest-side,rgba(255,255,255,0.96)_0%,rgba(255,255,255,0.9)_55%,transparent_100%)] transition-opacity duration-700 motion-reduce:transition-none ${stage >= m.stage ? 'opacity-0' : ''}`}
          >
            <span className="rounded-full bg-ink/70 px-3 py-1 font-sub text-xs font-bold text-white">
              {m.label} · at {STAGES[m.stage].at}%
            </span>
          </div>
        ))}
        {SPRITES.filter((s) => stage >= s.from && (s.until === undefined || stage <= s.until)).map((s) => (
          <img
            key={`${s.src}-${s.x}`}
            src={s.src}
            alt=""
            className="grove-pop pointer-events-none absolute -translate-x-1/2 -translate-y-full drop-shadow-lg"
            style={{ left: `${s.x}%`, top: `${s.y}%`, width: `${s.w}%` }}
          />
        ))}
      </div>
    </div>
  )
}
