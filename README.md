# Classeur

Site de gestion de collections de cartes multi-TCG : catalogue d'extensions et de versions, possessions par utilisateur, mouvements et cotes. Backend Symfony (architecture hexagonale) dans `api/`, frontend React/Vite/TypeScript dans `web/`.

## Fonctionnalités

- **Comptes** : inscription avec confirmation par e-mail, connexion, mot de passe oublié, page de compte (profil, mot de passe, export et suppression des données), administration des comptes.
- **Catalogue multi-jeux** : Yu-Gi-Oh!, Magic: The Gathering, Pokémon et Cyberpunk TCG. Recherche d'extensions par code ou par nom (un onglet par jeu), suivi d'une extension, dont le contenu (cartes, versions, raretés, images) est alors chargé en tâche de fond.
- **Classeur d'une extension** : la grille de toutes ses cartes, atténuées tant qu'elles manquent, avec un badge de quantité et les effets de rareté. Des barres de progression par rareté. Des filtres (possédées, manquantes, doubles, rareté, famille), le regroupement par carte ou par version, le tri et une recherche tolérante (`FR034`, `MAMO-FR034`, `34` ou un bout de nom trouvent la même carte).
- **Ajout rapide** : on dicte ses cartes en une ligne (`001*2+002` pour Yu-Gi-Oh!, `1 + 1 f*2 + 4 e` pour Magic : `f` foil, `e` gravée ; `1 r, 2 pb*2` pour Pokémon : `r` reverse, `h` holo, `pb` Poké Ball, `mb` Master Ball, `c` Cosmos ; `1 b, 7*2` pour Cyberpunk TCG : `b` Beta), avec un aperçu immédiat de ce qui sera ajouté ; une saisie qui contient une erreur n'ajoute rien et montre les morceaux refusés. Le zoom d'une carte propose aussi des boutons +/− par version et par langue.
- **Historique et annulation** : chaque saisie forme un lot, qu'on annule d'un clic depuis la notification ou l'historique. Les quantités ne sont jamais écrasées : tout passe par des mouvements, et une même saisie envoyée deux fois n'est appliquée qu'une fois.
- **Tableau de bord** : la page d'accueil montre la progression de chaque extension suivie (cartes possédées, exemplaires, doubles).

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

## Administration

Un compte devient administrateur par la console, sur un compte déjà confirmé (voir « Créer le premier administrateur ») :

```bash
docker compose exec php bin/console app:user:grant-admin <email>
```

Le lien « Administration » du menu ouvre quatre écrans :

- **Comptes** (`/admin/comptes`) : rechercher un compte, le bloquer ou le débloquer, lui donner ou lui retirer le rôle d'administrateur.
- **Catalogue** (`/admin/catalogue`) : chercher une extension, relancer la synchronisation de la liste ou des cotes du jeu, resynchroniser ou activer une extension que personne ne suit encore.
- **Cotes d'une extension** (`/admin/catalogue/:id`, bouton « Cotes ») : lier l'extension à son extension Cardmarket (candidates proposées ou identifiant libre), puis corriger ou retirer la correspondance de chaque version avec un produit.
- **Corrections** (`/admin/corrections`) : relire les noms proposés par la communauté ; l'administrateur peut accepter la proposition, l'accepter en modifiant le nom, ou la refuser.

Les propositions viennent des utilisateurs : depuis le zoom d'une carte du classeur, « Proposer une correction du nom » envoie un nom dans la langue choisie, qui attend la décision d'un administrateur.

## Catalogue

Le catalogue (extensions, cartes, versions, images) est commun à tous les utilisateurs. La liste des extensions est synchronisée automatiquement ; le contenu d'une extension n'est chargé, en tâche de fond, que si quelqu'un la suit (page « Mes extensions », `/extensions`) ou si un administrateur l'active.

### Jeux

Le catalogue gère quatre jeux, chacun dans son module (voir l'[ADR 0003](docs/adr/0003-modules-de-jeu-et-perimetre-de-synchronisation.md)) :

| Jeu | Code | Source du catalogue | Particularités |
| --- | --- | --- | --- |
| Yu-Gi-Oh! | `yugioh` | YGOPRODeck | Une version par rareté. |
| Magic: The Gathering | `magic` | Scryfall | Une version par finition (normale, foil, gravée) ; cartes à deux faces et numéros comme `5a` ou `7★` ; cotes Cardmarket reliées par l'identifiant Cardmarket de Scryfall (correspondance exacte). |
| Pokémon | `pokemon` | TCGdex | Noms, extensions et images en français (repli sur l'anglais) ; une version par finition (normale, holo, reverse, reverse Poké Ball et Master Ball, holo Cosmos) ; extensions Pokémon TCG Pocket exclues ; cotes Cardmarket reliées par l'identifiant Cardmarket de chaque version. |
| Cyberpunk TCG | `cyberpunk` | Deckodex | Une version par impression (rareté, normale ou Beta) ; les promos sont des extensions à part ; données créditées en pied de page (lien vers Deckodex) ; cotes Cardmarket (jeu 23) : les versions Beta ont leur propre extension Cardmarket, les versions de même nom sont reliées aux produits de ce nom par rareté puis numéro, et les raretés R et au-dessus sont lues dans les prix foil. |

Les sources sont choisies par les variables `CATALOG_SOURCE` (Yu-Gi-Oh!), `MAGIC_CATALOG_SOURCE` (Magic), `POKEMON_CATALOG_SOURCE` (Pokémon), `CYBERPUNK_CATALOG_SOURCE` (Cyberpunk TCG) et `PRICE_SOURCE` (cotes), transmises par `compose.yaml` aux services `php` et `worker` :

| Variable | Valeur | Source |
| --- | --- | --- |
| `CATALOG_SOURCE` | `ygoprodeck` (défaut) | API publique de YGOPRODeck |
| `CATALOG_SOURCE` | `fixture` | Jeu synthétique `api/fixtures/catalog/yugioh/` : `DEMO1` (12 cartes) et `DEMO2` (6 cartes), noms inventés, image placeholder. Pour la CI e2e et les démos, sans aucun appel réseau. |
| `MAGIC_CATALOG_SOURCE` | `scryfall` (défaut) | API publique de Scryfall |
| `MAGIC_CATALOG_SOURCE` | `fixture` | Jeu synthétique `api/fixtures/catalog/magic/` : l'extension `DMG1` (8 cartes, dont une à deux faces et des finitions foil et gravée), noms inventés. Pour la CI e2e et les démos, sans aucun appel réseau. |
| `POKEMON_CATALOG_SOURCE` | `tcgdex` (défaut) | API publique de TCGdex (`api.tcgdex.net`, images sur `assets.tcgdex.net`) |
| `POKEMON_CATALOG_SOURCE` | `fixture` | Jeu synthétique `api/fixtures/catalog/pokemon/` : l'extension `PKD` (6 cartes, avec des reverses Poké Ball et Master Ball), noms inventés. Pour la CI e2e et les démos, sans aucun appel réseau. |
| `CYBERPUNK_CATALOG_SOURCE` | `deckodex` (défaut) | API publique de Deckodex (`deckodex.com/api/v1`, images sur `img.deckodex.com`) |
| `CYBERPUNK_CATALOG_SOURCE` | `fixture` | Jeu synthétique `api/fixtures/catalog/cyberpunk/` : l'extension `CPD` (7 cartes, avec des Beta) et une promo `CPP`, noms inventés. Pour la CI e2e et les démos, sans aucun appel réseau. |
| `PRICE_SOURCE` | `cardmarket` (défaut) | Fichiers publics de Cardmarket (liste des produits et guide des prix, mis à jour une fois par jour) |
| `PRICE_SOURCE` | `fixture` | Fichiers Cardmarket synthétiques `api/fixtures/cardmarket/`, alignés sur les noms des extensions de démonstration (`DEMO1`/`DEMO2`, `DMG1`, `PKD`, `CPD`/`CPP`). Pour la CI e2e et les démos, sans aucun appel réseau. |

```bash
CATALOG_SOURCE=fixture MAGIC_CATALOG_SOURCE=fixture POKEMON_CATALOG_SOURCE=fixture CYBERPUNK_CATALOG_SOURCE=fixture PRICE_SOURCE=fixture docker compose up -d --wait php worker   # bascule sur les jeux synthétiques
docker compose up -d --wait php worker                                               # retour aux sources par défaut
```

Synchronisation à la main :

```bash
docker compose exec php bin/console app:catalog:sync-sets yugioh        # liste des extensions d'un jeu (`magic`, `pokemon` ; immédiat)
docker compose exec php bin/console app:catalog:sync-sets pokemon       # liste des extensions Pokémon (une requête TCGdex par extension)
docker compose exec php bin/console app:catalog:sync-set yugioh MAMO    # met en file le contenu d'une extension
```

Planification (Symfony Scheduler, fuseau Europe/Paris) :

- 04:00 : liste des extensions de chaque jeu ;
- 04:30 : nouvel essai des extensions suivies en erreur et rafraîchissement de celles chargées depuis plus de 7 jours.

Le service `worker` consomme `async scheduler_catalog scheduler_pricing scheduler_identity` : il traite la planification, la synchronisation du contenu, le téléchargement des images, la mise à jour quotidienne des cotes Cardmarket (6 h, heure de Paris, et un rattrapage à 14 h si celle du matin a échoué), la purge quotidienne des jetons expirés, des comptes jamais confirmés et des états expirés des limiteurs (4 h, `app:identity:purge`) et les événements d'intégration (suppression d'un compte : ses données des autres contextes, avec 5 reprises espacées). Sans lui, une extension suivie reste « En préparation ».

Les images sont téléchargées depuis la source puis servies par l'API (`/api/catalog/images/…`), jamais affichées depuis le serveur de la source. Elles sont stockées dans `api/var/storage/images`, ignoré par git : aucune image de carte n'est jamais commitée.

### Images propres à chaque version (Yu-Gi-Oh!)

En plus de l'image de la carte, chaque version (rareté) d'une extension Yu-Gi-Oh! peut avoir sa propre image, tirée de Yugipedia (hôtes `yugipedia.com` et `img.yugipedia.com` uniquement) par le job `DownloadPrintingImages`, lancé après le téléchargement des images de l'extension.

- **Choix du fichier** : région EN puis EU ; édition 1E, puis UE, puis LE, puis sans édition ; les fichiers « -OP » et « artwork » sont ignorés ; le nom du fichier commence par le nom anglais de la carte sans les caractères hors `[A-Za-z0-9]`. La rareté du fichier doit correspondre à celle de la version (par exemple UR avec « -EA » pour une Rare Extended Art, interdit pour les autres).
- **Politesse** : une requête par seconde au plus et par hôte, User-Agent générique, aucune redirection suivie. L'image d'origine (l'API refuse les miniatures) est ré-encodée par gd en JPEG de 420 px au plus ; plus de 5 Mo ou un autre format que PNG/JPEG est refusé.
- **Stockage** : `<jeu>/<EXTENSION>/<fichier>-<RARETÉ>.jpg`, servi sous `/api/catalog/images/…`.
- **Nouvelle tentative** : une version sans image essayée il y a moins de 7 jours n'est pas retentée par la mise à jour des extensions suivies ; le job, lui, retente toutes les versions sans image.
- **Repli** : sans image propre, la tuile affiche l'image de la carte.
- Avec `CATALOG_SOURCE=fixture` (CI), aucune requête réseau : seule DEMO1 006 SCR reçoit l'image factice.

## Reprendre les données de l'ancien site

Une commande ponctuelle reprend dans Classeur les données de l'ancien site (`site/`) : extensions (chargées et suivies), possessions (en français), noms français validés et historique des cotes. Les liens Cardmarket des extensions ne sont pas repris : l'ancien site les calculait, Classeur calcule les siens. L'ancienne base n'est que lue, dans des transactions en lecture seule.

1. **Crée ton compte** par l'inscription normale du site, puis confirme-le avec le lien reçu par e-mail. La commande ne crée aucun compte.
2. **Renseigne l'adresse de l'ancienne base** dans `api/.env.local` (ignoré par git, jamais commité) :

   ```dotenv
   LEGACY_DATABASE_URL=postgresql://classeur:<mot de passe>@host.docker.internal:5442/classeur?serverVersion=17&charset=utf8
   ```

   Le service `php` joint le poste hôte par `host.docker.internal` (`compose.yaml`).
3. **Lance d'abord une simulation** : tout est lu et rapproché, rien n'est écrit. Une extension pas encore chargée dans Classeur y apparaît « à charger ».

   ```bash
   docker compose exec php bin/console app:legacy:import --user=<ton e-mail> --dry-run
   ```

4. **Lance la reprise** :

   ```bash
   docker compose exec php bin/console app:legacy:import --user=<ton e-mail>
   ```

   Si l'ancienne base a plusieurs comptes, ajoute `--legacy-user=<identifiant>`. Relancer la commande ne double rien : une possession, une cote ou un nom déjà repris est sauté.

Le rapport donne, par extension, les exemplaires de l'ancienne base et ceux repris, les lignes non rapprochées (aucune version de Classeur pour ce code, ce numéro et cette rareté), les noms validés ou déjà bons et les cotes insérées, puis la liste des lignes non rapprochées. Les cotes du jour sont demandées en tâche de fond (service `worker`).

| Code de sortie | Signification |
| --- | --- |
| `0` | Tous les exemplaires sont repris. |
| `1` | Deux cas. Refus avant toute écriture, rien n'est écrit : compte inconnu ou pas confirmé, compte de l'ancienne base absent ou à préciser, `LEGACY_DATABASE_URL` vide. Ou « La reprise de la collection a échoué » : aucune possession n'est ajoutée, mais les extensions suivies et chargées, les noms et les cotes déjà repris restent (relancer est sans risque). |
| `2` | Des lignes ne sont pas rapprochées (ou, en simulation, des extensions restent à charger), ou une extension n'a pas autant d'exemplaires repris que dans l'ancien site (signalée par un avertissement) ; le reste est repris. |

Une fois la reprise faite, vide `LEGACY_DATABASE_URL` dans `api/.env.local`.

## Déployer

Une seule image de production et `compose.prod.yaml` (FrankenPHP/Caddy avec TLS automatique, worker, PostgreSQL) :

```bash
cp .env.prod.dist .env.prod        # remplacer toutes les valeurs factices
docker compose -f compose.prod.yaml --env-file .env.prod up -d --build --wait
```

Variables, premier administrateur, reverse proxy, mises à jour, sauvegardes (`scripts/backup.sh`) et limites connues : [docs/deploiement.md](docs/deploiement.md). Licence : [MIT](LICENSE).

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

Les parcours du catalogue (suivre `DEMO1`, attendre « Prête », voir ses 12 cartes) et de la collection (ajout rapide `001*2+002` sur `DEMO1`, annulation, tableau de bord à 0 %) exigent une pile démarrée avec `CATALOG_SOURCE=fixture` : le `globalSetup` lance alors `app:catalog:sync-sets yugioh`. Le parcours des cotes (`app:pricing:refresh yugioh`, valeur au tableau de bord, panneau « Cote » du zoom) exige en plus `PRICE_SOURCE=fixture` : `CATALOG_SOURCE=fixture PRICE_SOURCE=fixture docker compose up -d --wait`. Le parcours Magic (suivre `DMG1`, ajout rapide `1 + 1 f*2 + 3 + 4 e`, classeur par finition, valeur après `app:pricing:refresh magic`) exige `MAGIC_CATALOG_SOURCE=fixture` en plus des deux autres ; le `globalSetup` lance alors `app:catalog:sync-sets magic`. Le parcours Pokémon (suivre `PKD`, ajout rapide `1 r, 2 pb*2`, classeur, valeur après `app:pricing:refresh pokemon`) exige de même `POKEMON_CATALOG_SOURCE=fixture` ; le `globalSetup` lance alors `app:catalog:sync-sets pokemon`. Le parcours Cyberpunk TCG (suivre `CPD`, ajout rapide `1 b, 7*2` avec la Beta, image JPEG de la carte, valeur et panneau « Cote » du zoom après `app:pricing:refresh cyberpunk`, zoom sans lien Cardmarket, crédit Deckodex en pied de page) exige `CYBERPUNK_CATALOG_SOURCE=fixture` en plus de `PRICE_SOURCE=fixture` ; le `globalSetup` lance alors `app:catalog:sync-sets cyberpunk`. Avec les sources par défaut, ces parcours sont ignorés et rien n'est demandé à YGOPRODeck, Scryfall, TCGdex, Deckodex ni Cardmarket ; en CI, une source autre que `fixture` fait échouer l'exécution. En local, les lancer uniquement avec la pile en mode fixture : ils écrivent dans la base de dev. Ils y laissent les comptes `e2e-…@exemple.fr` (à supprimer à la main au besoin), leurs possessions et les extensions `DEMO1`/`DEMO2`. En fin de parcours, même en cas d'échec, le compte ne suit plus `DEMO1` : sinon, revenu à la source YGOPRODeck, `RefreshTrackedSets` la remettrait en file chaque jour pour rien.

## Types de l'API

`web/src/api/schema.d.ts` est généré (openapi-typescript) à partir de `web/src/api/openapi.json`, le document OpenAPI exporté par l'API. Après une modification de l'API, lance `make openapi` et commite les deux fichiers ; la CI vérifie qu'ils sont à jour.

## Documentation

- [Document de conception](docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md)
- [Glossaire](docs/glossaire.md)
- [ADR 0001 — Architecture hexagonale](docs/adr/0001-architecture-hexagonale.md)
- [ADR 0002 — Cookie de session et protection CSRF](docs/adr/0002-session-cookie-et-csrf.md)
