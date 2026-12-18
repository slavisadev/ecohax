import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import {
  GROVE_ART,
  GROVE_ENABLED,
  type GroveArt,
  type GroveLang,
  type GroveSound,
  groveQuests,
  groveSound,
  groveState,
  groveText,
  milestoneText,
} from '../lib/grove'
import { useGrove, useProfile } from '../lib/queries'
import { useSession } from '../lib/session'
import type { Grove } from '../lib/types'
import { Icon } from './Layout'

// Per-browser preferences. Storage can be unavailable (private mode), so every access is guarded.
function stored(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}
function store(key: string, value: string) {
  try {
    localStorage.setItem(key, value)
  } catch {
    // The preference lasts for this visit only.
  }
}

let audio: AudioContext | undefined
/** Plays one grove sound. Decoded through Web Audio so it does not depend on the server's MIME type for .wav. */
async function play(name: GroveSound | 'select') {
  try {
    audio ??= new AudioContext()
    if (audio.state === 'suspended') {
      // Without a tap on the page the browser keeps audio suspended: stay silent rather than play late.
      await Promise.race([audio.resume(), new Promise((r) => setTimeout(r, 300))])
      if ((audio.state as AudioContextState) !== 'running') return
    }
    const data = await (await fetch(`/grove/audio/${name}.wav`)).arrayBuffer()
    const source = audio.createBufferSource()
    source.buffer = await audio.decodeAudioData(data)
    source.connect(audio.destination)
    source.start()
  } catch {
    // Sound is optional.
  }
}

/** The grove above the daily quests. It is cosmetic: it shows progress and links to quests, and awards nothing. */
export function Creekside() {
  const { user } = useSession()
  const profile = useProfile()
  const grove = useGrove(GROVE_ENABLED)
  const [chosenLang, setChosenLang] = useState(() => stored('grove.lang'))
  const [sound, setSound] = useState(() => stored('grove.sound') === '1')
  const [collapsed, setCollapsed] = useState(() => stored('grove.collapsed') === '1')
  const count = grove.data?.count
  const seenKey = user ? `grove.seen.${user.id}` : null
  // The count this browser last showed. Without one, the first count is the baseline: a reload is not an event.
  const [baseline] = useState(() => (seenKey ? stored(seenKey) : null))
  const celebrate = baseline !== null && count !== undefined && count > Number(baseline)
  useEffect(() => {
    if (count === undefined || !seenKey) return
    const seen = stored(seenKey)
    // At most one sound per rise, and only if sounds are switched on at that moment.
    const name = seen === null ? null : groveSound(Number(seen), count)
    if (name && stored('grove.sound') === '1') void play(name)
    if (seen !== String(count)) store(seenKey, String(count))
  }, [count, seenKey])

  if (!GROVE_ENABLED) return null
  const lang: GroveLang = chosenLang === 'sr' || chosenLang === 'en' ? chosenLang : profile.data?.locale?.toLowerCase().startsWith('sr') ? 'sr' : 'en'
  if (!grove.data) {
    if (grove.isPending) return <div className="card h-40 animate-pulse" role="status" aria-label={groveText(lang).heading} />
    return (
      <div className="card flex items-center justify-between gap-3 p-3 text-sm" role="alert">
        <span>{groveText(lang).failed}</span>
        <button className="font-bold text-forest underline" onClick={() => grove.refetch()}>
          {groveText(lang).retry}
        </button>
      </div>
    )
  }

  return (
    <CreeksideView
      grove={grove.data}
      lang={lang}
      onLang={(l) => {
        store('grove.lang', l)
        setChosenLang(l)
      }}
      sound={sound}
      onSound={(on) => {
        store('grove.sound', on ? '1' : '0')
        setSound(on)
        if (on) void play('select')
      }}
      collapsed={collapsed}
      onCollapsed={(c) => {
        store('grove.collapsed', c ? '1' : '0')
        setCollapsed(c)
      }}
      celebrate={celebrate}
      // A failed refresh keeps the progress already shown and offers a retry.
      onRetry={grove.isError ? () => grove.refetch() : undefined}
    />
  )
}

type ViewProps = {
  grove: Grove
  lang: GroveLang
  onLang: (lang: GroveLang) => void
  sound: boolean
  onSound: (on: boolean) => void
  collapsed: boolean
  onCollapsed: (collapsed: boolean) => void
  celebrate?: boolean
  onRetry?: () => void
}

function Art({ name, className }: { name: GroveArt; className?: string }) {
  const a = GROVE_ART[name]
  return <img src={a.src} width={a.w} height={a.h} alt="" draggable={false} className={className} />
}

export function CreeksideView({ grove, lang, onLang, sound, onSound, collapsed, onCollapsed, celebrate = false, onRetry }: ViewProps) {
  const t = groveText(lang)
  const state = groveState(grove.count)
  const milestone = milestoneText(state, lang)
  const habits = groveQuests(lang).map((q) => ({ ...q, ...grove.habits.find((h) => h.key === q.key) }))
  const suggestion = state.next === null ? undefined : habits.find((h) => !h.done && h.challengeId)
  const pop = celebrate ? 'grove-pop' : ''
  // Hiding the scene hides the button that was pressed, so focus moves to the button that undoes it.
  const hideButton = useRef<HTMLButtonElement>(null)
  const showButton = useRef<HTMLButtonElement>(null)
  const collapse = (to: boolean) => {
    onCollapsed(to)
    requestAnimationFrame(() => (to ? showButton : hideButton).current?.focus())
  }
  // Controls sit on the art, so they use the same dark chip as the status label.
  const control = 'flex h-8 min-w-8 items-center justify-center rounded-full bg-charcoal/65 px-2 font-sub text-xs font-extrabold text-white hover:bg-charcoal/85'

  const medals = (size: string) => (
    <ul className="m-0 flex list-none gap-1 p-0">
      {state.medals.map((m) => (
        <li key={m.art} role="img" aria-label={`${t.medals[m.art]}: ${m.earned ? t.earned : t.locked(m.at)}`}>
          <Art name={m.art} className={`${size} ${m.earned ? '' : 'opacity-35 grayscale'}`} />
        </li>
      ))}
    </ul>
  )

  return (
    <section className="grove" data-collapsed={collapsed} lang={lang === 'sr' ? 'sr-Latn' : 'en'} aria-labelledby="grove-title">
      <h2 id="grove-title" className="sr-only">
        {t.heading}
      </h2>
      <div className="card overflow-hidden">
        <div className="grove-full">
          <div className="relative aspect-[8/3] w-full overflow-hidden max-[359px]:aspect-[5/2] bg-forest-dark">
            <Art name="creek" className="absolute inset-0 h-full w-full object-cover object-[center_62%]" />
            <div role="img" aria-label={t.scene[state.stage]}>
              <Art key={state.fox} name={state.fox} className={`absolute bottom-[4%] left-[5%] h-[60%] w-[28%] object-contain object-bottom ${pop}`} />
              <Art key={state.plant} name={state.plant} className={`absolute bottom-[4%] left-[35%] h-[60%] w-[28%] object-contain object-bottom ${pop}`} />
            </div>
            <p className="absolute left-2 top-2 m-0 flex h-8 items-center rounded-full bg-charcoal/65 px-3 font-sub text-xs font-extrabold text-white">{t.status(state.count)}</p>
            <div className="absolute right-2 top-2 flex gap-1">
              <button className={control} lang={lang === 'sr' ? 'en' : 'sr-Latn'} aria-label={t.otherLang} onClick={() => onLang(lang === 'sr' ? 'en' : 'sr')}>
                {t.otherLangCode}
              </button>
              <button className={control} aria-pressed={sound} aria-label={sound ? t.soundOff : t.soundOn} onClick={() => onSound(!sound)}>
                <Icon d={sound ? 'M4 9v6h4l5 4V5L8 9zM16 9a4 4 0 0 1 0 6M18.5 6.5a8 8 0 0 1 0 11' : 'M4 9v6h4l5 4V5L8 9zM16 9l5 6M21 9l-5 6'} className="h-4.5 w-4.5" />
              </button>
              <button ref={hideButton} className={control} aria-expanded="true" aria-label={t.hide} onClick={() => collapse(true)}>
                <Icon d="M6 15l6-6 6 6" className="h-4.5 w-4.5" />
              </button>
            </div>
            <div className="absolute bottom-2 right-2 rounded-full bg-charcoal/55 p-1">{medals('h-7 w-7')}</div>
          </div>

          <div className="flex flex-col gap-2 p-3">
            <p className="m-0 font-sub text-[15px] font-bold leading-snug" aria-live="polite">
              {milestone}
            </p>
            <ul className="m-0 grid list-none grid-cols-6 gap-1 p-0">
              {habits.map((h) => {
                const label = `${h.title}. ${h.text} (${h.done ? t.done : t.open})`
                const cell = `relative flex flex-col items-center rounded-xl border px-0.5 py-1 ${h.done ? 'border-leaf bg-leaf/15' : 'border-stone bg-white/60'}`
                const inner = (
                  <>
                    <Art name={h.icon} className="aspect-square w-full max-w-9 object-contain" />
                    <span className="w-full truncate text-center font-sub text-[10px] font-extrabold leading-tight text-charcoal/75">{t.labels[h.icon as keyof typeof t.labels]}</span>
                    {h.done && (
                      <span className="absolute -right-0.5 -top-1 flex h-4 w-4 items-center justify-center rounded-full bg-forest text-[10px] leading-none text-white" aria-hidden="true">
                        ✓
                      </span>
                    )}
                  </>
                )
                return (
                  <li key={h.key}>
                    {h.challengeId ? (
                      <Link to={`/challenges/${h.challengeId}`} className={`${cell} transition hover:border-forest`} aria-label={label} title={h.title}>
                        {inner}
                      </Link>
                    ) : (
                      <span className={cell} role="img" aria-label={label} title={h.title}>
                        {inner}
                      </span>
                    )}
                  </li>
                )
              })}
            </ul>
            {state.count === 0 ? (
              <p className="m-0 text-sm leading-snug text-charcoal/70">
                {t.tip}
              </p>
            ) : (
              suggestion && (
                // One line, so the daily quests stay on the first screen; the full text is in the title.
                <Link to={`/challenges/${suggestion.challengeId}`} className="block truncate text-sm text-charcoal/80" title={`${suggestion.title}. ${suggestion.text}`}>
                  {t.tryNext} <span className="font-bold text-forest underline">{suggestion.title}</span> · {suggestion.text}
                </Link>
              )
            )}
          </div>
        </div>

        <div className="grove-compact items-center gap-3 p-3">
          <Art name={state.plant} className="h-11 w-11 shrink-0 object-contain object-bottom" />
          <div className="min-w-0 flex-1">
            <p className="m-0 font-sub text-xs font-extrabold text-charcoal/60">{t.status(state.count)}</p>
            <p className="m-0 font-sub text-sm font-bold leading-snug" aria-live="polite">
              {milestone}
            </p>
          </div>
          {medals('h-7 w-7')}
          {/* On a short screen the row is forced by CSS, so there is no scene to bring back. */}
          <button ref={showButton} className={`${control} shrink-0 [@media(max-height:560px)]:hidden`} aria-expanded="false" aria-label={t.show} onClick={() => collapse(false)}>
            <Icon d="M6 9l6 6 6-6" className="h-4.5 w-4.5" />
          </button>
        </div>

        {onRetry && (
          <p className="m-0 border-t border-stone/70 px-3 py-2 text-xs text-danger" role="alert">
            {t.failed}{' '}
            <button className="font-bold underline" onClick={onRetry}>
              {t.retry}
            </button>
          </p>
        )}
      </div>
    </section>
  )
}
