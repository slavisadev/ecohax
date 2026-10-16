import { Link } from 'react-router'
import { DIFFICULTY_LABEL, TYPE_LABEL, categoryIcon } from '../lib/format'
import { useCategoryMap } from '../lib/queries'
import type { Challenge, ChallengeBrief } from '../lib/types'

export function CategoryIcon({ icon, size = 40, className = '' }: { icon: string; size?: number; className?: string }) {
  return <img src={categoryIcon(icon)} alt="" width={size} height={size} className={`shrink-0 object-contain ${className}`} />
}

export function XpPill({ xp }: { xp: number }) {
  return <span className="rounded-full bg-gold/25 px-2 py-0.5 font-sub text-xs font-extrabold text-[#8a5a00]">+{xp} XP</span>
}

export function ChallengeCard({ challenge, right, locked }: { challenge: Challenge | ChallengeBrief; right?: React.ReactNode; locked?: string }) {
  const { bySlug } = useCategoryMap()
  const cat = bySlug.get(challenge.categorySlug)
  return (
    <Link to={`/challenges/${challenge.id}`} className={`card flex items-center gap-3 p-3 transition hover:border-leaf ${locked ? 'opacity-60' : ''}`}>
      {cat && <CategoryIcon icon={cat.icon} size={44} />}
      <div className="min-w-0 flex-1">
        <p className="truncate font-sub font-extrabold leading-tight">{challenge.title}</p>
        <p className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-charcoal/65">
          <span>{TYPE_LABEL[challenge.type]}</span>
          <span>·</span>
          <span>{DIFFICULTY_LABEL[challenge.difficulty] ?? challenge.difficulty}</span>
          {locked && <span className="font-semibold text-earth">🔒 {locked}</span>}
        </p>
      </div>
      {right ?? <XpPill xp={challenge.xpReward} />}
    </Link>
  )
}
