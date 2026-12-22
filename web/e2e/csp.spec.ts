import { expect, test } from './csp';
import { followDemo1UntilReady, registerAndLogin, unfollowDemo1 } from './catalog-helpers';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const email = `e2e-csp-${run}@exemple.fr`;
const password = 'mot-de-passe-csp-1';

// Seule l'image de production sert la CSP (job « prod-image » de la CI, E2E_EXPECT_CSP=1).
test.skip(process.env.E2E_EXPECT_CSP !== '1', 'La CSP est servie par l’image de production seulement.');
test.skip(process.env.E2E_CATALOG_FIXTURE !== '1', 'La pile doit tourner avec CATALOG_SOURCE=fixture.');

test.afterEach(async ({ page }) => {
  await unfollowDemo1(page);
});

test('les pages principales ne déclenchent aucune violation de la CSP', async ({ page }) => {
  test.setTimeout(120_000);

  // Pages publiques, servies avec l'en-tête
  for (const path of ['/connexion', '/inscription', '/mot-de-passe-oublie']) {
    const response = await page.goto(path);
    expect(response?.headers()['content-security-policy']).toContain("default-src 'self'");
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  }

  // Pages connectées : tableau de bord, extensions, classeur (images des cartes), compte
  await registerAndLogin(page, { email, displayName: `CSP ${run}`, password });
  const followed = await followDemo1UntilReady(page);
  await followed.getByRole('link', { name: /DEMO1/ }).click();
  await expect(page.getByRole('list', { name: 'Cartes' }).getByRole('listitem')).toHaveCount(12);
  await page.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Accueil', exact: true }).click();
  await expect(page).toHaveURL(/\/$/);
  await page.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Compte', exact: true }).click();
  await expect(page.getByLabel('Nom affiché')).toHaveValue(`CSP ${run}`);
});
