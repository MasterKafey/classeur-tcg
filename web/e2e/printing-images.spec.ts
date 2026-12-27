import { expect, test } from '@playwright/test';
import { followDemo1UntilReady, registerAndLogin, unfollowDemo1 } from './catalog-helpers';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const email = `e2e-images-${run}@exemple.fr`;
const password = 'mot-de-passe-images-1';

test.skip(process.env.E2E_CATALOG_FIXTURE !== '1', 'La pile doit tourner avec CATALOG_SOURCE=fixture.');

test.afterEach(async ({ page }) => {
  await unfollowDemo1(page);
});

test('filtrer DEMO1 sur la rareté SCR : la tuile de 006 affiche l’image propre de cette version', async ({ page }) => {
  test.setTimeout(120_000);

  await registerAndLogin(page, { email, displayName: `Images ${run}`, password });
  const followed = await followDemo1UntilReady(page);
  await followed.getByRole('link', { name: /DEMO1/ }).click();
  await expect(page).toHaveURL(/\/extensions\/[0-9a-f-]{36}$/);

  // Le clic sur une rareté de la colonne de résumé passe en « Par version » : la tuile montre la version filtrée (SCR), d'où son image propre
  const scr = page.getByRole('group', { name: 'Raretés' }).getByRole('button', { name: /Rare Secrète/ });
  await scr.click();

  const grid = page.getByRole('list', { name: 'Cartes' });
  const tile = grid
    .getByRole('listitem')
    .filter({ has: page.getByTestId('card-number').filter({ hasText: /^006$/ }) });
  // Le téléchargement des images suit la synchronisation : l'image de la version peut arriver après « Prête », et le classeur
  // ne se rafraîchit seul que tant qu'une image de carte manque : on recharge la page jusqu'à ce qu'elle apparaisse.
  await expect(async () => {
    await page.reload();
    // A rarity selection is not stored: the reload drops it, so click it again when it is not pressed
    if ((await scr.getAttribute('aria-pressed')) !== 'true') {
      await scr.click();
    }
    await expect(tile.locator('img')).toHaveAttribute('src', /006-SCR\.jpg$/, { timeout: 5_000 });
  }).toPass({ timeout: 90_000, intervals: [2_000, 5_000] });
});
