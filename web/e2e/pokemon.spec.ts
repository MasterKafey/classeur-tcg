import { expect, test } from '@playwright/test';
import { followSetUntilReady, refreshPrices, registerAndLogin, unfollowSet } from './catalog-helpers';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const account = { email: `e2e-pokemon-${run}@exemple.fr`, displayName: `Pokemon ${run}`, password: 'mot-de-passe-pokemon-1' };

test.skip(process.env.E2E_POKEMON_FIXTURE !== '1', 'La pile doit tourner avec POKEMON_CATALOG_SOURCE=fixture.');
test.skip(process.env.E2E_PRICE_FIXTURE !== '1', 'La pile doit tourner avec PRICE_SOURCE=fixture.');

test('Pokémon : suivre PKD, ajout rapide avec finitions, classeur puis valeur de la collection', async ({ page }) => {
  test.setTimeout(150_000);

  await registerAndLogin(page, account);
  // Onglet « Pokémon » de la liste des extensions : PKD est suivie puis chargée par le worker
  const followed = await followSetUntilReady(page, 'PKD', /Pokémon/);
  try {
    await followed.getByRole('link', { name: /PKD/ }).click();
    await expect(page).toHaveURL(/\/extensions\/[0-9a-f-]{36}$/);
    const grid = page.getByRole('list', { name: 'Cartes' });
    const tile = (number: string) =>
      grid.getByRole('listitem').filter({ has: page.getByTestId('card-number').filter({ hasText: new RegExp(`^${number}$`) }) });
    await expect(tile('001')).toHaveCount(1);

    // Ajout rapide : 001 en reverse, 002 en Poké Ball ×2
    await page.getByRole('button', { name: 'Ajout rapide' }).click();
    const dialog = page.getByRole('dialog', { name: 'Ajout rapide' });
    await expect(dialog.getByText('reverse (r), holo (h), Poké Ball (pb), Master Ball (mb), Cosmos (c)')).toBeVisible();
    await dialog.getByLabel('Cartes à ajouter').fill('1 r, 2 pb*2');
    const preview = dialog.getByRole('list', { name: 'Aperçu' });
    await expect(preview.getByRole('listitem')).toHaveCount(2);
    await expect(preview.getByTitle('Reverse Poké Ball')).toHaveText('PB');
    await expect(dialog.getByText('3 exemplaires à ajouter')).toBeVisible();
    await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(page.getByRole('status', { name: 'Notifications' }).getByText('3 exemplaires ajoutés')).toBeVisible();
    await dialog.getByRole('button', { name: 'Fermer', exact: true }).click();

    // Classeur : 001 possédée ×1, 002 possédée ×2
    await expect(tile('001').getByText('×1')).toBeVisible();
    await expect(tile('002').getByText('×2')).toBeVisible();

    // Cotes du jour (fichiers de test) : 0,50 + 2 × 3,00
    refreshPrices('pokemon');
    await page.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Accueil', exact: true }).click();
    const summary = page.getByRole('region', { name: 'Valeur de la collection' });
    await expect(summary.getByTestId('value-total')).toHaveText(/^6,50\s€$/);
  } finally {
    await unfollowSet(page, 'pokemon', 'PKD');
  }
});
