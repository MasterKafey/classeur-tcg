# Classeur

Site de gestion de collections de cartes multi-TCG : catalogue d'extensions et de versions, possessions par utilisateur, mouvements et cotes. Backend Symfony (architecture hexagonale) dans `api/`, frontend React/Vite/TypeScript dans `web/`.

Ce premier plan livre le socle et les comptes : inscription avec confirmation par e-mail, connexion, mot de passe oublié, page de compte (profil, mot de passe, export et suppression), administration des comptes.

## Démarrage rapide

Prérequis : Docker et Docker Compose.

```bash
cp .env.example .env          # optionnel : surcharger les ports
docker compose up --wait      # construit si besoin et attend que tout soit sain
```

Le service `worker` envoie les e-mails (confirmation, réinitialisation) de façon asynchrone vers Mailpit : il doit tourner pour recevoir les liens.

Un e-mail dont les nouvelles tentatives sont épuisées reste dans la file Messenger `failed` (table `messenger_messages`) **avec son contenu : adresse du destinataire, nom affiché et lien contenant un jeton**. Ces données personnelles ne doivent pas y traîner : inspecte la file, rejoue ou purge-la.

```bash
docker compose exec php bin/console messenger:failed:show            # liste
docker compose exec php bin/console messenger:failed:retry --force   # rejoue tout
docker compose exec php bin/console messenger:failed:remove --all --force   # purge tout
```

Les jetons expirent de toute façon (48 h pour la confirmation, 1 h pour la réinitialisation) ; la suppression d'un compte ne retire pas ses e-mails en échec, purge la file si nécessaire.

| Service | URL / port |
| --- | --- |
| Application (React) | http://localhost:5173 |
| API (HTTPS) | https://localhost:8453 (santé : `/api/health`, documentation OpenAPI : `/api/doc.json`) |
| API (HTTP) | http://localhost:8090 |
| Mailpit (e-mails de dev) | http://localhost:8035 |
| PostgreSQL | `127.0.0.1:5452` |

Les ports se surchargent dans `.env`.

### Créer le premier administrateur

Il n'y a pas de « premier compte admin » automatique. Inscris-toi sur http://localhost:5173/inscription, confirme l'e-mail depuis Mailpit, puis :

```bash
docker compose exec php bin/console app:user:grant-admin <email>
```

Le menu « Comptes » apparaît alors (`/admin/comptes`).

### Cookie de session en local

Le cookie `classeur_session` est `Secure` en dev (l'API est servie en HTTPS derrière le proxy Vite). Sur `http://localhost`, Chrome et Firefox l'acceptent ; Safari non : utilise l'un de ces deux navigateurs en développement. Voir l'[ADR 0002](docs/adr/0002-session-cookie-et-csrf.md).

## Commandes

Le `Makefile` sert sous Linux et en CI. Sous Windows, `make` est souvent absent : lance directement les commandes `docker compose` équivalentes.

| `make` | Équivalent |
| --- | --- |
| `make up` | `docker compose up --build --wait` |
| `make down` | `docker compose down` |
| `make sh` | `docker compose exec php bash` |
| `make logs` | `docker compose logs -f` |
| `make test` | `docker compose exec php bin/console doctrine:database:create --if-not-exists --env=test --no-interaction`, `… doctrine:migrations:migrate --env=test --no-interaction --allow-no-migration`, puis `docker compose exec php bin/phpunit` |
| `make phpstan` | `docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G` |
| `make cs` / `make cs-fix` | `docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff` / sans `--dry-run --diff` |
| `make deptrac` | `docker compose exec php php -d error_reporting=24575 vendor/bin/deptrac analyse --no-progress` puis la même commande avec `-c deptrac.contexts.yaml` (frontières entre contextes) |
| `make infection` | `docker compose exec -e XDEBUG_MODE=coverage php php -d error_reporting=24575 vendor/bin/infection --threads=4 --no-progress` |
| `make qa` | phpstan + cs + deptrac + test + infection |
| `make openapi` | `docker compose exec -T -e APP_ENV=test php bin/console nelmio:apidoc:dump --format=json > web/src/api/openapi.json`, puis `cd web && npm run api:types` |
| `make e2e` | `cd web && npx playwright test` |

## Tests

```bash
# API (PHPUnit : unit, integration, functional)
make test

# Web : tests unitaires, lint, types, build (dans web/)
cd web
npm ci
npm test
npm run lint
npm run typecheck
npm run build

# Bout en bout (Playwright) : pile démarrée avec `docker compose up --wait`
cd web
npx playwright install chromium     # une seule fois
npx playwright test
```

Les tests de bout en bout vident le pool des limiteurs (`cache.rate_limiter`) avant de démarrer et utilisent une adresse unique par exécution ; ils lisent les liens des e-mails dans l'API de Mailpit.

## Types de l'API

`web/src/api/schema.d.ts` est généré (openapi-typescript) à partir de `web/src/api/openapi.json`, le document OpenAPI exporté par l'API. Après une modification de l'API, lance `make openapi` et commite les deux fichiers ; la CI vérifie qu'ils sont à jour.

## Documentation

- [Document de conception](docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md)
- [Glossaire](docs/glossaire.md)
- [ADR 0001 — Architecture hexagonale](docs/adr/0001-architecture-hexagonale.md)
- [ADR 0002 — Cookie de session et protection CSRF](docs/adr/0002-session-cookie-et-csrf.md)
