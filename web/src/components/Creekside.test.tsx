import { cleanup, fireEvent, render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import type { Grove } from '../lib/types'
import { CreeksideView } from './Creekside'

afterEach(cleanup)

const KEYS = ['grove-water', 'grove-bike', 'grove-food', 'grove-bag', 'grove-light', 'grove-plant']

/** A grove with the first `done` habits done. `count` can be passed on its own to test a count the scene must clamp. */
function grove(done: number, count = done): Grove {
  return { count, habits: KEYS.map((key, i) => ({ key, challengeId: 100 + i, done: i < done })) }
}

function show(g: Grove, props: Partial<Parameters<typeof CreeksideView>[0]> = {}) {
  const handlers = { onLang: vi.fn(), onSound: vi.fn(), onCollapsed: vi.fn() }
  const view = render(
    <MemoryRouter>
      <CreeksideView grove={g} lang="en" sound={false} collapsed={false} {...handlers} {...props} />
    </MemoryRouter>,
  )
  return { ...view, ...handlers }
}

const sprites = (container: HTMLElement) =>
  [...container.querySelectorAll('.grove-full [role="img"] img')].map((img) => img.getAttribute('src')!.replace(/^.*\/(\w+)\.webp$/, '$1'))

describe('Creekside grove', () => {
  it.each([
    [0, ['scout', 'seed'], 0],
    [1, ['scout', 'seed'], 1],
    [2, ['map', 'sapling'], 1],
    [3, ['map', 'sapling'], 2],
    [4, ['map', 'sapling'], 2],
    [5, ['joy', 'fruit'], 2],
    [6, ['joy', 'fruit'], 3],
    [7, ['joy', 'fruit'], 3],
  ])('shows the right scene and medals for %i habits', (count, scene, medals) => {
    const { container } = show(grove(Math.min(count, 6), count))
    const full = within(container.querySelector('.grove-full') as HTMLElement)
    expect(sprites(container).slice(0, 2)).toEqual(scene)
    expect(full.getByText(`Creekside • ${Math.min(count, 6)}/6`)).toBeInTheDocument()
    expect(full.queryAllByRole('img', { name: /medal: earned/ })).toHaveLength(medals)
    expect(full.queryAllByRole('img', { name: /medal: after/ })).toHaveLength(3 - medals)
  })

  it('announces the next milestone in a live region', () => {
    const { container } = show(grove(1))
    const live = container.querySelector('.grove-full [aria-live="polite"]')
    expect(live).toHaveTextContent('One more habit and a sapling sprouts.')
  })

  it('invites a repeat once all six are done and suggests nothing further', () => {
    const { container } = show(grove(6))
    expect(container.querySelector('.grove-full [aria-live="polite"]')).toHaveTextContent('All six complete. Which one will you repeat tomorrow?')
    expect(screen.queryByText('Try next:', { exact: false })).toBeNull()
  })

  it('links every habit to its quest and names its state', () => {
    show(grove(2))
    const water = screen.getByRole('link', { name: 'Refill station. Fill a reusable bottle before leaving home. (done)' })
    expect(water).toHaveAttribute('href', '/challenges/100')
    const plant = screen.getByRole('link', { name: 'Root check. Check the soil of a plant and water only if needed. (not done yet)' })
    expect(plant).toHaveAttribute('href', '/challenges/105')
    // The suggestion is the first habit not done yet.
    expect(screen.getByRole('link', { name: /^Try next: Fridge rescue/ })).toHaveAttribute('href', '/challenges/102')
  })

  it('shows a habit without a published quest as plain art', () => {
    const g = grove(0)
    g.habits[4].challengeId = null
    show(g)
    expect(screen.queryByRole('link', { name: /^Last one out/ })).toBeNull()
    expect(screen.getByRole('img', { name: /^Last one out/ })).toBeInTheDocument()
  })

  it('can be used from the keyboard: every control and habit takes focus', () => {
    const { container } = show(grove(3))
    const stops = [...container.querySelectorAll<HTMLElement>('button, a[href]')]
    // Three controls, six habits, the suggestion, and the button that brings the scene back.
    expect(stops).toHaveLength(11)
    for (const el of stops) {
      expect(el.tabIndex).toBe(0)
      el.focus()
      expect(document.activeElement).toBe(el)
      expect(el).toHaveAccessibleName()
    }
  })

  it('renders in Serbian Latin', () => {
    const { container } = show(grove(2), { lang: 'sr' })
    expect(container.querySelector('section')).toHaveAttribute('lang', 'sr-Latn')
    expect(screen.getByRole('heading', { name: 'Tvoj mali gaj' })).toBeInTheDocument()
    expect(screen.getAllByText('Kraj potoka • 2/6')).toHaveLength(2)
    expect(container.querySelector('.grove-full [aria-live="polite"]')).toHaveTextContent('Još jedna navika donosi medalju sa hrastovim listom.')
    expect(screen.getByRole('link', { name: 'Šta ima u frižideru?. Osmisli obrok od namirnice koju već imaš. (još nije urađeno)' })).toBeInTheDocument()
    expect(screen.getAllByRole('img', { name: 'Medalja sa žirom: osvojena' })).toHaveLength(2)
    expect(screen.getByText('Svetlo')).toBeInTheDocument()
    expect(container.textContent).not.toMatch(/[Ѐ-ӿ]/)
  })

  it('switches language, sound and the scene through its controls', () => {
    const { onLang, onSound, onCollapsed, container } = show(grove(1))
    fireEvent.click(screen.getByRole('button', { name: 'Prikaži gaj na srpskom' }))
    expect(onLang).toHaveBeenCalledWith('sr')
    const sound = screen.getByRole('button', { name: 'Turn grove sounds on' })
    expect(sound).toHaveAttribute('aria-pressed', 'false')
    fireEvent.click(sound)
    expect(onSound).toHaveBeenCalledWith(true)
    fireEvent.click(screen.getByRole('button', { name: 'Hide the grove scene' }))
    expect(onCollapsed).toHaveBeenCalledWith(true)
    expect(container.querySelector('section')).toHaveAttribute('data-collapsed', 'false')
  })

  it('keeps the progress row when collapsed', () => {
    const { container } = show(grove(3), { collapsed: true })
    expect(container.querySelector('section')).toHaveAttribute('data-collapsed', 'true')
    const row = within(container.querySelector('.grove-compact') as HTMLElement)
    expect(row.getByText('Creekside • 3/6')).toBeInTheDocument()
    expect(row.getByText('Two more habits and the tree bears fruit.')).toBeInTheDocument()
    expect(row.getAllByRole('img', { name: /medal: earned/ })).toHaveLength(2)
    expect(screen.getByRole('button', { name: 'Show the grove scene' })).toHaveAttribute('aria-expanded', 'false')
  })

  it('animates the sprites only after a rise seen in this visit', () => {
    expect(show(grove(2)).container.querySelector('.grove-pop')).toBeNull()
    cleanup()
    expect(show(grove(2), { celebrate: true }).container.querySelectorAll('.grove-pop')).toHaveLength(2)
  })

  it('keeps the progress and offers a retry when a refresh fails', () => {
    const onRetry = vi.fn()
    const { container } = show(grove(4), { onRetry })
    expect(within(container.querySelector('.grove-full') as HTMLElement).getByText('Creekside • 4/6')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Try again' }))
    expect(onRetry).toHaveBeenCalled()
  })
})
