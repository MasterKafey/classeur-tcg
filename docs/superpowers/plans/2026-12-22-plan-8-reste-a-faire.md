# Plan 8 — points reportés

Relevés pendant les relectures du plan 8 (site déployable) et volontairement reportés.

## Production
- Les en-têtes de sécurité de Caddy (`security-headers.caddy`) peuvent être supprimés en surchargeant `CADDY_SERVER_EXTRA_DIRECTIVES` : une configuration d'hôte maladroite les désactive sans alerte.
- Le test de fumée ne vérifie ni HSTS (absent en HTTP seul) ni la CSP complète.
- Les valeurs factices de `.env.prod.dist` ne sont pas refusées au démarrage : un `APP_SECRET` ou un mot de passe `replace-me-…` démarre quand même.
- `ProblemJsonExceptionListener` : le `Retry-After` des limiteurs autres que la connexion peut annoncer jusqu'à 1 s de trop.

## Tests et CI
- `TrustedProxyTest` laisse fuir les valeurs `ini` de session d'un test à l'autre.
- Le test des limiteurs construit la configuration à la main au lieu de lire celle du noyau.
- Les services `php` et `worker` construisent la même image deux fois en CI.
- `COMPOSE_BAKE` et le cache `gha` n'ont jamais tourné : à vérifier à la première exécution en CI.
- Le job e2e de production et Infection n'ont jamais tourné : première exécution en CI.
- `BatchesTest` intermittent, cause inconnue (voir le plan 7).
