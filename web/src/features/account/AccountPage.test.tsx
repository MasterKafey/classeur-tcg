import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';
import { ME_KEY } from '../auth/useSession';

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

  it('liste mes propositions de noms', async () => {
    const row = {
      id: '0197c4e0-1111-7000-a000-000000000001',
      cardId: '0197c4e0-0000-7000-9000-000000000001',
      setId: '0197c4e0-0000-7000-8000-000000000001',
      setCode: 'MAMO',
      cardNumber: '001',
      language: 'fr',
      currentName: null,
      englishName: 'Mistwarden Sentinel',
      proposedName: 'Sentinelle de la Brume',
      status: 'accepted',
      proposedBy: ME.id,
      proposedByName: null,
      proposedAt: '2026-12-20T10:00:00+00:00',
      decidedAt: '2026-12-21T10:00:00+00:00',
      acceptedName: 'Sentinelle de la Brume',
    };
    mockApi({ 'GET /api/me': reply.json(ME), 'GET /api/me/name-corrections': reply.json([row]) });
    renderRoute('/compte');

    const section = (await screen.findByRole('heading', { name: 'Mes propositions' })).closest('section') as HTMLElement;
    const item = await within(section).findByRole('listitem');
    expect(item).toHaveTextContent('MAMO 001 — Mistwarden Sentinel');
    expect(item).toHaveTextContent('Français');
    expect(item).toHaveTextContent('Sentinelle de la Brume');
    expect(item).toHaveTextContent('Acceptée');
  });

  it('affiche « Aucune proposition » sans proposition', async () => {
    mockApi({ 'GET /api/me': reply.json(ME), 'GET /api/me/name-corrections': reply.json([]) });
    renderRoute('/compte');

    expect(await screen.findByText('Aucune proposition')).toBeInTheDocument();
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

    expect(await screen.findByText('Le mot de passe doit faire de 10 à 4096 caractères (4096 octets au plus).')).toBeInTheDocument();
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

  it('marque « Exporter mes données » occupé pendant l’export', async () => {
    mockApi({ 'GET /api/me': reply.json(ME), 'GET /api/me/export': () => new Promise(() => {}) });
    renderRoute('/compte');
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: 'Exporter mes données' }));

    const button = screen.getByRole('button', { name: 'Exporter mes données' });
    await waitFor(() => expect(button).toHaveAttribute('aria-busy', 'true'));
    expect(button).toBeDisabled();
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

  it('le formulaire de profil se réinitialise quand l’utilisateur change, pas quand il enregistre', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'PATCH /api/me': (body) => reply.json({ ...ME, ...(body as object) }),
      'GET /api/me/name-corrections': reply.json([]),
    });
    const { queryClient } = renderRoute('/compte');
    const user = userEvent.setup();

    const name = await screen.findByLabelText('Nom affiché');
    await user.clear(name);
    await user.type(name, 'Jeanne');
    await user.click(within(name.closest('form') as HTMLElement).getByRole('button', { name: 'Enregistrer' }));
    await screen.findByText('Profil enregistré.');
    expect(screen.getByLabelText('Nom affiché')).toHaveValue('Jeanne');

    act(() => queryClient.setQueryData(ME_KEY, { ...ME, id: 'autre-utilisateur', displayName: 'Marie' }));
    await waitFor(() => expect(screen.getByLabelText('Nom affiché')).toHaveValue('Marie'));
    expect(screen.queryByText('Profil enregistré.')).not.toBeInTheDocument();
  });

  it('« Mes propositions » annonce le chargement puis l’erreur', async () => {
    let fail!: () => void;
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/me/name-corrections': () =>
        new Promise((resolve) => {
          fail = () => resolve(reply.problem(500, 'internal_error'));
        }),
    });
    renderRoute('/compte');

    const heading = await screen.findByRole('heading', { name: 'Mes propositions' });
    const section = heading.closest('section') as HTMLElement;
    expect(within(section).getByText('Chargement…')).toBeInTheDocument();

    fail();
    expect(await within(section).findByRole('alert')).toHaveTextContent('Erreur du serveur. Réessaie plus tard.');
    expect(within(section).queryByText('Chargement…')).not.toBeInTheDocument();
  });
});

describe('Compte — Profil public', () => {
  const section = async () => (await screen.findByRole('heading', { name: 'Profil public' })).closest('section') as HTMLElement;

  it('montre le pseudo, l’aperçu de l’adresse, l’interrupteur et le lien vers le profil', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/compte');
    const profile = await section();

    expect(within(profile).getByLabelText('Pseudo')).toHaveValue('jean');
    expect(within(profile).getByText(`${location.origin}/u/jean`)).toBeInTheDocument();
    expect(within(profile).getByRole('switch', { name: 'Rendre mon profil public' })).not.toBeChecked();
    expect(within(profile).getByRole('link', { name: 'Voir mon profil' })).toHaveAttribute('href', '/u/jean');
  });

  it('l’aperçu suit le pseudo saisi ; enregistrer envoie le pseudo et le réglage', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ME),
      'PATCH /api/me': (body) => reply.json({ ...ME, ...(body as object) }),
    });
    renderRoute('/compte');
    const user = userEvent.setup();
    const profile = await section();

    const handle = within(profile).getByLabelText('Pseudo');
    await user.clear(handle);
    await user.type(handle, 'mon-pseudo');
    expect(within(profile).getByText(`${location.origin}/u/mon-pseudo`)).toBeInTheDocument();
    await user.click(within(profile).getByRole('switch', { name: 'Rendre mon profil public' }));
    await user.click(within(profile).getByRole('button', { name: 'Enregistrer' }));

    await waitFor(() => expect(api.called('PATCH /api/me')).toHaveLength(1));
    expect(api.called('PATCH /api/me')[0].body).toEqual({ handle: 'mon-pseudo', profilePublic: true });
    expect(await within(profile).findByRole('status')).toHaveTextContent('Profil public enregistré.');
    expect(within(profile).getByRole('link', { name: 'Voir mon profil' })).toHaveAttribute('href', '/u/mon-pseudo');
  });

  it('un pseudo déjà pris (409) s’affiche sous le champ', async () => {
    mockApi({ 'GET /api/me': reply.json(ME), 'PATCH /api/me': reply.problem(409, 'handle_taken') });
    renderRoute('/compte');
    const user = userEvent.setup();
    const profile = await section();

    await user.click(within(profile).getByRole('button', { name: 'Enregistrer' }));
    expect(await within(profile).findByText('Ce pseudo est déjà pris.')).toBeInTheDocument();
    expect(within(profile).getByRole('textbox', { name: /^Pseudo/ })).toHaveAttribute('aria-invalid', 'true');
  });

  it('un pseudo invalide (422) s’affiche sous le champ', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'PATCH /api/me': reply.problem(422, 'validation_failed', [{ field: 'handle', code: 'invalid_handle' }]),
    });
    renderRoute('/compte');
    const user = userEvent.setup();
    const profile = await section();

    await user.click(within(profile).getByRole('button', { name: 'Enregistrer' }));
    expect(await within(profile).findByText(/Le pseudo doit faire de 3 à 30 caractères/)).toBeInTheDocument();
  });

  it('« Copier l’adresse » copie l’adresse complète du profil', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/compte');
    const user = userEvent.setup();
    const profile = await section();

    await user.click(within(profile).getByRole('button', { name: "Copier l'adresse" }));
    expect(await navigator.clipboard.readText()).toBe(`${location.origin}/u/jean`);
    expect(await within(profile).findByText('Adresse copiée.')).toBeInTheDocument();
  });
  it('le pseudo saisi passe en minuscules', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/compte');
    const user = userEvent.setup();
    const profile = await section();

    const handle = within(profile).getByLabelText('Pseudo');
    await user.clear(handle);
    await user.type(handle, 'Manuel');
    expect(handle).toHaveValue('manuel');
    expect(within(profile).getByText(`${location.origin}/u/manuel`)).toBeInTheDocument();
  });

  it('l’interrupteur précise qu’il ne s’applique qu’à l’enregistrement', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/compte');
    const profile = await section();

    expect(within(profile).getByRole('switch', { name: 'Rendre mon profil public' })).toHaveAccessibleDescription(
      "Pris en compte à l'enregistrement.",
    );
  });

  it('copier et voir le profil sont indisponibles tant que le pseudo saisi n’est pas enregistré', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    renderRoute('/compte');
    const user = userEvent.setup();
    const profile = await section();

    await user.type(within(profile).getByLabelText('Pseudo'), '-2');
    expect(within(profile).getByRole('button', { name: "Copier l'adresse" })).toBeDisabled();
    expect(within(profile).queryByRole('link', { name: 'Voir mon profil' })).toBeNull();
    expect(within(profile).getByText('Voir mon profil')).toHaveAttribute('aria-disabled', 'true');

    await user.type(within(profile).getByLabelText('Pseudo'), '{Backspace}{Backspace}');
    expect(within(profile).getByRole('button', { name: "Copier l'adresse" })).toBeEnabled();
    expect(within(profile).getByRole('link', { name: 'Voir mon profil' })).toHaveAttribute('href', '/u/jean');
  });
});
