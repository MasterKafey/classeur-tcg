import { expect, test } from '@playwright/test';
import { followSetUntilReady, refreshPrices, registerAndLogin, unfollowSet } from './catalog-helpers';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const account = { email: `e2e-magic-${run}@exemple.fr`, displayName: `Magic ${run}`, password: 'mot-de-passe-magic-1' };

test.skip(process.env.E2E_MAGIC_FIXTURE !== '1', 'La pile doit tourner avec MAGIC_CATALOG_SOURCE=fixture.');
test.skip(process.env.E2E_PRICE_FIXTURE !== '1', 'La pile doit tourner avec PRICE_SOURCE=fixture.');

test('Magic : suivre DMG1, ajout rapide avec finitions, classeur par finition puis valeur de la collection', async ({ page }) => {
  test.setTimeout(150_000);

  await registerAndLogin(page, account);
  // Onglet « Magic » de la liste des extensions : DMG1 est suivie puis chargée par le worker
  const followed = await followSetUntilReady(page, 'DMG1', /Magic/);
  try {
    await followed.getByRole('link', { name: /DMG1/ }).click();
    await expect(page).toHaveURL(/\/extensions\/[0-9a-f-]{36}$/);
    const grid = page.getByRole('list', { name: 'Cartes' });
    const tile = (number: string) =>
      grid.getByRole('listitem').filter({ has: page.getByTestId('card-number').filter({ hasText: new RegExp(`^${number}$`) }) });
    await expect(tile('1')).toHaveCount(1);

    // Ajout rapide : 1 normale, 1 foil ×2, 3 (foil seule), 4 gravée
    await page.getByRole('button', { name: 'Ajout rapide' }).click();
    const dialog = page.getByRole('dialog', { name: 'Ajout rapide' });
    await dialog.getByLabel('Cartes à ajouter').fill('1 + 1 f*2 + 3 + 4 e');
    const preview = dialog.getByRole('list', { name: 'Aperçu' });
    await expect(preview.getByRole('listitem')).toHaveCount(4);
    await expect(preview.getByTitle('Foil')).toHaveCount(2);
    await expect(preview.getByTitle('Foil').first()).toHaveText('F');
    await expect(preview.getByTitle('Gravée')).toHaveText('G');
    await expect(dialog.getByText('5 exemplaires à ajouter')).toBeVisible();
    await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(page.getByRole('status', { name: 'Notifications' }).getByText('5 exemplaires ajoutés')).toBeVisible();
    await dialog.getByRole('button', { name: 'Fermer', exact: true }).click();

    // Classeur : la carte 1 est possédée ×1 en normale et ×2 en foil, la 3 en foil, la 4 en gravée
    await expect(tile('1').getByText('×3')).toBeVisible();
    const versions = (number: string) => async () => {
      await tile(number).getByRole('button').first().click();
      return page.getByRole('dialog').getByRole('list', { name: 'Versions' }).getByRole('listitem');
    };

    const card1 = await versions('1')();
    await expect(card1).toHaveCount(2);
    await expect(card1.filter({ hasNot: page.getByTitle('Foil') })).toContainText('×1');
    await expect(card1.filter({ has: page.getByTitle('Foil') })).toContainText('×2');
    await page.keyboard.press('Escape');

    const card3 = await versions('3')();
    await expect(card3).toHaveCount(1);
    await expect(card3.filter({ has: page.getByTitle('Foil') })).toContainText('×1');
    await page.keyboard.press('Escape');

    const card4 = await versions('4')();
    await expect(card4.filter({ has: page.getByTitle('Gravée') })).toContainText('×1');
    await page.keyboard.press('Escape');

    // Cotes du jour (fichiers Cardmarket de test) : 0,15 + 2 × 1,10 + 1,90 + 2,30 (la gravée est cotée sur les champs foil)
    refreshPrices('magic');
    await page.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Accueil', exact: true }).click();
    const summary = page.getByRole('region', { name: 'Valeur de la collection' });
    await expect(summary.getByTestId('value-total')).toHaveText(/^6,55\s€$/);
  } finally {
    await unfollowSet(page, 'magic', 'DMG1');
  }
});
