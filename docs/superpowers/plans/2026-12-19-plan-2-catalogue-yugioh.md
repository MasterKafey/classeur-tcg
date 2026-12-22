# Plan 2 — Catalogue Yu-Gi-Oh : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Catalogue commun synchronisé automatiquement depuis YGOPRODeck. Chaque utilisateur choisit les extensions qu'il suit. Le contenu d'une extension (cartes, versions, images) n'est chargé, en tâche de fond, que si quelqu'un la suit ou si un administrateur l'active.

**Architecture:**
- Nouveau contexte `Catalog`, avec les ports `CatalogSource`, `GameRules` et `ImageStorage`.
- Chaque jeu est un module dans `src/Catalog/Infrastructure/Game/<Jeu>/` (règles, source, raretés), déclaré par un tag de service. Ajouter un jeu ne touche pas au `Domain`.
- Nouveau contexte `Collection`, réduit pour l'instant aux extensions suivies.
- La synchronisation passe par Messenger (transport `async`) et Symfony Scheduler.

**Tech Stack:**
- Tout ce que pose le plan 1.
- En plus : `symfony/http-client` (tests avec `MockHttpClient` et des réponses enregistrées) et `symfony/scheduler`.

**Spec:** `docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md` (§5.3 Catalogue, §5.3 Collection pour `ExtensionSuivie`, §3 conditions des sources, §6).
**Points reportés du plan 1 :** `docs/superpowers/plans/2026-12-19-plan-1-reste-a-faire.md`. Le premier abonné à `UserDeleted` arrive ici, voir Task 6.

## Global Constraints

Toutes les contraintes globales du plan 1 s'appliquent : hexagonal vérifié par Deptrac (couches et contextes), TDD, mapping XML, UUID v7 générés dans le domaine, horloge `Shared\Domain\Clock`, erreurs problem+json, requêtes JSON uniquement, textes via `fr.json`, aucun appel réseau dans les tests, dépôt public, commits terminés par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. S'y ajoutent :

- **Ajout d'un jeu :** il ne modifie ni `Catalog/Domain` ni `Catalog/Application`, et aucun `if ($game === 'yugioh')` n'apparaît hors du module du jeu.
- **Respect des sources :**
  - au moins 100 ms entre deux requêtes vers un même hôte ;
  - User-Agent `Classeur/1.0 (+https://github.com/MasterKafey/classeur-tcg)`, jamais d'e-mail ;
  - les images sont téléchargées et servies par l'API, jamais affichées depuis le serveur de la source ;
  - un utilisateur ne déclenche jamais d'appel direct à une source : tout passe par la file.
- **Pas de suppression :** une synchronisation ne supprime jamais une extension, une carte ni une version.
- **Hors du dépôt :** aucune image de carte n'est versionnée. Le stockage vit dans `api/var/storage/`, ignoré par git. Les fixtures sont des extraits courts ou synthétiques.
- **Glossaire** (`docs/glossaire.md`, à compléter) :

  | Spec | Code |
  |---|---|
  | Jeu | `Game` |
  | Extension | `Set` |
  | Carte | `Card` |
  | Version | `Printing` |
  | Rareté | `Rarity` |
  | Finition | `Finish` |
  | SourceCatalogue | `CatalogSource` |
  | RèglesDuJeu | `GameRules` |
  | StockageImages | `ImageStorage` |
  | ExtensionSuivie | `FollowedSet` |
  | Demande de synchronisation | `SetDemand` |

## Décisions de ce plan (valeurs fixées)

### Modèle du catalogue
- **Code de jeu :** `^[a-z0-9-]{2,20}$`. Ici un seul jeu, `yugioh`, nommé « Yu-Gi-Oh! ».
- **`Set`** : id, game, code (majuscules, ex. `MAMO`), name, releaseDate?, declaredCardCount, sourceRef, status, contentSyncedAt?, syncError?, enabledByAdmin. Unicité `(game, code)`.
  - `sourceRef` est l'identifiant chez la source ; pour YGOPRODeck, le `set_name` brut.
  - `status` vaut `listed` | `queued` | `syncing` | `ready` | `failed`.
- **`Card`** : id, setId, number, names, attributes, sourceCardId, imageKey?. Unicité `(setId, number)`.
  - `number` : `001`, `A01`, etc.
  - `names` : objet langue → nom ; `en` est toujours présent.
  - `attributes` : JSON propre au jeu ; pour Yu-Gi-Oh, `{"family": "monster"|"spell"|"trap", "tags": [...]}`.
- **`Printing`** : id, cardId, rarity (code), finish (`normal` pour Yu-Gi-Oh). Unicité `(cardId, rarity, finish)`.
- **`Rarity`** (table `catalog_rarity`) : game, code, label, shortLabel, sortOrder, prestige, quickAliases (regex), ebayKeyword.
  - Mise à jour au démarrage de chaque synchronisation à partir de `GameRules::rarities()`.
  - Une rareté inconnue de la source est créée à la volée : code `X-<slug du nom>` (ex. `X-mosaic-rare`), label = nom de la source, ordre 900, non prestigieuse.
- **Extension suivie :** une extension est dite *suivie* s'il existe au moins une ligne `SetDemand` ou si `enabledByAdmin` est vrai.
- **Hors périmètre :** la protection des noms corrigés et validés contre la synchronisation arrive avec les corrections (plan 6) ; les scans réels MAMO par rareté avec la reprise (plan 6) ; aucune correspondance Cardmarket ici (plan 4).
- **Branche :** `plan-2-catalogue`, créée depuis `plan-1-socle-comptes` (la PR #1 n'est pas encore fusionnée) ; sa PR visera `main` une fois la #1 fusionnée.
- **Compose :** `compose.yaml` transmet `CATALOG_SOURCE` aux services `php` et `worker` (défaut `ygoprodeck`) ; la CI e2e le fixe à `fixture`.

### Règles Yu-Gi-Oh

Ces règles reprennent l'ancien site et deviennent des tests nommés.

**Numéros**
- Le numéro est la partie après le premier `-`, sans préfixe de langue (`^(?:EN|FR|DE|IT|PT|SP|JP|KR|E|F|G|I|P|S)?([A-Z]?\d.*)$`) :

  | Code source | Numéro |
  |---|---|
  | `MAMO-EN001` | `001` |
  | `LOB-E001` | `001` |
  | `SDK-001` | `001` |
  | `L5DD-ENA01` | `A01` |

**Noms**
- Les entités HTML sont décodées partout (`html_entity_decode`) : `Legendary 5D&apos;s Decks` devient `Legendary 5D's Decks`.

**Raretés**
- Raretés ignorées : `New`, chaîne vide, valeurs numériques (`"2"`, `"3"`).
- Une carte sans rareté retenue reçoit `C`.
- Raretés du jeu (code, label, court, ordre, prestige, alias de saisie, mot eBay) :

  | Code | Label | Court | Ordre | Prestige | Alias de saisie | Mot eBay |
  |---|---|---|---|---|---|---|
  | `C` | Commune | Commune | 10 | non | `^c$\|^com` | `common` |
  | `R` | Rare | Rare | 20 | non | `^r$\|^rare$` | `rare` |
  | `SR` | Super Rare | Super | 30 | non | `^super` | `super rare` |
  | `UR` | Ultra Rare | UR | 40 | non | `^u\.?r$\|^ultra(rare)?$` | `ultra rare` |
  | `EA` | UR extended art | Extended | 45 | non | `ext` | `extended art` |
  | `UTR` | Ultimate Rare | Ultimate | 50 | non | `^utr$\|ultim` | `ultimate rare` |
  | `SCR` | Rare Secrète | Secrète | 60 | non | `^scr$\|secr\|^sr$` | `secret rare` |
  | `GR` | Ghost Rare | Ghost | 70 | oui | `ghost\|^gr$` | `ghost rare` |
  | `PRSR` | Prismatic Secret Rare | Prismatique | 72 | oui | `prism` | `prismatic secret rare` |
  | `PSCR` | Platinum Secret Rare | Platine | 74 | oui | `plat` | `platinum secret rare` |
  | `QCSR` | Quarter Century Secret Rare | 25e anniv. | 76 | oui | `quarter\|^qc\|25` | `quarter century` |
  | `CR` | Collector's Rare | Collector | 78 | oui | `collec\|^cr$` | `collector's rare` |
  | `STR` | Starlight | Starlight | 80 | oui | `star` | `starlight` |
  | `GMR` | Grand Master | GMR | 90 | oui | `gmr\|grand` | `grand master` |

- Correspondance des `set_rarity` de YGOPRODeck :

  | set_rarity | Code |
  |---|---|
  | `Common`, `Short Print`, `Super Short Print` | `C` |
  | `Rare` | `R` |
  | `Super Rare` | `SR` |
  | `Ultra Rare` | `UR` |
  | `Ultimate Rare` | `UTR` |
  | `Secret Rare` | `SCR` |
  | `Ghost Rare` | `GR` |
  | `Prismatic Secret Rare` | `PRSR` |
  | `Platinum Secret Rare` | `PSCR` |
  | `Quarter Century Secret Rare` | `QCSR` |
  | `Collector's Rare` | `CR` |
  | `Starlight Rare` | `STR` |
  | `Grand Master Rare` | `GMR` |

- Règle d'extension MAMO : les numéros `001` à `020` reçoivent aussi `EA` ; `019` et `020` perdent `UR` (ils n'existent qu'en extended art).
- Les versions d'une carte sont triées par ordre de rareté.

**Attributs**
- Spell Card → `family: spell`, tag = sous-type en minuscules (`normal`, `quick-play`, `continuous`, `equip`, `field`, `ritual`).
- Trap Card → `family: trap`, tag `normal` / `continuous` / `counter`.
- Sinon `family: monster`, avec les tags parmi `link`, `xyz`, `synchro`, `fusion`, `ritual`, `pendulum`, `toon`, `tuner` présents dans le type ; `normal` pour « Normal Monster », sinon `effect`.

### Source YGOPRODeck
- Base `https://db.ygoprodeck.com/api/v7/` :
  - liste des extensions : `cardsets.php` ;
  - cartes d'une extension : `cardinfo.php?cardset=<set_name>` ;
  - noms localisés : `cardinfo.php?cardset=<set_name>&language=<fr|de|it|pt>`.
- Si le filtre répond 400 : télécharger `cardinfo.php` en entier (et `&language=…`), filtrer les cartes dont un `card_sets[].set_code` commence par `<CODE>-`. Ce fichier est gardé en cache 24 h dans le pool `cache.catalog_source`.
- Un même `set_code` peut apparaître plusieurs fois (rééditions) : on garde l'entrée qui a le plus grand `num_of_cards`, puis le plus petit `set_name` en cas d'égalité, pour que le choix soit stable. Les entrées sans `set_code` sont ignorées.
- Image : `https://images.ygoprodeck.com/images/cards/<id>.jpg`.
- Mode fixture : quand `CATALOG_SOURCE=fixture` (CI e2e, démo, tests fonctionnels), le module utilise `FixtureYuGiOhSource`.
  - Il lit `api/fixtures/catalog/yugioh/` : un jeu synthétique de 2 extensions, `DEMO1` (12 cartes) et `DEMO2` (6 cartes), avec des noms inventés.
  - Il sert une image placeholder synthétique.
  - La valeur par défaut est `ygoprodeck`.

### Synchronisation
- **`SyncSetList(game)`**
  - Crée les nouvelles extensions (`listed`), met à jour name, releaseDate et declaredCardCount, ne supprime rien.
  - Planifiée chaque jour à 04:00 (Europe/Paris) pour chaque jeu.
- **`SyncSetContent(setId)`** (asynchrone)
  - Statut `syncing`, puis fusion : cartes et versions créées ou mises à jour, noms mis à jour, rien n'est supprimé.
  - Puis statut `ready`, `contentSyncedAt = now`, et mise en file de `DownloadSetImages(setId)`.
  - Erreur de source : statut `failed`, `syncError` ∈ `source_unavailable` | `source_empty` | `invalid_source_data`, sans relancer l'exception (pas de retry Messenger).
- **Passage en `queued`** : seulement depuis `listed` ou `failed`, par un `UPDATE … WHERE status IN ('listed','failed')` conditionnel. Seul le gagnant met `SyncSetContent` en file, pour que deux suivis simultanés ne lancent qu'une synchronisation.
- **`DownloadSetImages(setId)`** (asynchrone)
  - Pour chaque carte sans image stockée : téléchargement, puis `ImageStorage::put("<game>/<CODE>/<number>.jpg")` et `imageKey`.
  - Un échec d'image est journalisé, la boucle continue.
- **`RefreshTrackedSets`** (planifié chaque jour à 04:30)
  - Pour chaque extension suivie : `failed`, ou `ready` avec `contentSyncedAt` de plus de 7 jours → passage en `queued`, puis `SyncSetContent`.
  - Les extensions qui ne sont plus suivies ne sont plus mises à jour.
- **Demande de synchronisation**
  - `RegisterSetDemand(userId, setId)` est idempotent : insertion `ON CONFLICT DO NOTHING`, puis passage en `queued` si le contenu n'est pas chargé.
  - `WithdrawSetDemand(userId, setId)` est idempotent.

### Collection (extensions suivies)
- **Modèle :** `FollowedSet(userId, setId, followedAt)`, unicité `(userId, setId)`.
- **Suivre :**
  - limité à 300 extensions par utilisateur, au-delà 409 `follow_limit_reached` ;
  - limiteur `follow_set` : 30 par heure et par utilisateur, au-delà 429 `too_many_requests` ;
  - suivre une extension déjà suivie renvoie 204 sans rien changer.
- **Ne plus suivre :** retire la `SetDemand` correspondante.
- **Suppression du compte :** `UserDeleted` est routé sur le transport `async`. Les handlers sont idempotents :
  - Collection supprime les `FollowedSet` ;
  - Catalog supprime les `SetDemand`.
- **Export RGPD :** `collection: {followedSets: [{game, code, name}]}`.

### API
Toutes les routes ci-dessous exigent une session, et `/api/admin/**` exige `ROLE_ADMIN`.

**Catalogue**
- `GET /api/catalog/games` → `[{code, name}]`.
- `GET /api/catalog/games/{game}/sets?q=` → au plus 25 `SetSummary` `{id, game, code, name, releaseDate, declaredCardCount, status}`.
  - Classement : code exact, puis nom normalisé (minuscules alphanumériques) commençant par q, puis nom contenant q ou code commençant par q. À égalité, date de sortie décroissante.
  - `q` vide ou de moins de 2 caractères → les 25 plus récentes.
- `GET /api/catalog/sets/{id}` → `SetSummary` + `cards: [{id, number, names, attributes, imageUrl|null, printings: [{id, rarity: {code, label, shortLabel, prestige}, finish}]}]`, triées par numéro (`natsort`).
- `GET /api/catalog/images/{game}/{setCode}/{file}` → le JPEG.
  - Format : game `^[a-z0-9-]{2,20}$`, setCode `^[A-Z0-9-]{1,12}$`, file `^[A-Za-z0-9-]{1,10}\.jpg$`.
  - En-têtes `Cache-Control: private, max-age=604800` et `Content-Type: image/jpeg`.
  - Fichier absent ou motif invalide → 404 `not_found`.

**Administration**
- `POST /api/admin/catalog/games/{game}/sync` → 202.
- `POST /api/admin/catalog/sets/{id}/sync` → 202 (passage forcé en `queued`).
- `POST /api/admin/catalog/sets/{id}/enabled {enabled: bool}` → 204.

**Collection**
- `GET /api/collection/followed-sets` → `[SetSummary + followedAt]`.
- `POST /api/collection/followed-sets {setId}` → 204.
- `DELETE /api/collection/followed-sets/{setId}` → 204. L'interface envoie `Content-Type: application/json` sans corps, ce qu'accepte la règle JSON existante.

**Codes d'erreur nouveaux :** `follow_limit_reached` (409). Les jeux ou extensions inconnus renvoient le `not_found` existant.

### Interface
- **Page « Mes extensions »** (`/extensions`) :
  - liste des extensions suivies avec leur statut ;
  - recherche d'une extension du jeu choisi (onglet par jeu), avec un bouton Suivre / Ne plus suivre ;
  - interrogation toutes les 5 s tant qu'une extension suivie est en `queued` ou `syncing`.
- **Page d'une extension** (`/extensions/:setId`) : grille en lecture seule (image ou emplacement vide, numéro, nom dans la langue des cartes de l'utilisateur sinon en anglais, raretés). Le plan 3 en fera le classeur.
- Lien « Mes extensions » dans l'en-tête.
- **Libellés des statuts :**

  | Statut | Libellé |
  |---|---|
  | `listed` | « Non chargée » |
  | `queued` | « En préparation » |
  | `syncing` | « Synchronisation… » |
  | `ready` | « Prête » |
  | `failed` | « Erreur, nouvel essai prévu » |

## Review Focus

| Situation | Comportement attendu | Test |
|---|---|---|
| La source liste plusieurs fois le même code d'extension (rééditions) | Une seule extension : l'entrée qui a le plus de cartes, choix stable d'une synchronisation à l'autre | Task 3 et Task 5 |
| La source est indisponible ou renvoie un JSON invalide pendant la synchronisation d'un contenu | Statut `failed` avec un code, aucune donnée supprimée, nouvel essai par `RefreshTrackedSets`, le suivi de l'utilisateur est conservé | Task 5 |
| Deux utilisateurs suivent en même temps une extension pas encore chargée | Une seule synchronisation mise en file, les deux voient « En préparation » | Task 4 (contrat du passage conditionnel) et Task 5 |
| La source change les raretés ou les noms d'une carte déjà synchronisée | Les versions existantes restent, les nouvelles sont ajoutées, les noms sont mis à jour | Task 5 |
| Chemin d'image falsifié (`..`, `%2e%2e`, `\`, code en minuscules) | 404, jamais de lecture hors du stockage | Task 4 (stockage) et Task 7 (fonctionnel) |

---

### Task 1: Domaine Catalogue

**Files:**
- Create: `api/src/Catalog/Domain/{GameCode.php,SetId.php,Set.php,SetStatus.php,SyncError.php,CardId.php,Card.php,PrintingId.php,Printing.php,Finish.php,RarityCode.php,Rarity.php,LocalizedNames.php}`
- Create: `api/src/Catalog/Domain/Port/{SetRepository.php,CardRepository.php,RarityRepository.php,SetDemandRepository.php}`
- Create: `api/src/Catalog/Domain/Exception/{SetNotFound.php,InvalidGameCode.php,InvalidSetTransition.php}`
- Test: `api/tests/Unit/Catalog/Domain/{SetTest.php,CardTest.php,GameCodeTest.php,LocalizedNamesTest.php}`

**Interfaces:**
- Produces:
  - `Set::list(SetId, GameCode, string $code, string $name, ?DateTimeImmutable $releaseDate, int $declaredCardCount, string $sourceRef): self`.
  - `Set` : `updateListing(name, releaseDate, declaredCardCount, sourceRef)`, `markSyncing()`, `markReady(DateTimeImmutable)`, `markFailed(SyncError)`, `enable(bool)`, getters.
  - `Card::create(CardId, SetId, string $number, LocalizedNames, array $attributes, string $sourceCardId): self`, `rename(LocalizedNames)`, `changeAttributes(array)`, `attachImage(string $key)`.
  - `Card::addPrinting(RarityCode, Finish): ?Printing` renvoie `null` si la version existe déjà. Il n'y a pas de `removePrinting`.
  - `LocalizedNames::fromArray(array<string,string>)`. `en` est requis ; les noms vides et les langues hors `fr,en,de,it,es,pt` sont ignorés. Méthodes `get(lang): ?string` et `toArray()`.
  - Ports :
    - `SetRepository` : `save`, `get(SetId)`, `findByCode(GameCode, string)`, `search(GameCode, string $q, int $limit)`, `transitionToQueued(SetId, bool $force): bool` (conditionnel), `trackedSetsToRefresh(DateTimeImmutable $before)`.
    - `CardRepository` : `save`, `ofSet(SetId): list<Card>`.
    - `RarityRepository` : `upsertAll(GameCode, list<Rarity>)`, `ofGame(GameCode)`.
    - `SetDemandRepository` : `add(UserId-as-string, SetId)`, `remove(…)`, `removeAllForUser(string)`, `hasDemand(SetId): bool`.
  - Le domaine Catalog ne dépend pas d'Identity : l'utilisateur y est un `string` UUID.

- [ ] **Step 1: Write the failing tests**
  - `test_listed_set_starts_listed_and_not_enabled`.
  - `test_ready_records_content_synced_at_and_clears_error`.
  - `test_failed_keeps_the_error_code`.
  - `test_set_code_is_uppercased_and_trimmed`.
  - `test_game_code_rejects_uppercase_and_spaces`.
  - `test_add_existing_printing_returns_null`.
  - `test_localized_names_require_english_and_drop_empty_or_unknown_languages`.
  - `test_rename_replaces_names_but_keeps_english_required`.
- [ ] **Step 2:** `docker compose exec php bin/phpunit tests/Unit/Catalog` → FAIL.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** PASS. Deptrac : ajouter les couches `CatalogContract` / `CatalogInternals` dans `deptrac.contexts.yaml` (Catalog peut utiliser `IdentityContract` et `Shared`) ; 0 violation.
- [ ] **Step 5: Commit** `feat(catalog): domaine du catalogue`

### Task 2: Module de jeu Yu-Gi-Oh (règles)

**Files:**
- Create: `api/src/Catalog/Domain/Port/{GameRules.php,CatalogSource.php,SourceSet.php,SourceCard.php,SourcePrinting.php,GameModule.php}`
- Create: `api/src/Catalog/Application/Port/GameRegistry.php`, `api/src/Catalog/Infrastructure/Game/TaggedGameRegistry.php`
- Create: `api/src/Catalog/Infrastructure/Game/YuGiOh/{YuGiOhModule.php,YuGiOhRules.php}`
- Modify: `api/config/services.yaml` (tag `app.game_module` via `_instanceof`)
- Create: `docs/adr/0003-modules-de-jeu-et-perimetre-de-synchronisation.md`, compléter `docs/glossaire.md`
- Test: `api/tests/Unit/Catalog/Game/YuGiOh/YuGiOhRulesTest.php`, `api/tests/Unit/Catalog/Game/TaggedGameRegistryTest.php`

**Interfaces:**
- Produces:
  - `GameRules`, avec ces méthodes :
    - `numberFromSourceCode(string $code): string` ;
    - `normalizeName(string): string` ;
    - `rarityCodeFor(string $sourceRarity): ?RarityCode` (`null` = à ignorer ; inconnue → `X-<slug>`) ;
    - `rarities(): list<Rarity>` ;
    - `applySetRules(string $setCode, array<string, list<RarityCode>> $raritiesByNumber): array` (même forme) ;
    - `attributesFrom(array $sourceCard): array` ;
    - `defaultRarity(): RarityCode`.
  - `SourceSet{code, name, releaseDate, declaredCardCount, sourceRef}`.
  - `SourceCard{sourceCardId, number, names: array<lang,string>, attributes, printings: list<SourcePrinting{rarity, finish}>}`.
  - `CatalogSource` : `listSets(): list<SourceSet>`, `fetchSet(SourceSet|string $sourceRef, string $code): list<SourceCard>`, `imageUrl(SourceCard|string $sourceCardId): string`. Il lève `CatalogSourceUnavailable` ou `InvalidSourceData` (à créer dans `Domain/Exception`).
  - `GameModule` : `code(): GameCode`, `name(): string`, `rules(): GameRules`, `source(): CatalogSource`.
  - `GameRegistry` : `all(): list<GameModule>`, `get(GameCode): GameModule` (lève `GameNotFound`).

- [ ] **Step 1: Write the failing tests**

  Les règles de la section « Règles Yu-Gi-Oh » deviennent des tests nommés :
  - `test_number_from_mamo_en001_is_001` ; `test_number_from_lob_e001_is_001` ; `test_number_from_sdk_001_is_001` ; `test_number_from_l5dd_ena01_is_a01`.
  - `test_name_entities_are_decoded` (`Legendary 5D&apos;s Decks` → `Legendary 5D's Decks`).
  - `test_new_and_numeric_rarities_are_ignored` (`New`, `""`, `"2"`, `"3"` → `null`).
  - `test_short_print_maps_to_common`.
  - `test_unknown_rarity_gets_generated_code` (`Mosaic Rare` → `X-mosaic-rare`).
  - `test_mamo_001_to_020_get_extended_art_and_019_020_lose_ultra_rare`.
  - `test_rarities_table_matches_the_spec` : les 14 lignes, avec ordres et prestige.
  - `test_spell_trap_and_monster_attributes` : `Quick-Play` → `{family: spell, tags: [quick-play]}`, « Synchro Tuner Effect Monster » → `{family: monster, tags: [synchro, tuner, effect]}`, « Normal Monster » → tags `[normal]`.
  - `test_registry_returns_declared_modules_and_rejects_unknown_game`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implémenter, puis rédiger l'ADR 0003. Elle doit expliquer :
  - pourquoi les modules de jeu vivent dans `Infrastructure/Game` ;
  - le périmètre de synchronisation décidé par l'auteur ;
  - la stratégie anti-abus des sources.
- [ ] **Step 4:** PASS, Deptrac OK.
- [ ] **Step 5: Commit** `feat(catalog): module Yu-Gi-Oh et règles du jeu`

### Task 3: Adaptateur YGOPRODeck et source fixture

**Files:**
- Create: `api/src/Catalog/Infrastructure/Game/YuGiOh/{YgoProDeckSource.php,FixtureYuGiOhSource.php}`, `api/src/Catalog/Infrastructure/Http/{ThrottledHttpClient.php,Sleeper.php,SystemSleeper.php}`
- Create: `api/fixtures/catalog/yugioh/{cardsets.json,DEMO1.json,DEMO2.json,placeholder.jpg}` (synthétique ; le placeholder est généré, pas une image de carte)
- Create: `api/tests/Fixtures/ygoprodeck/{cardsets.json,cardinfo_mamo_excerpt.json,cardinfo_mamo_fr_excerpt.json,cardinfo_l5dd_full_excerpt.json}` (extraits courts : 3 à 6 cartes chacun)
- Modify: `api/composer.json` (`symfony/http-client`), `api/config/packages/framework.yaml` (client `ygoprodeck.client` avec base_uri et User-Agent, pool `cache.catalog_source`), `api/config/services.yaml` (sélection par `%env(CATALOG_SOURCE)%`), `api/.env` (`CATALOG_SOURCE=ygoprodeck`)
- Test: `api/tests/Integration/Catalog/YgoProDeckSourceTest.php`, `api/tests/Unit/Catalog/Http/ThrottledHttpClientTest.php`, `api/tests/Integration/Catalog/FixtureYuGiOhSourceTest.php`

**Interfaces:**
- Consumes: Task 2 (`CatalogSource`, `SourceSet`, `SourceCard`, `YuGiOhRules`).
- Produces:
  - `YgoProDeckSource implements CatalogSource`, construit sur `HttpClientInterface`, avec `MockHttpClient` dans les tests.
  - `ThrottledHttpClient` décore un client et garantit 100 ms minimum entre deux requêtes vers un même hôte, via `Clock` et `Sleeper` (faux en test).
  - `FixtureYuGiOhSource implements CatalogSource`.

- [ ] **Step 1: Write the failing tests** (MockHttpClient, aucun réseau)
  - `test_list_sets_keeps_the_entry_with_most_cards_for_a_duplicated_code_and_is_stable` : deux `SDK` à 50 et 51 cartes → 51 ; égalité → plus petit `set_name`, quel que soit l'ordre de la réponse.
  - `test_list_sets_skips_entries_without_code_and_decodes_names`.
  - `test_fetch_set_builds_cards_with_numbers_rarities_and_french_names`.
  - `test_fetch_set_falls_back_to_full_database_filtered_by_code_prefix_on_400` (cas L5DD).
  - `test_missing_localized_names_do_not_fail_the_set` (la requête `language=fr` renvoie 400 ou 500 → noms anglais seuls).
  - `test_server_error_raises_catalog_source_unavailable` ; `test_malformed_json_raises_invalid_source_data`.
  - `test_requests_send_the_project_user_agent`.
  - `test_throttle_waits_100ms_between_requests_to_same_host` (faux sleeper : appels enregistrés).
  - `test_fixture_source_lists_demo1_and_demo2`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** PASS, puis PHPStan, CS-Fixer et Deptrac.
- [ ] **Step 5: Commit** `feat(catalog): source YGOPRODeck limitée en débit et source fixture`

### Task 4: Persistance du catalogue et stockage des images

**Files:**
- Create: `api/src/Catalog/Infrastructure/Persistence/Doctrine/{DoctrineSetRepository.php,DoctrineCardRepository.php,DoctrineRarityRepository.php,DoctrineSetDemandRepository.php}`, `api/src/Catalog/Infrastructure/Persistence/Doctrine/mapping/*.orm.xml`
- Create: `api/migrations/Version<date>CreateCatalog.php` : tables `catalog_set`, `catalog_card`, `catalog_printing`, `catalog_rarity`, `catalog_set_demand`, avec les index uniques des décisions et une colonne `normalized_name` indexée pour la recherche.
- Create: `api/src/Catalog/Application/Port/ImageStorage.php`, `api/src/Catalog/Infrastructure/Storage/LocalImageStorage.php`
- Create: `api/tests/Catalog/InMemory/{InMemorySetRepository.php,InMemoryCardRepository.php,InMemoryRarityRepository.php,InMemorySetDemandRepository.php,InMemoryImageStorage.php}`
- Test: `api/tests/Contract/Catalog/{SetRepositoryContract.php,CardRepositoryContract.php,SetDemandRepositoryContract.php,ImageStorageContract.php}` + cas `InMemory…Test` / `Doctrine…Test`

**Interfaces:**
- Consumes: Task 1 (ports).
- Produces:
  - `ImageStorage` :
    - `put(string $key, string $bytes): void` ;
    - `exists(string $key): bool` ;
    - `absolutePath(string $key): ?string` (`null` si absent).
    - Les clés invalides lèvent `InvalidImageKey`. Format : `<game>/<CODE>/<file>.jpg`, avec les motifs de l'API. `..`, `\` et les chemins absolus sont refusés.
  - Racine : `%kernel.project_dir%/var/storage/images`.

- [ ] **Step 1: Write the failing contract tests** (exécutés contre la mémoire et contre Doctrine)
  - `test_search_ranks_exact_code_then_name_prefix_then_contains_then_by_date`.
  - `test_search_short_query_returns_25_most_recent`.
  - `test_transition_to_queued_succeeds_once_from_listed` : deux appels, `true` puis `false`.
  - `test_transition_from_failed_is_allowed_and_from_ready_only_when_forced`.
  - `test_tracked_sets_to_refresh_includes_demanded_or_enabled_failed_or_stale_and_excludes_untracked`.
  - `test_card_save_merges_printings_without_deleting`.
  - `test_set_demand_add_is_idempotent_and_remove_all_for_user`.
  - `test_image_storage_rejects_traversal_keys` (`yugioh/../x.jpg`, `yugioh/MAMO/..\\a.jpg`, `/etc/passwd`, `yugioh/mamo/001.jpg`).
  - `test_image_storage_put_then_exists_and_path_is_inside_root`.
- [ ] **Step 2:** `make db-test` puis les tests → FAIL.
- [ ] **Step 3:** Implémenter.
  - `transitionToQueued` est un `UPDATE … WHERE id = :id AND status IN (…) RETURNING id`, comme `consume()` dans le plan 1.
  - `var/storage/` est ignoré par git.
- [ ] **Step 4:** PASS, puis `doctrine:schema:validate` sans écart.
- [ ] **Step 5: Commit** `feat(catalog): persistance Doctrine et stockage local des images`

### Task 5: Cas d'usage de synchronisation

**Files:**
- Create: `api/src/Catalog/Application/Command/{SyncSetList.php,SyncSetListHandler.php,SyncSetContent.php,SyncSetContentHandler.php,DownloadSetImages.php,DownloadSetImagesHandler.php,RefreshTrackedSets.php,RefreshTrackedSetsHandler.php,RegisterSetDemand.php,RegisterSetDemandHandler.php,WithdrawSetDemand.php,WithdrawSetDemandHandler.php,EnableSet.php,EnableSetHandler.php,ForceSetSync.php,ForceSetSyncHandler.php}`
- Create: `api/src/Catalog/Application/Query/{SearchSets.php,SearchSetsHandler.php,GetSet.php,GetSetHandler.php,GetSetSummaries.php,GetSetSummariesHandler.php,ListGames.php,ListGamesHandler.php,SetSummary.php,SetDetail.php}`
- Create: `api/tests/Catalog/{FakeGameModule.php,FakeCatalogSource.php,FakeImageFetcher.php}`, `api/src/Catalog/Application/Port/ImageFetcher.php` (télécharge les octets d'une URL), `api/src/Catalog/Infrastructure/Http/HttpImageFetcher.php`
- Test: `api/tests/Unit/Catalog/Application/*HandlerTest.php`

**Interfaces:**
- Consumes: Tasks 1 à 4 ; `AsyncCommandBus::dispatchAsync` (plan 1).
- Produces:
  - Commandes `SyncSetList(string $game)`, `SyncSetContent(string $setId)`, `DownloadSetImages(string $setId)`, `RefreshTrackedSets()`, `RegisterSetDemand(string $userId, string $setId)`, `WithdrawSetDemand(string $userId, string $setId)`, `EnableSet(string $setId, bool $enabled)`, `ForceSetSync(string $setId)`.
  - Requêtes `SearchSets(game, q) → list<SetSummary>`, `GetSet(setId) → SetDetail` (lève `SetNotFound`), `GetSetSummaries(list<string> $ids) → list<SetSummary>` (pour Collection), `ListGames() → list<{code,name}>`.
  - `SetDetail.cards[].imageKey` est converti en URL par la couche Presentation.
  - Conformément au plan 1, ce contrat public est la seule voie d'accès des autres contextes au catalogue.

- [ ] **Step 1: Write the failing tests**
  - `test_sync_set_list_creates_new_sets_updates_existing_and_never_deletes`.
  - `test_sync_set_list_is_stable_for_duplicated_codes` (s'appuie sur la source factice).
  - `test_register_demand_on_listed_set_queues_one_sync` : deux demandes de deux utilisateurs → un seul `dispatchAsync(SyncSetContent)`, les deux lignes de demande présentes.
  - `test_register_demand_on_ready_set_queues_nothing`.
  - `test_sync_content_creates_cards_and_printings_then_ready_and_queues_images`.
  - `test_resync_keeps_existing_printings_adds_new_ones_and_updates_names`.
  - `test_resync_applies_mamo_rule_and_default_common`.
  - `test_source_unavailable_marks_failed_with_code_and_deletes_nothing` ; `test_invalid_data_marks_failed_invalid_source_data` ; `test_empty_set_marks_failed_source_empty`.
  - `test_refresh_tracked_sets_requeues_failed_and_stale_tracked_only`.
  - `test_download_images_stores_missing_images_and_continues_after_a_failure`.
  - `test_unknown_rarity_is_created_on_the_fly`.
  - `test_force_sync_requeues_a_ready_set` ; `test_enable_set_makes_it_tracked_and_queues_if_not_loaded`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implémenter. `SyncSetContentHandler` attrape les exceptions de source et ne les relance pas.
- [ ] **Step 4:** PASS. Infection sur `/tmp/appcopy` : MSI ≥ 85, couvert ≥ 90.
- [ ] **Step 5: Commit** `feat(catalog): synchronisation des extensions, du contenu et des images`

### Task 6: Messagerie, planification et commandes console

**Files:**
- Modify: `api/composer.json` (`symfony/scheduler`), `api/config/packages/messenger.yaml` :
  - routage `UserDeleted` → `async` (via la classe d'événement sur `event.bus`) ;
  - `SyncSetContent` et `DownloadSetImages` envoyés en asynchrone par `AsyncCommandBus` ;
  - middlewares `doctrine_ping_connection` et `doctrine_close_connection` sur les bus consommés par le worker (point reporté du plan 1).
- Create: `api/src/Catalog/Infrastructure/Scheduler/CatalogSchedule.php` (`#[AsSchedule('catalog')]` : `SyncSetList` pour chaque jeu à 04:00, `RefreshTrackedSets` à 04:30, fuseau `Europe/Paris`)
- Create: `api/src/Catalog/Application/EventHandler/OnUserDeletedWithdrawDemands.php`
- Create: `api/src/Catalog/Presentation/Console/{SyncSetsCommand.php,SyncSetCommand.php}` (`app:catalog:sync-sets <game>` en synchrone ; `app:catalog:sync-set <game> <code>` qui met en file)
- Modify: `compose.yaml` (le worker consomme `async scheduler_catalog`), `.github/workflows/ci.yml` (`CATALOG_SOURCE=fixture` pour l'e2e ; `compose.yaml` transmet `CATALOG_SOURCE` aux services `php` et `worker`, défaut `ygoprodeck`), `compose.override.yaml` si nécessaire
- Test: `api/tests/Integration/Catalog/{CatalogScheduleTest.php,UserDeletedRoutingTest.php}`, `api/tests/Functional/Catalog/SyncCommandsTest.php`

**Interfaces:**
- Consumes: Task 5.
- Produces:
  - Planification `catalog`.
  - `app:catalog:sync-sets yugioh` (sortie : `N créées, M mises à jour`).
  - `app:catalog:sync-set yugioh MAMO` (code de sortie 1 si l'extension est inconnue).
  - Abonnement asynchrone à `UserDeleted`.

- [ ] **Step 1: Write the failing tests**
  - `test_schedule_contains_daily_set_list_per_game_and_refresh` : messages et expressions cron `0 4 * * *` et `30 4 * * *`.
  - `test_user_deleted_is_routed_to_async_transport` : `TransportNamesStamp` ou routage vérifié dans le conteneur de test.
  - `test_on_user_deleted_removes_all_demands_and_is_idempotent`.
  - `test_sync_sets_command_with_fixture_source_creates_demo_sets`.
  - `test_sync_set_command_unknown_code_exits_1`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** PASS. Puis `docker compose up --build --wait`, `docker compose exec php bin/console app:catalog:sync-sets yugioh` (en dev, réseau réel : vérification manuelle seulement, à décrire dans le rapport), et le worker consomme bien `scheduler_catalog` (`debug:scheduler`).
- [ ] **Step 5: Commit** `feat(catalog): planification, file de synchronisation et commandes console`

### Task 7: API HTTP du catalogue

**Files:**
- Create: `api/src/Catalog/Presentation/Http/{GamesController.php,SetsController.php,ImagesController.php,AdminCatalogController.php,SetSummaryResponse.php,SetDetailResponse.php}`
- Create: `api/src/Catalog/Presentation/Http/CatalogProblemMapper.php` (tag du mappeur d'exceptions du plan 1 : `SetNotFound` et `GameNotFound` → 404 `not_found`)
- Modify: `api/config/packages/security.yaml` si nécessaire (les nouvelles routes relèvent de la règle `^/api` authentifiée et de `^/api/admin`), annotations OpenAPI, `web/src/api/openapi.json` et `schema.d.ts` régénérés
- Test: `api/tests/Functional/Catalog/{CatalogReadTest.php,ImagesTest.php,AdminCatalogTest.php}`

**Interfaces:**
- Consumes: Task 5 (requêtes et commandes), Task 4 (`ImageStorage`).
- Produces: les routes de la section « API » ; `imageUrl` = `/api/catalog/images/<imageKey>` ou `null`.

- [ ] **Step 1: Write the failing tests** (source fixture, base de test)
  - `test_anonymous_gets_401_on_catalog_routes`.
  - `test_list_games_returns_yugioh`.
  - `test_search_sets_ranks_and_limits_to_25`.
  - `test_get_set_returns_cards_sorted_naturally_with_printings_and_image_urls` (`001`, `002`, `010`, `A01`).
  - `test_get_unknown_set_is_404_not_found`.
  - `test_image_is_served_with_cache_headers` ; `test_tampered_image_paths_are_404` (`..%2F`, `%2e%2e`, `mamo` en minuscules, `001.png`, fichier absent).
  - `test_admin_can_force_sync_enable_and_sync_game` ; `test_non_admin_gets_403_on_admin_catalog`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** PASS, régénérer l'OpenAPI (`make openapi` ou commande équivalente), schéma propre.
- [ ] **Step 5: Commit** `feat(catalog): API de lecture du catalogue, images et administration`

### Task 8: Contexte Collection — extensions suivies

**Files:**
- Create: `api/src/Collection/Domain/{FollowedSet.php,Port/FollowedSetRepository.php,Exception/FollowLimitReached.php}`
- Create: `api/src/Collection/Application/Command/{FollowSet.php,FollowSetHandler.php,UnfollowSet.php,UnfollowSetHandler.php}`, `api/src/Collection/Application/Query/{ListFollowedSets.php,ListFollowedSetsHandler.php}`, `api/src/Collection/Application/EventHandler/OnUserDeletedRemoveFollowedSets.php`, `api/src/Collection/Application/PersonalData/CollectionPersonalData.php`
- Create: `api/src/Collection/Infrastructure/Persistence/Doctrine/{DoctrineFollowedSetRepository.php,mapping/FollowedSet.orm.xml}`, migration `collection_followed_set`
- Create: `api/src/Collection/Presentation/Http/{FollowedSetsController.php,CollectionProblemMapper.php}`
- Modify: `api/config/packages/rate_limiter.yaml` (`follow_set` : 30 par heure, glissant), `deptrac.contexts.yaml` (`Collection` peut utiliser `CatalogContract`, `IdentityContract` et `Shared`), `web/src/api/openapi.json`, `schema.d.ts`, `web/src/i18n/fr.json` (`errors.follow_limit_reached`), `web/src/api/errors.test.ts` (`API_CODES`)
- Test: `api/tests/Unit/Collection/**`, `api/tests/Contract/Collection/FollowedSetRepositoryContract.php`, `api/tests/Functional/Collection/FollowedSetsTest.php`

**Interfaces:**
- Consumes: le contrat Catalog (`RegisterSetDemand`, `WithdrawSetDemand`, `GetSetSummaries`, `SetNotFound`), `PersonalDataContributor` (plan 1), `UserDeleted`.
- Produces:
  - `FollowSet(userId, setId)` : idempotent, lève `FollowLimitReached` au-delà de 300 ou `SetNotFound`.
  - `UnfollowSet(userId, setId)` : idempotent.
  - `ListFollowedSets(userId) → list<{SetSummary, followedAt}>`, par nom croissant.

- [ ] **Step 1: Write the failing tests**
  - `test_follow_records_followed_set_and_registers_demand`.
  - `test_follow_twice_is_idempotent`.
  - `test_follow_unknown_set_fails_not_found`.
  - `test_301st_follow_fails_with_follow_limit_reached` : fonctionnel → 409 `follow_limit_reached`.
  - `test_follow_rate_limit_returns_429`.
  - `test_unfollow_withdraws_demand_and_is_idempotent`.
  - `test_list_followed_sets_shows_status_of_each_set`.
  - `test_user_deleted_removes_followed_sets_idempotently`.
  - `test_export_contains_followed_sets_only_for_the_user`.
  - `test_delete_followed_set_with_json_content_type_and_empty_body_is_204`.
  - Deptrac : Collection n'importe rien de `Catalog/Domain` hors `Domain/Event`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** PASS, Infection, Deptrac (couches et contextes), OpenAPI régénéré.
- [ ] **Step 5: Commit** `feat(collection): extensions suivies`

### Task 9: Écrans « Mes extensions » et page d'une extension

**Files:**
- Create: `web/src/features/catalog/{SetsPage.tsx,SetPage.tsx,SetStatusBadge.tsx,useFollowedSets.ts,useSetSearch.ts,catalog.test.tsx}`
- Modify: `web/src/app/router.tsx` (routes `/extensions` et `/extensions/:setId` sous `RequireAuth`), `web/src/app/AppShell.tsx` (lien), `web/src/i18n/fr.json` (`catalog.*`, statuts, `games.yugioh.family.*`, tags), `web/src/styles/app.css`
- Create: `web/e2e/catalog.spec.ts`
- Modify: `README.md` (section « Catalogue » : `CATALOG_SOURCE`, commandes de synchronisation, planification)
- Test: Vitest, Playwright

**Interfaces:**
- Consumes: routes des Tasks 7 et 8, types générés (`schema.d.ts`), `useSession` (langue des cartes de l'utilisateur).

- [ ] **Step 1: Write the failing tests** (Vitest + MSW ou `fetch` simulé, selon le choix du plan 1)
  - `shows followed sets with status labels`.
  - `search shows results and follow button toggles to unfollow`.
  - `polls every 5s while a followed set is queued or syncing and stops when ready` (faux minuteurs).
  - `follow limit error shows translated message`.
  - `set page shows cards in natural order with name in user card language falling back to english and placeholder when no image`.
  - `no horizontal scroll at 375px on both pages` (e2e).
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** `npm test`, `npm run lint`, `npm run typecheck`, `npm run build`. Puis e2e avec `CATALOG_SOURCE=fixture` : inscription, confirmation, connexion, `/extensions`, recherche `DEMO1`, Suivre, attente de « Prête » (le worker traite la file), ouverture de la page, 12 cartes visibles. Le `globalSetup` e2e lance `app:catalog:sync-sets yugioh` en mode fixture.
- [ ] **Step 5: Commit** `feat(web): mes extensions et page d'une extension`
