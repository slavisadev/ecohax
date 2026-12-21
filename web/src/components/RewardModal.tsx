import { Link } from 'react-router'
import { TIERS } from '../lib/format'
import { useAssets } from '../lib/queries'
import type { AwardResult } from '../lib/types'
import { Modal } from './ui'

/** The reward moment after an approved completion: XP, level-ups, new badges and unlocked cosmetics. */
export function RewardModal({ award, onClose, onShare }: { award: AwardResult | null; onClose: () => void; onShare?: () => void }) {
  const assets = useAssets()
  if (!award) return null
  const levelUp = award.level > award.previousLevel
  const catUp = award.categoryLevel > award.previousCategoryLevel
  const tier = award.tier ? TIERS[award.tier] : null
  const rewards = (assets.data ?? []).filter((a) => award.rewardAssetIds.includes(a.id))

  return (
    <Modal open onClose={onClose}>
      <div className="flex flex-col items-center gap-3 text-center">
        <div className="relative">
          <img src={levelUp && tier ? tier.img : '/landing/guest/trophy.webp'} alt="" className="h-24 w-24 object-contain animate-[bounce_1s_ease-in-out_2]" />
        </div>
        <p className="font-display text-2xl text-forest">{levelUp ? 'Level up!' : 'Quest complete!'}</p>
        <p className="rounded-full bg-gold px-4 py-1 font-sub text-xl font-extrabold text-charcoal">+{award.xp} XP</p>
        {levelUp && (
          <p className="font-sub font-bold">
            You reached <span className="text-forest">level {award.level}</span>
            {tier && <> · {tier.label}</>}
          </p>
        )}
        {catUp && <p className="text-sm">Category skill rose to level {award.categoryLevel}.</p>}
        {award.achievements.length > 0 && (
          <div className="w-full">
            <p className="mb-2 font-sub text-sm font-extrabold uppercase tracking-wide text-earth">New badges</p>
            <div className="flex flex-wrap justify-center gap-3">
              {award.achievements.map((a) => (
                <div key={a.id} className="flex w-24 flex-col items-center">
                  <img src={`/brand/${a.icon}.png`} alt="" className="h-14 w-14 object-contain" />
                  <span className="text-xs font-bold">{a.name}</span>
                </div>
              ))}
            </div>
          </div>
        )}
        {rewards.length > 0 && (
          <div className="w-full rounded-xl bg-leaf/15 p-3 text-sm">
            <p className="font-sub font-extrabold">Unlocked</p>
            <p>{rewards.map((r) => r.name).join(', ')}</p>
            <Link to="/profile/character" className="mt-1 inline-block font-bold text-forest underline" onClick={onClose}>
              Equip now
            </Link>
          </div>
        )}
        <div className="mt-2 flex w-full gap-2">
          {onShare && (
            <button className="btn-gold flex-1" onClick={onShare}>
              Share it
            </button>
          )}
          <button className="btn-primary flex-1" onClick={onClose}>
            Continue
          </button>
        </div>
      </div>
    </Modal>
  )
}
