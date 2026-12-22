import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';

afterEach(() => vi.unstubAllGlobals());

describe('Compte', () => {
  it('affiche le nom du compte', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/compte');
    expect(await screen.findByLabelText('Nom affiché')).toHaveValue('Jean');
  });

  it('la suppression demande le mot de passe puis un deuxième clic, sans window.confirm', async () => {
    const confirm = vi.spyOn(window, 'confirm');
    const api = mockApi({
      'GET /api/me': reply.json(ME),
      'POST /api/me/delete': reply.empty(204),
    });
    const { router } = renderRoute('/compte');
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: 'Supprimer mon compte' }));
    expect(api.called('POST /api/me/delete')).toHaveLength(0);

    await user.type(screen.getByLabelText('Mot de passe, pour confirmer'), 'un-mot-de-passe-long');
    expect(api.called('POST /api/me/delete')).toHaveLength(0);
    await user.click(screen.getByRole('button', { name: 'Confirmer la suppression définitive' }));

    await waitFor(() => expect(api.called('POST /api/me/delete')).toHaveLength(1));
    expect(api.called('POST /api/me/delete')[0].body).toEqual({ currentPassword: 'un-mot-de-passe-long' });
    expect(confirm).not.toHaveBeenCalled();
    await waitFor(() => expect(router.state.location.pathname).toBe('/connexion'));
  });

  it('un nouveau mot de passe invalide s’affiche sous son champ, sans message général', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'POST /api/me/password': reply.problem(422, 'validation_failed', [{ field: 'newPassword', code: 'invalid_password' }]),
    });
    renderRoute('/compte');
    const user = userEvent.setup();

    await user.type(await screen.findByLabelText('Mot de passe actuel'), 'un-mot-de-passe-long');
    await user.type(screen.getByLabelText('Nouveau mot de passe'), 'court');
    await user.click(screen.getByRole('button', { name: 'Changer le mot de passe' }));

    expect(await screen.findByText('Le mot de passe doit faire entre 10 et 4096 caractères.')).toBeInTheDocument();
    expect(screen.queryByText('Certains champs sont invalides.')).not.toBeInTheDocument();
  });

  it('enregistre l’export sous le nom envoyé par le serveur (classeur-export.json)', async () => {
    mockApi({ 'GET /api/me': reply.json(ME), 'GET /api/me/export': reply.json({ identity: {} }) });
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() }));
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined);
    renderRoute('/compte');
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: 'Exporter mes données' }));

    await waitFor(() => expect(click).toHaveBeenCalledTimes(1));
    expect((click.mock.contexts[0] as HTMLAnchorElement).download).toBe('classeur-export.json');
    click.mockRestore();
  });

  it('affiche invalid_credentials si le mot de passe de suppression est faux', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'POST /api/me/delete': reply.problem(401, 'invalid_credentials'),
    });
    renderRoute('/compte');
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: 'Supprimer mon compte' }));
    await user.type(screen.getByLabelText('Mot de passe, pour confirmer'), 'faux');
    await user.click(screen.getByRole('button', { name: 'Confirmer la suppression définitive' }));

    expect(await screen.findByText('Identifiants incorrects.')).toBeInTheDocument();
  });
});
