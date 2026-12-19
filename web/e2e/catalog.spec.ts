import { expect, test, type Page } from '@playwright/test';
import { CONFIRM_LINK, waitForLink } from './mailpit';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const email = `e2e-catalogue-${run}@exemple.fr`;
const password = 'mot-de-passe-catalogue-1';

test.skip(process.env.E2E_CATALOG_FIXTURE !== '1', 'La pile doit tourner avec CATALOG_SOURCE=fixture.');

/**
 * Ne plus suivre DEMO1, même si le parcours a échoué : un DEMO1 resté suivi dans la base de dev serait remis en file
 * chaque jour une fois revenu à la source YGOPRODeck (code inconnu, donc téléchargement complet de cardinfo.php).
 * Sans session (échec avant la connexion), il n'y a rien à nettoyer.
 */
async function unfollowDemo1(page: Page): Promise<void> {
  const headers = { Accept: 'application/json' };
  const search = await page.request.get('/api/catalog/games/yugioh/sets?q=DEMO1', { headers });
  if (!search.ok()) {
    return;
  }
  const demo1 = ((await search.json()) as { id: string; code: string }[]).find((set) => set.code === 'DEMO1');
  if (!demo1) {
    return;
  }
  // L'API exige Content-Type: application/json sur toute requête qui modifie, même sans corps.
  const response = await page.request.delete(`/api/collection/followed-sets/${demo1.id}`, {
    headers: { ...headers, 'Content-Type': 'application/json' },
  });
  expect(response.status()).toBe(204);
}

test.afterEach(async ({ page }) => {
  await unfollowDemo1(page);
});

async function expectNoHorizontalScroll(page: Page): Promise<void> {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(0);
}

test('suivre DEMO1, attendre « Prête » puis voir ses 12 cartes, sans défilement horizontal à 375 px', async ({ page }) => {
  test.setTimeout(120_000);

  // Inscription, confirmation, connexion
  await page.goto('/inscription');
  await page.getByLabel('Adresse e-mail').fill(email);
  await page.getByLabel('Nom affiché').fill(`Catalogue ${run}`);
  await page.getByLabel(/Mot de passe/).fill(password);
  await page.getByRole('button', { name: 'Créer mon compte' }).click();
  await expect(page.getByText('Vérifie ta boîte mail')).toBeVisible();

  await page.goto(await waitForLink(email, CONFIRM_LINK));
  await expect(page.getByText(/Ton adresse est confirmée/)).toBeVisible();
  await page.getByRole('link', { name: 'Aller à la connexion' }).click();
  await page.getByLabel('Adresse e-mail').fill(email);
  await page.getByLabel('Mot de passe').fill(password);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await expect(page.getByText('Ton classeur arrive bientôt')).toBeVisible();

  // Mes extensions : recherche et suivi de DEMO1
  await page.getByRole('link', { name: 'Mes extensions' }).click();
  await expect(page.getByRole('heading', { name: 'Mes extensions', level: 1 })).toBeVisible();
  await page.getByLabel('Rechercher une extension (code ou nom)').fill('DEMO1');
  const results = page.getByRole('list', { name: 'Résultats de la recherche' });
  const row = results.getByRole('listitem').filter({ hasText: 'DEMO1' });
  await expect(row).toHaveCount(1);
  await row.getByRole('button', { name: 'Suivre' }).click();

  // Le worker charge le contenu ; la liste est réinterrogée toutes les 5 s jusqu'à « Prête »
  const followed = page.getByRole('list', { name: 'Extensions suivies' }).getByRole('listitem').filter({ hasText: 'DEMO1' });
  await expect(followed.getByText('Prête')).toBeVisible({ timeout: 60_000 });
  await expect(row.getByRole('button', { name: 'Ne plus suivre' })).toBeVisible();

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
