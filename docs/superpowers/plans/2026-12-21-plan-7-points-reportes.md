# Plan 7 — Points reportés (robustesse, ergonomie, qualité) : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Traiter les points reportés des plans 1 à 6 et de la reprise qui ne relèvent pas de la mise en ligne. Ils sont regroupés par zone du code ; à la fin, chaque fichier `*-reste-a-faire.md` ne garde que ce qui est volontairement laissé.

**Architecture:** Aucune nouvelle fonctionnalité. Chaque tâche corrige une zone du code (synchronisation du catalogue, cotes, comptes et événements, collection, interface, outillage) avec ses tests. Les décisions ci-dessous tranchent chaque point ; le code suit les conventions existantes (hexagonal, ports, contrats de dépôts, i18n `fr.json`).

**Tech Stack:** Symfony 8.2 / PHP 8.5, Doctrine, Messenger, PHPUnit, Deptrac, Infection ; React/TS, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md`. Les sources de ce plan sont les fichiers `docs/superpowers/plans/*-reste-a-faire.md` et la liste du plan 5 recopiée dans la tâche 6.

## Global Constraints

- **Hors périmètre :** la mise en ligne, qui aura son propre plan. Cela couvre :
  - `trusted_proxies` ;
  - le pool de cache partagé des limiteurs ;
  - le worker et les middlewares Doctrine en production ;
  - CSP et HSTS ;
  - les images Docker de production ;
  - le verrou du planificateur à plusieurs workers ;
  - la licence ;
  - les volumes nommés pour Windows.

  Ces points restent dans leurs fichiers, sous une rubrique « Mise en ligne ».
- **Exception : la mention « produit non officiel »** (spec §3), purement interface, est faite ici, dans la tâche 6.
- **Aucune régression de comportement** hors des points listés. Les suites de tests existantes restent vertes.
- **Après chaque point traité**, le fichier `*-reste-a-faire.md` d'origine est mis à jour dans le même commit : la ligne est barrée avec « fait au plan 7 », ou retirée si le fichier le fait déjà ainsi.
- **Rappels du projet :**
  - code en anglais, textes d'interface dans `web/src/i18n/fr.json` ;
  - trailer de commit exactement `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` ;
  - suites PHP lancées par parties ;
  - Playwright jamais lancé en local ;
  - aucune donnée personnelle dans le dépôt.

## Review Focus

1. **Bornes de la source :** une extension dont une carte a un nom ou un identifiant trop long ne doit plus échouer en entier. Seule la carte fautive est ignorée et journalisée. Couvert à la tâche 1.
2. **Abonnés à la suppression de compte :** un abonné à `UserDeleted` qui échoue ne renvoie plus de 500 à l'utilisateur. La suppression est rejouée jusqu'au succès et rien ne reste. Couvert à la tâche 3.
3. **Boîtes de dialogue et clavier :** le focus et le défilement restent cohérents. Échap ferme, le focus revient à l'élément d'origine, la page derrière ne défile pas, et « Annuler » d'une notification est atteignable au clavier. Couvert à la tâche 5.
4. **Deux décisions d'admin simultanées sur un lien de cote ou un nom :** les cas déjà corrigés au plan 5 ne régressent pas, et la correction directe d'un nom relit la carte sous verrou. Couvert à la tâche 1.
5. **Saisie rapide :** `034 2ext` signifie deux Extended Art, pas un seul. Couvert à la tâche 4.

---

### Task 1: Synchronisation du catalogue

**Files:**
- `api/src/Catalog/Application/Command/{SyncSetContentHandler,DownloadSetImagesHandler,SyncSetListHandler,ValidateCardNameHandler,SyncSetNowHandler}.php`
- `RefreshTrackedSets*`
- `api/src/Catalog/Infrastructure/Http/HttpImageFetcher.php`
- the Card mapping and a migration
- the `app:catalog:sync-sets` command
- their tests

**Decisions:**

| Point reporté | Décision | Test |
|---|---|---|
| **Image introuvable relancée chaque jour (404, ou numéro non stockable)** | Nouvelle colonne `catalog_card.image_attempted_at TIMESTAMP NULL`, posée à chaque tentative ratée. `RefreshTrackedSets` ne relance `DownloadSetImages` que pour les cartes sans image dont la dernière tentative date de plus de 7 jours. Une synchronisation admin forcée ignore ce délai. | La carte en 404 n'est pas retentée le lendemain, elle l'est à J+8. La synchronisation forcée la retente. |
| **Colonne bornée trop longue** (`source_card_id` > 64, nom > limite…) | On ignore la carte et on journalise un avertissement, comme pour le numéro. Le reste de l'extension est fusionné. | Une source avec une carte dont `source_card_id` fait 65 caractères donne N−1 cartes et 1 avertissement. |
| **`source_empty` après le repli complet, retenté chaque jour** | Après un échec `source_empty`, l'extension n'est retentée que 7 jours plus tard, sauf synchronisation admin forcée. | Ce délai est respecté. |
| **`HttpImageFetcher` suit les redirections sans revérifier le schéma** | On passe `max_redirects: 0`. Une redirection devient un échec journalisé, qui alimente `image_attempted_at`. | Une réponse 302 n'est pas suivie. |
| **Deux `SyncSetList` concurrents** | Insertion idempotente : `ON CONFLICT DO NOTHING`, puis relecture. Une violation d'unicité n'est plus remontée. | Test de contrat : deux insertions du même code donnent une seule ligne, sans exception. |
| **Codes `X-` confondus au-delà de 40 caractères** | Au-delà de 40, le slug est tronqué à 31 caractères, suivi de `-` et des 8 premiers caractères hexadécimaux du sha256 du libellé d'origine. | Deux libellés longs qui partagent leurs 40 premiers caractères donnent deux codes distincts. |
| **Libellé `X-` dégradé par une mise à jour sans libellé** | Une mise à jour sans libellé ne remplace pas un libellé connu. | L'upsert conserve le libellé. |
| **`app:catalog:sync-sets` affiche une trace brute en cas d'erreur de la source** | Message d'une ligne : « source indisponible : <raison> », et code de sortie 1. | Test de la commande. |
| **`ValidateCardNameHandler` lit la carte hors du verrou** (identity map ; reprise et plan 5) | La carte est relue sous le verrou `catalog.set_content.<setId>` via `refresh()` ou une lecture fraîche. Le commentaire est corrigé. | Une modification concurrente des noms d'une autre langue faite avant le verrou n'est pas écrasée. |
| **`SyncSetNow` ne signale pas un refus de mise en file** | Il lève `SetNotFound` (déjà mappé en 404). | Test unitaire. |

- [ ] **Step 1:** Write the failing tests listed above and run them (RED).
- [ ] **Step 2:** Implement, and generate plus apply the migration (dev and test).
- [ ] **Step 3:** Run tests/Unit, tests/Integration and tests/Functional/Catalog, phpstan and deptrac. All PASS.
- [ ] **Step 4:** Update the `*-reste-a-faire.md` files, then commit with subject `fix(catalog): synchronisation plus robuste (images, bornes, concurrence)`.

### Task 2: Cotes Cardmarket

**Files:**
- `api/src/Pricing/**`, in particular `CardmarketPriceSource`, `CardmarketFileReader`, `SetMarketLink`, `InMemory`/`Dbal` mapping repositories, `GetPrintingLinksHandler`, the pricing schedule, the doctrine `schema_filter` config
- `api/tests/Fixtures/cardmarket` → `api/fixtures/cardmarket`
- their tests

**Decisions:**

| Point reporté | Décision | Test |
|---|---|---|
| **Nom de fichier temporaire fixe** | Le fichier temporaire est `tempnam()` dans le même dossier, puis `rename()` atomique. | Deux téléchargements simultanés produisent tous deux un fichier complet. |
| **Fichier en cache abîmé gardé 20 h** | Si la lecture d'un fichier en cache échoue (JSON invalide, fin manquante), le fichier est supprimé et retéléchargé une fois. | Un cache tronqué est remplacé. |
| **Entrées ignorées journalisées seulement en fin de lecture** | Le compte est journalisé aussi en cas d'arrêt anticipé, dans un `finally`. | Test du lecteur. |
| **Mise à jour de 6 h en échec après 3 tentatives** | Une deuxième mise à jour planifiée à 14 h (Europe/Paris) rattrape une journée sans cotes. Elle ne fait rien si les cotes du jour existent déjà. | Test du planning (2 messages par jeu) et test du handler : rien si la date du jour est déjà enregistrée. |
| **Liste de produits lue sans extension visée** | Déjà fait par la correction finale du plan 6. On barre la ligne. | — |
| **`SetMarketLink` lève une `\InvalidArgumentException` brute** | Remplacée par l'exception de domaine `InvalidSetMarketLink`, mappée en 422 là où elle peut remonter. | Test unitaire. |
| **`expansionId` trop grand → 500** (plan 5) | Validation de l'entier positif dans les bornes d'un INT : 422 `invalid_expansion_id`. | Test fonctionnel. |
| **Repli inatteignable de `GetPrintingLinksHandler`** | Code mort retiré. | — |
| **`saveManual` en mémoire ne force pas `manual`** | La doublure force l'origine `manual`, comme la version DBAL. | Le test de contrat couvre les deux adaptateurs. |
| **`schema_filter` masque tout le préfixe `pricing_`** | Il liste les 5 tables explicitement. | `doctrine:schema:validate` reste propre. |
| **`setId[]=x` → 400** | Renvoie 404 comme un identifiant inconnu. | Test fonctionnel. |
| **`RefreshPricesCommandTest` passe par `RedispatchMessageHandler`, déprécié** | Le test passe par le bus synchrone ou par le transport `sync`, sans API dépréciée. | Pas d'avertissement de dépréciation dans la sortie. |
| **`FixtureCardmarketSource` lit un dossier exclu de l'image Docker** | Les fixtures déménagent dans `api/fixtures/cardmarket` (chemin du service mis à jour). | Les tests existants passent. |
| **Valeur par défaut de 90 jours et identifiants en casse mixte de `GetLatestPrices` non testés** | Tests ajoutés. | — |
| **Ordre de tri du test du plan 5 fragile (SORT_STRING)** | L'assertion compare des ensembles ordonnés explicitement. | — |
| **`englishName` à `''`** | Il devient `null` dans la vue d'admin, et l'interface affiche « — ». | Test de la vue. |

- [ ] **Step 1:** Write the failing tests and run them (RED).
- [ ] **Step 2:** Implement.
- [ ] **Step 3:** Run tests/Unit, tests/Integration and tests/Functional/Pricing, phpstan and deptrac. All PASS.
- [ ] **Step 4:** Update the `*-reste-a-faire.md` files, then commit with subject `fix(pricing): téléchargements sûrs, rattrapage quotidien, validations`.

### Task 3: Comptes et événements

**Files:**
- `api/src/Identity/**`
- `api/src/Shared/Infrastructure/Messenger/MessengerEventPublisher.php`
- `api/config/packages/messenger.yaml`
- the rate-limit problem responses
- a scheduled purge command
- their tests

**Decisions:**

| Point reporté | Décision | Test |
|---|---|---|
| **`UserDeleted` publié de façon synchrone** (un abonné en échec renvoie 500 et laisse des données) | Les événements d'intégration passent par le transport `async` (Doctrine), avec 5 tentatives espacées (1 min, croissance ×2). La suppression du compte est commitée avant la publication. Les abonnés sont idempotents, ce qui est déjà le cas pour Catalog et Collection ; on le vérifie. | Fonctionnel : un abonné qui échoue une fois puis réussit laisse la base propre, et la requête de suppression répond 204. Test de consommation réelle depuis le transport (reporté au plan 2). |
| **`MessengerEventPublisher` ne déballe pas `HandlerFailedException`** | L'exception d'origine est déballée et relancée. | Test unitaire. |
| **Pas d'en-tête `Retry-After` sur les 429** | Toute réponse 429 porte `Retry-After`, en secondes, calculé à partir du limiteur. | Test fonctionnel sur `login` et `name_correction`. |
| **Jetons expirés et comptes jamais confirmés conservés** | Commande `app:identity:purge`, planifiée chaque jour à 4 h : elle supprime les jetons expirés depuis plus de 24 h et les comptes non confirmés créés il y a plus de 7 jours, en publiant `UserDeleted`. | Test de la commande. |
| **Jeton consommé avant l'enregistrement de l'utilisateur** | Consommation du jeton et enregistrement dans la même transaction. | Un échec d'enregistrement laisse le jeton utilisable. |
| **Mot de passe vérifié avant le verrou dans `DeleteAccount`** | Vérification faite sous le verrou. | Test unitaire. |
| **`rollBack()` peut masquer l'exception d'origine** (aussi `DbalLegacySource`) | `rollBack()` est enveloppé : une erreur de rollback est journalisée et l'exception d'origine est relancée. | Test unitaire avec une connexion qui échoue au rollback. |
| **Violation d'unicité détectée par recherche de texte** | Détection par `UniqueConstraintViolationException` et le nom de contrainte. | Test de contrat. |
| **Message `invalid_password` incomplet** | « 10 à 4096 caractères (4096 octets au plus) ». | — |
| **`Security::login()` met à jour `lastLoginAt` lors d'un changement de mot de passe** | Ce n'est plus le cas, seule une vraie connexion le met à jour. | Test fonctionnel. |
| **Mutant survivant dans `ChangePasswordHandler`** (suppression de `users->save` non détectée) | Test qui relit l'utilisateur depuis le dépôt après le changement. | — |
| **Cas de conception d'`AdminGuardTest`, espaces Unicode dans les noms, format du hash des jetons** | Les trois tests manquants sont ajoutés. | — |

- [ ] **Step 1:** Write the failing tests and run them (RED).
- [ ] **Step 2:** Implement.
- [ ] **Step 3:** Run tests/Unit, tests/Integration and tests/Functional (Identity, Collection, Catalog), phpstan and deptrac. All PASS.
- [ ] **Step 4:** Update the `*-reste-a-faire.md` files, then commit with subject `fix(identity): événements asynchrones avec reprises, purge, Retry-After`.

### Task 4: Collection et saisie rapide

**Files:**
- `api/src/Collection/**`
- `api/src/Catalog/Application/Query/ParseQuickEntryHandler.php`
- `api/src/Catalog/Infrastructure/Game/YuGiOh/YuGiOhQuickEntryParser.php` and the shared fixture
- the Shared `ProblemResponse`
- `web/src/features/binder/BatchHistory.tsx`
- the batch API
- their tests

**Decisions:**

| Point reporté | Décision | Test |
|---|---|---|
| **Quantité collée à un alias non ancré** (`034 2ext`, `034 2ghost`, `034 25sr`) | La quantité est coupée si le reste après les chiffres est une rareté. Sinon, le texte entier est gardé. | Cas ajoutés à `yugioh.json` : `034 2ext` → 2 EA, `034 25sr` → 25 SR. |
| **Aperçu de la saisie sans limiteur, extension rechargée à chaque frappe** | Limiteur `quick_entry_preview` à 120 par minute et par utilisateur. Le contenu de l'extension est mis en cache 60 s par extension (invalidé à la fusion). | Test fonctionnel du 429 avec la valeur 120 vérifiée. Le deuxième appel ne relit pas le dépôt. |
| **Limite de morceaux vérifiée après la recherche de l'extension** | Inversé : on vérifie les limites, puis on cherche l'extension. | — |
| **Texte de saisie non chaîne lu comme vide** | 422 `invalid_text`. | Test fonctionnel. |
| **Rejeu par identifiant de requête** (type de commande non comparé, validation avant la recherche du rejeu) | Le rejeu compare le type de commande : un type différent donne 409 `request_id_conflict`. La recherche du rejeu passe avant la validation. | Test fonctionnel. |
| **Morceau signalé égal au numéro, pas à la saisie complète, quand une finition est refusée** (plan 6) | `QuickEntryLine` porte le texte d'origine (`?string $token`), que le garde du handler utilise. | Test du handler. |
| **L'historique n'affiche pas la finition** (plan 6) | `BatchView.movements[]` gagne `finish`, et `BatchHistory` affiche le libellé court. | Vitest et test fonctionnel. |
| **`ProblemResponse` (Shared) documente `rejected`, propre à la collection** | `rejected` passe dans une réponse propre à Collection. | Le dump OpenAPI le reflète. |
| **`readySince` non remis à zéro quand l'extension repasse en synchronisation** | Remis à `null` dans ce cas. | Test unitaire. |
| **Identifiants d'extension en majuscules non testés dans la progression** | Test ajouté. | — |
| **Re-suivi idempotent compté dans le limiteur** | Pas compté. | Test fonctionnel. |
| **Petits défauts de code du plan 3** (`$previous` affecté avant les vérifications, `QUICK_HINT_MAX_LENGTH` inutilisé, boucle de dédoublonnage dupliquée, doublures `Detached` sans `#[\Override]`) | Corrigés. | Les suites existantes. |

- [ ] **Step 1:** Write the failing tests and run them (RED).
- [ ] **Step 2:** Implement, then regenerate OpenAPI and the types.
- [ ] **Step 3:** Run tests/Unit, tests/Integration, tests/Functional/Collection and tests/Functional/Catalog, then vitest, lint and tsc. All PASS.
- [ ] **Step 4:** Update the `*-reste-a-faire.md` files, then commit with subject `fix(collection): saisie rapide, rejeu, aperçu limité, finition dans l'historique`.

### Task 5: Interface — boîtes de dialogue, focus, notifications

**Files:**
- `web/src/components/Dialog.tsx`, `ToastProvider.tsx`
- `web/src/features/binder/*` (zoom, grid, toolbar, prefs)
- the dashboard
- their tests

**Decisions:**

| Point reporté | Décision | Test |
|---|---|---|
| **Pas de blocage du défilement derrière les boîtes de dialogue** | Le dialogue ouvert pose `overflow: hidden` sur `body` et le retire à la fermeture. Les dialogues imbriqués sont gérés par un compteur. | Vitest. |
| **« Annuler » d'une notification inaccessible au clavier depuis un dialogue** | Les notifications sont rendues dans le dialogue ouvert quand il y en a un, via un conteneur fourni par `Dialog`, ce qui les place dans le piège de focus. | Vitest : Tab atteint « Annuler ». |
| **Notification refermée même sous le pointeur** | La minuterie est suspendue au survol et au focus. | Vitest avec de fausses horloges. |
| **Focus perdu quand la vignette ouverte sort des filtres** | Le focus revient au conteneur de la grille. | Vitest. |
| **Instantané du zoom non rafraîchi après un rechargement** | Le zoom lit la carte depuis les données à jour par son identifiant. | Vitest. |
| **Un clic sur une barre de rareté enregistre les préférences ; `storePrefs` écrit à chaque frappe** | Seuls les changements explicites de filtres sont enregistrés, avec une attente de 300 ms pour la recherche. | Vitest. |
| **Filtres de statut actifs dans l'état neutre** | Ils apparaissent inactifs dans l'état neutre. | Vitest. |
| **Avertissement avant de ne plus suivre ignoré tant que la progression n'est pas chargée** | Le bouton est désactivé tant qu'elle n'est pas chargée. | Vitest. |
| **Saut de mise en page à l'arrivée des anneaux du tableau de bord** | Une place de même taille leur est réservée. | Vitest sur la présence de la réserve. |
| **Textes CSS `content` (« EXTENDED ART », « GMR · /100 ») hors de `fr.json`** | Ils passent par des attributs `data-label` remplis depuis `fr.json`. | Vitest. |
| **L'exemple « même carte » du rappel de syntaxe reprend la rareté de la première carte** | Il prend une autre rareté de la même carte quand il y en a une. | Vitest. |
| **Erreur de l'historique des cotes lue comme « pas encore de cote » ou ignorée ; souris qui quitte le graphique** | Un message d'erreur dédié s'affiche, et la position clavier est conservée. | Vitest. |
| **Attente fixe de 50 ms dans `BinderPage.test`, `getByText` fragiles dans `DashboardPage.test`, repli `defaultValue` non testé** | On attend un signe visible, on utilise des requêtes par rôle, et le test du repli est ajouté. | — |

- [ ] **Step 1:** Write the failing vitest cases and run them (RED).
- [ ] **Step 2:** Implement.
- [ ] **Step 3:** Run `npx vitest run`, `npm run lint` and `npx tsc --noEmit`. All PASS.
- [ ] **Step 4:** Update the `*-reste-a-faire.md` files, then commit with subject `fix(web): dialogues, focus et notifications accessibles`.

### Task 6: Interface — comptes, administration, mention légale

**Files:**
- `web/src/features/{auth,account,admin}/**`
- `web/src/components/AppShell.tsx` (footer)
- `web/src/features/binder/RarityChip.tsx`
- `fr.json`
- their tests

**Decisions:**

| Point reporté | Décision | Test |
|---|---|---|
| **Comptes (plan 1)** : le bouton de connexion reste occupé après succès, `sent` n'est pas réinitialisé dans « Mot de passe oublié », pas d'`aria-live` sur la confirmation, formulaire de profil initialisé une seule fois | Les quatre sont corrigés. Le formulaire de profil se réinitialise quand l'utilisateur change. | Vitest. |
| **Administration (plan 5)** : `decide.error` reste affiché après un changement de filtre ou de page ; les messages `queued` et `linkChanged` ne s'effacent pas ; la date de sortie est lue en UTC ; « Annuler » laisse une erreur périmée ; la section « Mes propositions » se tait pendant le chargement et en cas d'erreur ; la ligne « en attente » ne montre pas la langue ; les libellés de statut sont sous `admin.*` | Chacun est corrigé :<br>• les erreurs sont effacées au changement de contexte ;<br>• les messages s'effacent à l'action suivante ;<br>• la date est lue comme une date locale `YYYY-MM-DD` ;<br>• la section affiche un état de chargement et d'erreur ;<br>• la langue apparaît sur la ligne ;<br>• les libellés de statut passent sous `corrections.status.*`. | Vitest, dont pagination, lignes décidées, erreurs autres que 409, et modification puis retour. |
| **Administration (plan 6)** : `?game=` n'est pas validé ; `aria-label` sur un simple `span` ; pas de test de l'initialisation ; `encodeURIComponent` répété | Un `?game=` inconnu ramène au premier jeu. Le libellé de finition devient `<abbr title=…>`. Un test couvre l'initialisation. Un utilitaire `gameSetsUrl(game)` remplace les répétitions. | Vitest. |
| **La flèche texte de la page des corrections est lue par les lecteurs d'écran** (plan 5) | Ajout de `aria-hidden`. | — |
| **Mention « produit non officiel »** (spec §3) | Pied de page sur toutes les pages : « Classeur est un projet personnel non officiel, sans lien avec Konami ni Wizards of the Coast. Les images de cartes appartiennent à leurs ayants droit. » Le texte est dans `fr.json`. | Vitest sur `AppShell`. |
| **La liste `API_CODES` de `errors.test.ts` est tenue à la main** | Elle est dérivée de `openapi.json` : les énumérations `code` des réponses de problème. | Le test échoue si un code de l'API n'a pas de message. |

- [ ] **Step 1:** Write the failing vitest cases and run them (RED).
- [ ] **Step 2:** Implement.
- [ ] **Step 3:** Run `npx vitest run`, `npm run lint` and `npx tsc --noEmit`. All PASS.
- [ ] **Step 4:** Update the `*-reste-a-faire.md` files, then commit with subject `fix(web): comptes, administration et mention non officielle`.

### Task 7: Outillage, tests et petites dettes

**Files:**
- `api/tests/**`
- `api/deptrac*.yaml`, `phpstan.dist.neon`, `composer.json` scripts
- `compose*.yaml`, `web/vite.config.ts`, `web/Dockerfile` or the entrypoint
- the plan 6 minors in `api/src/Catalog/Infrastructure/Game/Magic/*`
- the migration `Version20261221123704`
- `api/src/Catalog/Application/Command/SyncSetContentHandler.php` (`STORABLE_NUMBER`)

**Decisions:**

| Point reporté | Décision |
|---|---|
| **`UuidTest` dépend de l'horloge réelle, avec des échecs intermittents** | L'horloge est injectée dans le générateur, et le test utilise une horloge figée. |
| **`SystemSleeper` fait de vraies pauses dans les tests noyau** | Le noyau de test utilise un `NullSleeper`. |
| **Pas de test que la synchronisation admin d'un jeu passe par la file** | Test ajouté. |
| **Deptrac ne sait pas analyser `YuGiOhRules.php` (syntaxe `new X()->`)** | Écrire `(new X())->` dans ce fichier, puis vérifier que deptrac l'analyse. |
| **Règle Deptrac `Vendor` en liste blanche** | Gardée telle quelle, documentée dans `deptrac.yaml` comme choix volontaire. La ligne est retirée du reste-à-faire. |
| **PHPStan dépend du `cache:clear` de composer ; apcu inutilisé ; `HTTP3_PORT` dupliqué** | PHPStan pointe sur un conteneur compilé par une commande explicite. apcu est retiré s'il n'est jamais utilisé. La duplication est supprimée. |
| **Proxy Vite** : en-tête `Host` forcé, `VITE_PORT` et `APP_WEB_URL` désynchronisés, `npm ci` à chaque démarrage | L'en-tête `Host` n'est plus forcé. `APP_WEB_URL` est dérivé de `VITE_PORT`. `npm ci` ne tourne que si `package-lock.json` a changé (somme de contrôle stockée). |
| **Plan 6** : texte du commentaire sur l'image de remplacement, repli `type_line` d'une carte à deux faces non testé, source de démonstration couplée à `ScryfallSource::printingsOf`, test d'ordre des clés fragile, pas de test direct de `numberMatching` | Commentaire reformulé, test ajouté, méthode partagée déplacée dans une classe `ScryfallCardMapper`, assertion rendue indépendante de l'ordre. Le test de `numberMatching` existe déjà (vérifier, puis barrer). |
| **Migration de l'identifiant Cardmarket : boilerplate généré** | Elle reçoit une description et perd les commentaires générés. |
| **`\p{S}` dans `STORABLE_NUMBER` laisse passer `+` et `<`** (plan 6) | Le motif est restreint à `/\A[\p{L}\p{N}★☆†‡•-]{1,16}\z/u`. Le test des numéros acceptés et refusés est mis à jour. |
| **`FakeClasseur` peut s'écarter des vrais contextes ; `LegacySet::$language` ignoré** (reprise) | Gardé tel quel (le test fonctionnel couvre les vrais traitements). Le premier point reste noté ; pour le second, ajout d'un avertissement journalisé quand la langue n'est pas `fr`. |
| **Index btree inutilisable pour la recherche d'extensions (`contains`), deux allers-retours** | Index `pg_trgm` GIN sur `catalog_set.name` et `code` (migration), et une seule requête. |
| **TDD sauté (plans 3 et 4), coût de `valueHistory`** | Rien à coder : les lignes restent pour mémoire. |

- [ ] **Step 1:** Write the failing tests where a behaviour changes (`STORABLE_NUMBER`, the Uuid clock, the admin-sync queue, the trigram search), and run them (RED).
- [ ] **Step 2:** Implement, and generate plus apply the migration.
- [ ] **Step 3:** Run every suite in parts, phpstan, cs-fixer, both deptrac configs, vitest, lint and tsc. All PASS.
- [ ] **Step 4:** Make a last pass over every `*-reste-a-faire.md`: each line is either done, or kept with its reason, or moved under « Mise en ligne ». Then commit with subject `chore: outillage, tests et dettes reportées`.
