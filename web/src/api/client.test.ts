import { afterEach, describe, expect, it, vi } from 'vitest';
import { apiFetch, ApiError } from './client';

afterEach(() => vi.unstubAllGlobals());

describe('apiFetch (durcissement)', () => {
  it('résout undefined sur un 2xx au corps vide, pas seulement 204', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('', { status: 200 })));
    await expect(apiFetch('/api/x')).resolves.toBeUndefined();
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('', { status: 202 })));
    await expect(apiFetch('/api/x', { method: 'POST', body: {} })).resolves.toBeUndefined();
  });

  it('analyse un corps JSON non vide', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('{"a":1}', { status: 200 })));
    await expect(apiFetch('/api/x')).resolves.toEqual({ a: 1 });
  });

  it('transforme un échec réseau en ApiError status 0 network_error', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));
    const error = await apiFetch('/api/x').catch((e: unknown) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({ status: 0, code: 'network_error', violations: [] });
  });

  it('envoie Accept: application/json sur toutes les requêtes', async () => {
    const fetchMock = vi.fn().mockResolvedValue(new Response(null, { status: 204 }));
    vi.stubGlobal('fetch', fetchMock);
    await apiFetch('/api/x');
    await apiFetch('/api/x', { method: 'POST', body: { a: 1 } });
    expect(fetchMock.mock.calls[0][1].headers).toMatchObject({ Accept: 'application/json' });
    expect(fetchMock.mock.calls[1][1].headers).toMatchObject({
      Accept: 'application/json',
      'Content-Type': 'application/json',
    });
  });

  it('envoie Content-Type: application/json sans corps sur une requête qui modifie (DELETE), jamais sur un GET', async () => {
    const fetchMock = vi.fn().mockResolvedValue(new Response(null, { status: 204 }));
    vi.stubGlobal('fetch', fetchMock);
    await apiFetch('/api/x', { method: 'DELETE' });
    await apiFetch('/api/x');
    expect(fetchMock.mock.calls[0][1].headers).toMatchObject({ 'Content-Type': 'application/json' });
    expect(fetchMock.mock.calls[0][1].body).toBeUndefined();
    expect(fetchMock.mock.calls[1][1].headers['Content-Type']).toBeUndefined();
  });
});
