import { render, screen } from '@testing-library/react';
import { RouterProvider } from 'react-router-dom';
import { describe, expect, it, vi, afterEach } from 'vitest';
import '../i18n';
import { createTestRouter } from './router';
import { apiFetch, ApiError } from '../api/client';

afterEach(() => vi.unstubAllGlobals());

describe('AppShell', () => {
  it('affiche le titre traduit sur /connexion', () => {
    render(<RouterProvider router={createTestRouter(['/connexion'])} />);
    expect(screen.getByRole('heading', { name: 'Connexion' })).toBeInTheDocument();
  });
});

describe('apiFetch', () => {
  it('lève ApiError avec code et violations sur 422 problem+json', async () => {
    const body = {
      type: 'about:blank',
      title: 'Invalid',
      status: 422,
      code: 'validation_failed',
      violations: [{ field: 'email', code: 'invalid_email' }],
    };
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify(body), {
        status: 422,
        headers: { 'Content-Type': 'application/problem+json' },
      }),
    );
    vi.stubGlobal('fetch', fetchMock);

    const error = await apiFetch('/api/x', { method: 'POST', body: { a: 1 } }).catch((e: unknown) => e);

    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({
      status: 422,
      code: 'validation_failed',
      violations: [{ field: 'email', code: 'invalid_email' }],
    });
    const init = fetchMock.mock.calls[0][1];
    expect(init.credentials).toBe('include');
    expect(init.headers['Content-Type']).toBe('application/json');
  });

  it("utilise unknown_error hors problem+json, et résout undefined sur 204", async () => {
    vi.stubGlobal(
      'fetch',
      vi
        .fn()
        .mockResolvedValueOnce(new Response('oops', { status: 500 }))
        .mockResolvedValueOnce(new Response(null, { status: 204 })),
    );
    await expect(apiFetch('/api/x')).rejects.toMatchObject({
      status: 500,
      code: 'unknown_error',
      violations: [],
    });
    await expect(apiFetch('/api/x')).resolves.toBeUndefined();
  });
});
