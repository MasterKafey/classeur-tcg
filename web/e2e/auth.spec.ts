import { expect, test } from './csp';
import { CONFIRM_LINK, RESET_LINK, waitForLink } from './mailpit';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const email = `e2e-${run}@exemple.fr`;
const name = `Testeur ${run}`;
const password = 'mot-de-passe-initial-1';
const newPassword = 'mot-de-passe-nouveau-2';

test('inscription, confirmation, connexion, réinitialisation puis suppression du compte', async ({ page }) => {
  // Inscription
  await page.goto('/inscription');
  await page.getByLabel('Adresse e-mail').fill(email);
  await page.getByLabel('Nom affiché').fill(name);
  await page.getByLabel(/Mot de passe/).fill(password);
  await page.getByRole('button', { name: 'Créer mon compte' }).click();
  await expect(page.getByText('Vérifie ta boîte mail')).toBeVisible();

  // Confirmation par le lien de l'e-mail
  const confirmLink = await waitForLink(email, CONFIRM_LINK);
  await page.goto(confirmLink);
  await expect(page.getByText(/Ton adresse est confirmée/)).toBeVisible();

  // Connexion
  await page.getByRole('link', { name: 'Aller à la connexion' }).click();
  await expect(page.getByRole('heading', { name: 'Connexion' })).toBeVisible();
  await page.getByLabel('Adresse e-mail').fill(email);
  await page.getByLabel('Mot de passe').fill(password);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await expect(page.getByText('Ton classeur est vide.')).toBeVisible();

  // Le compte affiche le nom
  await page.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Compte', exact: true }).click();
  await expect(page.getByLabel('Nom affiché')).toHaveValue(name);

  // Mot de passe oublié
  await page.getByRole('button', { name: 'Menu du compte' }).click();
  await page.getByRole('button', { name: 'Se déconnecter' }).click();
  await expect(page).toHaveURL(/\/connexion/);
  await page.getByRole('link', { name: 'Mot de passe oublié ?' }).click();
  await expect(page.getByRole('heading', { name: 'Mot de passe oublié' })).toBeVisible();
  await page.getByLabel('Adresse e-mail').fill(email);
  await page.getByRole('button', { name: 'Envoyer le lien' }).click();
  await expect(page.getByText(/Si un compte existe pour cette adresse/)).toBeVisible();

  const resetLink = await waitForLink(email, RESET_LINK);
  await page.goto(resetLink);
  await page.getByLabel('Nouveau mot de passe').fill(newPassword);
  await page.getByRole('button', { name: 'Changer le mot de passe' }).click();
  await expect(page.getByText(/Ton mot de passe a été changé/)).toBeVisible();

  // Connexion avec le nouveau mot de passe (l'ancien est refusé)
  await page.getByRole('link', { name: 'Aller à la connexion' }).click();
  await expect(page.getByRole('heading', { name: 'Connexion' })).toBeVisible();
  await page.getByLabel('Adresse e-mail').fill(email);
  await page.getByLabel('Mot de passe').fill(password);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await expect(page.getByText('Identifiants incorrects.')).toBeVisible();
  await page.getByLabel('Mot de passe').fill(newPassword);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await expect(page.getByText('Ton classeur est vide.')).toBeVisible();

  // Suppression du compte (deux étapes), puis connexion refusée
  await page.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Compte', exact: true }).click();
  await page.getByRole('button', { name: 'Supprimer mon compte' }).click();
  await page.getByLabel('Mot de passe, pour confirmer').fill(newPassword);
  await page.getByRole('button', { name: 'Confirmer la suppression définitive' }).click();
  await expect(page).toHaveURL(/\/connexion/);

  await page.getByLabel('Adresse e-mail').fill(email);
  await page.getByLabel('Mot de passe').fill(newPassword);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await expect(page.getByText('Identifiants incorrects.')).toBeVisible();
});

test('une page protégée renvoie vers la connexion avec le chemin de retour', async ({ page }) => {
  await page.goto('/compte');
  await expect(page).toHaveURL(/\/connexion\?retour=%2Fcompte/);
});

test('pas de défilement horizontal à 375 px', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 800 });
  for (const path of ['/connexion', '/inscription']) {
    await page.goto(path);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
  }
});
