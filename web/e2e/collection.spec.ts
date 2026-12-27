import { expect, test } from '@playwright/test';
import { expectNoHorizontalScrollAt375, followDemo1UntilReady, registerAndLogin, unfollowDemo1 } from './catalog-helpers';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const email = `e2e-collection-${run}@exemple.fr`;
const password = 'mot-de-passe-collection-1';

test.skip(process.env.E2E_CATALOG_FIXTURE !== '1', 'La pile doit tourner avec CATALOG_SOURCE=fixture.');

// Le compte ne suit plus DEMO1 à la fin, comme au parcours du catalogue (ses possessions restent, à 0 ou non).
test.afterEach(async ({ page }) => {
  await unfollowDemo1(page);
});

test('ajout rapide « 001*2+002 » sur DEMO1, annulation, puis tableau de bord à 0 %', async ({ page }) => {
  test.setTimeout(120_000);

  await registerAndLogin(page, { email, displayName: `Collection ${run}`, password });
  const followed = await followDemo1UntilReady(page);

  // Classeur de DEMO1 : aucune carte possédée
  await followed.getByRole('link', { name: /DEMO1/ }).click();
  await expect(page).toHaveURL(/\/extensions\/[0-9a-f-]{36}$/);
  const grid = page.getByRole('list', { name: 'Cartes' });
  const tile = (number: string) =>
    grid.getByRole('listitem').filter({ has: page.getByTestId('card-number').filter({ hasText: new RegExp(`^${number}$`) }) });
  await expect(grid.getByRole('listitem')).toHaveCount(12);
  await expect(tile('001').getByText('Manquante')).toBeVisible();

  // Ajout rapide : deux 001 et un 002
  await page.getByRole('button', { name: 'Ajout rapide' }).click();
  const dialog = page.getByRole('dialog', { name: 'Ajout rapide' });
  await dialog.getByLabel('Cartes à ajouter').fill('001*2+002');
  await expect(dialog.getByText('3 exemplaires à ajouter')).toBeVisible();
  await expectNoHorizontalScrollAt375(page);
  await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();

  const toasts = page.getByRole('status', { name: 'Notifications' });
  await expect(toasts.getByText('3 exemplaires ajoutés')).toBeVisible();
  await expect(tile('001').getByText('×2')).toBeVisible();
  await expect(tile('002').getByText('×1')).toBeVisible();

  // « Annuler » dans la notification : la grille revient à 0
  await toasts.getByRole('button', { name: 'Annuler' }).click();
  await expect(toasts.getByText('Opération annulée.')).toBeVisible();
  await dialog.getByRole('button', { name: 'Fermer', exact: true }).click();
  await expect(tile('001').getByText('Manquante')).toBeVisible();
  await expect(tile('002').getByText('Manquante')).toBeVisible();
  await expect(grid.getByText(/^×\d+$/)).toHaveCount(0);

  // Zoom d'une carte : pas de défilement horizontal à 375 px non plus
  await tile('001').getByRole('button').first().click();
  const zoom = page.getByRole('dialog');
  await expect(zoom.getByRole('list', { name: 'Versions' })).toBeVisible();
  await expectNoHorizontalScrollAt375(page);
  // Panneau latéral (taille par défaut, au moins 900 px) : une autre carte change son contenu sans le fermer
  await tile('002').getByRole('button').first().click();
  await expect(page.getByRole('dialog')).toHaveCount(1);
  await expect(page.getByRole('dialog').locator('.zoom__number')).toHaveText('002');
  await page.keyboard.press('Escape');
  await expect(zoom).toHaveCount(0);

  // Tableau de bord : DEMO1 à 0 %
  await page.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Accueil', exact: true }).click();
  const dashboard = page.getByRole('list', { name: 'Extensions suivies' }).getByRole('listitem').filter({ hasText: 'DEMO1' });
  await expect(dashboard.getByRole('img', { name: '0 % des cartes possédées' })).toBeVisible();
  await expect(dashboard.getByText('0 / 12')).toBeVisible();
});
