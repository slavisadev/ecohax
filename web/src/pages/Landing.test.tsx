import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it } from 'vitest'
import { Demo } from './Landing'

afterEach(cleanup)

const show = () =>
  render(
    <MemoryRouter>
      <Demo />
    </MemoryRouter>,
  )
const sprites = (container: HTMLElement) => [...container.querySelectorAll('img.grove-pop')].map((img) => img.getAttribute('src'))

describe('front page demo', () => {
  it('starts empty', () => {
    const { container } = show()
    expect(screen.getByText('0 / 50 XP')).toBeInTheDocument()
    expect(sprites(container)).toEqual(['/landing/scout.webp', '/landing/seed.webp'])
    expect(screen.queryAllByRole('img', { name: /, earned/ })).toHaveLength(0)
  })

  it('adds the real XP and follows the grove rules as quests are ticked', () => {
    const { container } = show()
    const [bottles, car, lights] = screen.getAllByRole('button')

    fireEvent.click(bottles)
    expect(screen.getByText('10 / 50 XP')).toBeInTheDocument()
    expect(screen.getByRole('img', { name: 'Acorn medal, earned' })).toBeInTheDocument()
    expect(sprites(container)).toEqual(['/landing/scout.webp', '/landing/seed.webp'])

    fireEvent.click(car)
    expect(screen.getByText('20 / 50 XP')).toBeInTheDocument()
    expect(sprites(container)).toEqual(['/landing/map.webp', '/landing/sapling.webp'])

    fireEvent.click(lights)
    expect(screen.getByText('25 / 50 XP')).toBeInTheDocument()
    expect(screen.getByRole('img', { name: 'Oak leaf medal, earned' })).toBeInTheDocument()
    expect(screen.getByRole('img', { name: 'Tree medal, not yet earned' })).toBeInTheDocument()
    expect(screen.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '25')
  })

  it('lets a quest be unticked', () => {
    show()
    const [bottles] = screen.getAllByRole('button')
    fireEvent.click(bottles)
    fireEvent.click(bottles)
    expect(screen.getByText('0 / 50 XP')).toBeInTheDocument()
    expect(bottles).toHaveAttribute('aria-pressed', 'false')
  })
})
