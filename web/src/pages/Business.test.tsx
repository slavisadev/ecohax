import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import Business from './Business'
import BusinessDemo from './BusinessDemo'

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

type Call = { method: string; path: string; body: Record<string, unknown> | undefined }
type Answer = (body: Record<string, unknown>) => Response | Promise<Response>
const json = (data: unknown, status = 200) => new Response(JSON.stringify(data), { status })

/** A stand-in server. `request` answers POST /business/pilot-requests. */
function server({ open = true, price = 490, request = (() => json({ saved: true }, 201)) as Answer } = {}) {
  const calls: Call[] = []
  vi.stubGlobal(
    'fetch',
    vi.fn(async (url: string, init: RequestInit = {}) => {
      const path = url.replace('/api/v1', '').split('?')[0]
      const method = init.method ?? 'GET'
      const body = init.body ? JSON.parse(String(init.body)) : undefined
      calls.push({ method, path, body })
      if (path === '/business/config') return json(open ? { enabled: true, pilot: { price, currency: 'EUR', days: 30, seats: 50 } } : { enabled: false })
      if (path === '/business/events') return new Response(null, { status: 204 })
      if (path === '/business/pilot-requests') return request(body)
      if (path === '/auth/session') return json({ user: null })
      return json({}, 404)
    }),
  )
  return calls
}

const show = (at: string) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[at]}>
        <Routes>
          <Route path="/business" element={<Business />} />
          <Route path="/business/demo" element={<BusinessDemo />} />
          <Route path="/welcome" element={<p>player front page</p>} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
const steps = (calls: Call[]) => calls.filter((c) => c.path === '/business/events').map((c) => c.body?.event)
const requests = (calls: Call[]) => calls.filter((c) => c.path === '/business/pilot-requests')

async function fill(values: Record<string, string> = {}) {
  const form = await screen.findByRole('form', { name: 'Request a pilot' })
  const all = { 'Your name': 'Ada Test', 'Work email': 'ada@example.invalid', Company: 'Test Works', 'Team size': '40', ...values }
  for (const [label, value] of Object.entries(all)) fireEvent.change(within(form).getByLabelText(label), { target: { value } })
  return form
}

describe('business page', () => {
  it('sends visitors to the player front page while the switch is off', async () => {
    const calls = server({ open: false })
    show('/business')
    expect(await screen.findByText('player front page')).toBeInTheDocument()
    cleanup()
    show('/business/demo')
    expect(await screen.findByText('player front page')).toBeInTheDocument()
    expect(calls.every((c) => c.method === 'GET')).toBe(true)
  })

  it('leads with the forest, shows the configured pilot offer and both ways forward', async () => {
    const calls = server({ price: 590 })
    show('/business')
    expect(await screen.findByRole('heading', { level: 1, name: 'Grow a forest together in 30 days.' })).toBeInTheDocument()
    expect(screen.getByText('€590')).toBeInTheDocument()
    expect(screen.getByText('30 days · up to 50 employees')).toBeInTheDocument()
    expect(screen.getByText('Pilot offer')).toBeInTheDocument()
    expect(screen.getAllByRole('link', { name: 'Try the team demo' })[0]).toHaveAttribute('href', '/business/demo')
    expect(screen.getAllByRole('link', { name: 'Request a pilot' }).every((a) => a.getAttribute('href') === '#pilot')).toBe(true)
    for (const id of ['challenge', 'organizer', 'pricing', 'privacy', 'faq', 'pilot']) expect(document.getElementById(id), id).not.toBeNull()
    await waitFor(() => expect(steps(calls)).toEqual(['business_view']))

    fireEvent.click(screen.getAllByRole('link', { name: 'Request a pilot' })[0])
    await waitFor(() => expect(steps(calls)).toEqual(['business_view', 'pilot_cta']))
  })

  it('checks the form before sending anything', async () => {
    const calls = server()
    show('/business')
    const form = await fill({ 'Your name': ' ', 'Work email': 'not-an-email', 'Team size': 'many' })
    fireEvent.submit(form)
    expect(await screen.findByText('Tell us your name')).toBeInTheDocument()
    expect(screen.getByText('That does not look like an email address')).toBeInTheDocument()
    expect(screen.getByText('How many people would take part?')).toBeInTheDocument()
    expect(within(form).getByLabelText('Your name')).toHaveAttribute('aria-invalid', 'true')
    expect(within(form).getByLabelText('Your name')).toHaveFocus()
    expect(requests(calls)).toHaveLength(0)
  })

  it('says saved only after the server has stored the request, and sends a double click once', async () => {
    let answer!: (r: Response) => void
    const calls = server({ request: () => new Promise<Response>((resolve) => (answer = resolve)) })
    show('/business')
    const form = await fill({ 'Preferred start (optional)': '2031-03-03' })
    fireEvent.submit(form)
    fireEvent.submit(form)
    const button = await within(form).findByRole('button', { name: 'Sending…' })
    expect(button).toBeDisabled()
    fireEvent.click(button)
    expect(screen.queryByText('Request saved.')).toBeNull()
    await waitFor(() => expect(requests(calls)).toHaveLength(1))

    answer(json({ saved: true }, 201))
    expect(await screen.findByText('Request saved.')).toBeInTheDocument()
    expect(screen.getByRole('status')).toHaveFocus()
    expect(requests(calls)).toHaveLength(1)
    const sent = requests(calls)[0].body!
    expect(sent).toMatchObject({ name: 'Ada Test', email: 'ada@example.invalid', company: 'Test Works', teamSize: 40, preferredStart: '2031-03-03' })
    expect(sent.requestKey).toMatch(/^[0-9a-f]{32}$/)
    // Contact details go to the request endpoint and nowhere else.
    for (const c of calls.filter((c) => c.path !== '/business/pilot-requests')) expect(JSON.stringify(c)).not.toMatch(/Ada|example\.invalid|Test Works/)
  })

  it('offers a retry with the same key when saving fails', async () => {
    let fail = true
    const calls = server({ request: () => (fail ? json({ title: 'Internal Server Error' }, 500) : json({ saved: true }, 201)) })
    show('/business')
    const form = await fill()
    fireEvent.submit(form)
    expect(await screen.findByRole('alert')).toHaveTextContent('Your request was not saved. Check your connection and try again.')
    expect(screen.queryByText('Request saved.')).toBeNull()
    expect(within(form).getByLabelText('Company')).toHaveValue('Test Works')

    fail = false
    fireEvent.click(within(form).getByRole('button', { name: 'Try again' }))
    expect(await screen.findByText('Request saved.')).toBeInTheDocument()
    const [first, second] = requests(calls).map((c) => c.body!.requestKey)
    expect(second).toBe(first)
    expect(requests(calls)[0].body!.preferredStart).toBeNull()
  })

  it('shows what the server says about a field', async () => {
    server({ request: () => json({ title: 'Validation failed', fields: { teamSize: 'Between 2 and 5000 people' } }, 422) })
    show('/business')
    const form = await fill({ 'Team size': '1' })
    fireEvent.submit(form)
    expect(await screen.findByText('Between 2 and 5000 people')).toBeInTheDocument()
    expect(within(form).getByLabelText('Team size')).toHaveAttribute('aria-invalid', 'true')
    expect(within(form).getByRole('button', { name: 'Send request' })).toBeEnabled()
  })
})

describe('team demo', () => {
  const forest = () => document.querySelector('[data-stage]')!.getAttribute('data-stage')

  it('runs from one quest to the final report on fixture data alone', async () => {
    const calls = server()
    show('/business/demo')
    expect(await screen.findByText('Sample company · fictional data')).toBeInTheDocument()
    expect(screen.getByText('119 of 240 actions · 49.6%')).toBeInTheDocument()
    expect(screen.getByText(/^1 action to the next milestone: Wildlife returns\. 18 days left\.$/)).toBeInTheDocument()
    expect(forest()).toBe('creek')

    fireEvent.click(screen.getByRole('button', { name: 'Mark as done: Eat a plant-based lunch' }))
    expect(screen.getByText('120 of 240 actions · 50%')).toBeInTheDocument()
    expect(screen.getByRole('status')).toHaveTextContent('Milestone reached: Wildlife returns.')
    expect(forest()).toBe('wildlife')
    expect(screen.queryByRole('button', { name: 'Mark as done: Eat a plant-based lunch' })).toBeNull()
    expect(screen.getByText('8 actions')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Organizer' }))
    expect(screen.getByRole('button', { name: 'Organizer' })).toHaveAttribute('aria-pressed', 'true')
    const tiles = [...document.querySelectorAll('dl > div')].map((d) => d.textContent)
    expect(tiles).toEqual(['40Invited', '32Joined80% of invited', '24Active60% of invited', '18Repeat75% of active'])
    expect(screen.getByText('Sales + Finance')).toBeInTheDocument()
    expect(screen.queryByText('Finance')).toBeNull()

    fireEvent.click(screen.getByRole('button', { name: 'Jump to the final day' }))
    expect(screen.getByText('261 of 240 actions · 108.8%')).toBeInTheDocument()
    expect(screen.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '100')
    expect(screen.getByRole('status')).toHaveTextContent('Day 30: A thriving forest.')
    expect(screen.queryByRole('button', { name: 'Jump to the final day' })).toBeNull()

    fireEvent.click(screen.getByRole('button', { name: 'Report' }))
    expect(screen.getByText('Final report')).toBeInTheDocument()
    expect(screen.getByText(/The team logged/)).toHaveTextContent('The team logged 261 actions toward a target of 240, which is 108.8%.')
    expect(screen.getByText(/Actions are self-reported/)).toBeInTheDocument()
    expect(screen.getByText(/does not state emissions savings, trees planted or audited ESG results/)).toBeInTheDocument()
    expect(screen.getAllByRole('link', { name: 'Request a pilot' }).at(-1)).toHaveAttribute('href', '/business#pilot')

    fireEvent.click(screen.getByRole('button', { name: 'Reset demo' }))
    expect(screen.getByText('119 of 240 actions · 49.6%')).toBeInTheDocument()
    expect(forest()).toBe('creek')
    expect(screen.getByRole('button', { name: 'Mark as done: Eat a plant-based lunch' })).toBeInTheDocument()

    // The demo talks to the server only to read the switch and to count three funnel steps, once each.
    await waitFor(() => expect(steps(calls)).toEqual(['demo_start', 'demo_forest_change', 'demo_report_preview']))
    fireEvent.click(screen.getByRole('button', { name: 'Mark as done: Bring your own cup or bottle' }))
    fireEvent.click(screen.getByRole('button', { name: 'Report' }))
    expect(screen.getByText('Interim report · day 12 of 30')).toBeInTheDocument()
    expect(calls.map((c) => `${c.method} ${c.path}`).sort()).toEqual(['GET /business/config', 'POST /business/events', 'POST /business/events', 'POST /business/events'])
    expect(calls.filter((c) => c.body).every((c) => Object.keys(c.body!).join() === 'event')).toBe(true)
  })
})
