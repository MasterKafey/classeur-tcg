import { expect, test as base } from '@playwright/test';

/**
 * Échoue si la page enfreint la Content-Security-Policy (servie par l'image de production, voir
 * api/frankenphp/security-headers.caddy) : chaque événement `securitypolicyviolation` est recopié dans la console,
 * comme les refus que Chromium y écrit lui-même (« Refused to … Content Security Policy … »).
 */
export const test = base.extend<{ cspGuard: void }>({
  cspGuard: [
    async ({ page }, use) => {
      const violations: string[] = [];
      page.on('console', (message) => {
        const text = message.text();
        if (text.startsWith('[csp] ') || /Content Security Policy/i.test(text)) {
          violations.push(`${page.url()} : ${text}`);
        }
      });
      await page.addInitScript(() => {
        document.addEventListener('securitypolicyviolation', (event) => {
          console.error(`[csp] ${event.effectiveDirective} a bloqué ${event.blockedURI || '(en ligne)'}`);
        });
      });

      await use();

      expect(violations, 'violations de la Content-Security-Policy').toEqual([]);
    },
    { auto: true },
  ],
});

export { expect };
