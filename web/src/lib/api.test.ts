import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiError, api, errorMessage, qs } from './api'

afterEach(() => vi.restoreAllMocks())

describe('api client', () => {
  it('sends the CSRF cookie back as a header on writes', async () => {
    document.cookie = 'XSRF-TOKEN=abc%3D'
    const fetch = vi.spyOn(globalThis, 'fetch').mockResolvedValue(new Response(null, { status: 204 }))
    await api('/x', { method: 'POST', body: {} })
    const init = fetch.mock.calls[0][1] as RequestInit
    expect((init.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('abc=')
  })
  it('turns problem details into ApiError with field messages', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(JSON.stringify({ detail: 'Invalid', code: 'validation', fields: { username: 'Taken' } }), { status: 400 }),
    )
    const err = await api('/x').catch((e) => e)
    expect(err).toBeInstanceOf(ApiError)
    expect(err.status).toBe(400)
    expect(errorMessage(err)).toBe('Taken')
  })
  it('builds query strings without empty values', () => {
    expect(qs({ a: 'x', b: '', c: undefined, d: 3 })).toBe('?a=x&d=3')
  })
})
