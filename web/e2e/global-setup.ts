import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

/**
 * L'inscription est limitée à 5/heure/IP et la réinitialisation à 3/heure/e-mail : on vide le pool des
 * limiteurs avant chaque exécution pour que les parcours locaux puissent être rejoués.
 *
 * Le parcours du catalogue a besoin des extensions synthétiques (DEMO1, DEMO2) : la liste est synchronisée
 * seulement si la pile tourne avec CATALOG_SOURCE=fixture (CI e2e), jamais contre la vraie source. Sinon, en
 * local, le parcours du catalogue est ignoré (E2E_CATALOG_FIXTURE) ; en CI, l'exécution échoue. De même, le parcours
 * des cotes n'est activé (E2E_PRICE_FIXTURE) que si la pile tourne avec PRICE_SOURCE=fixture : sinon il est ignoré
 * en local et l'exécution échoue en CI. Le parcours Magic suit la même logique avec MAGIC_CATALOG_SOURCE=fixture
 * (E2E_MAGIC_FIXTURE), le parcours Pokémon avec POKEMON_CATALOG_SOURCE=fixture (E2E_POKEMON_FIXTURE), et le parcours
 * Cyberpunk TCG avec CYBERPUNK_CATALOG_SOURCE=fixture (E2E_CYBERPUNK_FIXTURE).
 */
export default function globalSetup(): void {
  const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
  const binConsole = (...args: string[]) =>
    execFileSync('docker', ['compose', 'exec', '-T', 'php', 'bin/console', ...args], { cwd: root, stdio: 'inherit' });

  binConsole('cache:pool:clear', 'cache.rate_limiter');

  const phpEnv = (name: string) =>
    execFileSync('docker', ['compose', 'exec', '-T', 'php', 'sh', '-c', `echo "\${${name}:-}"`], {
      cwd: root,
      encoding: 'utf8',
    }).trim();

  const source = phpEnv('CATALOG_SOURCE');
  if (source === 'fixture') {
    binConsole('app:catalog:sync-sets', 'yugioh');
    process.env.E2E_CATALOG_FIXTURE = '1';
  } else if (process.env.CI) {
    // En CI, le parcours du catalogue doit tourner : ne jamais l'ignorer en silence.
    throw new Error(`CATALOG_SOURCE=${source || '(vide)'} : la CI e2e exige une pile démarrée avec CATALOG_SOURCE=fixture.`);
  } else {
    process.stdout.write(`CATALOG_SOURCE=${source} : parcours du catalogue ignoré (relancer la pile avec CATALOG_SOURCE=fixture).\n`);
  }

  const magicSource = phpEnv('MAGIC_CATALOG_SOURCE');
  if (magicSource === 'fixture') {
    binConsole('app:catalog:sync-sets', 'magic');
    process.env.E2E_MAGIC_FIXTURE = '1';
  } else if (process.env.CI) {
    // En CI, le parcours Magic doit tourner : ne jamais l'ignorer en silence.
    throw new Error(`MAGIC_CATALOG_SOURCE=${magicSource || '(vide)'} : la CI e2e exige une pile démarrée avec MAGIC_CATALOG_SOURCE=fixture.`);
  } else {
    process.stdout.write(`MAGIC_CATALOG_SOURCE=${magicSource} : parcours Magic ignoré (relancer la pile avec MAGIC_CATALOG_SOURCE=fixture).
`);
  }

  const pokemonSource = phpEnv('POKEMON_CATALOG_SOURCE');
  if (pokemonSource === 'fixture') {
    binConsole('app:catalog:sync-sets', 'pokemon');
    process.env.E2E_POKEMON_FIXTURE = '1';
  } else if (process.env.CI) {
    // En CI, le parcours Pokémon doit tourner : ne jamais l'ignorer en silence.
    throw new Error(`POKEMON_CATALOG_SOURCE=${pokemonSource || '(vide)'} : la CI e2e exige une pile démarrée avec POKEMON_CATALOG_SOURCE=fixture.`);
  } else {
    process.stdout.write(`POKEMON_CATALOG_SOURCE=${pokemonSource} : parcours Pokémon ignoré (relancer la pile avec POKEMON_CATALOG_SOURCE=fixture).
`);
  }

  const cyberpunkSource = phpEnv('CYBERPUNK_CATALOG_SOURCE');
  if (cyberpunkSource === 'fixture') {
    binConsole('app:catalog:sync-sets', 'cyberpunk');
    process.env.E2E_CYBERPUNK_FIXTURE = '1';
  } else if (process.env.CI) {
    // In CI, the Cyberpunk TCG journey must run: never skip it silently.
    throw new Error(`CYBERPUNK_CATALOG_SOURCE=${cyberpunkSource || '(vide)'} : la CI e2e exige une pile démarrée avec CYBERPUNK_CATALOG_SOURCE=fixture.`);
  } else {
    process.stdout.write(`CYBERPUNK_CATALOG_SOURCE=${cyberpunkSource} : parcours Cyberpunk TCG ignoré (relancer la pile avec CYBERPUNK_CATALOG_SOURCE=fixture).\n`);
  }

  const priceSource = phpEnv('PRICE_SOURCE');
  if (priceSource === 'fixture') {
    process.env.E2E_PRICE_FIXTURE = '1';
  } else if (process.env.CI) {
    // En CI, le parcours des cotes doit tourner : ne jamais l'ignorer en silence.
    throw new Error(`PRICE_SOURCE=${priceSource || '(vide)'} : la CI e2e exige une pile démarrée avec PRICE_SOURCE=fixture.`);
  } else {
    process.stdout.write(`PRICE_SOURCE=${priceSource} : parcours des cotes ignoré (relancer la pile avec PRICE_SOURCE=fixture).\n`);
  }
}
