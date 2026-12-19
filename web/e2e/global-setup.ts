import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

/**
 * L'inscription est limitée à 5/heure/IP et la réinitialisation à 3/heure/e-mail : on vide le pool des
 * limiteurs avant chaque exécution pour que les parcours locaux puissent être rejoués.
 */
export default function globalSetup(): void {
  const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
  execFileSync('docker', ['compose', 'exec', '-T', 'php', 'bin/console', 'cache:pool:clear', 'cache.rate_limiter'], {
    cwd: root,
    stdio: 'inherit',
  });
}
