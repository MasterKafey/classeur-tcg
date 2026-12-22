# Plan 8 — points reportés

Relevés pendant les relectures du plan 8 (site déployable) et volontairement reportés.

## Production
- Les en-têtes de sécurité de Caddy (`security-headers.caddy`) peuvent être supprimés en surchargeant `CADDY_SERVER_EXTRA_DIRECTIVES` : une configuration d'hôte maladroite les désactive sans alerte.
- Le test de fumée ne vérifie ni HSTS (absent en HTTP seul) ni la CSP complète.
- ~~Les valeurs factices de `.env.prod.dist` ne sont pas refusées au démarrage : un `APP_SECRET` ou un mot de passe `replace-me-…` démarre quand même.~~ Fait à la revue finale du plan 8 (garde dans `docker-entrypoint.sh` sur `APP_SECRET`, `DATABASE_URL`, `LOCK_DSN`).
- HSTS (`security-headers.caddy`) se fonde sur un `X-Forwarded-Proto` non validé (sans effet : un navigateur ignore HSTS reçu en HTTP) ; `includeSubDomains` mériterait une phrase dans la documentation (il casse tout sous-domaine du domaine servi en HTTP seul).
- L'état des planifications (`cache.app`) est propre à chaque conteneur : perdu à chaque redéploiement et non partagé entre workers (`processOnlyLastMissedRun` le rend sans danger : au plus une exécution rejouée ou sautée).
- Images de base non épinglées (`node:22-alpine`, `postgres:17-alpine`) ; la CI utilise Node 24, l'image Node 22.
- Mode TLS direct : avec IPv6 sur l'hôte mais désactivé dans Docker, `docker-proxy` présente chaque visiteur IPv6 comme la passerelle (limiteurs partagés). Réglage de l'hôte (IPv6 dans Docker), à documenter.
- `ProblemJsonExceptionListener` : le `Retry-After` des limiteurs autres que la connexion peut annoncer jusqu'à 1 s de trop.

## Tests et CI
- `TrustedProxyTest` laisse fuir les valeurs `ini` de session d'un test à l'autre.
- Le test des limiteurs construit la configuration à la main au lieu de lire celle du noyau.
- Les services `php` et `worker` construisent la même image deux fois en CI.
- `COMPOSE_BAKE` et le cache `gha` n'ont jamais tourné : à vérifier à la première exécution en CI.
- Le job e2e de production et Infection n'ont jamais tourné : première exécution en CI.
- `BatchesTest` intermittent, cause inconnue (voir le plan 7).

## Fait à la revue finale du plan 8
- ~~Mode reverse proxy inutilisable tel que documenté (443 en conflit, HTTP en clair publié sur toutes les adresses).~~ `HTTP_BIND` / `HTTPS_BIND`, recette précise dans `docs/deploiement.md`.
- ~~`TRUSTED_PROXIES` deviné.~~ Sous-réseau fixe `PROD_SUBNET` (172.30.42.0/24), valeurs documentées (passerelle ou sous-réseau), étapes de vérification ; cookie de session toujours `Secure` en prod.
- ~~`cache_items` jamais purgé (adresses e-mail et IP en clair).~~ Purgé chaque jour par `app:identity:purge`.
- ~~`x-forwarded-host` / `x-forwarded-port` crus.~~ Seuls `X-Forwarded-For` et `X-Forwarded-Proto` le sont.
- ~~Sauvegardes créées avec l'umask par défaut.~~ `umask 077`.
- ~~Connexion des verrous (`LOCK_DSN`) morte après un redémarrage de PostgreSQL (500).~~ Fermée au début de chaque requête (`CloseLockConnectionOnRequest`), vérifiée par le test de fumée.
- ~~CSP jamais vérifiée de bout en bout.~~ `e2e/csp.ts` et `csp.spec.ts` dans le job `prod-image`.
- ~~Commentaires `cache.yaml` / `doctrine.yaml` faux, cotes « 6 h » seulement dans la documentation.~~
