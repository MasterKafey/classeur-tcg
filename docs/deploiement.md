# Déploiement

Classeur se déploie avec une seule image de production (FrankenPHP/Caddy, qui sert aussi l'interface construite) et PostgreSQL, décrits par `compose.prod.yaml`. Ce fichier est autonome : il n'utilise ni `compose.yaml` ni `compose.override.yaml` (la pile de développement).

Trois services : `php` (le site, TLS compris, et les migrations au démarrage), `worker` (tâches asynchrones et planifications) et `database` (PostgreSQL 17). Il n'y a pas de Redis : les messages, les sessions, les limiteurs et les verrous sont dans PostgreSQL.

## Prérequis

- Un hôte avec Docker et Docker Compose (v2).
- Un nom de domaine dont l'enregistrement DNS pointe vers l'hôte, et les ports 80 et 443 ouverts : Caddy obtient et renouvelle seul le certificat TLS.
- Un serveur SMTP pour les e-mails (confirmation d'adresse, mot de passe oublié).
- Un accès sortant vers YGOPRODeck, Scryfall, TCGdex (`api.tcgdex.net` et `assets.tcgdex.net`, pour les images) et Cardmarket (catalogue et cotes).

## Variables

Elles se règlent dans `.env.prod`, copié de `.env.prod.dist` (dont toutes les valeurs sont factices). `.env.prod` n'est jamais commité.

| Variable | Rôle | Défaut / exemple |
| --- | --- | --- |
| `SERVER_NAME` | Domaine servi (certificat TLS automatique) ; `:80` pour du HTTP seul | `classeur.example` |
| `HTTP_PORT` | Port HTTP publié sur l'hôte | `80` |
| `HTTPS_PORT` | Port HTTPS publié sur l'hôte | `443` |
| `HTTP_BIND`, `HTTPS_BIND` | Adresse de l'hôte sur laquelle écoutent ces ports ; `127.0.0.1` derrière un reverse proxy | vide (toutes, IPv4 et IPv6) |
| `PROD_SUBNET` | Sous-réseau du réseau Docker de la pile (adresse connue du proxy) | `172.30.42.0/24` |
| `APP_SECRET` | Secret de l'application (sessions, jetons) | `openssl rand -hex 32` |
| `POSTGRES_DB` | Base créée au premier démarrage | `app` |
| `POSTGRES_USER` | Compte PostgreSQL créé au premier démarrage | `app` |
| `POSTGRES_PASSWORD` | Mot de passe PostgreSQL, en hexadécimal : `openssl rand -hex 24` | à remplacer |
| `DATABASE_URL` | Adresse de la base (hôte `database`), mêmes identifiants que ci-dessus | `postgresql://app:<mot de passe>@database:5432/app?serverVersion=17&charset=utf8` |
| `LOCK_DSN` | Verrous partagés (planifications, limiteurs), schéma `postgresql+advisory` | `postgresql+advisory://app:<mot de passe>@database:5432/app?serverVersion=17&charset=utf8` |
| `MAILER_DSN` | Serveur d'envoi des e-mails | `smtp://user:pass@smtp.example:587` |
| `MAILER_FROM` | Expéditeur des e-mails | `"Classeur <no-reply@classeur.example>"` |
| `APP_WEB_URL` | Adresse publique, sans `/` final (liens des e-mails) | `https://classeur.example` |
| `TRUSTED_PROXIES` | IP ou CIDR du proxy placé devant l'application, séparés par des virgules ; vide sans proxy (voir « Derrière un reverse proxy ») | vide |
| `CATALOG_SOURCE` | Source du catalogue Yu-Gi-Oh! : `ygoprodeck` ou `fixture` | `ygoprodeck` |
| `MAGIC_CATALOG_SOURCE` | Source du catalogue Magic : `scryfall` ou `fixture` | `scryfall` |
| `POKEMON_CATALOG_SOURCE` | Source du catalogue Pokémon : `tcgdex` ou `fixture` | `tcgdex` |
| `CYBERPUNK_CATALOG_SOURCE` | Source du catalogue Cyberpunk TCG : `deckodex` ou `fixture` | `deckodex` |
| `PRICE_SOURCE` | Source des cotes : `cardmarket` ou `fixture` | `cardmarket` |

Le mot de passe PostgreSQL est repris tel quel dans les deux adresses : n'y mets que des caractères hexadécimaux (ou d'autres caractères sûrs dans une URL). Le démarrage échoue, avec le nom de la variable, si l'une des variables obligatoires manque. `php` et `worker` refusent aussi de démarrer si `APP_SECRET`, `DATABASE_URL` ou `LOCK_DSN` contient encore une valeur factice de `.env.prod.dist` (`replace-me-…`) ; les autres valeurs factices (`MAILER_DSN`, domaine…) ne sont pas détectées : pense à les remplacer toutes.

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
docker compose -f compose.prod.yaml --env-file .env.prod exec php bin/console app:catalog:sync-sets pokemon
```

Les codes européens des extensions Yu-Gi-Oh! (LOB s'imprime LDD-F001 en français, SDK DDK, SDY DDY), lus sur Yugipedia, sont relus chaque lundi à 5 h. Ils servent à la recherche, à l'affichage « LOB · LDD » et à l'ajout rapide des numéros imprimés sur les cartes françaises. Une fois la liste des extensions chargée, lance la première lecture sans attendre le lundi (une trentaine de requêtes, une par seconde) :

```bash
docker compose -f compose.prod.yaml --env-file .env.prod exec php bin/console app:catalog:sync-regional-codes yugioh
```

## Créer le premier administrateur

Il n'y a pas de compte administrateur automatique. Inscris-toi sur le site, confirme l'adresse par le lien reçu, puis promeus le compte (déjà confirmé et actif) :

```bash
docker compose -f compose.prod.yaml --env-file .env.prod exec php bin/console app:user:grant-admin <email>
```

Le lien « Administration » apparaît alors dans le menu.

## Derrière un reverse proxy

Par défaut, Caddy termine le TLS lui-même (ports 80 et 443, sur toutes les adresses de l'hôte) et `TRUSTED_PROXIES` reste vide. Si un proxy placé devant s'en charge (autre Caddy, nginx, Traefik, répartiteur de charge), règle `.env.prod` ainsi :

```dotenv
SERVER_NAME=:80
APP_WEB_URL=https://classeur.example
HTTP_BIND=127.0.0.1
HTTP_PORT=8080
HTTPS_BIND=127.0.0.1
HTTPS_PORT=8443
TRUSTED_PROXIES=172.30.42.1
```

1. `SERVER_NAME=:80` : Caddy sert en HTTP seul et ne demande aucun certificat. `APP_WEB_URL` reste l'adresse publique en `https://` (liens des e-mails).
2. `HTTP_BIND=127.0.0.1` : le HTTP en clair n'écoute que sur l'hôte, le proxy le joint à `http://127.0.0.1:8080`. Sans cela, le port 8080 serait ouvert à tous, sans TLS, et contournerait le proxy.
3. `HTTPS_BIND=127.0.0.1` et `HTTPS_PORT=8443` (ou tout autre port libre) : le 443 du conteneur ne sert plus, mais compose le publie toujours. Il ne doit ni être exposé ni prendre le 443 du proxy (sinon `docker compose up` échoue avec « port is already allocated »).
4. `TRUSTED_PROXIES` : l'adresse d'où le proxy arrive, connue d'avance parce que le réseau de la pile a un sous-réseau fixe (`PROD_SUBNET`, `172.30.42.0/24` par défaut) :
   - proxy sur l'hôte (il joint `http://127.0.0.1:8080`) : les connexions arrivent de la passerelle du réseau, `TRUSTED_PROXIES=172.30.42.1` ;
   - proxy dans un conteneur relié au réseau de la pile (`docker network connect classeur-prod_default <conteneur>`, il joint `http://php:80`) : son adresse est dans le sous-réseau, `TRUSTED_PROXIES=172.30.42.0/24`.

   Si le sous-réseau est déjà pris sur l'hôte, change `PROD_SUBNET` et adapte `TRUSTED_PROXIES`. `docker network inspect classeur-prod_default --format '{{range .IPAM.Config}}{{.Subnet}} {{.Gateway}}{{end}}'` affiche le sous-réseau et la passerelle réels.
5. Le proxy doit **remplacer** `X-Forwarded-For` (par l'adresse du client qu'il voit) et `X-Forwarded-Proto` (`https`), jamais recopier ceux envoyés par le client. Avec nginx : `proxy_set_header X-Forwarded-For $remote_addr;` et `proxy_set_header X-Forwarded-Proto $scheme;` (pas `$proxy_add_x_forwarded_for`, qui garde la valeur du client). Caddy (`reverse_proxy`) et Traefik le font d'eux-mêmes. L'application ne croit que ces deux en-têtes : ni `X-Forwarded-Host` ni `X-Forwarded-Port`.

`TRUSTED_PROXIES` indique à Symfony de croire ces en-têtes, mais seulement s'ils viennent de ces adresses. Sans cela, l'adresse du client est celle du proxy : tous les visiteurs partagent alors les mêmes limiteurs de tentatives (5 inscriptions par heure pour tout le site, par exemple). Ne le renseigne **jamais** quand Caddy termine lui-même le TLS, ni avec un `HTTP_BIND` autre que `127.0.0.1` : un visiteur qui joint directement le port publié arrive lui aussi de la passerelle et pourrait falsifier son adresse. Le cookie de session est toujours `Secure` en production, quel que soit le proxy.

### Vérifier la configuration du proxy

Le cookie de session, à la connexion par le proxy (avec un compte confirmé) : la ligne doit contenir `secure` (et `httponly`, `samesite=lax`).

```bash
curl -si -X POST https://classeur.example/api/auth/login -H 'Content-Type: application/json' \
  -d '{"email":"<adresse>","password":"<mot de passe>"}' | grep -i '^set-cookie: classeur_session'
```

L'adresse du client vue par l'application : une demande de réinitialisation (réponse 202, aucun e-mail pour une adresse inconnue) est comptée par le limiteur sous la clé `reset:<adresse IP du client>`. Depuis un poste dont tu connais l'adresse IP publique :

```bash
curl -s -o /dev/null -w '%{http_code}\n' -X POST https://classeur.example/api/auth/password-reset/request \
  -H 'Content-Type: application/json' -d '{"email":"verification@classeur.example"}'
docker compose -f compose.prod.yaml --env-file .env.prod exec database psql -U app -d app -tA \
  -c "SELECT COUNT(*) FROM cache_items WHERE position(convert_to('reset:<adresse IP publique du poste>', 'UTF8') in item_data) > 0"
```

`1` : l'application voit le vrai client. `0` : elle voit le proxy (la même requête avec `reset:172.30.42.1` donne `1`) ; vérifie `TRUSTED_PROXIES` et les en-têtes envoyés par le proxy. (`-U` et `-d` : `POSTGRES_USER` et `POSTGRES_DB`.) Le test de fumée `api/tests/Smoke/run-prod-compose.sh` fait cette vérification avec un proxy simulé sur l'hôte.

L'interface et l'API doivent rester sur le même domaine (le cookie de session est `SameSite=Lax`).

## Mises à jour

```bash
git pull
docker compose -f compose.prod.yaml --env-file .env.prod up -d --build --wait
```

Les migrations sont appliquées automatiquement au démarrage de `php` (`RUN_MIGRATIONS=1`) ; `worker` ne les joue jamais. Fais une sauvegarde avant une mise à jour qui contient une migration. La base et les images de cartes sont dans des volumes : elles survivent à la reconstruction.

Les colonnes ajoutées par une migration gardent une valeur par défaut, pour que l'ancien `worker`, encore en marche pendant `up`, continue d'écrire sans les connaître.

### Mise à jour des codes européens et des numéros européens (Yu-Gi-Oh!)

La mise à jour qui ajoute les codes européens (migrations `Version20261231210000` et `Version20261231220000`) corrige aussi la numérotation de quelques anciennes extensions Yu-Gi-Oh! : les numéros européens (LOB-E003…) ne prennent plus la place d'une autre carte, et les cartes seulement européennes gardent leur lettre (WC4-E002). Juste après le déploiement :

1. Resynchronise le contenu des extensions touchées déjà chargées, sans attendre la nuit :

   ```bash
   for set in LOB SDK SDY MRL WC4 SDD TSC DL1; do
     docker compose -f compose.prod.yaml --env-file .env.prod exec php bin/console app:catalog:sync-set yugioh "$set"
   done
   ```

   La commande met en file une extension même non chargée ; ne garde que celles qui sont « Prête » si tu ne veux pas charger les autres. Chaque carte stockée suit son numéro corrigé avec son identifiant, et une carte stockée deux fois par l'ancienne numérotation est fusionnée : les exemplaires possédés restent sur la même carte, quantités additionnées. Si une extension passe « Erreur, nouvel essai prévu » avec `Catalog set content not merged: a stored card cannot be placed safely` dans les journaux du `worker`, son contenu n'a pas été modifié : regarde la carte indiquée avant de relancer.

2. Lance une fois la lecture des codes régionaux (voir « Premier démarrage ») :

   ```bash
   docker compose -f compose.prod.yaml --env-file .env.prod exec php bin/console app:catalog:sync-regional-codes yugioh
   ```

   Sinon ils n'apparaissent qu'à la lecture planifiée du lundi suivant. Tant que le contenu d'une extension n'a pas été resynchronisé (étape 1), l'ajout rapide y refuse les numéros régionaux (LDD-F001) avec « Numéro régional sans correspondance vérifiée » : les numéros anglais restent acceptés.

### Extensions ajoutées depuis Yugipedia (Yu-Gi-Oh!)

La mise à jour qui permet d'ajouter une extension Yu-Gi-Oh! depuis Yugipedia (extensions japonaises comme SK2, packs de jetons TKN3/TKN4, absents de YGOPRODeck) contient deux migrations :

- `Version20270101100000` ajoute à `catalog_set` les colonnes `origin` (valeur par défaut `catalog`), `region` et `printed_code`.
- `Version20270102100000` ajoute `added_by` (le compte qui a ajouté l'extension) et un index unique partiel : une même liste Yugipedia n'est ajoutée qu'une fois, même par deux requêtes simultanées.

Les deux sont réversibles et gardent des valeurs par défaut : l'ancien `worker` continue pendant `up`. Rien à lancer après le déploiement. Attention : le `down()` de `Version20270101100000` supprime la colonne `origin`. Les extensions Yugipedia deviennent alors des extensions ordinaires, que la synchronisation YGOPRODeck traiterait comme les siennes. Supprime-les, ou garde une sauvegarde, avant de revenir en arrière.

- **Accès réseau.** Le conteneur `php` (la recherche et l'ajout) et le `worker` (chargement des cartes et des images) doivent joindre `https://yugipedia.com` et `https://img.yugipedia.com` en sortie, comme pour les codes régionaux. Les pages sont lues une par seconde au plus, gardées un jour en cache, et une réponse de plus de 16 Mio est refusée.
- **Qui peut ajouter.** Tout compte connecté (donc confirmé), dans ces limites :
  - 60 recherches et 10 ajouts par heure et par compte ;
  - 50 extensions ajoutées par jour pour l'ensemble des comptes (`YUGIPEDIA_ADD_DAILY_LIMIT`, voir `.env`) : seul un ajout qui crée l'extension compte, pas une liste introuvable, refusée ou déjà au catalogue.

  Les limiteurs sont `yugipedia_lookup`, `yugipedia_add` et `yugipedia_add_global` dans `config/packages/rate_limiter.yaml`. Une liste de plus de 1 000 cartes, ou sans carte numérotée, est refusée ; une extension déjà au catalogue renvoie vers elle. Le compte qui ajoute une extension est enregistré (`added_by`), noté dans les journaux (`userId`) et listé dans l'export de ses données (`addedSets`). La suppression du compte efface `added_by` ; l'extension reste.
- **Chargement des cartes.** Une extension ajoutée est seulement listée. Ses cartes et ses images sont chargées par le `worker` quand quelqu'un la suit, comme pour toute extension « Non chargée ». Une liste qui a dépassé 1 000 cartes depuis l'ajout fait échouer la resynchronisation, et les cartes déjà chargées restent.
- **Code interne.** Une extension de cartes non anglaises est rangée sous son code et sa région (SK2-JP), une extension anglaise sous son code imprimé (TKN3), puis avec un compteur si le code est pris (TKN3-2). Le code imprimé reste affiché et accepté par l'ajout rapide. Ses images sont rangées dans un dossier propre à l'extension (`yugioh/OD-…`, tiré de son identifiant), jamais sous son code : une extension YGOPRODeck qui prendrait ce code ne réutilise pas ses images.
- **Synchronisation YGOPRODeck.** Elle ne modifie ni ne supprime ces extensions. Si YGOPRODeck liste un jour le code interne d'une extension Yugipedia, cette extension passe à un code libre (même identifiant, les exemplaires suivent ; journal `Catalog set added on demand moved to a code of its own`), puis l'extension YGOPRODeck est créée.
- **Cotes.** Les extensions de cartes asiatiques (régions JP, JA, AE, KR, TC, SC) ne reçoivent aucune liaison Cardmarket automatique : leurs noms anglais trouveraient les cartes anglaises, à d'autres prix. Une liaison automatique déjà posée est retirée ; la liaison manuelle de l'administration reste suivie.
- **En ligne de commande, sans limite.** `bin/console app:catalog:add-yugipedia-set yugioh TKN3` liste les extensions trouvées, puis `bin/console app:catalog:add-yugipedia-set yugioh --reference "Set Card Lists:Token Pack Version 1.0 (TCG-EN)"` ajoute celle choisie.

## Sauvegardes

La base est la seule donnée à sauvegarder. `scripts/backup.sh` exécute `pg_dump` (format personnalisé) dans le conteneur `database` (`docker compose exec`) et écrit un fichier horodaté :

```bash
scripts/backup.sh                    # ./backups/classeur-AAAAMMJJ-HHMMSS.dump
scripts/backup.sh /srv/sauvegardes   # autre dossier
```

Le script lit `.env.prod` (variable `COMPOSE_ENV_FILE` pour un autre fichier). Pour une sauvegarde quotidienne, une entrée cron suffit, par exemple `15 3 * * * cd /srv/classeur && scripts/backup.sh /srv/sauvegardes`. Copie les fichiers hors de l'hôte et purge les anciens : le script n'en supprime aucun. Les sauvegardes contiennent des données personnelles : le script les crée lisibles par leur seul propriétaire (`umask 077`, fichiers en `600`).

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
- Le `worker` fait les envois d'e-mails, la synchronisation du catalogue (4 h et 4 h 30, Paris), le téléchargement des images, les cotes (6 h, et 14 h pour rattraper un échec du matin) et la purge quotidienne (4 h : jetons expirés, comptes jamais confirmés, états expirés des limiteurs, qui contiennent des adresses e-mail et IP). Il s'arrête volontairement toutes les heures (`--time-limit=3600`) et `restart: unless-stopped` le relance : ces redémarrages sont normaux. S'il est arrêté, les extensions suivies restent « En préparation » et plus aucun e-mail ne part.
- Un redémarrage de `database` seul ne demande pas de redémarrer `php` : la connexion des verrous est rouverte à chaque requête.
- Messages en échec (reprises épuisées) : `exec php bin/console messenger:failed:show`. Ils contiennent des données personnelles (adresse, lien avec jeton) : rejoue-les (`messenger:failed:retry`) ou purge-les (`messenger:failed:remove --all --force`), voir le README.

## Limites connues

Relevées aux plans 7 et 8 et gardées à dessein pour la v1 (détails dans `docs/superpowers/plans/`) :

- **Événement `UserDeleted` sans outbox.** Il est publié après le commit, puis mis en file. Une panne entre les deux laisse les données des autres contextes (collection, etc.) d'un compte supprimé. Une outbox est à prévoir.
- **Purge et réinitialisation du mot de passe.** La purge quotidienne et une réinitialisation de mot de passe peuvent se croiser sur le même compte : pas de verrou de ligne.
- **`Retry-After` approximatif.** Pour les limiteurs autres que la connexion, `ProblemJsonExceptionListener` peut annoncer jusqu'à une seconde de trop. Sans conséquence pour un client qui patiente.
- **Test `BatchesTest` intermittent.** Il a échoué une fois (ordre des lots) sans qu'on le reproduise ; la cause est inconnue. À surveiller à la première exécution en CI.
- **Un seul hôte.** La pile n'est pas conçue pour plusieurs instances `php` : le volume `card_images` est local et seul `php` applique les migrations.
- **Images de cartes.** Aucune n'est livrée : elles sont téléchargées depuis la source par le worker.

Les autres reports du plan 8 (en-têtes de sécurité modifiables par `CADDY_SERVER_EXTRA_DIRECTIVES`, etc.) sont dans `docs/superpowers/plans/2026-12-22-plan-8-reste-a-faire.md`.
