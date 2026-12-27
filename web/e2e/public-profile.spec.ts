import { expect, test } from '@playwright/test';
import { followDemo1UntilReady, registerAndLogin, unfollowDemo1 } from './catalog-helpers';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const email = `e2e-profile-${run}@exemple.fr`;
const password = 'mot-de-passe-profil-1';
const handle = `e2e-${run}`;

test.skip(process.env.E2E_CATALOG_FIXTURE !== '1', 'La pile doit tourner avec CATALOG_SOURCE=fixture.');

// Le compte ne suit plus DEMO1 à la fin, comme au parcours de la collection.
test.afterEach(async ({ page }) => {
  await unfollowDemo1(page);
});

test('profil public : un visiteur sans session voit le classeur en lecture seule, puis plus rien une fois privé', async ({
  page,
  browser,
  baseURL,
}) => {
  test.setTimeout(120_000);

  await registerAndLogin(page, { email, displayName: `Profil ${run}`, password });
  const followed = await followDemo1UntilReady(page);

  // Ajout rapide de deux cartes sur DEMO1
  await followed.getByRole('link', { name: /DEMO1/ }).click();
  await expect(page).toHaveURL(/\/extensions\/[0-9a-f-]{36}$/);
  await page.getByRole('button', { name: 'Ajout rapide' }).click();
  const dialog = page.getByRole('dialog', { name: 'Ajout rapide' });
  await dialog.getByLabel('Cartes à ajouter').fill('001+002');
  await expect(dialog.getByText('2 exemplaires à ajouter')).toBeVisible();
  await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();
  await expect(page.getByRole('status', { name: 'Notifications' }).getByText('2 exemplaires ajoutés')).toBeVisible();
  await dialog.getByRole('button', { name: 'Fermer', exact: true }).click();

  // Mon compte : pseudo choisi, profil rendu public
  await page.goto('/compte');
  const section = page.getByRole('region', { name: 'Profil public' });
  await section.getByRole('textbox', { name: /^Pseudo/ }).fill(handle);
  await section.getByRole('switch', { name: 'Rendre mon profil public' }).check();
  await section.getByRole('button', { name: 'Enregistrer' }).click();
  await expect(section.getByText('Profil public enregistré.')).toBeVisible();
  await expect(section.getByRole('link', { name: 'Voir mon profil' })).toHaveAttribute('href', `/u/${handle}`);

  // Visiteur : nouveau contexte, sans aucun cookie
  const visitorContext = await browser.newContext({ baseURL });
  try {
    const visitor = await visitorContext.newPage();
    await visitor.goto(`/u/${handle}`);
    await expect(visitor.getByRole('link', { name: 'Se connecter' })).toBeVisible();
    const tile = visitor.getByRole('list', { name: 'Extensions suivies' }).getByRole('listitem').filter({ hasText: 'DEMO1' });
    await expect(tile).toHaveCount(1);
    await expect(tile.getByText('2 / 12')).toBeVisible();
    await expect(tile.getByRole('button', { name: 'Ne plus suivre' })).toHaveCount(0);

    // Classeur en lecture seule : grille, ni « Ajout rapide », ni valeur
    await tile.getByRole('link', { name: /DEMO1/ }).click();
    await expect(visitor).toHaveURL(new RegExp(`/u/${handle}/[0-9a-f-]{36}$`));
    await expect(visitor.getByRole('list', { name: 'Cartes' }).getByRole('listitem')).toHaveCount(12);
    await expect(visitor.getByRole('button', { name: 'Ajout rapide' })).toHaveCount(0);
    await expect(visitor.getByText('Valeur', { exact: true })).toHaveCount(0);

    // Retour du propriétaire : profil repassé en privé
    await section.getByRole('switch', { name: 'Rendre mon profil public' }).uncheck();
    await section.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(section.getByText('Profil public enregistré.')).toBeVisible();

    // Le visiteur recharge : même page que pour un pseudo inconnu
    await visitor.reload();
    await expect(visitor.getByRole('heading', { name: "Ce profil n'existe pas ou n'est pas public." })).toBeVisible();
    await visitor.goto(`/u/${handle}`);
    await expect(visitor.getByRole('heading', { name: "Ce profil n'existe pas ou n'est pas public." })).toBeVisible();
  } finally {
    await visitorContext.close();
  }
});
