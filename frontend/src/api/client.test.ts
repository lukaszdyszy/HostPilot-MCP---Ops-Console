import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiError, apiGet } from './client'

describe('apiGet', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('zwraca sparsowany JSON przy odpowiedzi 2xx', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(JSON.stringify({ ok: true }), { status: 200 })))
    await expect(apiGet<{ ok: boolean }>('/health')).resolves.toEqual({ ok: true })
  })

  it('rzuca ApiError przy odpowiedzi błędu', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('', { status: 403 })))
    await expect(apiGet('/services')).rejects.toBeInstanceOf(ApiError)
  })
})
