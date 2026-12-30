import { screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../test-utils';
import { apiFetch, ApiError } from '../api/client';

afterEach(() => vi.unstubAllGlobals());

describe('AppShell', () => {
  it('affiche le titre traduit sur /connexion', () => {
    mockApi({});
    renderRoute('/connexion');
    expect(screen.getByRole('heading', { name: 'Connexion' })).toBeInTheDocument();
  });
});

describe('Mention légale', () => {
  const NOTICE =
    'Classeur est un projet personnel non officiel, sans lien avec Konami, Wizards of the Coast, Nintendo, The Pokémon Company, WeirdCo ni CD PROJEKT RED. Les images de cartes appartiennent à leurs ayants droit.';

  it('s’affiche en pied de page des écrans connectés', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/compte');
    await screen.findByLabelText('Nom affiché');
    expect(screen.getByRole('contentinfo')).toHaveTextContent(NOTICE);
  });

  it('s’affiche aussi sur les pages de connexion', () => {
    mockApi({});
    renderRoute('/connexion');
    expect(screen.getByRole('contentinfo')).toHaveTextContent(NOTICE);
  });

  it('crédite Deckodex pour les données Cyberpunk TCG', () => {
    mockApi({});
    renderRoute('/connexion');
    const footer = screen.getByRole('contentinfo');
    expect(footer).toHaveTextContent('Données Cyberpunk TCG : Deckodex');
    const link = within(footer).getByRole('link', { name: 'Deckodex' });
    expect(link).toHaveAttribute('href', 'https://deckodex.com/developers');
    expect(link).toHaveAttribute('target', '_blank');
    expect(link).toHaveAttribute('rel', 'noopener noreferrer');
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

  it('utilise unknown_error hors problem+json, et résout undefined sur 204', async () => {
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
