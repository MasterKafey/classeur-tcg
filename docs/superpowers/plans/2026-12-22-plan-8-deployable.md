# Plan 8 — Site déployable (production) : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rendre la v1 *déployable* : une image de production construite en CI, un `compose.prod.yaml` qui démarre tout, et la configuration par variables d'environnement. La spec §2 dit « déployable, pas déployée ». Le choix de l'hébergeur et la mise en ligne réelle restent hors périmètre.

**Architecture:**
- **Image de production :** une seule image FrankenPHP sert l'API et les fichiers construits de l'interface (spec §8). L'interface est construite dans une étape Node du `api/Dockerfile`, alimentée par un contexte de build nommé `web`. Caddy envoie `/api/*` à PHP et répond `index.html` pour toute autre route sans fichier, afin que le routage React fonctionne.
- **Worker :** il utilise la même image avec une autre commande.
- **État partagé :** les limiteurs et le verrou du planificateur passent par PostgreSQL. La spec exclut Redis (« une dépendance de moins à héberger »).

**Tech Stack:** Docker (BuildKit), FrankenPHP/Caddy, Symfony 8.2 (RateLimiter, Lock, Scheduler, Messenger), PostgreSQL 17, GitHub Actions.

**Spec:** `docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md`, plus les sections « Mise en ligne » de `docs/superpowers/plans/2026-12-19-plan-1-reste-a-faire.md` et `2026-12-19-plan-2-reste-a-faire.md`.

## Global Constraints

- **Ce qui est livré, et ce qui ne l'est pas :** la v1 est déployable (images de production, configuration par variables d'environnement), pas déployée (spec §2).
  - Aucun envoi d'image vers un registre.
  - Aucun hébergeur choisi.
  - Aucun nom de domaine réel dans le dépôt : `SERVER_NAME` est une variable, et la documentation utilise `classeur.example`.
- **Pas de Redis :** le transport Messenger, les sessions, les limiteurs et les verrous utilisent PostgreSQL (spec §8).
- **Cookie de session :** HttpOnly, Secure en production, SameSite=Lax. L'API et l'interface sont sur le même domaine (spec §6).
- **Dépôt public :**
  - aucun secret ;
  - aucun fichier `.env.prod` réel commité, seulement `.env.prod.dist` avec des valeurs factices ;
  - aucune image de carte ;
  - aucun e-mail personnel.
- **La pile de développement ne change pas de comportement :**
  - `docker compose up` (compose.yaml + override) reste identique pour le développeur ;
  - les ports 5173 et 8090 ne sont pas touchés ;
  - Playwright ne tourne jamais en local.
- **Rappels :**
  - trailer de commit exactement `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` ;
  - suites PHP lancées par parties ;
  - textes d'interface dans `fr.json`.

## Review Focus

1. **Rechargement d'une page profonde :** recharger `/classeur/<id>` ou `/admin/catalogue` sur l'image de production renvoie l'interface, pas une 404 Symfony. Une route `/api/...` inconnue renvoie toujours la 404 JSON de l'API. Couvert à la tâche 1, par le test de fumée de la CI.
2. **Derrière un proxy TLS :** avec `TRUSTED_PROXIES` réglé, le cookie de session est `Secure`, l'IP du client vue par les limiteurs est la vraie, et HSTS est envoyé. Sans cette variable, rien ne fait confiance à `X-Forwarded-For`. Couvert à la tâche 2.
3. **Deux instances ou deux workers :** un limiteur épuisé sur une instance l'est aussi sur l'autre, et une tâche planifiée ne part qu'une fois. Couvert à la tâche 2, par des tests d'intégration sur PostgreSQL.
4. **Premier démarrage d'une base vide :** les migrations s'appliquent, le worker attend la base, et la page d'accueil répond. Couvert à la tâche 3, par le test de fumée.
5. **CSP :** l'interface construite (styles, images `/api/catalog/images/...`, données SVG éventuelles) fonctionne sous la CSP sans erreur de console. Couvert à la tâche 1, qui vérifie l'en-tête, et en CI par un parcours e2e lancé sur l'image de production.

---

### Task 1: Image de production unique (API et interface)

**Files:**
- Modify: `api/Dockerfile`
  - nouvelle étape `web_build` (`node:22-alpine`, `npm ci`, `npm run build`) depuis le contexte nommé `web` ;
  - copie de `dist/` dans `/app/public/` de l'étape `frankenphp_prod`.
- Modify: `api/frankenphp/Caddyfile`
  - routage : `/api/*` va au contrôleur frontal, un fichier existant est servi, et le reste répond `/index.html` ;
  - en-têtes de sécurité, actifs seulement si `APP_ENV=prod` : via un snippet importé par `{$CADDY_SERVER_EXTRA_DIRECTIVES}`, ou une variable `SECURITY_HEADERS`.
- Create: `api/frankenphp/security-headers.caddy`, dont les valeurs sont fixées dans la Step 3.
- Modify: `api/.dockerignore`, si nécessaire.
- Test: `api/tests/Smoke/prod-image.sh` (bash, lancé en CI).

**Interfaces:**
- Produces:
  - la cible de build `frankenphp_prod`, qui demande `--build-context web=./web` ;
  - le chemin `/app/public/index.html` dans l'image.

- [ ] **Step 1:** Write `api/tests/Smoke/prod-image.sh`. It takes a base URL, then asserts:
  - `GET /` returns 200 with `<div id="root">` ;
  - `GET /classeur/00000000-0000-7000-8000-000000000000` returns 200 with the same HTML ;
  - `GET /api/health` returns 200 JSON ;
  - `GET /api/does-not-exist` returns 404 with `application/problem+json` ;
  - the response headers of `/` contain `Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin` and `Permissions-Policy`.
- [ ] **Step 2:** Build the image locally and run it against a throwaway Postgres. Use a separate compose project name (`-p classeur-smoke`) and ports that are not 5173 or 8090. Run the script: it fails (no SPA). This is RED.
- [ ] **Step 3:** Implement. Use these header values verbatim:
  - **Content-Security-Policy:** `default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'`. Drop `'unsafe-inline'` from `style-src` only if a check of the built bundle shows that no `style=` attribute is set by React.
  - **Strict-Transport-Security:** `max-age=31536000; includeSubDomains`. It is sent only when the request arrived over HTTPS (Caddy `{scheme}`, or the trusted `X-Forwarded-Proto`).
  - **Cache headers:** `Cache-Control: public, max-age=31536000, immutable` on `/assets/*` (Vite hashed files), and `no-cache` on `index.html`.
- [ ] **Step 4:** Re-run the smoke script. It passes (GREEN). Then tear down the smoke project with `docker compose -p classeur-smoke down -v`.
- [ ] **Step 5:** Commit with subject `feat(deploy): image de production unique API + interface`.

### Task 2: Plusieurs instances — proxies, limiteurs, verrous, worker

**Files:**
- Modify: `api/config/packages/framework.yaml`
  - `trusted_proxies: '%env(default::TRUSTED_PROXIES)%'` ;
  - `trusted_headers: ['x-forwarded-for','x-forwarded-proto','x-forwarded-host','x-forwarded-port']`.
- Modify: `api/config/packages/rate_limiter.yaml` and `cache.yaml`
  - new pool `cache.rate_limiter` with adapter `cache.adapter.doctrine_dbal`, on the default connection, table `cache_items` (created by a migration) ;
  - every limiter uses `cache_pool: cache.rate_limiter`.
- Modify: `api/config/packages/lock.yaml`. Lock DSN `'%env(LOCK_DSN)%'`, default `postgresql+advisory://` on the app database. If the existing `lock` already points to the database, keep it and document that.
- Modify: each `*Schedule` provider (Catalog, Pricing, Identity): `->lock($this->lockFactory->createLock('schedule_<context>'))`.
- Modify: `api/config/packages/messenger.yaml`. The `buses.*.middleware` gain `doctrine_ping_connection` and `doctrine_close_connection` (for the command bus and the event bus used by the consumer).
- Create: a migration for `cache_items`, generated with the DBAL schema of the adapter.
- Test:
  - `api/tests/Integration/Shared/RateLimiterSharedStorageTest.php` ;
  - `api/tests/Integration/Shared/ScheduleLockTest.php` ;
  - `api/tests/Functional/Identity/TrustedProxyTest.php`.

**Interfaces:**
- Consumes: Symfony `LockFactory`, the Scheduler `Schedule::lock()`.
- Produces: the env vars `TRUSTED_PROXIES` (empty by default) and `LOCK_DSN`.

- [ ] **Step 1: Write the failing tests.**
  - **Shared limiter storage:** two separate `RateLimiterFactory` instances built on the same `cache.rate_limiter` pool share their counter. The 6th `login` attempt is refused by the second factory after 5 attempts on the first. Use the real `login` policy values.
  - **Schedule lock:** two `Schedule` instances that hold the same lock. Only the first acquires it, and the second's `getSchedule()` run is skipped. Use whatever is observable through Scheduler's `lock()` contract.
  - **Trusted proxy:**
    - with `TRUSTED_PROXIES=127.0.0.1/8`, a request from 127.0.0.1 carrying `X-Forwarded-For: 203.0.113.7` and `X-Forwarded-Proto: https` sees `getClientIp() === '203.0.113.7'` and a `Secure` session cookie ;
    - without the variable, the client IP stays 127.0.0.1.

  Run them: RED.
- [ ] **Step 2:** Implement, then generate and apply the migration in the dev and test databases.
- [ ] **Step 3:** Run Unit, Integration, Functional/Identity and Functional/Catalog, then phpstan and both deptrac configs. All PASS.
- [ ] **Step 4:** Strike the corresponding « Mise en ligne » lines in the plan-1 and plan-2 reste-a-faire files (`~~…~~` with « fait au plan 8 »), then commit with subject `feat(deploy): proxies de confiance, limiteurs et verrous partagés en base`.

### Task 3: `compose.prod.yaml`, configuration et premier démarrage

**Files:**
- Create: `compose.prod.yaml`, a standalone file that does not use the override. Its services:
  - **`php`:** built from target `frankenphp_prod`, with the build context `web` ;
  - **`worker`:** same image, command `php bin/console messenger:consume async scheduler_catalog scheduler_pricing scheduler_identity --time-limit=3600 --memory-limit=256M`, and `restart: unless-stopped` ;
  - **`database`:** `postgres:17-alpine`, with a healthcheck.

  Volumes: `database_data`, `card_images` (mounted at `/app/var/storage/images` in both php and worker), `caddy_data` and `caddy_config`.

  The php service exposes ports `${HTTP_PORT:-80}:80`, `${HTTPS_PORT:-443}:443` and `443/udp`. `depends_on` uses `condition: service_healthy`.
- Create: `.env.prod.dist`, with dummy values and a French comment on each line. It covers:
  - `SERVER_NAME=classeur.example` ;
  - `APP_SECRET` ;
  - `POSTGRES_PASSWORD` ;
  - `DATABASE_URL` ;
  - `MAILER_DSN` ;
  - `MAILER_FROM` ;
  - `APP_WEB_URL` ;
  - `TRUSTED_PROXIES` ;
  - `CARDMARKET_*` and `MAGIC_CATALOG_SOURCE=scryfall`, if these exist ;
  - `LOCK_DSN`.
- Modify: `.gitignore`. Add `.env.prod` and `.env.prod.local`.
- Modify: `api/frankenphp/docker-entrypoint.sh`. Check that in `prod` it waits for the database and then runs `doctrine:migrations:migrate --no-interaction --all-or-nothing`, only in the `php` service. The worker must not migrate: use a `RUN_MIGRATIONS` env var, `1` for php and `0` for the worker.
- Test: the smoke script from Task 1, run against `compose.prod.yaml` with an `.env` generated in CI.

- [ ] **Step 1:** Write the CI-side runner `api/tests/Smoke/run-prod-compose.sh`. It:
  1. generates a throwaway `.env.prod` from `.env.prod.dist`, with random secrets, `SERVER_NAME=:80` (HTTP only) and `HTTP_PORT=8099` ;
  2. runs `docker compose -f compose.prod.yaml --env-file .env.prod -p classeur-prod-smoke up --build --wait` ;
  3. runs `prod-image.sh http://localhost:8099` ;
  4. checks the worker is running (`docker compose ... ps worker` shows `running`) ;
  5. checks `bin/console doctrine:migrations:up-to-date` exits 0 in php ;
  6. runs `down -v` in all cases (`trap`).

  Run it locally once: RED.
- [ ] **Step 2:** Implement until it passes (GREEN). Ports 5173 and 8090 stay untouched.
- [ ] **Step 3:** Commit with subject `feat(deploy): compose de production et configuration par variables`.

### Task 4: CI — construire et vérifier l'image de production

**Files:**
- Modify: `.github/workflows/ci.yml`. New job `prod-image`, with `needs` on the api and web jobs. It:
  - sets up Docker Buildx with the GHA cache ;
  - runs `api/tests/Smoke/run-prod-compose.sh` ;
  - runs an existing short e2e journey against the production stack: `npx playwright test e2e/auth.spec.ts` (or the smallest existing spec) with `BASE_URL=http://localhost:8099`. If the specs depend on Mailpit, start Mailpit in that job and point `MAILER_DSN` at it.

  The job never pushes an image: no `docker/login-action`, no `push: true`.
- Modify: `web/playwright.config.ts`, only if it does not already read the base URL from an env var.

- [ ] **Step 1:** Add the job. Validate the workflow syntax with `docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:1.7.7`.
- [ ] **Step 2:** Run nothing of Playwright locally. CI is the first run, so record that in the report.
- [ ] **Step 3:** Commit with subject `ci: construction et test de fumée de l'image de production`.

### Task 5: Documentation de déploiement, sauvegardes et licence

**Files:**
- Create: `docs/deploiement.md`, in French, with these sections:
  - **Prérequis :** a host with Docker, a domain, and SMTP.
  - **Variables :** a table generated from `.env.prod.dist`.
  - **Premier démarrage :** the commands for `compose.prod.yaml`.
  - **Créer le premier administrateur :** the existing promotion command (find it in Identity).
  - **Derrière un reverse proxy :** what `TRUSTED_PROXIES` does, and turning off Caddy's TLS with `SERVER_NAME=:80`.
  - **Mises à jour :** `git pull`, then `up --build -d` ; migrations run automatically.
  - **Sauvegardes :** `pg_dump` through `docker compose exec database`, the `card_images` volume (which can be rebuilt by sync), and a restore test.
  - **Surveillance :** `/api/health`, and the logs of the worker.
  - **Limites connues :** the « Relevé au plan 7 » items that matter in production, especially the outbox for `UserDeleted`.
- Create: `scripts/backup.sh`, a database dump with a timestamped file name. Test it in the smoke runner of Task 3: dump, drop, restore, and `/api/health` answers 200.
- Modify: `README.md`, adding a « Déployer » section that links to `docs/deploiement.md`.
- Create: `LICENSE`, and set `api/composer.json` `license` and the `web/package.json` `license` field to the licence the user chose (see the execution handoff).
- Modify: the reste-a-faire files. Strike the remaining « Mise en ligne » lines that are done. The Windows named-volume line for `vendor/` stays as a deliberate dev-only choice, with its reason.

- [ ] **Step 1:** Write the docs and the script, and extend the smoke runner with the backup and restore round trip.
- [ ] **Step 2:** Run the smoke runner locally once: it passes.
- [ ] **Step 3:** Commit with subject `docs(deploy): guide de déploiement, sauvegardes et licence`.
