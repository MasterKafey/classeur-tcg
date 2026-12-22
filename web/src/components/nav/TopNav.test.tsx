import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';

afterEach(() => vi.unstubAllGlobals());

const ADMIN = { ...ME, roles: ['ROLE_USER', 'ROLE_ADMIN'] };
const main = () => screen.getByRole('navigation', { name: 'Navigation' });

describe('TopNav, lien actif', () => {
  it('marque Extensions sur /extensions/abc et pas Accueil', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/extensions/abc');
    await screen.findByRole('navigation', { name: 'Navigation' });
    expect(within(main()).getByRole('link', { name: 'Extensions' })).toHaveAttribute('aria-current', 'page');
    expect(within(main()).getByRole('link', { name: 'Accueil' })).not.toHaveAttribute('aria-current');
  });

  it('marque seulement Accueil sur /', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/');
    await screen.findByRole('navigation', { name: 'Navigation' });
    expect(within(main()).getByRole('link', { name: 'Accueil' })).toHaveAttribute('aria-current', 'page');
    expect(within(main()).getByRole('link', { name: 'Extensions' })).not.toHaveAttribute('aria-current');
    expect(within(main()).getByRole('link', { name: 'Compte' })).not.toHaveAttribute('aria-current');
  });
});

describe('TopNav, marque', () => {
  it('le logo et « Classeur » mènent à l’accueil', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/compte');
    expect(await screen.findByRole('link', { name: 'Classeur' })).toHaveAttribute('href', '/');
  });
});

describe('TopNav, administration', () => {
  it('est absent pour un non-admin', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/');
    await screen.findByRole('navigation', { name: 'Navigation' });
    expect(within(main()).queryByRole('link', { name: 'Administration' })).toBeNull();
  });

  it('est présent pour un admin', async () => {
    mockApi({ 'GET /api/me': reply.json(ADMIN) });
    renderRoute('/');
    await screen.findByRole('navigation', { name: 'Navigation' });
    expect(within(main()).getByRole('link', { name: 'Administration' })).toHaveAttribute('href', '/admin');
  });
});

describe('Menu du compte', () => {
  async function open() {
    const user = userEvent.setup();
    const api = mockApi({ 'GET /api/me': reply.json(ME), 'POST /api/auth/logout': reply.empty() });
    const view = renderRoute('/');
    const button = await screen.findByRole('button', { name: 'Menu du compte' });
    return { user, api, button, view };
  }

  it('s’ouvre au clic, met le focus sur « Mon compte » et passe aria-expanded à true', async () => {
    const { user, button } = await open();
    expect(button).toHaveAttribute('aria-expanded', 'false');
    expect(button).not.toHaveAttribute('aria-haspopup');
    expect(button).not.toHaveAttribute('aria-controls');
    expect(screen.queryByRole('link', { name: 'Mon compte' })).toBeNull();
    await user.click(button);
    expect(button).toHaveAttribute('aria-expanded', 'true');
    expect(button.getAttribute('aria-controls')).toBe(screen.getByRole('link', { name: 'Mon compte' }).parentElement?.id);
    expect(screen.getByRole('link', { name: 'Mon compte' })).toHaveFocus();
  });

  it('se ferme quand le focus quitte le menu', async () => {
    const { user, button } = await open();
    await user.click(button);
    await user.tab();
    await user.tab();
    await user.tab();
    expect(button).toHaveAttribute('aria-expanded', 'false');
    expect(screen.queryByRole('link', { name: 'Mon compte' })).toBeNull();
  });

  it('reste ouvert quand le focus se perd sans cible (clic Safari sur un bouton)', async () => {
    const { user, button } = await open();
    await user.click(button);
    const link = screen.getByRole('link', { name: 'Mon compte' });
    fireEvent.blur(link, { relatedTarget: null });
    expect(button).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByRole('button', { name: 'Se déconnecter' })).toBeInTheDocument();
  });

  it('s’ouvre au clavier', async () => {
    const { user, button } = await open();
    button.focus();
    await user.keyboard('{Enter}');
    expect(button).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByRole('link', { name: 'Mon compte' })).toHaveFocus();
  });

  it('se ferme avec Échap et rend le focus au bouton', async () => {
    const { user, button } = await open();
    await user.click(button);
    await user.keyboard('{Escape}');
    expect(button).toHaveAttribute('aria-expanded', 'false');
    expect(screen.queryByRole('link', { name: 'Mon compte' })).toBeNull();
    expect(button).toHaveFocus();
  });

  it('se ferme par un clic à l’extérieur', async () => {
    const { user, button } = await open();
    await user.click(button);
    await user.click(document.body);
    expect(button).toHaveAttribute('aria-expanded', 'false');
  });

  it('« Se déconnecter » déconnecte puis redirige vers /connexion', async () => {
    const { user, button, api } = await open();
    await user.click(button);
    await user.click(screen.getByRole('button', { name: 'Se déconnecter' }));
    await waitFor(() => expect(api.called('POST /api/auth/logout')).toHaveLength(1));
    expect(await screen.findByRole('heading', { name: 'Connexion' })).toBeInTheDocument();
  });
});

describe('Menu mobile', () => {
  it('le bouton « Menu » bascule un panneau qui contient tous les liens', async () => {
    const user = userEvent.setup();
    mockApi({ 'GET /api/me': reply.json(ADMIN) });
    renderRoute('/');
    const button = await screen.findByRole('button', { name: 'Menu' });
    expect(button).toHaveAttribute('aria-expanded', 'false');
    expect(screen.queryByTestId('mobile-menu')).toBeNull();
    await user.click(button);
    expect(button).toHaveAttribute('aria-expanded', 'true');
    const panel = screen.getByTestId('mobile-menu');
    for (const name of ['Accueil', 'Extensions', 'Compte', 'Administration']) {
      expect(within(panel).getByRole('link', { name })).toBeInTheDocument();
    }
    await user.click(button);
    expect(button).toHaveAttribute('aria-expanded', 'false');
    expect(screen.queryByTestId('mobile-menu')).toBeNull();
  });

  it('contient « Se déconnecter », qui déconnecte puis redirige vers /connexion', async () => {
    const user = userEvent.setup();
    const api = mockApi({ 'GET /api/me': reply.json(ME), 'POST /api/auth/logout': reply.empty() });
    renderRoute('/');
    await user.click(await screen.findByRole('button', { name: 'Menu' }));
    await user.click(within(screen.getByTestId('mobile-menu')).getByRole('button', { name: 'Se déconnecter' }));
    await waitFor(() => expect(api.called('POST /api/auth/logout')).toHaveLength(1));
    expect(await screen.findByRole('heading', { name: 'Connexion' })).toBeInTheDocument();
  });

  it('se ferme avec Échap et rend le focus au bouton « Menu »', async () => {
    const user = userEvent.setup();
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/');
    const button = await screen.findByRole('button', { name: 'Menu' });
    await user.click(button);
    await user.keyboard('{Escape}');
    expect(screen.queryByTestId('mobile-menu')).toBeNull();
    expect(button).toHaveAttribute('aria-expanded', 'false');
    expect(button).toHaveFocus();
  });

  it('se ferme au clic sur la marque', async () => {
    const user = userEvent.setup();
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/');
    await user.click(await screen.findByRole('button', { name: 'Menu' }));
    await user.click(screen.getByRole('link', { name: 'Classeur' }));
    expect(screen.queryByTestId('mobile-menu')).toBeNull();
  });

  it('se ferme au clic sur un lien du panneau', async () => {
    const user = userEvent.setup();
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/');
    await user.click(await screen.findByRole('button', { name: 'Menu' }));
    await user.click(within(screen.getByTestId('mobile-menu')).getByRole('link', { name: 'Extensions' }));
    expect(screen.queryByTestId('mobile-menu')).toBeNull();
  });
});
