import { expect, test } from '@playwright/test';
import {
  expectNoHorizontalScrollAt375,
  followDemo1UntilReady,
  refreshPrices,
  registerAndLogin,
  unfollowDemo1,
} from './catalog-helpers';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const email = `e2e-pricing-${run}@exemple.fr`;
const password = 'mot-de-passe-cotes-1';

test.skip(process.env.E2E_CATALOG_FIXTURE !== '1', 'La pile doit tourner avec CATALOG_SOURCE=fixture.');
test.skip(process.env.E2E_PRICE_FIXTURE !== '1', 'La pile doit tourner avec PRICE_SOURCE=fixture.');

// Le compte ne suit plus DEMO1 à la fin, comme aux autres parcours (ses possessions restent).
test.afterEach(async ({ page }) => {
  await unfollowDemo1(page);
});

test('ajout rapide « 001*2 », cotes lancées par la console, valeur au tableau de bord et panneau « Cote » du zoom', async ({
  page,
}) => {
  test.setTimeout(120_000);

  await registerAndLogin(page, { email, displayName: `Cotes ${run}`, password });
  const followed = await followDemo1UntilReady(page);

  // Classeur de DEMO1 : ajout rapide de deux 001
  await followed.getByRole('link', { name: /DEMO1/ }).click();
  await expect(page).toHaveURL(/\/extensions\/[0-9a-f-]{36}$/);
  const grid = page.getByRole('list', { name: 'Cartes' });
  const tile = (number: string) =>
    grid.getByRole('listitem').filter({ has: page.getByTestId('card-number').filter({ hasText: new RegExp(`^${number}$`) }) });
  await expect(grid.getByRole('listitem')).toHaveCount(12);

  await page.getByRole('button', { name: 'Ajout rapide' }).click();
  const dialog = page.getByRole('dialog', { name: 'Ajout rapide' });
  await dialog.getByLabel('Cartes à ajouter').fill('001*2');
  await expect(dialog.getByText('2 exemplaires à ajouter')).toBeVisible();
  await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();
  await expect(page.getByRole('status', { name: 'Notifications' }).getByText('2 exemplaires ajoutés')).toBeVisible();
  await dialog.getByRole('button', { name: 'Fermer', exact: true }).click();
  await expect(tile('001').getByText('×2')).toBeVisible();

  // Cotes du jour, depuis les fichiers Cardmarket de test (immédiat, sans file d'attente)
  refreshPrices();

  // Tableau de bord : valeur de la collection et de DEMO1 non nulles
  await page.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Accueil', exact: true }).click();
  const summary = page.getByRole('region', { name: 'Valeur de la collection' });
  await expect(summary.getByTestId('value-total')).toHaveText(/^\d[\d\s]*,\d{2}\s€$/);
  await expect(summary.getByTestId('value-total')).not.toHaveText(/^0,00\s€$/);
  await expect(summary.getByText(/^Cote Cardmarket du \d{2}\/\d{2}\/\d{4} · prix tendance × exemplaires$/)).toBeVisible();
  const card = page.getByRole('list', { name: 'Extensions suivies' }).getByRole('listitem').filter({ hasText: 'DEMO1' });
  await expect(card.getByTestId('set-value')).toHaveText(/^\d[\d\s]*,\d{2}\s€$/);
  await expect(card.getByTestId('set-value')).not.toHaveText(/^0,00\s€$/);
  await expectNoHorizontalScrollAt375(page);

  // Zoom de la 001 : panneau « Cote » et lien vers les ventes eBay
  await card.getByRole('link', { name: /DEMO1/ }).click();
  await tile('001').getByRole('button').first().click();
  const zoom = page.getByRole('dialog');
  await expect(zoom.getByRole('heading', { name: 'Cote' })).toBeVisible();
  await expect(zoom.getByTestId('price-hero')).toBeVisible();
  const ebay = zoom.getByRole('link', { name: 'Ventes eBay ↗' });
  await expect(ebay).toBeVisible();
  await expect(ebay).toHaveAttribute('target', '_blank');
  await expect(ebay).toHaveAttribute('rel', 'noopener noreferrer');
});
