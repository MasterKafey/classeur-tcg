import { expect, test } from '@playwright/test';
import { followSetUntilReady, refreshPrices, registerAndLogin, unfollowSet } from './catalog-helpers';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const account = { email: `e2e-cyberpunk-${run}@exemple.fr`, displayName: `Cyberpunk ${run}`, password: 'mot-de-passe-cyberpunk-1' };

test.skip(process.env.E2E_CYBERPUNK_FIXTURE !== '1', 'La pile doit tourner avec CYBERPUNK_CATALOG_SOURCE=fixture.');
test.skip(process.env.E2E_PRICE_FIXTURE !== '1', 'La pile doit tourner avec PRICE_SOURCE=fixture.');

test('Cyberpunk TCG : suivre CPD, ajout rapide avec la Beta, image, cotes, zoom et crédit Deckodex', async ({ page }) => {
  test.setTimeout(150_000);

  await registerAndLogin(page, account);
  // "Cyberpunk TCG" tab of the set list: CPD is followed, then loaded by the worker
  const followed = await followSetUntilReady(page, 'CPD', /Cyberpunk TCG/);
  try {
    await followed.getByRole('link', { name: /CPD/ }).click();
    await expect(page).toHaveURL(/\/extensions\/[0-9a-f-]{36}$/);
    const grid = page.getByRole('list', { name: 'Cartes' });
    const tile = (number: string) =>
      grid.getByRole('listitem').filter({ has: page.getByTestId('card-number').filter({ hasText: new RegExp(`^${number}$`) }) });
    await expect(tile('001')).toHaveCount(1);

    // Quick entry: 001 in Beta, 007 (normal) ×2
    await page.getByRole('button', { name: 'Ajout rapide' }).click();
    const dialog = page.getByRole('dialog', { name: 'Ajout rapide' });
    await expect(dialog.getByText('Beta (b)')).toBeVisible();
    await dialog.getByLabel('Cartes à ajouter').fill('1 b, 7*2');
    const preview = dialog.getByRole('list', { name: 'Aperçu' });
    await expect(preview.getByRole('listitem')).toHaveCount(2);
    await expect(preview.getByTitle('Beta')).toHaveText('β');
    await expect(dialog.getByText('3 exemplaires à ajouter')).toBeVisible();
    await dialog.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(page.getByRole('status', { name: 'Notifications' }).getByText('3 exemplaires ajoutés')).toBeVisible();
    await dialog.getByRole('button', { name: 'Fermer', exact: true }).click();

    // Binder: 001 owned ×1, 007 owned ×2
    await expect(tile('001').getByText('×1')).toBeVisible();
    await expect(tile('007').getByText('×2')).toBeVisible();

    // The demo WebP image is stored as JPEG; the binder refreshes itself while a card image is missing
    const image = tile('001').locator('img');
    await expect(image).toHaveAttribute('src', /cyberpunk\/CPD\/001\.jpg$/, { timeout: 15_000 });
    await expect.poll(() => image.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);

    // Cotes du jour (fichiers de test) : 0,20 + 2 × 3,00
    refreshPrices('cyberpunk');

    // Zoom: the price is shown; eBay link only, no Cardmarket page is known for the game
    await page.reload();
    await tile('007').getByRole('button').first().click();
    const zoom = page.getByRole('dialog');
    await expect(zoom.getByRole('heading', { name: 'Cote' })).toBeVisible();
    await expect(zoom.getByTestId('price-hero')).toBeVisible();
    await expect(zoom.getByText('Pas encore de cote pour cette version.')).toHaveCount(0);
    await expect(zoom.getByRole('link', { name: 'Ventes eBay ↗' })).toBeVisible();
    await expect(zoom.getByRole('link', { name: 'Voir sur Cardmarket ↗' })).toHaveCount(0);
    await page.keyboard.press('Escape');

    await page.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Accueil', exact: true }).click();
    const summary = page.getByRole('region', { name: 'Valeur de la collection' });
    await expect(summary.getByTestId('value-total')).toHaveText(/^6,20\s€$/);

    await expect(page.getByRole('contentinfo').getByRole('link', { name: 'Deckodex' })).toBeVisible();
  } finally {
    await unfollowSet(page, 'cyberpunk', 'CPD');
  }
});
