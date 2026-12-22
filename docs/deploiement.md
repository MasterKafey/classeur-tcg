# Déploiement

Classeur se déploie avec une seule image de production (FrankenPHP/Caddy, qui sert aussi l'interface construite) et PostgreSQL, décrits par `compose.prod.yaml`. Ce fichier est autonome : il n'utilise ni `compose.yaml` ni `compose.override.yaml` (la pile de développement).

Trois services : `php` (le site, TLS compris, et les migrations au démarrage), `worker` (tâches asynchrones et planifications) et `database` (PostgreSQL 17). Il n'y a pas de Redis : les messages, les sessions, les limiteurs et les verrous sont dans PostgreSQL.

## Prérequis

- Un hôte avec Docker et Docker Compose (v2).
- Un nom de domaine dont l'enregistrement DNS pointe vers l'hôte, et les ports 80 et 443 ouverts : Caddy obtient et renouvelle seul le certificat TLS.
- Un serveur SMTP pour les e-mails (confirmation d'adresse, mot de passe oublié).
- Un accès sortant vers YGOPRODeck, Scryfall et Cardmarket (catalogue et cotes).

## Variables

Elles se règlent dans `.env.prod`, copié de `.env.prod.dist` (dont toutes les valeurs sont factices). `.env.prod` n'est jamais commité.

| Variable | Rôle | Défaut / exemple |
| --- | --- | --- |
| `SERVER_NAME` | Domaine servi (certificat TLS automatique) ; `:80` pour du HTTP seul | `classeur.example` |
| `HTTP_PORT` | Port HTTP publié sur l'hôte | `80` |
| `HTTPS_PORT` | Port HTTPS publié sur l'hôte | `443` |
| `APP_SECRET` | Secret de l'application (sessions, jetons) | `openssl rand -hex 32` |
| `POSTGRES_DB` | Base créée au premier démarrage | `app` |
| `POSTGRES_USER` | Compte PostgreSQL créé au premier démarrage | `app` |
| `POSTGRES_PASSWORD` | Mot de passe PostgreSQL, en hexadécimal : `openssl rand -hex 24` | à remplacer |
| `DATABASE_URL` | Adresse de la base (hôte `database`), mêmes identifiants que ci-dessus | `postgresql://app:<mot de passe>@database:5432/app?serverVersion=17&charset=utf8` |
| `LOCK_DSN` | Verrous partagés (planifications, limiteurs), schéma `postgresql+advisory` | `postgresql+advisory://app:<mot de passe>@database:5432/app?serverVersion=17&charset=utf8` |
| `MAILER_DSN` | Serveur d'envoi des e-mails | `smtp://user:pass@smtp.example:587` |
| `MAILER_FROM` | Expéditeur des e-mails | `"Classeur <no-reply@classeur.example>"` |
| `APP_WEB_URL` | Adresse publique, sans `/` final (liens des e-mails) | `https://classeur.example` |
| `TRUSTED_PROXIES` | IP ou CIDR du proxy placé devant l'application, séparés par des virgules ; vide sans proxy | vide |
| `CATALOG_SOURCE` | Source du catalogue Yu-Gi-Oh! : `ygoprodeck` ou `fixture` | `ygoprodeck` |
| `MAGIC_CATALOG_SOURCE` | Source du catalogue Magic : `scryfall` ou `fixture` | `scryfall` |
| `PRICE_SOURCE` | Source des cotes : `cardmarket` ou `fixture` | `cardmarket` |

Le mot de passe PostgreSQL est repris tel quel dans les deux adresses : n'y mets que des caractères hexadécimaux (ou d'autres caractères sûrs dans une URL). Le démarrage échoue, avec le nom de la variable, si l'une des variables obligatoires manque. Les valeurs factices de `.env.prod.dist` ne sont pas refusées : pense à les remplacer toutes.

## Premier démarrage

```bash
git clone https://github.com/MasterKafey/classeur-tcg.git && cd classeur-tcg
cp .env.prod.dist .env.prod        # puis remplacer toutes les valeurs factices
docker compose -f compose.prod.yaml --env-file .env.prod up -d --build --wait
```

La construction de l'image prend quelques minutes. Au démarrage, `php` applique les migrations ; `worker` attend qu'il soit sain. Vérifie ensuite :

```bash
docker compose -f compose.prod.yaml --env-file .env.prod ps
curl -fsS https://classeur.example/api/health
```

Le catalogue se remplit seul : la liste des extensions est synchronisée chaque jour à 4 h. Pour ne pas attendre :

```bash
docker compose -f compose.prod.yaml --env-file .env.prod exec php bin/console app:catalog:sync-sets yugioh
docker compose -f compose.prod.yaml --env-file .env.prod exec php bin/console app:catalog:sync-sets magic
```

## Créer le premier administrateur

Il n'y a pas de compte administrateur automatique. Inscris-toi sur le site, confirme l'adresse par le lien reçu, puis promeus le compte (déjà confirmé et actif) :

```bash
docker compose -f compose.prod.yaml --env-file .env.prod exec php bin/console app:user:grant-admin <email>
```

Le lien « Administration » apparaît alors dans le menu.

## Derrière un reverse proxy

Par défaut, Caddy termine le TLS lui-même (ports 80 et 443). Si un proxy placé devant s'en charge (autre Caddy, nginx, Traefik, répartiteur de charge) :

1. Mets `SERVER_NAME=:80` : Caddy sert en HTTP seul et ne demande aucun certificat. Choisis `HTTP_PORT` (par exemple `8080`) et laisse `APP_WEB_URL` à l'adresse publique en `https://`.
2. Renseigne `TRUSTED_PROXIES` avec l'adresse (ou le CIDR) du proxy, par exemple `TRUSTED_PROXIES=172.18.0.0/16`.
3. Fais transmettre `X-Forwarded-For`, `X-Forwarded-Proto` et `X-Forwarded-Host`.

`TRUSTED_PROXIES` indique à Symfony de croire ces en-têtes, mais seulement s'ils viennent de ces adresses. Sans cela, l'adresse du client est celle du proxy (tous les visiteurs partagent alors les mêmes limiteurs de tentatives) et l'application se croit en HTTP, donc le cookie de session ne serait pas `Secure`. Ne mets jamais une plage plus large que le proxy : un client pourrait falsifier son adresse.

L'interface et l'API doivent rester sur le même domaine (le cookie de session est `SameSite=Lax`).

## Mises à jour

```bash
git pull
docker compose -f compose.prod.yaml --env-file .env.prod up -d --build --wait
```

Les migrations sont appliquées automatiquement au démarrage de `php` (`RUN_MIGRATIONS=1`) ; `worker` ne les joue jamais. Fais une sauvegarde avant une mise à jour qui contient une migration. La base et les images de cartes sont dans des volumes : elles survivent à la reconstruction.

## Sauvegardes

La base est la seule donnée à sauvegarder. `scripts/backup.sh` exécute `pg_dump` (format personnalisé) dans le conteneur `database` (`docker compose exec`) et écrit un fichier horodaté :

```bash
scripts/backup.sh                    # ./backups/classeur-AAAAMMJJ-HHMMSS.dump
scripts/backup.sh /srv/sauvegardes   # autre dossier
```

Le script lit `.env.prod` (variable `COMPOSE_ENV_FILE` pour un autre fichier). Pour une sauvegarde quotidienne, une entrée cron suffit, par exemple `15 3 * * * cd /srv/classeur && scripts/backup.sh /srv/sauvegardes`. Copie les fichiers hors de l'hôte et purge les anciens : le script n'en supprime aucun.

Les images des cartes (volume `card_images`) n'ont pas besoin d'être sauvegardées : ce sont des copies de la source, retéléchargées par la synchronisation d'une extension (`app:catalog:sync-set`). Le volume `caddy_data` garde les certificats TLS ; le perdre ne coûte qu'un renouvellement.

### Restauration (et test de restauration)

Arrête les services qui écrivent, remets la base à neuf, restaure, puis redémarre :

```bash
C="docker compose -f compose.prod.yaml --env-file .env.prod"
$C stop php worker
$C exec -T database sh -c 'dropdb --force -U "$POSTGRES_USER" "$POSTGRES_DB" && createdb -U "$POSTGRES_USER" "$POSTGRES_DB"'
scripts/backup.sh restore backups/classeur-AAAAMMJJ-HHMMSS.dump
$C start php worker
curl -fsS https://classeur.example/api/health
$C exec php bin/console doctrine:migrations:up-to-date
```

Une sauvegarde qu'on n'a jamais restaurée ne vaut rien : fais cet essai sur une copie du dépôt avec un `.env.prod` de test et un autre nom de projet (`COMPOSE_PROJECT=essai scripts/backup.sh restore …`), jamais sur la production. Le test de fumée `api/tests/Smoke/run-prod-compose.sh` déroule exactement ce parcours (sauvegarde, suppression de la base, restauration, `/api/health` à 200, migrations à jour) sur une pile jetable, et la CI le lance.

## Surveillance

- `GET /api/health` répond 200 avec un JSON quand l'application tourne. L'image a aussi un `HEALTHCHECK` : `docker compose ps` affiche `healthy`.
- Journaux : `docker compose -f compose.prod.yaml --env-file .env.prod logs -f php worker`.
- Le `worker` fait les envois d'e-mails, la synchronisation du catalogue, le téléchargement des images, les cotes (6 h, Paris) et la purge quotidienne des comptes (4 h). Il s'arrête volontairement toutes les heures (`--time-limit=3600`) et `restart: unless-stopped` le relance : ces redémarrages sont normaux. S'il est arrêté, les extensions suivies restent « En préparation » et plus aucun e-mail ne part.
- Messages en échec (reprises épuisées) : `exec php bin/console messenger:failed:show`. Ils contiennent des données personnelles (adresse, lien avec jeton) : rejoue-les (`messenger:failed:retry`) ou purge-les (`messenger:failed:remove --all --force`), voir le README.

## Limites connues

Relevées aux plans 7 et 8 et gardées à dessein pour la v1 (détails dans `docs/superpowers/plans/`) :

- **Événement `UserDeleted` sans outbox.** Il est publié après le commit, puis mis en file. Une panne entre les deux laisse les données des autres contextes (collection, etc.) d'un compte supprimé. Une outbox est à prévoir.
- **Purge et réinitialisation du mot de passe.** La purge quotidienne et une réinitialisation de mot de passe peuvent se croiser sur le même compte : pas de verrou de ligne.
- **`Retry-After` approximatif.** Pour les limiteurs autres que la connexion, `ProblemJsonExceptionListener` peut annoncer jusqu'à une seconde de trop. Sans conséquence pour un client qui patiente.
- **Test `BatchesTest` intermittent.** Il a échoué une fois (ordre des lots) sans qu'on le reproduise ; la cause est inconnue. À surveiller à la première exécution en CI.
- **Un seul hôte.** La pile n'est pas conçue pour plusieurs instances `php` : le volume `card_images` est local et seul `php` applique les migrations.
- **Images de cartes.** Aucune n'est livrée : elles sont téléchargées depuis la source par le worker.

Les autres reports du plan 8 (en-têtes de sécurité modifiables par `CADDY_SERVER_EXTRA_DIRECTIVES`, valeurs factices non refusées au démarrage, etc.) sont dans `docs/superpowers/plans/2026-12-22-plan-8-reste-a-faire.md`.
