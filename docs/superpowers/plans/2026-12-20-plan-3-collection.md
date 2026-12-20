# Plan 3 — Collection : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Chaque utilisateur tient sa collection dans le classeur :
- possessions par version et langue ;
- ajout rapide avec la syntaxe de l'ancien site et un aperçu ;
- boutons +/− dans le zoom d'une carte ;
- journal des mouvements et annulation côté serveur ;
- classeur d'une extension avec filtres et recherche ;
- tableau de bord de progression.

**Architecture:**
- **Analyse de la saisie rapide :** c'est une règle de jeu. Elle vit dans le contexte `Catalog`, derrière `GameRules::parseQuickEntry()`, et le module Yu-Gi-Oh l'implémente. Catalog l'expose par une requête de son contrat.
- **Contexte `Collection` :** il gagne `Holding` (possession), `Batch` (lot) et `Movement` (mouvement). Il connaît les versions par leur identifiant. Il demande à Catalog les informations d'affichage par la requête `GetPrintings`.
- **Écritures d'un utilisateur :** elles sont sérialisées par un verrou consultatif (advisory lock) propre à l'utilisateur, via `TransactionalSession`.
- **Aperçu de la saisie :** l'interface appelle un endpoint d'analyse. Il n'y a pas de réimplémentation TypeScript (spec §9, choix laissé au constructeur).

**Tech Stack:** celle des plans 1 et 2. Aucune dépendance nouvelle.

**Spec:** `docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md`. Sections concernées :
- §5.3 Collection, et Catalogue pour `RèglesDuJeu` ;
- §5.4 Interface ;
- §2, anti-objectif « on n'écrase jamais une quantité » ;
- §6, tests nommés.

**Points reportés :** `docs/superpowers/plans/2026-12-19-plan-1-reste-a-faire.md` et `2026-12-19-plan-2-reste-a-faire.md`. Les points repris ici sont indiqués dans les tâches.

## Global Constraints

Toutes les contraintes globales des plans 1 et 2 s'appliquent :
- hexagonal vérifié par Deptrac, couches et contextes, avec `--config-file=` juste après `analyse` ;
- TDD, mapping XML, UUID v7 générés dans le domaine, horloge `Shared\Domain\Clock` ;
- erreurs problem+json, requêtes JSON uniquement, textes via `fr.json` ;
- aucun appel réseau dans les tests, dépôt public ;
- commits terminés par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

S'y ajoutent :

- **On n'écrase jamais une quantité :**
  - toute écriture est un delta ;
  - une quantité ne devient jamais négative : elle est bornée à 0 et le delta réellement appliqué est enregistré ;
  - aucune opération ne fixe une quantité absolue.
- **Frontière Catalog / Collection :**
  - Collection n'utilise que `CatalogContract`. Les nouvelles requêtes Catalog vivent dans `src/Catalog/Application/Query/`.
  - Aucune règle Yu-Gi-Oh (préfixes de langue, alias de rareté) n'apparaît dans `Collection` ni dans `web/`.
- **Collection privée :** chaque requête est filtrée sur l'utilisateur courant (`Shared\Application\CurrentUser`). L'identifiant d'un lot ou d'une version ne donne jamais accès aux données d'un autre utilisateur, qui reçoit 404.
- **Glossaire** (`docs/glossaire.md`, à compléter) :

  | Spec | Code |
  |---|---|
  | Possession | `Holding` |
  | Mouvement | `Movement` |
  | Lot d'origine | `Batch` |
  | Saisie rapide | `QuickEntry` |
  | Langue des exemplaires | `Language` (Collection) |
  | Classeur | `Binder` (interface) |

## Décisions de ce plan (valeurs fixées)

### Modèle de la collection
- **`Holding`** : userId, printingId, language, cardId, setId, quantity (≥ 0), updatedAt.
  - Unicité `(userId, printingId, language)`.
  - `cardId` et `setId` sont recopiés depuis Catalog à la création. Une version ne change jamais de carte, et Catalog ne supprime rien.
  - Une possession tombée à 0 est gardée, à 0.
- **`Language`** (enum de Collection) : `fr`, `en`, `de`, `it`, `es`, `pt`. Ce sont les mêmes valeurs que `Identity\CardLanguage`, mais une copie propre au contexte : Collection n'importe pas Identity.
- **`Batch`** : id, userId, kind, setId?, clientRequestId?, createdAt, undoneAt?, undoBatchId?.
  - `kind` vaut `quick_entry`, `adjustment` ou `undo`. Le plan 6 ajoutera `import`.
  - `clientRequestId` est un UUID fourni par l'interface. Il est unique par utilisateur et sert à l'idempotence.
- **`Movement`** : id, batchId, userId, printingId, language, requestedDelta, appliedDelta, at.
  - `appliedDelta` est le delta après la borne à 0. Il vaut `requestedDelta` sauf pour un retrait supérieur au stock.
  - Un mouvement dont l'`appliedDelta` vaut 0 est quand même enregistré, pour l'historique.
- **Annulation d'un lot :**
  - elle crée un lot `undo` dont chaque mouvement demande `-appliedDelta` du mouvement d'origine, lui aussi borné à 0 ;
  - elle remplit `undoneAt` et `undoBatchId` sur l'original ;
  - un lot `undo` ne s'annule pas : 409 `batch_not_undoable` ;
  - un lot déjà annulé renvoie 409 `batch_already_undone` ;
  - il n'y a pas de limite de durée.
- **Verrou :** toutes les écritures d'un utilisateur (ajout rapide, ajustement, annulation, suppression de ses données) passent par `TransactionalSession` avec le verrou `collection.holdings.<userId>`.
- **Quantités :**
  - un delta d'ajout rapide va de 1 à 999 ;
  - un ajustement va de −999 à 999, sans 0 ;
  - une quantité possédée est plafonnée à 99 999. Au-delà, la ligne est refusée avec 422 `quantity_limit_reached` et rien n'est appliqué.
- **Ne plus suivre une extension :** les possessions sont conservées. L'interface prévient avant (texte fixé plus bas).
- **Suppression du compte :** `OnUserDeletedRemoveCollection` est asynchrone et idempotent. Il supprime les possessions, les mouvements et les lots de l'utilisateur.
- **Export RGPD :** la clé `collection` s'enrichit ainsi, triée par code d'extension puis numéro :
  - `holdings: [{game, setCode, number, rarity, finish, language, quantity}]`, quantités > 0 seulement ;
  - `movements: [{batchId, kind, at, setCode, number, rarity, language, requestedDelta, appliedDelta}]`.

### Saisie rapide (règles Yu-Gi-Oh, reprises de l'ancien site)

Ces règles deviennent des tests nommés. Les cas sont partagés dans `api/tests/Fixtures/quick-entry/yugioh.json`, au format `[{name, text, expected: {lines, rejected}}]`.

**Découpage et numéro**
- Le texte est découpé sur `+`, retour à la ligne, `,` et `;`. Les morceaux vides sont ignorés.
- Le numéro de chaque morceau, dans cet ordre :
  1. `^([a-zA-Z]\d{2,3})\s*(.*)$`, si ce numéro en majuscules existe dans l'extension (`A01`, `y12` → `Y12`) ;
  2. sinon `^(\d{3})\s*(.*)$` ;
  3. sinon `^(\d{1,2})\s*([a-zA-Z].*)$` s'il existe un numéro précédent dans le même texte : même carte, la quantité est le nombre et le reste est la rareté (`+1sr` = 1 exemplaire du numéro précédent en `sr`) ;
  4. sinon le morceau est refusé : `unknown_number`.

**Quantité**
- La première occurrence de `[*x×]\s*(\d+)` (insensible à la casse) fixe la quantité et est retirée du texte.
- Sinon, des chiffres en tête du reste (`002 2`) fixent la quantité.
- Défaut : 1. Hors de 1..999 : `invalid_quantity`.

**Rareté**
- Le reste est mis en minuscules et ses espaces retirés.
- Vide : la première version de la carte dans l'ordre des raretés, c'est-à-dire la plus courante.
- Sinon, on teste les `quickAliases` des raretés du jeu, de l'ordre le plus haut au plus bas (une regex invalide est ignorée), puis l'égalité avec un code en minuscules.
- Les alias passent avant les codes : `034sr` = `SCR`, et non `SR`.
- Aucune rareté reconnue : `unknown_rarity`. Rareté reconnue mais que cette carte n'a pas : `rarity_not_in_card`.
- Un numéro absent de l'extension : `unknown_number`.

**Limites**
- Texte de 4 000 caractères au plus et 200 morceaux au plus. Au-delà, 422 `quick_entry_too_long`.

**Cas nommés obligatoires**

| Texte | Lignes attendues |
|---|---|
| `034sr` | 034 `SCR` ×1 (alias prioritaire sur le code) |
| `034 super` | 034 `SR` ×1 |
| `012*3` | 012, première version, ×3 |
| `012 x3` et `012×3` | ×3 |
| `002 2` | 002, première version, ×2 |
| `034*2+1sr` | 034 première version ×2, puis 034 `SCR` ×1 |
| `003 extend art` | 003 `EA` ×1 (espaces retirés) |
| `a01` dans une extension qui a `A01` | `A01` |
| `1sr` en premier morceau | refus `unknown_number` |
| `999 c` absent de l'extension | refus `unknown_number` |
| `034 ghost` sans Ghost pour 034 | refus `rarity_not_in_card` |
| `034 zzz` | refus `unknown_rarity` |
| `034*0`, `034*1000` | refus `invalid_quantity` |

**Résultat**
- `QuickEntryParse` : `lines: list<{number, rarityCode, quantity}>` dans l'ordre du texte, sans fusion, et `rejected: list<{token, reason}>`.

### Contrat Catalog (nouvelles requêtes)
- `ParseQuickEntry(setId, text) → QuickEntryResult`.
  - `lines: [{printingId, cardId, number, rarityCode, rarityShortLabel, quantity, cardNames}]` et `rejected`.
  - Lève `SetNotFound`.
  - Une extension sans cartes (pas encore prête) donne tous les morceaux en `unknown_number`.
- `GetPrintings(list<printingId>) → list<PrintingView>`.
  - `PrintingView` : `{printingId, cardId, setId, game, setCode, setName, number, cardNames, rarityCode, rarityLabel, rarityShortLabel, finish}`.
  - Une seule requête SQL. Les identifiants inconnus sont ignorés.
- `GetSetCardCounts(list<setId>) → array<setId, int>` : le nombre de cartes synchronisées, 0 si aucune.

### API
Toutes les routes exigent une session.

**Catalogue**
- `POST /api/catalog/sets/{id}/quick-entry {text}` → `QuickEntryResult`.
  - Analyse seule, sans effet de bord. 404 pour une extension inconnue.

**Collection**
- `POST /api/collection/quick-entries {setId, language, text, clientRequestId}`.
  - Le serveur analyse à nouveau le texte.
  - Un seul morceau refusé suffit : 422 `quick_entry_invalid`, avec `rejected` dans le problem+json, et rien n'est appliqué.
  - Sinon 201 avec un `BatchView`.
  - Le même `clientRequestId` renvoie 200 et le lot déjà créé, sans rien appliquer de plus.
- `POST /api/collection/adjustments {printingId, language, delta, clientRequestId}`.
  - Réponse 201 avec un `BatchView`, ou 200 si le `clientRequestId` est rejoué.
  - Une version inconnue renvoie 404.
  - Un retrait sur une quantité à 0 renvoie 409 `nothing_to_remove` et ne crée aucun lot.
- `GET /api/collection/batches?limit=20` → `BatchView[]`.
  - Du plus récent au plus ancien. `limit` va de 1 à 50, 20 par défaut.
  - `BatchView` : `{id, kind, createdAt, undoneAt, set: {id, code, name}|null, totalApplied, movements: [{printingId, number, rarityShortLabel, rarityCode, language, requestedDelta, appliedDelta}]}`.
- `POST /api/collection/batches/{id}/undo` → 201 avec le `BatchView` du lot `undo`.
  - Codes possibles : 404, 409 `batch_already_undone`, 409 `batch_not_undoable`.
- `GET /api/collection/sets/{setId}/holdings` → `[{printingId, language, quantity}]`.
  - Quantités > 0 seulement. Fonctionne même si l'extension n'est pas suivie.
- `GET /api/collection/progress` → `[{setId, cardCount, ownedCards, copies, duplicates}]` pour les extensions suivies.
  - `ownedCards` : le nombre de cartes distinctes possédées en au moins un exemplaire, toutes versions et langues confondues.
  - `copies` : la somme des quantités.
  - `duplicates` : la somme, carte par carte, de `max(exemplaires de la carte − 1, 0)`.

**Limiteur :** `collection_write`, 120 écritures par minute et par utilisateur (fenêtre glissante). Au-delà, 429 `too_many_requests`.

**Codes d'erreur nouveaux :** `quick_entry_invalid` (422), `quick_entry_too_long` (422), `quantity_limit_reached` (422), `nothing_to_remove` (409), `batch_already_undone` (409), `batch_not_undoable` (409).

### Interface

**Accueil `/` : tableau de bord**
- Il remplace le texte provisoire « Ton classeur arrive bientôt ».
- Une carte par extension suivie : anneau de progression `ownedCards / cardCount` en %, arrondi à l'unité inférieure, avec les exemplaires et les doubles. Un clic ouvre le classeur.
- Sans extension suivie : « Ton classeur est vide. » avec un lien « Choisir des extensions » vers `/extensions`.
- La valeur arrive au plan 4.

**Classeur `/extensions/:setId`** (remplace la grille en lecture seule)
- **En-tête :** nom, code, statut, mini tableau de bord (anneau, cartes possédées / total, exemplaires, doubles) et barres de progression par rareté (`possédées / disponibles`). Un clic sur une barre filtre sur la rareté et passe en vue par version.
- **Filtres :**
  - statut : Toutes, Possédées, Manquantes, Doubles, avec leurs compteurs ;
  - puces de rareté avec `n/total` ;
  - famille : toutes, ou les valeurs `attributes.family` présentes ;
  - regroupement : par carte ou par version ;
  - tri : numéro, quantité, nom ;
  - recherche.
  - Les préférences sont gardées dans `localStorage`, dans un `try/catch`.
- **Recherche (fonction pure `matchesSearch(card, query, setCode)`, sans règle de jeu) :**
  - mise en minuscules et espaces retirés ;
  - retrait d'un préfixe `<code>-` ou `<code>` ;
  - candidats : la requête, et la requête privée de 1 ou 2 lettres en tête ;
  - correspondance si le numéro contient un candidat, ou si le numéro sans zéros de tête (après une lettre éventuelle) égale un candidat sans zéros de tête ;
  - ou bien si un nom de la carte, dans n'importe quelle langue, contient la requête brute.
  - Tests nommés : `FRY35` trouve `Y35` dans `L5DD`, `L5DD-FRY35` aussi, `MAMO-FR034`, `FR034`, `034` et `34` trouvent `034`, un nom partiel trouve la carte.
- **Grille :**
  - image ou emplacement vide, numéro, nom (langue des cartes de l'utilisateur, sinon anglais) ;
  - badge de quantité, et tuile atténuée si la carte n'est pas possédée ;
  - classe `fx-<CODE>` par rareté, avec des effets repris de `site/static/style.css` (CSS de l'auteur) ;
  - effets désactivés sous `prefers-reduced-motion`.
- La grille tient lieu de « carte des emplacements » : chaque carte de l'extension a son emplacement, vide si elle n'est pas possédée.
- **Interrogation :** toutes les 5 s tant que l'extension est `queued` ou `syncing`. Point reporté du plan 2 : la fenêtre de 2 min pour les images manquantes démarre au premier rendu en `ready`, plus au montage.

**Ajout rapide** (bouton « Ajout rapide », fenêtre)
- **Saisie :** zone de texte et langue des exemplaires (sélecteur, défaut = `me.cardLanguage`). Rappel de syntaxe, construit à partir de la première carte et des raretés de l'extension.
- **Aperçu :**
  - appel de l'endpoint d'analyse 300 ms après la dernière frappe ;
  - puces par ligne, et morceaux refusés marqués « ? » avec leur raison traduite.
- **Bouton Ajouter :**
  - désactivé s'il n'y a aucune ligne ou un refus ;
  - raccourci Ctrl/⌘+Entrée ;
  - message « Corrige les éléments marqués « ? » avant d'ajouter. » s'il y a un refus.
- **Après l'ajout :** notification « N exemplaire(s) ajouté(s) » avec un bouton « Annuler », la zone est vidée et le focus y revient.
- **Historique :** panneau des 8 derniers lots (`GET batches`), avec « Annuler » sur chaque lot qui peut l'être.
- **Extension non prête :** bouton Ajout rapide désactivé, avec « Extension en préparation ».

**Zoom d'une carte** (fenêtre)
- **Contenu :**
  - grande image, numéro, noms (langue de l'utilisateur, et anglais en sous-titre s'il diffère) ;
  - liste des versions, chacune avec sa rareté, ses quantités par langue, et des boutons −/+ pour la langue choisie (sélecteur, défaut = `me.cardLanguage`).
  - Le bouton − est désactivé à 0.
- **Navigation :** précédent / suivant dans les éléments filtrés, flèches ← →, Échap pour fermer.
- **Notification :** chaque ajustement affiche « 1 <rareté> ajoutée » ou « 1 <rareté> retirée », avec « Annuler ».
- Plus tard : l'historique de cote et « Ventes eBay » au plan 4, la proposition de correction de nom au plan 6.

**Avertissement avant de ne plus suivre** une extension où l'on possède des cartes : « Tes cartes de cette extension restent dans ta collection. »

**Idempotence :** l'interface génère un `clientRequestId` (`crypto.randomUUID()`) par action et le renvoie tel quel si elle relance la même action.

## Review Focus

| Situation | Comportement attendu | Test |
|---|---|---|
| Retirer plus d'exemplaires qu'on n'en possède, puis annuler le lot | La quantité s'arrête à 0, le mouvement garde `appliedDelta`, l'annulation ne rend que ce qui a été retiré | Task 3 et Task 4 |
| Double clic ou deux onglets qui envoient la même saisie | Un seul lot appliqué grâce au `clientRequestId` ; deux saisies différentes simultanées sont appliquées l'une après l'autre sans perte | Task 4 et Task 5 |
| Une saisie mêle des morceaux valides et un morceau invalide | Rien n'est appliqué, 422 avec la liste des refus, l'interface les montre | Task 2, Task 5 et Task 7 |
| Ajout rapide sur une extension pas encore prête ou vide | Tous les morceaux refusés côté serveur ; côté interface le bouton est désactivé avec « Extension en préparation » | Task 2 et Task 7 |
| Annuler deux fois le même lot (deux onglets), ou le lot d'un autre utilisateur | Le second appel renvoie 409 `batch_already_undone` sans rien changer ; le lot d'un autre renvoie 404 | Task 4 et Task 5 |

---

### Task 1: Grammaire de saisie rapide (Catalog, module Yu-Gi-Oh)

**Files:**
- Create: `api/src/Catalog/Domain/QuickEntry/{QuickEntrySet.php,QuickEntryLine.php,QuickEntryRejection.php,QuickEntryParse.php,RejectionReason.php}`
- Modify: `api/src/Catalog/Domain/Port/GameRules.php` (nouvelle méthode), `api/src/Catalog/Infrastructure/Game/YuGiOh/YuGiOhRules.php`
- Create: `api/src/Catalog/Infrastructure/Game/YuGiOh/YuGiOhQuickEntryParser.php`
- Create: `api/tests/Fixtures/quick-entry/yugioh.json`
- Test: `api/tests/Unit/Catalog/Infrastructure/Game/YuGiOh/YuGiOhQuickEntryParserTest.php`

**Interfaces:**
- Produces:
  - `QuickEntrySet(array<string, list<RarityCode>> $raritiesByNumber, list<Rarity> $rarities)`. Les versions de chaque numéro sont triées par ordre de rareté.
  - `GameRules::parseQuickEntry(string $text, QuickEntrySet $set): QuickEntryParse`.
  - `QuickEntryParse{lines: list<QuickEntryLine{string number, RarityCode rarity, int quantity}>, rejected: list<QuickEntryRejection{string token, RejectionReason reason}>}`.
  - `RejectionReason` : `unknown_number` | `unknown_rarity` | `rarity_not_in_card` | `invalid_quantity`.

- [ ] **Step 1: Write the failing tests**
  - Un test paramétré lit `yugioh.json` et couvre chaque cas du tableau « Cas nommés obligatoires », avec un ensemble de test qui contient 002, 003 (`C`, `EA`), 012 (`C`, `R`), 034 (`C`, `SR`, `SCR`) et `A01` (`C`).
  - `test_aliases_are_tried_from_highest_rarity_order`.
  - `test_invalid_alias_regex_is_ignored`.
  - `test_separators_plus_newline_comma_semicolon`.
  - `test_lines_keep_text_order_without_merging`.
- [ ] **Step 2:** Lancer les tests et vérifier qu'ils échouent.
- [ ] **Step 3:** Implémenter. `YuGiOhRules::parseQuickEntry` délègue au parseur.
- [ ] **Step 4:** Lancer les tests et vérifier qu'ils passent, puis lancer Infection sur `src/Catalog`.
- [ ] **Step 5: Commit** `feat(catalog): grammaire de saisie rapide Yu-Gi-Oh`

### Task 2: Requêtes du contrat Catalog et endpoint d'analyse

**Files:**
- Create: `api/src/Catalog/Application/Query/{ParseQuickEntry.php,ParseQuickEntryHandler.php,QuickEntryResult.php,GetPrintings.php,GetPrintingsHandler.php,PrintingView.php,GetSetCardCounts.php,GetSetCardCountsHandler.php}`
- Modify: `CardRepository`, `RarityRepository` (et leurs implémentations InMemory et Doctrine) pour les lectures en une requête : `printingViews(list<PrintingId>)`, `countBySets(list<SetId>)`, et `cardsWithPrintings(SetId)` si elle n'existe pas déjà.
- Create: `api/src/Catalog/Presentation/Http/QuickEntryController.php`
- Modify: `web/src/api/openapi.json`, `schema.d.ts`
- Test: `api/tests/Unit/Catalog/Application/Query/**`, contrats `CardRepositoryContract`, `api/tests/Functional/Catalog/QuickEntryTest.php`

**Interfaces:**
- Consumes: Task 1 et `GameRegistry` (plan 2).
- Produces: `ParseQuickEntry`, `GetPrintings`, `GetSetCardCounts`, avec les formes fixées dans « Contrat Catalog ».

- [ ] **Step 1: Write the failing tests**
  - `test_parse_maps_lines_to_printing_ids_and_card_names`.
  - `test_parse_on_set_without_cards_rejects_every_token_unknown_number`.
  - `test_parse_unknown_set_throws_set_not_found` : en fonctionnel, 404.
  - `test_parse_text_over_4000_chars_or_200_tokens_is_422_quick_entry_too_long`.
  - `test_get_printings_single_query_ignores_unknown_ids`. Test de contrat, InMemory et Doctrine.
  - `test_get_set_card_counts_returns_zero_for_empty_sets`.
  - `test_quick_entry_endpoint_requires_session` : 401.
- [ ] **Step 2:** Lancer les tests et vérifier qu'ils échouent.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** Lancer les tests et vérifier qu'ils passent. Lancer Infection, Deptrac et régénérer l'OpenAPI.
- [ ] **Step 5: Commit** `feat(catalog): analyse de la saisie rapide et lecture des versions`

### Task 3: Domaine et persistance de la collection

**Files:**
- Create: `api/src/Collection/Domain/{Holding.php,HoldingId.php,Batch.php,BatchId.php,BatchKind.php,Movement.php,Language.php,Exception/{QuantityLimitReached.php,BatchAlreadyUndone.php,BatchNotUndoable.php,NothingToRemove.php,InvalidLanguage.php,InvalidDelta.php,BatchNotFound.php}}`
- Create: `api/src/Collection/Domain/Port/{HoldingRepository.php,BatchRepository.php}`
- Create: `api/src/Collection/Infrastructure/Persistence/Doctrine/{DoctrineHoldingRepository.php,DoctrineBatchRepository.php,mapping/*.orm.xml}` et une migration additive (`collection_holding`, `collection_batch`, `collection_movement`)
- Create: `api/tests/Support/InMemory/Collection/{InMemoryHoldingRepository.php,InMemoryBatchRepository.php}` (même emplacement que les doubles du plan 2)
- Test: `api/tests/Unit/Collection/Domain/**`, `api/tests/Contract/Collection/{HoldingRepositoryContract.php,BatchRepositoryContract.php}`

**Interfaces:**
- Produces:
  - `Holding::apply(int $delta): int` renvoie le delta appliqué, avec la borne à 0 et le plafond de 99 999 (`QuantityLimitReached`).
  - `HoldingRepository` :
    - `forUpdate(string $userId, list<array{PrintingId, Language}>): array` (clé `printingId|language`) ;
    - `save(Holding ...)` ;
    - `ofSet(userId, setId)` ;
    - `progress(userId, list<setId>)` qui renvoie `ownedCards`, `copies` et `duplicates` par extension ;
    - `deleteAllOf(userId)`.
  - `BatchRepository` :
    - `add(Batch)`, `get(userId, BatchId)` qui lève `BatchNotFound` ;
    - `byClientRequestId(userId, string)` ;
    - `recent(userId, limit)` ;
    - `markUndone(BatchId, BatchId undo, at)` ;
    - `deleteAllOf(userId)`.
  - `Batch::recordUndo(BatchId $undo, DateTimeImmutable $at)` lève `BatchAlreadyUndone` ou `BatchNotUndoable`.

- [ ] **Step 1: Write the failing tests**
  - `test_apply_never_goes_below_zero_and_returns_applied_delta` : 2 en stock, −5 → applied −2, quantité 0.
  - `test_apply_over_99999_throws_quantity_limit_reached_and_changes_nothing`.
  - `test_zero_delta_is_invalid`.
  - `test_undo_batch_cannot_be_undone`.
  - `test_batch_cannot_be_undone_twice`.
  - Contrats, InMemory et Doctrine :
    - `test_holding_unique_per_user_printing_language` ;
    - `test_of_set_returns_only_positive_quantities_of_that_user` ;
    - `test_progress_counts_distinct_cards_copies_and_duplicates_across_languages` ;
    - `test_client_request_id_unique_per_user` ;
    - `test_recent_is_newest_first_and_limited` ;
    - `test_delete_all_of_user_keeps_other_users`.
  - Une migration appliquée sur la base de dev (651 extensions) ne touche aucune table existante.
- [ ] **Step 2:** Lancer les tests et vérifier qu'ils échouent.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** Lancer les tests et vérifier qu'ils passent. Lancer Infection et `doctrine:schema:validate`.
- [ ] **Step 5: Commit** `feat(collection): possessions, lots et mouvements`

### Task 4: Cas d'usage d'écriture

**Files:**
- Create: `api/src/Collection/Application/Command/{RecordQuickEntry.php,RecordQuickEntryHandler.php,AdjustHolding.php,AdjustHoldingHandler.php,UndoBatch.php,UndoBatchHandler.php}`, `api/src/Collection/Application/Exception/QuickEntryInvalid.php`
- Create: `api/src/Collection/Application/EventHandler/OnUserDeletedRemoveCollection.php`
- Modify: `api/src/Collection/Application/PersonalData/CollectionPersonalData.php`, `api/config/packages/messenger.yaml` s'il faut router le nouveau handler sur le transport asynchrone
- Test: `api/tests/Unit/Collection/Application/**`

**Interfaces:**
- Consumes: `ParseQuickEntry` et `GetPrintings` (Task 2), Task 3, `TransactionalSession`, `Clock`.
- Produces:
  - `RecordQuickEntry(userId, setId, language, text, clientRequestId) → BatchId`.
  - `AdjustHolding(userId, printingId, language, delta, clientRequestId) → BatchId`.
  - `UndoBatch(userId, batchId) → BatchId` (identifiant du lot `undo`).

- [ ] **Step 1: Write the failing tests**
  - `test_quick_entry_adds_each_line_as_movement_in_one_batch`.
  - `test_quick_entry_with_one_rejected_token_applies_nothing_and_throws_quick_entry_invalid`.
  - `test_same_client_request_id_returns_existing_batch_and_applies_nothing`.
  - `test_adjust_removal_on_zero_throws_nothing_to_remove_and_creates_no_batch`.
  - `test_adjust_removal_beyond_stock_records_applied_delta`.
  - `test_undo_reverses_applied_deltas_only` : +3, puis −5 manuel (appliqué −3), puis annulation du +3. La quantité reste 0 et le mouvement d'annulation garde applied 0.
  - `test_undo_twice_throws_batch_already_undone_without_change`.
  - `test_undo_other_users_batch_throws_not_found`.
  - `test_writes_take_per_user_lock` : le double de `TransactionalSession` enregistre le verrou `collection.holdings.<userId>`.
  - `test_user_deleted_removes_holdings_batches_movements_idempotently`.
  - `test_export_lists_positive_holdings_and_movements_sorted`.
- [ ] **Step 2:** Lancer les tests et vérifier qu'ils échouent.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** Lancer les tests et vérifier qu'ils passent, puis lancer Infection sur `src/Collection`.
- [ ] **Step 5: Commit** `feat(collection): ajout rapide, ajustement et annulation`

### Task 5: Requêtes et API HTTP de la collection

**Files:**
- Create: `api/src/Collection/Application/Query/{ListBatches.php,ListBatchesHandler.php,BatchView.php,GetSetHoldings.php,GetSetHoldingsHandler.php,GetProgress.php,GetProgressHandler.php,SetProgressView.php}`
- Create: `api/src/Collection/Presentation/Http/{QuickEntriesController.php,AdjustmentsController.php,BatchesController.php,HoldingsController.php,ProgressController.php}` (réponses documentées pour l'OpenAPI comme au plan 2)
- Modify: `CollectionProblemMapper.php` (codes nouveaux, `rejected` dans le problem+json de `quick_entry_invalid`), `api/config/packages/rate_limiter.yaml` (`collection_write`), `web/src/api/openapi.json`, `schema.d.ts`, `web/src/i18n/fr.json` (`errors.*`), `web/src/api/errors.test.ts` (`API_CODES`)
- Test: `api/tests/Unit/Collection/Application/Query/**`, `api/tests/Functional/Collection/{QuickEntriesTest.php,AdjustmentsTest.php,BatchesTest.php,HoldingsTest.php,ProgressTest.php}`

**Interfaces:**
- Consumes: Tasks 2 à 4.
- Produces: les routes fixées dans « API » et les schémas OpenAPI `BatchView`, `HoldingView`, `SetProgressView` et `QuickEntryResult`.

- [ ] **Step 1: Write the failing tests** (fonctionnels, avec le catalogue fixture `DEMO1`)
  - `test_quick_entry_returns_201_batch_and_holdings_reflect_it`.
  - `test_quick_entry_invalid_is_422_with_rejected_tokens`.
  - `test_replayed_client_request_id_is_200_same_batch`.
  - `test_adjustment_on_zero_is_409_nothing_to_remove`.
  - `test_undo_then_undo_again_is_409_batch_already_undone`.
  - `test_undo_of_undo_batch_is_409_batch_not_undoable`.
  - `test_other_users_batch_is_404`.
  - `test_batches_list_newest_first_with_limit_bounds` : `limit=0` et `limit=51` → 422.
  - `test_holdings_of_set_only_positive_and_only_mine`.
  - `test_progress_for_followed_sets`.
  - `test_collection_write_rate_limit_returns_429`.
  - `test_invalid_language_or_delta_is_422`.
  - `test_export_contains_holdings_and_movements`.
  - Deptrac : Collection n'importe rien de Catalog hors du contrat.
- [ ] **Step 2:** Lancer les tests et vérifier qu'ils échouent.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** Lancer les tests et vérifier qu'ils passent. Lancer la suite complète, Infection, Deptrac (couches et contextes) et PHPStan, puis régénérer l'OpenAPI et les types.
- [ ] **Step 5: Commit** `feat(collection): API de la collection`

### Task 6: Classeur d'une extension (interface)

**Files:**
- Create: `web/src/features/binder/{BinderPage.tsx,binderFilters.ts,matchesSearch.ts,useHoldings.ts,BinderHeader.tsx,BinderToolbar.tsx,BinderGrid.tsx,RarityBars.tsx,ProgressRing.tsx,binder.css}`
- Modify: `web/src/app/` (la route `/extensions/:setId` pointe vers `BinderPage`), supprimer `web/src/features/catalog/SetPage.tsx` en reprenant ses tests utiles, `web/src/i18n/fr.json`
- Test: `web/src/features/binder/{matchesSearch.test.ts,binderFilters.test.ts,BinderPage.test.tsx}`

**Interfaces:**
- Consumes: `GET /api/catalog/sets/{id}`, `GET /api/collection/sets/{setId}/holdings`, `me.cardLanguage`.
- Produces:
  - `matchesSearch(card: CardDetail, query: string, setCode: string): boolean`.
  - `buildItems(cards, holdings, prefs) → BinderItem[]`, où `BinderItem = {card, printing|null, quantity, duplicates}`, avec les compteurs par statut et par rareté.
  - `useHoldings(setId)`, clé `['holdings', setId]`.
  - `ProgressRing({value, total})`, réutilisé par Task 9.

- [ ] **Step 1: Write the failing tests**
  - `matchesSearch` : les cas nommés de la section « Recherche ».
  - `binderFilters` :
    - `owned / missing / duplicates counts` ;
    - `group by version lists one item per printing` ;
    - `rarity chip counts owned over available` ;
    - `sort by quantity then number`.
  - `BinderPage` :
    - `shows quantity badge and dims missing cards` ;
    - `clicking a rarity bar filters by rarity in version view` ;
    - `polls every 5 s while queued or syncing` ;
    - `image poll window starts when ready is first seen` : la page est montée en `queued`, plus de 2 min passent, puis `ready` arrive avec des images manquantes, et la page continue d'interroger. Ce test reprend un point reporté du plan 2.
    - `prefs survive reload and broken localStorage`.
- [ ] **Step 2:** Lancer les tests et vérifier qu'ils échouent.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** Lancer les tests et vérifier qu'ils passent, puis le lint, le typecheck et le build.
- [ ] **Step 5: Commit** `feat(web): classeur d'une extension`

### Task 7: Ajout rapide, historique et annulation (interface)

**Files:**
- Create: `web/src/features/binder/{QuickEntryDialog.tsx,useQuickEntryPreview.ts,BatchHistory.tsx,useBatches.ts,useCollectionMutations.ts}`
- Modify: `web/src/components/` (la notification gagne une action « Annuler » si elle ne l'a pas déjà), `web/src/i18n/fr.json` (raisons de refus, textes fixés plus haut, pluriels i18next)
- Test: `web/src/features/binder/{QuickEntryDialog.test.tsx,BatchHistory.test.tsx}`

**Interfaces:**
- Consumes: `POST /api/catalog/sets/{id}/quick-entry`, `POST /api/collection/quick-entries`, `GET /api/collection/batches`, `POST /api/collection/batches/{id}/undo`.
- Produces:
  - `useCollectionMutations()` → `{recordQuickEntry, adjust, undo}`. Chaque mutation invalide `['holdings', setId]`, `['batches']` et `['progress']`.
  - Les mutations réessayées gardent le même `clientRequestId`.

- [ ] **Step 1: Write the failing tests**
  - `preview is requested 300 ms after the last keystroke` (minuteurs simulés).
  - `rejected tokens are shown with translated reason and disable Add`.
  - `ctrl+enter adds, clears the field and keeps focus`.
  - `toast undo calls undo endpoint and refreshes holdings`.
  - `history lists 8 latest batches and hides Undo on undone or undo batches`.
  - `language defaults to me.cardLanguage`.
  - `button disabled with Extension en préparation when set not ready`.
  - `422 quick_entry_invalid from server shows rejected tokens` (course entre l'aperçu et l'envoi).
- [ ] **Step 2:** Lancer les tests et vérifier qu'ils échouent.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** Lancer les tests et vérifier qu'ils passent, puis le lint, le typecheck et le build.
- [ ] **Step 5: Commit** `feat(web): ajout rapide et annulation`

### Task 8: Zoom d'une carte (interface)

**Files:**
- Create: `web/src/features/binder/{CardZoom.tsx,CardZoom.test.tsx}`
- Modify: `BinderGrid.tsx` (ouverture du zoom au clic et avec Entrée), `fr.json`

**Interfaces:**
- Consumes: `useCollectionMutations().adjust`, les `BinderItem` filtrés (Task 6).

- [ ] **Step 1: Write the failing tests**
  - `shows every printing with quantities per language`.
  - `plus and minus adjust the selected language, minus disabled at zero`.
  - `409 nothing_to_remove shows an error toast and refetches`.
  - `arrow keys move to previous and next filtered item, wrapping`.
  - `escape closes and returns focus to the tile`.
  - `english subtitle only when the displayed name differs`.
- [ ] **Step 2:** Lancer les tests et vérifier qu'ils échouent.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** Lancer les tests et vérifier qu'ils passent, puis le lint, le typecheck et le build.
- [ ] **Step 5: Commit** `feat(web): zoom d'une carte`

### Task 9: Tableau de bord, parcours de bout en bout, documentation

**Files:**
- Create: `web/src/features/dashboard/{DashboardPage.tsx,useProgress.ts,DashboardPage.test.tsx}`
- Modify: la route `/` (remplace le texte provisoire), `web/src/features/catalog/SetsPage.tsx` (avertissement avant de ne plus suivre ; l'erreur de suivi est effacée au changement d'onglet ou de recherche, point reporté du plan 2), `web/e2e/` (nouveau parcours), `README.md` (fonctionnalités, capture si elle existe déjà), `docs/glossaire.md`, `docs/superpowers/plans/2026-12-19-plan-2-reste-a-faire.md` (rayer les points traités)
- Test: `web/e2e/collection.spec.ts`

**Interfaces:**
- Consumes: `GET /api/collection/progress`, `ProgressRing` (Task 6).

- [ ] **Step 1: Write the failing tests**
  - `dashboard shows one card per followed set with floored percentage`.
  - `empty dashboard links to /extensions`.
  - `unfollow with holdings asks for confirmation with the fixed text`.
  - `follow error cleared on tab or search change`.
  - e2e (mode fixture, compte e2e) : inscription → confirmation → suivre `DEMO1` → classeur → ajout rapide `001*2+002` → la grille montre 2 et 1 → « Annuler » → la grille montre 0 → tableau de bord à 0 %. Nettoyage dans `afterEach` : le compte ne suit plus `DEMO1`, comme au plan 2.
- [ ] **Step 2:** Lancer les tests et vérifier qu'ils échouent.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** Lancer les tests et vérifier qu'ils passent : suites web, typecheck, build. Ne pas lancer l'e2e contre la base de dev, c'est la CI qui le joue.
- [ ] **Step 5: Commit** `feat(web): tableau de bord et parcours collection`

## Commandes
- PHP :
  - `docker compose exec -T php bin/phpunit <chemins>` ;
  - suite complète : `docker compose exec -T php bin/phpunit` (7 à 11 min, montage lent ; jamais deux phpunit en même temps).
- Migrations : `docker compose exec -T php bin/console doctrine:migrations:migrate --no-interaction`, puis la même commande avec `--env=test`.
- Analyses statiques :
  - PHPStan : `docker compose exec -T php vendor/bin/phpstan analyse --memory-limit=1G` ;
  - style : `docker compose exec -T php vendor/bin/php-cs-fixer fix --dry-run --diff` ;
  - Deptrac : `docker compose exec -T php php -d error_reporting=24575 vendor/bin/deptrac analyse --config-file=deptrac.yaml --no-progress`, puis la même avec `--config-file=deptrac.contexts.yaml`.
- Infection :
  - copie : `docker compose exec -T php sh -c 'rm -rf /tmp/appcopy && cp -a /app /tmp/appcopy && rm -rf /tmp/appcopy/var/cache/*'` ;
  - lancement : `docker compose exec -T php sh -c 'cd /tmp/appcopy && XDEBUG_MODE=coverage php -d error_reporting=24575 vendor/bin/infection --threads=4 --no-progress --filter=src/Collection,src/Catalog'` ;
  - seuils : MSI ≥ 85, couverture ≥ 90.
- Web : `docker compose exec -T web npm test -- --run`, `npm run lint`, `npm run typecheck`, `npm run build`.
- Types de l'API :
  - `docker compose exec -T -e APP_ENV=test php bin/console nelmio:apidoc:dump --format=json > web/src/api/openapi.json` ;
  - puis `docker compose exec -T web npm run api:types`.
- **Branche :** `plan-3-collection`, créée depuis `plan-2-catalogue`. La PR vise `plan-2-catalogue` tant que la #2 n'est pas fusionnée.
