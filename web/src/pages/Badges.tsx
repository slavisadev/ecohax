import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { Empty, ErrorBox, Modal, PageHeader, Spinner, Tabs, useToast } from '../components/ui'
import { get, put } from '../lib/api'
import { RARITY_STYLE, TIERS, timeAgo } from '../lib/format'
import { useAssets, useProgression, useUnlocks } from '../lib/queries'
import type { Achievement } from '../lib/types'

export default function Badges() {
  const [params, setParams] = useSearchParams()
  const tab = (params.get('tab') as 'badges' | 'titles' | 'path') ?? 'badges'
  const setTab = (v: string) => setParams({ tab: v }, { replace: true })
  return (
    <div>
      <PageHeader title="Badges & Rewards">
        <div className="mt-3">
          <Tabs
            value={tab}
            onChange={setTab}
            options={[
              { value: 'badges', label: 'Badges' },
              { value: 'titles', label: 'Unlocks' },
              { value: 'path', label: 'Hero path' },
            ]}
          />
        </div>
      </PageHeader>
      {tab === 'badges' ? <BadgeGrid /> : tab === 'titles' ? <UnlockList /> : <HeroPath />}
    </div>
  )
}

function BadgeGrid() {
  const qc = useQueryClient()
  const toast = useToast()
  const achievements = useQuery({ queryKey: ['me', 'achievements'], queryFn: () => get<Achievement[]>('/me/achievements') })
  const [selected, setSelected] = useState<Achievement | null>(null)
  const showcase = useMutation({
    mutationFn: (ids: number[]) => put('/me/achievements/showcase', { achievementIds: ids }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['me', 'achievements'] })
      setSelected(null)
    },
    onError: toast.error,
  })

  if (achievements.isPending) return <Spinner />
  if (achievements.error) return <div className="p-4"><ErrorBox error={achievements.error} /></div>
  const list = achievements.data!
  const earned = list.filter((a) => a.awardedAt)
  const shown = earned.filter((a) => a.showcasePosition != null).sort((a, b) => a.showcasePosition! - b.showcasePosition!)
  const families = [...new Set(list.map((a) => a.family))]

  function toggleShowcase(a: Achievement) {
    const ids = shown.map((x) => x.id)
    showcase.mutate(ids.includes(a.id) ? ids.filter((x) => x !== a.id) : [...ids, a.id].slice(-3))
  }

  return (
    <div className="flex flex-col gap-5 p-4">
      <p className="text-center font-sub font-bold text-charcoal/70">
        {earned.length} of {list.length} badges earned
      </p>
      <section className="card p-3">
        <p className="mb-2 font-sub text-sm font-extrabold">Showcase on your profile</p>
        <div className="flex justify-center gap-4">
          {[0, 1, 2].map((i) => {
            const a = shown[i]
            return (
              <div key={i} className="flex h-20 w-20 items-center justify-center rounded-2xl border-2 border-dashed border-earth/40 bg-white/50">
                {a ? <img src={`/brand/${a.icon}.png`} alt={a.name} className="h-16 w-16 object-contain" /> : <span className="text-xs text-charcoal/40">Empty</span>}
              </div>
            )
          })}
        </div>
      </section>
      <div className="grid gap-5 lg:grid-cols-2 lg:gap-x-8">
        {families.map((f) => (
          <section key={f}>
            <h2 className="mb-2 mt-0 text-base capitalize">{f}</h2>
            <div className="grid grid-cols-3 gap-3 lg:grid-cols-4">
              {list
                .filter((a) => a.family === f)
                .map((a) => (
                  <button key={a.id} className="card flex flex-col items-center gap-1 p-2 text-center" onClick={() => setSelected(a)}>
                    <img src={`/brand/${a.icon}.png`} alt="" className={`h-14 w-14 object-contain ${a.awardedAt ? '' : 'opacity-30 grayscale'}`} />
                    <span className="font-sub text-xs font-extrabold leading-tight">{a.name}</span>
                    {a.showcasePosition != null && <span className="text-[10px] font-bold text-gold">★ Showcased</span>}
                  </button>
                ))}
            </div>
          </section>
        ))}
      </div>
      <Modal open={!!selected} onClose={() => setSelected(null)}>
        {selected && (
          <div className="flex flex-col items-center gap-2 text-center">
            <img src={`/brand/${selected.icon}.png`} alt="" className={`h-24 w-24 object-contain ${selected.awardedAt ? '' : 'opacity-40 grayscale'}`} />
            <p className="font-sub text-xl font-extrabold">{selected.name}</p>
            <p className="text-sm">{selected.description}</p>
            <p className="text-xs text-charcoal/60">{selected.awardedAt ? `Earned ${timeAgo(selected.awardedAt)}` : 'Not earned yet'}</p>
            {selected.awardedAt && (
              <button className="btn-gold mt-2 w-full" disabled={showcase.isPending} onClick={() => toggleShowcase(selected)}>
                {selected.showcasePosition != null ? 'Remove from showcase' : 'Showcase on profile'}
              </button>
            )}
            <button className="btn-ghost w-full" onClick={() => setSelected(null)}>
              Close
            </button>
          </div>
        )}
      </Modal>
    </div>
  )
}

function UnlockList() {
  const unlocks = useUnlocks()
  if (unlocks.isPending) return <Spinner />
  if (unlocks.error) return <div className="p-4"><ErrorBox error={unlocks.error} /></div>
  const items = unlocks.data!.filter((u) => u.asset.slot !== 'BASE')
  if (!items.length) return <div className="p-4"><Empty title="No rewards yet" /></div>
  const slots = ['TITLE', 'COMPANION', 'BACKGROUND', 'FRAME'] as const
  const names: Record<string, string> = { TITLE: 'Titles', COMPANION: 'Companions', BACKGROUND: 'Areas', FRAME: 'Frames' }
  return (
    <div className="flex flex-col gap-5 p-4">
      {slots.map((s) => (
        <section key={s}>
          <h2 className="mb-2 mt-0 text-base">{names[s]}</h2>
          <div className="flex flex-col gap-2">
            {items
              .filter((u) => u.asset.slot === s)
              .map((u) => (
                <div key={u.asset.id} className={`card flex items-center gap-3 p-3 ${u.unlocked ? '' : 'opacity-60'}`}>
                  <span className="text-xl">{u.unlocked ? '✨' : '🔒'}</span>
                  <div className="flex-1">
                    <p className="font-sub font-extrabold">{u.asset.name}</p>
                    <p className="text-xs text-charcoal/65">{u.unlocked ? u.asset.description : u.asset.unlockHint || u.asset.description}</p>
                  </div>
                  <span className={`rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase ${RARITY_STYLE[u.asset.rarity] ?? ''}`}>{u.asset.rarity}</span>
                </div>
              ))}
          </div>
        </section>
      ))}
    </div>
  )
}

function HeroPath() {
  const progression = useProgression()
  const assets = useAssets()
  if (progression.isPending) return <Spinner />
  const level = progression.data?.level ?? 1
  const tierKeys = Object.keys(TIERS)
  const current = progression.data?.tier
  const levelRewards: [number, string][] = [
    [3, 'cat'],
    [5, 'frame_leaf'],
    [6, 'bird'],
    [8, 'bg_digital'],
    [10, 'frame_silver'],
    [11, 'rabbit'],
    [12, 'bg_wellbeing'],
    [15, 'frame_gold'],
    [16, 'turtle'],
    [20, 'bg_advocacy'],
    [25, 'title_eco_hero'],
    [30, 'frame_crystal'],
  ]
  const assetName = (key: string) => assets.data?.find((a) => a.assetKey === key)?.name ?? key
  return (
    <div className="flex flex-col gap-4 p-4">
      <div className="card flex items-end justify-between gap-1 p-3">
        {tierKeys.map((k) => (
          <div key={k} className={`flex flex-1 flex-col items-center text-center ${k === current ? '' : 'opacity-50'}`}>
            <img src={TIERS[k].img} alt="" className={`object-contain ${k === current ? 'h-16 w-16' : 'h-11 w-11'}`} />
            <span className="font-sub text-[11px] font-extrabold leading-tight">{TIERS[k].label}</span>
            <span className="text-[10px] text-charcoal/60">{TIERS[k].range.replace('Levels ', '').replace('Level ', '')}</span>
          </div>
        ))}
      </div>
      <section>
        <h2 className="mb-2 mt-0 text-base">Level rewards</h2>
        <ol className="flex flex-col gap-2">
          {levelRewards.map(([l, key]) => (
            <li key={l} className={`card flex items-center gap-3 p-3 ${l <= level ? 'border-forest/40 bg-leaf/10' : ''}`}>
              <span className={`flex h-10 w-10 items-center justify-center rounded-full font-sub font-extrabold ${l <= level ? 'bg-forest text-white' : 'bg-stone'}`}>{l}</span>
              <span className="flex-1 font-semibold">{assetName(key)}</span>
              <span>{l <= level ? '✓' : '🔒'}</span>
            </li>
          ))}
        </ol>
      </section>
    </div>
  )
}
