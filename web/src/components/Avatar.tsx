import { Link } from 'react-router'
import { FRAME_STYLE, assetImage } from '../lib/format'
import type { Author, Character } from '../lib/types'

/** The full character card: area background, archetype painting, companion and frame. */
export function CharacterPortrait({ character, size = 'md' }: { character: Pick<Character, 'archetype' | 'equipment'>; size?: 'sm' | 'md' | 'lg' }) {
  const bg = assetImage('BACKGROUND', character.equipment.BACKGROUND) ?? '/brand/areas/nature.png'
  const base = assetImage('BASE', character.archetype) ?? '/brand/characters/explorer.png'
  const companion = assetImage('COMPANION', character.equipment.COMPANION)
  const frame = FRAME_STYLE[character.equipment.FRAME ?? ''] ?? FRAME_STYLE.frame_wood
  const dims = { sm: 'h-36 w-28', md: 'h-52 w-40', lg: 'h-72 w-56' }[size]
  return (
    <div className={`relative shrink-0 overflow-hidden rounded-2xl ${frame} ${dims}`}>
      <img src={bg} alt="" className="absolute inset-0 h-full w-full scale-110 object-cover" />
      <div className="absolute inset-0 bg-gradient-to-t from-black/35 via-transparent to-transparent" />
      <img src={base} alt={character.archetype} className="absolute bottom-0 left-1/2 h-[92%] -translate-x-1/2 object-contain drop-shadow-lg" />
      {companion && (
        <img src={companion} alt="" className="absolute bottom-1 right-1 h-[28%] object-contain drop-shadow-md" />
      )}
    </div>
  )
}

/** Small round head-and-shoulders avatar for feeds and lists. */
export function AuthorAvatar({ author, size = 40 }: { author: Pick<Author, 'character' | 'displayName'>; size?: number }) {
  const ch = author.character
  const base = assetImage('BASE', ch?.archetype) ?? '/brand/emblem.png'
  const bg = assetImage('BACKGROUND', ch?.equipment.BACKGROUND) ?? '/brand/areas/nature.png'
  const frame = FRAME_STYLE[ch?.equipment.FRAME ?? ''] ?? FRAME_STYLE.frame_wood
  return (
    <span
      className={`relative inline-block shrink-0 overflow-hidden rounded-full ${frame.replace('ring-4', 'ring-2')}`}
      style={{ width: size, height: size }}
      title={author.displayName}
    >
      <img src={bg} alt="" className="absolute inset-0 h-full w-full object-cover" />
      <img src={base} alt="" className="absolute left-1/2 top-[6%] h-[260%] max-w-none -translate-x-1/2 object-cover object-top" />
    </span>
  )
}

export function AuthorLine({ author, sub }: { author: Author; sub?: string }) {
  return (
    <Link to={`/u/${author.username}`} className="flex min-w-0 items-center gap-2.5">
      <AuthorAvatar author={author} />
      <span className="min-w-0">
        <span className="block truncate font-sub font-extrabold leading-tight">{author.displayName}</span>
        <span className="block truncate text-xs text-charcoal/60">
          {author.character?.title ? `${author.character.title} · ` : ''}
          {author.character ? `Lv ${author.character.level}` : `@${author.username}`}
          {sub ? ` · ${sub}` : ''}
        </span>
      </span>
    </Link>
  )
}
