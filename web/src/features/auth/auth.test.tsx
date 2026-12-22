import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';

afterEach(() => vi.unstubAllGlobals());

describe('Inscription', () => {
  it('affiche « Vérifie ta boîte mail » après envoi', async () => {
    const api = mockApi({ 'POST /api/auth/register': reply.empty(202) });
    renderRoute('/inscription');
    const user = userEvent.setup();

    await user.type(screen.getByLabelText('Adresse e-mail'), 'jean@exemple.fr');
    await user.type(screen.getByLabelText('Nom affiché'), 'Jean');
    await user.type(screen.getByLabelText(/Mot de passe/), 'un-mot-de-passe-long');
    await user.click(screen.getByRole('button', { name: 'Créer mon compte' }));

    expect(await screen.findByText('Vérifie ta boîte mail')).toBeInTheDocument();
    expect(api.called('POST /api/auth/register')[0].body).toMatchObject({
      email: 'jean@exemple.fr',
      displayName: 'Jean',
      cardLanguage: 'fr',
    });
  });

  it('affiche invalid_password sous le champ mot de passe', async () => {
    mockApi({
      'POST /api/auth/register': reply.problem(422, 'validation_failed', [{ field: 'password', code: 'invalid_password' }]),
    });
    renderRoute('/inscription');
    const user = userEvent.setup();

    await user.type(screen.getByLabelText('Adresse e-mail'), 'jean@exemple.fr');
    await user.type(screen.getByLabelText('Nom affiché'), 'Jean');
    await user.type(screen.getByLabelText(/Mot de passe/), 'court');
    await user.click(screen.getByRole('button', { name: 'Créer mon compte' }));

    const message = await screen.findByText('Le mot de passe doit faire de 10 à 4096 caractères (4096 octets au plus).');
    expect(screen.getByLabelText(/Mot de passe/)).toHaveAccessibleDescription(message.textContent ?? '');
    expect(screen.queryByText('Vérifie ta boîte mail')).not.toBeInTheDocument();
  });
});

describe('Connexion', () => {
  it('propose de renvoyer l’e-mail quand le compte n’est pas confirmé', async () => {
    const api = mockApi({
      'POST /api/auth/login': reply.problem(403, 'email_not_confirmed'),
      'POST /api/auth/resend-confirmation': reply.empty(202),
    });
    renderRoute('/connexion');
    const user = userEvent.setup();

    await user.type(screen.getByLabelText('Adresse e-mail'), 'jean@exemple.fr');
    await user.type(screen.getByLabelText('Mot de passe'), 'un-mot-de-passe-long');
    await user.click(screen.getByRole('button', { name: 'Se connecter' }));

    expect(await screen.findByText("Ton adresse e-mail n'est pas encore confirmée.")).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: "Renvoyer l'e-mail" }));

    expect(await screen.findByText(/E-mail renvoyé/)).toBeInTheDocument();
    expect(api.called('POST /api/auth/resend-confirmation')[0].body).toEqual({ email: 'jean@exemple.fr' });
  });

  it('désactive « Se connecter » et le marque occupé tant que la requête est en cours', async () => {
    mockApi({ 'POST /api/auth/login': () => new Promise(() => {}) });
    renderRoute('/connexion');
    const user = userEvent.setup();

    await user.type(screen.getByLabelText('Adresse e-mail'), 'jean@exemple.fr');
    await user.type(screen.getByLabelText('Mot de passe'), 'un-mot-de-passe-long');
    await user.click(screen.getByRole('button', { name: 'Se connecter' }));

    const button = await screen.findByRole('button', { name: 'Se connecter' });
    await waitFor(() => expect(button).toHaveAttribute('aria-busy', 'true'));
    expect(button).toBeDisabled();
  });

  it('redirige vers le chemin « retour » après succès', async () => {
    let loggedIn = false;
    mockApi({
      'GET /api/me': () => (loggedIn ? reply.json(ME) : reply.problem(401, 'unauthenticated')),
      'POST /api/auth/login': () => {
        loggedIn = true;
        return reply.json(ME);
      },
    });
    const { router } = renderRoute('/connexion?retour=%2Fcompte');
    const user = userEvent.setup();

    await user.type(await screen.findByLabelText('Adresse e-mail'), 'jean@exemple.fr');
    await user.type(screen.getByLabelText('Mot de passe'), 'un-mot-de-passe-long');
    await user.click(screen.getByRole('button', { name: 'Se connecter' }));

    await waitFor(() => expect(router.state.location.pathname).toBe('/compte'));
  });

  it('ignore un « retour » vers un autre site', async () => {
    mockApi({ 'POST /api/auth/login': reply.json(ME) });
    const { router } = renderRoute('/connexion?retour=%2F%2Fevil.example');
    const user = userEvent.setup();

    await user.type(await screen.findByLabelText('Adresse e-mail'), 'jean@exemple.fr');
    await user.type(screen.getByLabelText('Mot de passe'), 'un-mot-de-passe-long');
    await user.click(screen.getByRole('button', { name: 'Se connecter' }));

    await waitFor(() => expect(router.state.location.pathname).toBe('/'));
  });
});

describe('RequireAuth', () => {
  it('redirige un visiteur vers /connexion?retour=…', async () => {
    mockApi({});
    const { router } = renderRoute('/compte');
    await waitFor(() => expect(router.state.location.pathname).toBe('/connexion'));
    expect(router.state.location.search).toBe('?retour=%2Fcompte');
  });

  it('affiche l’accueil à un utilisateur connecté', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/collection/followed-sets': reply.json([]),
      'GET /api/collection/progress': reply.json([]),
    });
    renderRoute('/');
    expect(await screen.findByText('Ton classeur est vide.')).toBeInTheDocument();
  });
});

describe('Confirmation de l’e-mail', () => {
  it('confirme avec le jeton de l’URL et propose la connexion', async () => {
    const api = mockApi({ 'POST /api/auth/confirm-email': reply.empty(204) });
    renderRoute('/confirmer-email?token=abc123');

    expect(await screen.findByText(/Ton adresse est confirmée/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Aller à la connexion' })).toHaveAttribute('href', '/connexion');
    expect(api.called('POST /api/auth/confirm-email')).toHaveLength(1);
    expect(api.called('POST /api/auth/confirm-email')[0].body).toEqual({ token: 'abc123' });
  });

  it('invalid_token : message et formulaire de renvoi', async () => {
    const api = mockApi({
      'POST /api/auth/confirm-email': reply.problem(400, 'invalid_token'),
      'POST /api/auth/resend-confirmation': reply.empty(202),
    });
    renderRoute('/confirmer-email?token=perime');
    const user = userEvent.setup();

    expect(await screen.findByText('Ce lien est invalide ou expiré.')).toBeInTheDocument();
    await user.type(screen.getByLabelText('Adresse e-mail'), 'jean@exemple.fr');
    await user.click(screen.getByRole('button', { name: "Renvoyer l'e-mail" }));

    expect(await screen.findByText(/nouvel e-mail vient d'être envoyé/)).toBeInTheDocument();
    expect(api.called('POST /api/auth/resend-confirmation')).toHaveLength(1);
  });
});

describe('Mot de passe oublié et réinitialisation', () => {
  it('demande le lien sans révéler l’existence du compte', async () => {
    mockApi({ 'POST /api/auth/password-reset/request': reply.empty(202) });
    renderRoute('/mot-de-passe-oublie');
    const user = userEvent.setup();

    await user.type(screen.getByLabelText('Adresse e-mail'), 'inconnu@exemple.fr');
    await user.click(screen.getByRole('button', { name: 'Envoyer le lien' }));

    expect(await screen.findByText(/Si un compte existe pour cette adresse/)).toBeInTheDocument();
  });

  it('choisit un nouveau mot de passe avec le jeton', async () => {
    const api = mockApi({ 'POST /api/auth/password-reset/confirm': reply.empty(204) });
    renderRoute('/reinitialiser-mot-de-passe?token=tok');
    const user = userEvent.setup();

    await user.type(screen.getByLabelText('Nouveau mot de passe'), 'un-autre-mot-de-passe');
    await user.click(screen.getByRole('button', { name: 'Changer le mot de passe' }));

    expect(await screen.findByText(/Ton mot de passe a été changé/)).toBeInTheDocument();
    expect(api.called('POST /api/auth/password-reset/confirm')[0].body).toEqual({
      token: 'tok',
      password: 'un-autre-mot-de-passe',
    });
  });

  it('un double clic n’appelle l’API qu’une fois', async () => {
    const api = mockApi({ 'POST /api/auth/password-reset/confirm': reply.empty(204) });
    renderRoute('/reinitialiser-mot-de-passe?token=tok');
    const user = userEvent.setup();

    await user.type(screen.getByLabelText('Nouveau mot de passe'), 'un-autre-mot-de-passe');
    await user.dblClick(screen.getByRole('button', { name: 'Changer le mot de passe' }));

    expect(await screen.findByText(/Ton mot de passe a été changé/)).toBeInTheDocument();
    expect(api.called('POST /api/auth/password-reset/confirm')).toHaveLength(1);
  });

  it('sans jeton, affiche le lien invalide et renvoie vers « mot de passe oublié »', async () => {
    const api = mockApi({});
    renderRoute('/reinitialiser-mot-de-passe');

    expect(await screen.findByText('Ce lien est invalide ou expiré.')).toBeInTheDocument();
    expect(screen.queryByLabelText('Nouveau mot de passe')).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Recevoir un nouveau lien' })).toHaveAttribute('href', '/mot-de-passe-oublie');
    expect(api.called('POST /api/auth/password-reset/confirm')).toHaveLength(0);
  });

  it('retire le jeton de l’adresse mais l’envoie à l’API', async () => {
    const api = mockApi({ 'POST /api/auth/password-reset/confirm': reply.empty(204) });
    const { router } = renderRoute('/reinitialiser-mot-de-passe?token=secret');
    const user = userEvent.setup();

    await waitFor(() => expect(router.state.location.search).toBe(''));
    await user.type(screen.getByLabelText('Nouveau mot de passe'), 'un-autre-mot-de-passe');
    await user.click(screen.getByRole('button', { name: 'Changer le mot de passe' }));

    await screen.findByText(/Ton mot de passe a été changé/);
    expect(api.called('POST /api/auth/password-reset/confirm')[0].body).toMatchObject({ token: 'secret' });
  });
});

describe('Jeton de confirmation retiré de l’adresse', () => {
  it('confirme puis efface le jeton de l’URL', async () => {
    const api = mockApi({ 'POST /api/auth/confirm-email': reply.empty(204) });
    const { router } = renderRoute('/confirmer-email?token=secret');

    await screen.findByText(/Ton adresse est confirmée/);
    expect(router.state.location.search).toBe('');
    expect(router.state.location.pathname).toBe('/confirmer-email');
    expect(api.called('POST /api/auth/confirm-email')[0].body).toEqual({ token: 'secret' });
  });
});

describe('Corrections des écrans de compte', () => {
  it('le bouton de connexion redevient disponible après un succès', async () => {
    const api = mockApi({ 'POST /api/auth/login': reply.json(ME) });
    renderRoute('/connexion?retour=/connexion');
    const user = userEvent.setup();

    await user.type(screen.getByLabelText('Adresse e-mail'), 'jean@exemple.fr');
    await user.type(screen.getByLabelText('Mot de passe'), 'un-mot-de-passe-long');
    await user.click(screen.getByRole('button', { name: 'Se connecter' }));

    await waitFor(() => expect(api.called('POST /api/auth/login')).toHaveLength(1));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Se connecter' })).toBeEnabled());
  });

  it('« Mot de passe oublié » retire la confirmation d’un envoi précédent quand le suivant échoue', async () => {
    let calls = 0;
    mockApi({
      'POST /api/auth/password-reset/request': () => (++calls === 1 ? reply.empty(202) : reply.problem(429, 'too_many_requests')),
    });
    renderRoute('/mot-de-passe-oublie');
    const user = userEvent.setup();

    await user.type(screen.getByLabelText('Adresse e-mail'), 'jean@exemple.fr');
    await user.click(screen.getByRole('button', { name: 'Envoyer le lien' }));
    expect(await screen.findByText(/Si un compte existe pour cette adresse/)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Envoyer le lien' }));
    expect(await screen.findByRole('alert')).toBeInTheDocument();
    expect(screen.queryByText(/Si un compte existe pour cette adresse/)).not.toBeInTheDocument();
  });

  it('la confirmation d’envoi est dans une zone annoncée présente dès l’affichage', () => {
    mockApi({});
    renderRoute('/mot-de-passe-oublie');
    expect(screen.getByRole('status')).toHaveAttribute('aria-live', 'polite');
  });
});
