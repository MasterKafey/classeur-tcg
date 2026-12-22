import { expect, test } from '@playwright/test';
import { followDemo1UntilReady, grantAdmin, logOutAndIn, registerAndLogin, unfollowDemo1 } from './catalog-helpers';

const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const password = 'mot-de-passe-admin-1';
const user = { email: `e2e-proposeur-${run}@exemple.fr`, displayName: `Proposeur ${run}`, password };
const admin = { email: `e2e-admin-${run}@exemple.fr`, displayName: `Admin ${run}`, password };

test.skip(process.env.E2E_CATALOG_FIXTURE !== '1', 'La pile doit tourner avec CATALOG_SOURCE=fixture.');

test('un utilisateur propose un nom depuis le zoom, un administrateur l\'accepte, le classeur l\'affiche', async ({
  page,
  browser,
  baseURL,
}) => {
  test.setTimeout(180_000);
  // Nom propre à l'exécution : la carte garde le nom accepté d'une exécution à l'autre sur une même base.
  const proposed = `Nom e2e ${run}`;

  // 1. L'utilisateur suit DEMO1 et propose un nom français pour la carte 001
  await registerAndLogin(page, user);
  const followed = await followDemo1UntilReady(page);
  try {
    await followed.getByRole('link', { name: /DEMO1/ }).click();
    await expect(page).toHaveURL(/\/extensions\/[0-9a-f-]{36}$/);
    const grid = page.getByRole('list', { name: 'Cartes' });
    const tile = (number: string) =>
      grid.getByRole('listitem').filter({ has: page.getByTestId('card-number').filter({ hasText: new RegExp(`^${number}$`) }) });
    await expect(grid.getByRole('listitem')).toHaveCount(12);

    await tile('001').getByRole('button').first().click();
    const zoom = page.getByRole('dialog');
    await zoom.getByRole('button', { name: 'Proposer une correction du nom' }).click();
    await zoom.getByLabel('Langue du nom').selectOption('fr');
    await zoom.getByLabel('Nom proposé').fill(proposed);
    await zoom.getByRole('button', { name: 'Envoyer' }).click();
    await expect(zoom.getByText('Merci, ta proposition sera relue')).toBeVisible();
    await expect(zoom.getByText(`Proposition en attente (Français) : ${proposed}`)).toBeVisible();

    // 2. Un administrateur (autre contexte, donc autre session) voit la proposition et l'accepte
    const adminContext = await browser.newContext({ baseURL });
    try {
      const adminPage = await adminContext.newPage();
      await registerAndLogin(adminPage, admin);
      grantAdmin(admin.email);
      await logOutAndIn(adminPage, admin);

      await adminPage.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Administration' }).click();
      await adminPage.getByRole('link', { name: 'Corrections' }).click();
      await expect(adminPage.getByRole('heading', { name: 'Corrections de noms', level: 1 })).toBeVisible();
      const row = adminPage.getByRole('row').filter({ hasText: proposed });
      await expect(row).toHaveCount(1);
      await expect(row.getByText('DEMO1 001')).toBeVisible();
      await row.getByRole('button', { name: 'Accepter' }).click();
      // Traitée : elle quitte le filtre « En attente »
      await expect(row).toHaveCount(0);
      await adminPage.getByRole('button', { name: 'Toutes' }).click();
      await expect(adminPage.getByRole('row').filter({ hasText: proposed }).getByText('Acceptée')).toBeVisible();
    } finally {
      await adminContext.close();
    }

    // 3. L'utilisateur rouvre le classeur : la carte porte le nouveau nom
    await page.reload();
    await expect(page.getByRole('list', { name: 'Cartes' }).getByText(proposed)).toBeVisible();
  } finally {
    await unfollowDemo1(page);
  }
});

test('l\'administrateur cherche DEMO1 au catalogue, ouvre « Cotes » et voit le tableau des versions', async ({ page }) => {
  test.setTimeout(150_000);
  const account = { email: `e2e-admin-cotes-${run}@exemple.fr`, displayName: `Admin cotes ${run}`, password };

  await registerAndLogin(page, account);
  // Les versions n'existent qu'une fois le contenu de DEMO1 chargé : le compte suit l'extension, avant sa promotion
  // (le serveur ferme la session dont les rôles ont changé)
  await followDemo1UntilReady(page);
  try {
    grantAdmin(account.email);
    await logOutAndIn(page, account);
    await page.getByRole('navigation', { name: 'Navigation' }).getByRole('link', { name: 'Administration' }).click();
    await page.getByRole('navigation', { name: 'Administration' }).getByRole('link', { name: 'Catalogue' }).click();
    await expect(page.getByRole('heading', { name: 'Catalogue', level: 1 })).toBeVisible();

    await page.getByLabel('Rechercher (code ou nom)').fill('DEMO1');
    const row = page.getByRole('row').filter({ hasText: 'DEMO1' });
    await expect(row).toHaveCount(1);
    await row.getByRole('link', { name: 'Cotes' }).click();

    await expect(page).toHaveURL(/\/admin\/catalogue\/[0-9a-f-]{36}$/);
    await expect(page.getByRole('heading', { name: /^Cotes · DEMO1/, level: 1 })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Versions', level: 2 })).toBeVisible();
    const printings = page.getByRole('table').filter({ has: page.getByRole('columnheader', { name: 'Produit lié' }) });
    await expect(printings.getByRole('cell', { name: '001', exact: true }).first()).toBeVisible();
    await expect(printings.getByRole('columnheader', { name: 'Finition' })).toBeVisible();
  } finally {
    await unfollowDemo1(page);
  }
});
