import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

/**
 * L'inscription est limitée à 5/heure/IP et la réinitialisation à 3/heure/e-mail : on vide le pool des
 * limiteurs avant chaque exécution pour que les parcours locaux puissent être rejoués.
 *
 * Le parcours du catalogue a besoin des extensions synthétiques (DEMO1, DEMO2) : la liste est synchronisée
 * seulement si la pile tourne avec CATALOG_SOURCE=fixture (CI e2e), jamais contre la vraie source. Sinon le
 * parcours du catalogue est ignoré (E2E_CATALOG_FIXTURE).
 */
export default function globalSetup(): void {
  const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
  const binConsole = (...args: string[]) =>
    execFileSync('docker', ['compose', 'exec', '-T', 'php', 'bin/console', ...args], { cwd: root, stdio: 'inherit' });

  binConsole('cache:pool:clear', 'cache.rate_limiter');

  const source = execFileSync('docker', ['compose', 'exec', '-T', 'php', 'printenv', 'CATALOG_SOURCE'], {
    cwd: root,
    encoding: 'utf8',
  }).trim();
  if (source === 'fixture') {
    binConsole('app:catalog:sync-sets', 'yugioh');
    process.env.E2E_CATALOG_FIXTURE = '1';
  } else {
    process.stdout.write(`CATALOG_SOURCE=${source} : parcours du catalogue ignoré (relancer la pile avec CATALOG_SOURCE=fixture).\n`);
  }
}
