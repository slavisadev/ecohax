import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import GuestWelcome from './GuestWelcome'

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

type Call = { method: string; path: string; body: unknown }

/** A stand-in server: answers by path, remembers what was asked, and signs the guest in on POST /auth/guest. */
function server(open: boolean, start: { user: unknown; profile?: unknown } = { user: null }) {
  const calls: Call[] = []
  let state = start
  const answers = (path: string): unknown => {
    if (path === '/auth/guest') return { enabled: open }
    if (path === '/auth/session') return { user: state.user }
    if (path === '/me/profile') return state.profile
    if (path === '/challenges') return [{ id: 7, type: 'DAILY', verificationPolicy: 'SELF', title: 'Lights off' }]
    return { items: [], nextCursor: null }
  }
  vi.stubGlobal(
    'fetch',
    vi.fn(async (url: string, init: RequestInit = {}) => {
      const path = url.replace('/api/v1', '').split('?')[0]
      const method = init.method ?? 'GET'
      calls.push({ method, path, body: init.body ? JSON.parse(String(init.body)) : undefined })
      if (method === 'POST' && path === '/auth/guest') {
        if (!open) return new Response(JSON.stringify({ detail: 'Guest preview not found' }), { status: 404 })
        state = { user: { id: 9, username: 'guest_ab12cd34ef', role: 'USER' }, profile: { displayName: 'Guest AB12', onboarded: true, guest: true } }
        return new Response(JSON.stringify({ user: state.user }), { status: 201 })
      }
      return new Response(JSON.stringify(answers(path)), { status: 200 })
    }),
  )
  return calls
}

const show = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={['/guest-welcome']}>
        <GuestWelcome />
      </MemoryRouter>
    </QueryClientProvider>,
  )

describe('guest welcome page', () => {
  it('says the preview is closed and offers no way in when the server has it off', async () => {
    server(false)
    show()
    expect(await screen.findByRole('heading', { name: 'The guest preview is closed.' })).toBeInTheDocument()
    expect(screen.queryByRole('button')).toBeNull()
    expect(screen.queryByText('All screens')).toBeNull()
  })

  it('creates a played-in guest on one tap and then lists every screen', async () => {
    const calls = server(true)
    show()
    fireEvent.click(await screen.findByRole('button', { name: 'Enter as a guest' }))

    expect(await screen.findByRole('heading', { name: 'All screens' })).toBeInTheDocument()
    const entry = calls.find((c) => c.method === 'POST')
    expect(entry?.path).toBe('/auth/guest')
    expect(entry?.body).toMatchObject({ played: true })
    expect(screen.getByRole('heading', { name: /Hello, Guest AB12/ })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /^Home/ })).toHaveAttribute('href', '/')
    expect(screen.getByRole('link', { name: /^Front page/ })).toHaveAttribute('href', '/welcome?preview')
    await waitFor(() => expect(screen.getByRole('link', { name: /^Daily quest/ })).toHaveAttribute('href', '/challenges/7'))
    // Admin pages are named as left out, not linked.
    expect(screen.queryByRole('link', { name: /admin/i })).toBeNull()
  })

  it('asks for a guest from zero with the other button', async () => {
    const calls = server(true)
    show()
    fireEvent.click(await screen.findByRole('button', { name: 'Start from zero' }))
    await waitFor(() => expect(calls.find((c) => c.method === 'POST')?.body).toMatchObject({ played: false }))
  })

  it('warns a signed-in player that entering signs their account out, and shows them no screen map', async () => {
    server(true, { user: { id: 3, username: 'mira', role: 'USER' }, profile: { displayName: 'Mira', onboarded: true } })
    show()
    expect(await screen.findByText(/You are signed in as mira/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Enter as a guest' })).toBeInTheDocument()
    expect(screen.queryByText('All screens')).toBeNull()
  })

  it('keeps search engines away while it is shown', async () => {
    server(true)
    const { unmount } = show()
    await screen.findByRole('button', { name: 'Enter as a guest' })
    expect(document.head.querySelector('meta[name="robots"]')?.getAttribute('content')).toBe('noindex, nofollow')
    unmount()
    expect(document.head.querySelector('meta[name="robots"]')).toBeNull()
  })
})
