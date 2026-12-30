import { act, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';
import { DEMO1, DEMO2, HANDLE, PROFILE, PROFILE_URL } from './profileTestData';

afterEach(() => vi.unstubAllGlobals());

describe('Profil public', () => {
  it('montre le nom affiché, le décompte et une tuile par extension vers son classeur public', async () => {
    mockApi({ [PROFILE_URL]: reply.json(PROFILE) });
    renderRoute(`/u/${HANDLE}`);

    expect(await screen.findByRole('heading', { name: 'Jean Dupont', level: 1 })).toBeInTheDocument();
    expect(screen.getByText('2 extensions · 14 cartes')).toBeInTheDocument();
    const tiles = within(screen.getByRole('list', { name: 'Extensions suivies' })).getAllByRole('listitem');
    expect(tiles).toHaveLength(2);
    expect(screen.getByRole('link', { name: /DEMO1/ })).toHaveAttribute('href', `/u/${HANDLE}/${DEMO1.id}`);
    expect(screen.getByRole('link', { name: /DEMO2/ })).toHaveAttribute('href', `/u/${HANDLE}/${DEMO2.id}`);
    expect(within(tiles[0]).getByText('9 / 12')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Ne plus suivre' })).toBeNull();
  });

  it('une extension pas encore prête garde sa tuile et son statut, sans complétion', async () => {
    mockApi({
      [PROFILE_URL]: reply.json({ ...PROFILE, followedSets: [{ ...DEMO1, status: 'syncing', cardCount: 0, ownedCardCount: 0, cover: [] }] }),
    });
    const { container } = renderRoute(`/u/${HANDLE}`);

    expect(await screen.findByRole('link', { name: /DEMO1/ })).toBeInTheDocument();
    expect(screen.getByText('1 extension · 0 carte')).toBeInTheDocument();
    expect(container.querySelector('.set-tile__fill')).toBeNull();
    expect(container.querySelector('.set-progress__steps')).not.toBeNull();
  });

  it('sans extension suivie : « Aucune extension pour l’instant »', async () => {
    mockApi({ [PROFILE_URL]: reply.json({ ...PROFILE, followedSets: [] }) });
    renderRoute(`/u/${HANDLE}`);

    expect(await screen.findByText("Aucune extension pour l'instant")).toBeInTheDocument();
  });

  it('404 : « Ce profil n’existe pas ou n’est pas public. »', async () => {
    const api = mockApi({ [PROFILE_URL]: reply.problem(404, 'not_found') });
    renderRoute(`/u/${HANDLE}`);

    expect(await screen.findByRole('heading', { name: "Ce profil n'existe pas ou n'est pas public." })).toBeInTheDocument();
    // No retry on a 404.
    expect(api.called(PROFILE_URL)).toHaveLength(1);
  });

  it('le propriétaire d’un profil privé voit le bandeau d’aperçu', async () => {
    mockApi({ 'GET /api/me': reply.json({ ...ME, handle: HANDLE, profilePublic: false }), [PROFILE_URL]: reply.json(PROFILE) });
    renderRoute(`/u/${HANDLE}`);

    expect(await screen.findByText('Ton profil est privé : toi seul le vois.')).toBeInTheDocument();
  });

  it('un autre compte connecté ne voit pas le bandeau', async () => {
    mockApi({ 'GET /api/me': reply.json(ME), [PROFILE_URL]: reply.json(PROFILE) });
    renderRoute(`/u/${HANDLE}`);

    expect(await screen.findByRole('heading', { name: 'Jean Dupont', level: 1 })).toBeInTheDocument();
    expect(screen.queryByText('Ton profil est privé : toi seul le vois.')).toBeNull();
  });
});

describe('En-tête des pages publiques', () => {
  it('sans session : logo, « Classeur » et « Se connecter »', async () => {
    mockApi({ [PROFILE_URL]: reply.json(PROFILE) });
    const { container } = renderRoute(`/u/${HANDLE}`);

    const login = await screen.findByRole('link', { name: 'Se connecter' });
    expect(login).toHaveAttribute('href', `/connexion?retour=${encodeURIComponent(`/u/${HANDLE}`)}`);
    const header = container.querySelector('header.topnav') as HTMLElement;
    expect(within(header).getByText('Classeur')).toBeInTheDocument();
    expect(header.querySelector('.logo')).not.toBeNull();
    expect(screen.queryByRole('navigation', { name: 'Navigation' })).toBeNull();
  });

  it('connecté : la barre habituelle', async () => {
    mockApi({ 'GET /api/me': reply.json(ME), [PROFILE_URL]: reply.json(PROFILE) });
    renderRoute(`/u/${HANDLE}`);

    const nav = await screen.findByRole('navigation', { name: 'Navigation' });
    expect(within(nav).getByRole('link', { name: 'Extensions' })).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Se connecter' })).toBeNull();
  });
});

describe('Profil public déjà affiché, rechargement', () => {
  it('une erreur autre que 404 garde la page affichée, sans nouvel essai sur un 429', async () => {
    let answer = reply.json(PROFILE);
    const api = mockApi({ [PROFILE_URL]: () => answer });
    const { queryClient } = renderRoute(`/u/${HANDLE}`);
    expect(await screen.findByRole('heading', { name: 'Jean Dupont', level: 1 })).toBeInTheDocument();

    answer = reply.problem(429, 'too_many_requests');
    await act(() => queryClient.refetchQueries({ queryKey: ['public-profile', HANDLE] }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de tentatives');
    expect(screen.getByRole('heading', { name: 'Jean Dupont', level: 1 })).toBeInTheDocument();
    expect(api.called(PROFILE_URL)).toHaveLength(2);
  });

  it('un 404 au rechargement (profil repassé en privé) affiche la page introuvable', async () => {
    let answer = reply.json(PROFILE);
    mockApi({ [PROFILE_URL]: () => answer });
    const { queryClient } = renderRoute(`/u/${HANDLE}`);
    expect(await screen.findByRole('heading', { name: 'Jean Dupont', level: 1 })).toBeInTheDocument();

    answer = reply.problem(404, 'not_found');
    await act(() => queryClient.refetchQueries({ queryKey: ['public-profile', HANDLE] }));

    expect(await screen.findByRole('heading', { name: "Ce profil n'existe pas ou n'est pas public." })).toBeInTheDocument();
  });
});
