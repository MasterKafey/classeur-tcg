import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, type Page } from '@playwright/test';
import { CONFIRM_LINK, waitForLink } from './mailpit';

/** La page ne défile pas horizontalement (largeur du document ≤ largeur visible). */
export async function expectNoHorizontalScroll(page: Page): Promise<void> {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(0);
}

/**
 * Passe à 375 px de large le temps d'une vérification sans défilement horizontal, puis revient à la taille d'origine
 * (le reste du parcours suppose la navigation de bureau).
 */
export async function expectNoHorizontalScrollAt375(page: Page): Promise<void> {
  const original = page.viewportSize();
  await page.setViewportSize({ width: 375, height: 800 });
  await expectNoHorizontalScroll(page);
  if (original) {
    await page.setViewportSize(original);
  }
}

/** Inscription, confirmation par Mailpit puis connexion ; s'arrête sur le tableau de bord (vide pour un compte neuf). */
export async function registerAndLogin(page: Page, account: { email: string; displayName: string; password: string }): Promise<void> {
  await page.goto('/inscription');
  await page.getByLabel('Adresse e-mail').fill(account.email);
  await page.getByLabel('Nom affiché').fill(account.displayName);
  await page.getByLabel(/Mot de passe/).fill(account.password);
  await page.getByRole('button', { name: 'Créer mon compte' }).click();
  await expect(page.getByText('Vérifie ta boîte mail')).toBeVisible();

  await page.goto(await waitForLink(account.email, CONFIRM_LINK));
  await expect(page.getByText(/Ton adresse est confirmée/)).toBeVisible();
  await page.getByRole('link', { name: 'Aller à la connexion' }).click();
  await page.getByLabel('Adresse e-mail').fill(account.email);
  await page.getByLabel('Mot de passe').fill(account.password);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await expect(page.getByText('Ton classeur est vide.')).toBeVisible();
}

/**
 * Ne plus suivre DEMO1, même si le parcours a échoué : un DEMO1 resté suivi dans la base de dev serait remis en file
 * chaque jour une fois revenu à la source YGOPRODeck (code inconnu, donc téléchargement complet de cardinfo.php).
 * Sans session (échec avant la connexion), il n'y a rien à nettoyer.
 */
export async function unfollowDemo1(page: Page): Promise<void> {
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

/** Depuis n'importe quelle page connectée : suivre DEMO1 et attendre que son contenu soit chargé (« Prête »). */
export async function followDemo1UntilReady(page: Page) {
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
  return followed;
}

/**
 * Lance la mise à jour des cotes Yu-Gi-Oh! par la console, immédiatement (pas de mise en file), comme global-setup
 * lance ses commandes. Réservé à une pile démarrée avec PRICE_SOURCE=fixture (E2E_PRICE_FIXTURE) : jamais Cardmarket.
 */
export function refreshPrices(): void {
  if (process.env.E2E_PRICE_FIXTURE !== '1') {
    throw new Error('refreshPrices exige une pile démarrée avec PRICE_SOURCE=fixture.');
  }
  const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
  execFileSync('docker', ['compose', 'exec', '-T', 'php', 'bin/console', 'app:pricing:refresh', 'yugioh'], {
    cwd: root,
    stdio: 'inherit',
  });
}

/**
 * Promeut un compte déjà confirmé administrateur par la console (`app:user:grant-admin`), comme global-setup lance ses
 * commandes. Le serveur ferme alors la session ouverte avant la promotion (rôles changés) : voir `logOutAndIn`.
 */
export function grantAdmin(email: string): void {
  const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
  execFileSync('docker', ['compose', 'exec', '-T', 'php', 'bin/console', 'app:user:grant-admin', email], {
    cwd: root,
    stdio: 'inherit',
  });
}

/** Se déconnecte puis se reconnecte (pour qu'une session ouverte voie un rôle accordé entre-temps). */
export async function logOutAndIn(page: Page, account: { email: string; password: string }): Promise<void> {
  await page.getByRole('button', { name: 'Se déconnecter' }).click();
  await expect(page).toHaveURL(/\/connexion/);
  await page.getByLabel('Adresse e-mail').fill(account.email);
  await page.getByLabel('Mot de passe').fill(account.password);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await expect(page.getByRole('link', { name: 'Administration' })).toBeVisible();
}
