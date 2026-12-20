import { expect, test, type Page } from '@playwright/test';
import { followDemo1UntilReady, registerAndLogin, unfollowDemo1 } from './catalog-helpers';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const email = `e2e-catalogue-${run}@exemple.fr`;
const password = 'mot-de-passe-catalogue-1';

test.skip(process.env.E2E_CATALOG_FIXTURE !== '1', 'La pile doit tourner avec CATALOG_SOURCE=fixture.');

test.afterEach(async ({ page }) => {
  await unfollowDemo1(page);
});

async function expectNoHorizontalScroll(page: Page): Promise<void> {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(0);
}

test('suivre DEMO1, attendre « Prête » puis voir ses 12 cartes, sans défilement horizontal à 375 px', async ({ page }) => {
  test.setTimeout(120_000);

  await registerAndLogin(page, { email, displayName: `Catalogue ${run}`, password });
  const followed = await followDemo1UntilReady(page);

  await page.setViewportSize({ width: 375, height: 800 });
  await expectNoHorizontalScroll(page);

  // Page de l'extension : 12 cartes
  await followed.getByRole('link', { name: /DEMO1/ }).click();
  await expect(page).toHaveURL(/\/extensions\/[0-9a-f-]{36}$/);
  const cards = page.getByRole('list', { name: 'Cartes' }).getByRole('listitem');
  await expect(cards).toHaveCount(12);
  await expect(cards.first()).toBeVisible();
  await expectNoHorizontalScroll(page);
});
