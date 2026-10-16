/** Thin fetch wrapper: same-origin cookies, Spring's SPA CSRF header, RFC 9457 problem details as errors. */

export class ApiError extends Error {
  status: number
  code?: string
  fields?: Record<string, string>

  constructor(status: number, message: string, code?: string, fields?: Record<string, string>) {
    super(message)
    this.status = status
    this.code = code
    this.fields = fields
  }
}

function csrfToken(): string | undefined {
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)
  return match ? decodeURIComponent(match[1]) : undefined
}

type Options = {
  method?: string
  body?: unknown
  headers?: Record<string, string>
  raw?: BodyInit
}

export async function api<T = void>(path: string, opts: Options = {}): Promise<T> {
  const method = opts.method ?? (opts.body !== undefined || opts.raw !== undefined ? 'POST' : 'GET')
  const headers: Record<string, string> = { Accept: 'application/json', ...opts.headers }
  if (method !== 'GET') {
    const token = csrfToken()
    if (token) headers['X-XSRF-TOKEN'] = token
  }
  let body: BodyInit | undefined = opts.raw
  if (opts.body !== undefined) {
    headers['Content-Type'] = 'application/json'
    body = JSON.stringify(opts.body)
  }
  const res = await fetch(`/api/v1${path}`, { method, headers, body, credentials: 'same-origin' })
  if (res.status === 204) return undefined as T
  const text = await res.text()
  const data = text ? safeJson(text) : undefined
  if (!res.ok) {
    const d = (data ?? {}) as { detail?: string; title?: string; code?: string; fields?: Record<string, string> }
    const message = d.detail || d.title || (res.status === 429 ? 'Too many requests, slow down a little' : `Request failed (${res.status})`)
    throw new ApiError(res.status, message, d.code, d.fields)
  }
  return data as T
}

function safeJson(text: string): unknown {
  try {
    return JSON.parse(text)
  } catch {
    return undefined
  }
}

export const get = <T>(path: string) => api<T>(path)
export const post = <T = void>(path: string, body?: unknown, headers?: Record<string, string>) =>
  api<T>(path, { method: 'POST', body: body ?? {}, headers })
export const put = <T = void>(path: string, body?: unknown) => api<T>(path, { method: 'PUT', body: body ?? {} })
export const patch = <T = void>(path: string, body: unknown) => api<T>(path, { method: 'PATCH', body })
export const del = <T = void>(path: string, body?: unknown) => api<T>(path, { method: 'DELETE', body })

export function errorMessage(e: unknown): string {
  if (e instanceof ApiError) {
    if (e.fields && Object.keys(e.fields).length) return Object.values(e.fields).join('. ')
    return e.message
  }
  if (e instanceof Error) return e.message
  return 'Something went wrong'
}

export function qs(params: Record<string, string | number | boolean | undefined | null>): string {
  const s = new URLSearchParams()
  for (const [k, v] of Object.entries(params)) {
    if (v !== undefined && v !== null && v !== '') s.set(k, String(v))
  }
  const str = s.toString()
  return str ? `?${str}` : ''
}
