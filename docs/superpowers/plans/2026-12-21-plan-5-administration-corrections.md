# Plan 5 — Administration et corrections : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ce plan livre les corrections communautaires et les écrans d'administration :
- **Corrections communautaires :** un utilisateur propose le nom d'une carte dans une langue, depuis le zoom ; un administrateur accepte ou refuse.
- **Écrans d'administration :** comptes (déjà là), catalogue (synchronisations, activation), cotes d'une extension (lien Cardmarket, correspondances), corrections proposées.

**Architecture:**
- **Catalog :**
  - nouvel agrégat `NameCorrection` (spec §5.3 « Correction ») ;
  - accepter une proposition passe par `Card::validateName` : le nom est protégé de la synchronisation comme ceux de la reprise.
- **Pricing :**
  - deux requêtes d'administration : l'état d'une extension (lien, candidates, correspondances) et les produits d'une extension Cardmarket ;
  - la règle d'égalité du lien heuristique est corrigée (cas LC06) ;
  - un lien heuristique devenu sans objet est retiré.
- **Interface :** une zone `/admin` à onglets, dont les écrans n'appellent que des routes `/api/admin/*`. Elle s'ajoute au formulaire de proposition dans le zoom.

**Tech Stack:** celle des plans 1 à 4, sans dépendance nouvelle.

**Spec:** `docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md`. Sections concernées :
- §2 (corrections communautaires, administration) ;
- §5.3 Catalogue (`Correction`, nom corrigé jamais remplacé) et Cotes (correspondance `manuelle`, rafraîchissement réservé aux administrateurs) ;
- §5.4 (écran administration) ;
- §5.5 (limitation de débit des propositions).

**Points reportés repris ici :**
- **`2026-12-21-reprise-reste-a-faire.md` :**
  - égalité du lien heuristique (Task 5) ;
  - commentaire faux de `ValidateCardNameHandler` (Task 2).
- **`2026-12-20-plan-4-reste-a-faire.md` :**
  - lien heuristique orphelin (Task 5) ;
  - mise en file réelle du rafraîchissement admin (Task 6).
- **`2026-12-19-plan-1-reste-a-faire.md` :** écran d'administration sans test de bout en bout (Task 10).

## Global Constraints

Toutes les contraintes des plans 1 à 4 s'appliquent :
- hexagonal vérifié par Deptrac, couches et contextes, avec `--config-file=` juste après `analyse` ;
- TDD : le test qui échoue est vu avant le code ;
- mapping XML, UUID v7 générés dans le domaine, horloge `Shared\Domain\Clock` ;
- erreurs problem+json, requêtes JSON uniquement, textes via `fr.json` ;
- aucun appel réseau dans les tests, dépôt public ;
- OpenAPI régénérée par `make openapi`, types web régénérés, CI bloquante ;
- commits terminés par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

S'y ajoutent :
- **Frontières :**
  - `Catalog` peut lire `IdentityContract`, pour les noms affichés des auteurs de propositions ; il ne connaît toujours ni `Pricing` ni `Collection` ;
  - `Pricing` lit les versions par `CatalogContract` ;
  - aucune règle Deptrac nouvelle.
- **Une seule route d'administration par action,** sous `/api/admin/` (déjà protégée par `ROLE_ADMIN` : 401 anonyme, 403 non admin). Les routes déjà existantes sont réutilisées telles quelles :
  - `POST /api/admin/catalog/games/{game}/sync` ;
  - `POST /api/admin/catalog/sets/{id}/sync` ;
  - `POST /api/admin/catalog/sets/{id}/enabled` ;
  - `PUT|DELETE /api/admin/pricing/printings/{id}/mapping` ;
  - `PUT /api/admin/pricing/sets/{setId}/expansion` ;
  - `POST /api/admin/pricing/games/{game}/refresh`.
- **Pas d'appel à une source à la demande d'un utilisateur :** une proposition de correction n'appelle rien. Les actions d'administration passent par la file, comme aujourd'hui.
- **Une proposition ne touche jamais le catalogue :** seule l'acceptation par un administrateur change le nom.
- **Glossaire** (`docs/glossaire.md`) : Correction → `NameCorrection`, Proposition en attente / acceptée / refusée → `pending` / `accepted` / `rejected`.

## Décisions de ce plan (valeurs fixées)

- **Champ corrigé.** Seul le nom localisé est corrigeable en v1 : c'est le cas de la spec, « nom localisé manquant ou faux ». Le champ n'est donc pas stocké : l'agrégat s'appelle `NameCorrection`.
- **Nom proposé :**
  - il est rogné (`trim`) et fait de 1 à 100 caractères (`mb_strlen`) ;
  - il ne contient aucun caractère de contrôle (`/\p{Cc}/u`) ;
  - sa langue est l'une de `LocalizedNames` (`fr en de it es pt`).
  - Erreurs, 422 : `invalid_name`, `invalid_language`.
- **Proposition inutile :** un nom égal au nom actuel de la carte dans cette langue → 422 `same_name`.
- **Doublon :** une proposition en attente existe déjà pour (auteur, carte, langue) → 409 `correction_pending`.
- **Débit :** limiteur `name_correction`, `sliding_window`, 20 par heure, clé = identifiant de l'utilisateur → 429 `too_many_requests` (même forme que les autres limiteurs).
- **Acceptation :**
  - l'administrateur peut ajuster le nom avant d'accepter (champ `name` facultatif, mêmes règles) ;
  - la carte reçoit ce nom par `validateName`, puis la proposition passe `accepted` avec `decidedBy`, `decidedAt` et `acceptedName` ;
  - les autres propositions en attente pour la même carte et la même langue restent en attente : l'administrateur les traite une à une.
  - Une proposition déjà décidée → 409 `correction_decided`.
- **Refus :** passe à `rejected` avec `decidedBy` et `decidedAt`. Aucun motif en v1.
- **Correction directe** par un administrateur : `PUT /api/admin/catalog/cards/{id}/names/{language} {name}`. Elle utilise `ValidateCardName` (mêmes règles de nom) et répond 204.
- **Suppression d'un compte (`UserDeleted`) :** ses propositions sont supprimées ; `decidedBy` passe à `null` là où il était administrateur. Un nom accepté reste sur la carte, car c'est du catalogue.
- **Export de données :** clé `nameCorrections`, avec la liste `{cardId, setCode, cardNumber, language, proposedName, status, proposedAt, decidedAt}`.
- **Liste admin des extensions :**
  - sans `q` : les extensions suivies par au moins une personne ou activées, triées par date de sortie décroissante ;
  - avec `q` (au moins 2 caractères) : recherche sur le code ou le nom, insensible à la casse, 50 au plus.
- **Égalité du lien heuristique.** Parmi les extensions Cardmarket qui ont le plus de noms en commun, on prend celle dont le nombre de produits est le plus proche du nombre de versions de l'extension, puis le plus petit identifiant.
- **Lien heuristique orphelin :** quand la correspondance ne trouve plus d'extension, un lien `heuristic` enregistré est supprimé. Un lien `manual` n'est jamais touché.
- **Candidates :** les 5 extensions Cardmarket qui ont le plus de noms en commun, chacune avec :
  - le nombre de noms en commun ;
  - le nombre de produits ;
  - 3 noms de produits d'exemple, triés par identifiant.
- **Après un changement de lien** (pose ou retrait), `RefreshPrices(game, [setId])` part dans la file. Retirer le lien manuel rend la main à l'heuristique.

## Review Focus

1. Un utilisateur propose un nom pour une carte d'une extension qu'il ne suit pas : c'est accepté, puisque le catalogue est commun.
2. Une resynchronisation après acceptation garde le nom accepté, même si la source change.
3. Un administrateur supprime son compte après avoir décidé : la liste admin s'affiche toujours, avec un décideur vide.
4. Une extension sans lien ni candidate (aucun produit Cardmarket chargé) : l'écran cotes affiche « aucune extension trouvée », sans erreur.
5. Un nom avec espaces autour, ou en Unicode (`Ève`, `Blue-Eyes White Dragon`) : il est rogné et accepté. Un nom fait seulement d'espaces → `invalid_name`.

Chaque point a son test dans la tâche qui possède le code : 1 → Task 3 ; 2 → Task 2 ; 3 → Task 2 ; 4 → Task 6 ; 5 → Task 1.

---

### Task 1: Agrégat `NameCorrection` et son dépôt

**Files:**
- Create: `api/src/Catalog/Domain/NameCorrection.php`, `api/src/Catalog/Domain/NameCorrectionId.php`, `api/src/Catalog/Domain/CorrectionStatus.php`, `api/src/Catalog/Domain/Exception/{InvalidCorrectionName,CorrectionAlreadyDecided}.php`, `api/src/Catalog/Domain/Port/NameCorrectionRepository.php`
- Create: `api/src/Catalog/Infrastructure/Persistence/{DoctrineNameCorrectionRepository.php,InMemoryNameCorrectionRepository.php}` et le mapping XML à côté des autres mappings du catalogue
- Create: migration `catalog_name_correction` (`make migration`)
- Test: `api/tests/Unit/Catalog/Domain/NameCorrectionTest.php`, contrat `api/tests/.../NameCorrectionRepositoryContract.php` exécuté sur les deux adaptateurs (même schéma que les contrats existants du catalogue)

**Interfaces:**
- Produces:
  - `NameCorrection::propose(NameCorrectionId $id, CardId $cardId, SetId $setId, string $language, string $name, string $proposedBy, \DateTimeImmutable $at): self`. Rejette avec `InvalidCorrectionName` (code `invalid_name`) ou `InvalidLocalizedNames` (langue).
  - `accept(string $adminId, string $name, \DateTimeImmutable $at): void`, `reject(string $adminId, \DateTimeImmutable $at): void`. Les deux rejettent `CorrectionAlreadyDecided` si la proposition n'est plus `pending`.
  - Accesseurs : `id()`, `cardId()`, `setId()`, `language()`, `proposedName()`, `proposedBy(): ?string`, `proposedAt()`, `status(): CorrectionStatus`, `decidedBy(): ?string`, `decidedAt()`, `acceptedName(): ?string`.
  - `enum CorrectionStatus: string { Pending = 'pending'; Accepted = 'accepted'; Rejected = 'rejected'; }`.
  - `NameCorrectionRepository` :
    - `save(NameCorrection $c): void` ;
    - `find(NameCorrectionId $id): ?NameCorrection` ;
    - `hasPending(string $userId, CardId $cardId, string $language): bool` ;
    - `page(?CorrectionStatus $status, int $page, int $perPage): array{items: list<NameCorrection>, total: int}`, triée par `proposedAt` décroissant ;
    - `ofUser(string $userId): list<NameCorrection>` ;
    - `removeOfUser(string $userId): void` ;
    - `forgetDecider(string $adminId): void`.
- Table : `catalog_name_correction(id uuid pk, card_id uuid, set_id uuid, language varchar(2), proposed_name varchar(100), proposed_by uuid null, proposed_at timestamptz(0), status varchar(16), decided_by uuid null, decided_at timestamptz(0) null, accepted_name varchar(100) null)`. Index `(status, proposed_at)` et `(proposed_by)`.

- [ ] **Step 1: Write the failing tests.** `NameCorrectionTest` :
  - `test_a_proposal_is_trimmed_and_pending` : `'  Ève  '` → `proposedName() === 'Ève'`, `status() === Pending` ;
  - `test_blank_or_too_long_or_control_characters_are_rejected` : `'   '`, 101 × `'a'`, `"A\u{0007}B"` → `InvalidCorrectionName` ; 100 caractères acceptés ;
  - `test_an_unsupported_language_is_rejected` : `'ja'` → `InvalidLocalizedNames` ;
  - `test_accept_records_the_decision` et `test_reject_records_the_decision` ;
  - `test_a_decided_proposal_cannot_be_decided_again` : accept puis reject → `CorrectionAlreadyDecided`.
  
  Le contrat du dépôt vérifie :
  - aller-retour complet ;
  - `hasPending`, vrai seulement en attente pour ce triplet ;
  - `page` : filtre, total, ordre ;
  - `removeOfUser` ;
  - `forgetDecider` : `decidedBy` devient `null`, le reste est intact.
- [ ] **Step 2:** `docker compose exec -T php vendor/bin/phpunit tests/Unit/Catalog/Domain/NameCorrectionTest.php` → FAIL (classe absente).
- [ ] **Step 3:** Implémenter l'agrégat, les deux adaptateurs, le mapping et la migration. Mettre `InMemoryNameCorrectionRepository` derrière l'alias `when@test`, comme les autres dépôts du catalogue s'ils y sont, sinon le laisser aux tests unitaires seulement.
- [ ] **Step 4:** Lancer la suite unitaire, puis la suite d'intégration (contrat Doctrine) → PASS. PHPStan, CS et les deux Deptrac propres.
- [ ] **Step 5:** Commit `feat(catalog): agrégat des propositions de nom`.

### Task 2: Cas d'usage des corrections

**Files:**
- Create: dans `api/src/Catalog/Application/Command/` : `ProposeNameCorrection{,Handler}.php`, `AcceptNameCorrection{,Handler}.php`, `RejectNameCorrection{,Handler}.php`.
- Create: dans `api/src/Catalog/Application/Query/` : `ListNameCorrections{,Handler}.php`, `ListMyNameCorrections{,Handler}.php`, `NameCorrectionView.php`.
- Create: `api/src/Catalog/Application/Exception/{CorrectionNotFound,CorrectionPending,SameName}.php`, `api/src/Catalog/Application/EventHandler/OnUserDeletedRemoveCorrections.php`, `api/src/Catalog/Application/PersonalData/CatalogPersonalData.php`
- Create: `api/src/Identity/Application/Query/GetDisplayNames{,Handler}.php`
- Modify: `api/src/Catalog/Application/Command/ValidateCardNameHandler.php` (commentaire « Read again under the lock » : dire ce que fait vraiment le verrou, puisque l'identity map de Doctrine rend la relecture identique)
- Test: `api/tests/Unit/Catalog/Application/NameCorrection*Test.php`, `api/tests/Unit/Identity/Application/GetDisplayNamesHandlerTest.php`, `api/tests/Integration/Catalog/AcceptedNameSurvivesSyncTest.php`

**Interfaces:**
- Consumes: Task 1. Existants : `CardRepository`, `Card::validateName`, `TransactionalSession::transactional(fn, lockName)` (même verrou `catalog.set_content.<setId>` que `ValidateCardNameHandler`), `Clock`, `UserDeleted`, `PersonalDataContributor`.
- Produces:
  - `ProposeNameCorrection(string $userId, string $cardId, string $language, string $name)`. Le handler renvoie l'identifiant (`string`). Il lève `CardNotFound`, `SameName` (`same_name`), `CorrectionPending` (`correction_pending`), et les erreurs du domaine.
  - `AcceptNameCorrection(string $correctionId, string $adminId, ?string $name = null)` et `RejectNameCorrection(string $correctionId, string $adminId)`. Ils lèvent `CorrectionNotFound` (404 `not_found`) ou `CorrectionAlreadyDecided` (409 `correction_decided`).
  - `ListNameCorrections(?string $status, int $page)` renvoie `array{items: list<NameCorrectionView>, total: int, page: int, perPage: 20}`. Un statut inconnu → `InvalidArgumentException`, traduit en 422 `invalid_status` par la présentation.
  - `ListMyNameCorrections(string $userId)` renvoie `list<NameCorrectionView>`.
  - `NameCorrectionView`, champs publics : `id, cardId, setId, setCode, cardNumber, language, currentName (?string, le nom actuel de la carte dans cette langue), englishName, proposedName, status, proposedBy (?string), proposedByName (?string), proposedAt (ATOM), decidedAt (?ATOM), acceptedName (?string)`.
  - `GetDisplayNames(list<string> $userIds)` renvoie `array<string, string>`, identifiant ⇒ nom affiché ; les inconnus sont absents.

- [ ] **Step 1: Write the failing tests.**
  - **Proposer :**
    - le cas nominal enregistre une proposition `pending` et ne change pas la carte (le nom et `validatedNames()` sont inchangés) ;
    - même nom que l'actuel → `SameName` ;
    - deuxième proposition en attente, même auteur, même carte, même langue → `CorrectionPending` ;
    - une autre langue ou un autre auteur sont acceptés.
  - **Accepter :**
    - `validateName` est appliqué avec le nom proposé, ou avec le nom ajusté ;
    - une deuxième acceptation → `CorrectionAlreadyDecided` ;
    - une proposition inconnue → `CorrectionNotFound`.
  - **Refuser :** la carte est inchangée.
  - **Lister :**
    - filtre par statut et pagination à 20 ;
    - `proposedByName` vient de `GetDisplayNames` ;
    - l'auteur supprimé donne `null`.
  - **`OnUserDeletedRemoveCorrections` :** supprime les propositions de l'utilisateur et oublie ses décisions (Review Focus 3).
  - **`CatalogPersonalData` :** `key() === 'nameCorrections'`, avec les champs fixés dans « Décisions ».
  - **`AcceptedNameSurvivesSyncTest` (intégration, Review Focus 2) :** accepter `fr = 'Nom accepté'`, puis lancer une synchronisation du contenu de l'extension avec des fixtures qui donnent un autre `fr` → le nom reste `'Nom accepté'`.
- [ ] **Step 2:** Lancer ces tests → FAIL.
- [ ] **Step 3:** Implémenter.
  - L'acceptation tourne dans le verrou `catalog.set_content.<setId>`, enregistre la carte et la proposition, et renvoie `void`.
  - Enregistrer `CatalogPersonalData` avec le tag `app.personal_data`.
- [ ] **Step 4:** Suites Unit et Integration → PASS ; PHPStan, CS et Deptrac propres.
- [ ] **Step 5:** Commit `feat(catalog): proposer, accepter et refuser un nom de carte`.

### Task 3: Routes des corrections

**Files:**
- Create: `api/src/Catalog/Presentation/Http/NameCorrectionsController.php` (utilisateur), `api/src/Catalog/Presentation/Http/AdminNameCorrectionsController.php`, `api/src/Catalog/Presentation/Http/NameCorrectionResponse.php`
- Modify: `api/src/Catalog/Presentation/Http/AdminCatalogController.php` (correction directe), `api/src/Catalog/Presentation/Http/CatalogProblemMapper.php`, `api/config/packages/rate_limiter.yaml` (`name_correction`), `api/openapi.json` (via `make openapi`), types web générés
- Test: `api/tests/Functional/Catalog/NameCorrectionsTest.php`, `api/tests/Functional/Catalog/AdminNameCorrectionsTest.php`

**Interfaces:**
- Consumes: Task 2.
- Produces (routes, corps JSON) :
  - `POST /api/catalog/cards/{id}/name-corrections {language, name}` → 201 `{id}`. Erreurs : 404 `not_found` (carte), 409 `correction_pending`, 422 `invalid_name` / `invalid_language` / `same_name`, 429.
  - `GET /api/me/name-corrections` → 200 `NameCorrectionResponse[]`.
  - `GET /api/admin/catalog/name-corrections?status=pending&page=1` → 200 `{items: NameCorrectionResponse[], total, page, perPage}`. `status` vaut `pending` par défaut, ou `all` ; une autre valeur → 422 `invalid_status`.
  - `POST /api/admin/catalog/name-corrections/{id}/accept {name?}` → 204 ; `POST /api/admin/catalog/name-corrections/{id}/reject` → 204. Erreurs : 404, 409 `correction_decided`, 422.
  - `PUT /api/admin/catalog/cards/{id}/names/{language} {name}` → 204 ; 404, 422.
  - `NameCorrectionResponse` reprend tous les champs de `NameCorrectionView`.

- [ ] **Step 1: Write the failing tests (WebTestCase).**
  - Le parcours proposer → lister en admin → accepter → `GET /api/catalog/sets/{setId}` montre le nouveau nom.
  - Proposer pour une carte d'une extension non suivie → 201 (Review Focus 1).
  - Les 21 propositions dans l'heure → la 21e reçoit 429.
  - Routes admin : 401 en anonyme, 403 pour un utilisateur.
  - `invalid_status`, `correction_decided`, correction directe.
- [ ] **Step 2:** Lancer → FAIL.
- [ ] **Step 3:** Implémenter.
  - Le limiteur est injecté comme `$nameCorrectionLimiter` (même schéma que `followSetLimiter`).
  - Ensuite `make openapi` et la régénération des types web.
- [ ] **Step 4:** Suite Functional → PASS ; vérification OpenAPI de la CI en local (`make openapi` sans diff).
- [ ] **Step 5:** Commit `feat(catalog): routes des propositions de nom`.

### Task 4: Liste des extensions pour l'administration

**Files:**
- Create: `api/src/Catalog/Application/Query/ListAdminSets{,Handler}.php`, `api/src/Catalog/Application/Query/AdminSetView.php`. La méthode de lecture va dans le port existant qui sert `SearchSets`, ou dans un port de lecture dédié si `SearchSets` passe par un port de lecture.
- Modify: `api/src/Catalog/Presentation/Http/AdminCatalogController.php`, OpenAPI et types web
- Test: unitaires du handler, contrat Doctrine de la lecture, `api/tests/Functional/Catalog/AdminSetsTest.php`

**Interfaces:**
- Produces:
  - `ListAdminSets(string $game, ?string $q)` renvoie `list<AdminSetView>`.
  - `AdminSetView`, champs : `id, code, name, releaseDate (?Y-m-d), status, enabledByAdmin (bool), followers (int, nombre de lignes de catalog_set_demand), contentSyncedAt (?ATOM), syncError (?string)`.
  - `GET /api/admin/catalog/games/{game}/sets?q=` → 200 `AdminSetView[]` ; 404 `not_found` pour un jeu inconnu ; `q` de 1 caractère → 422 `invalid_query`.

- [ ] **Step 1: Write the failing tests.**
  - Sans `q` : seulement les extensions suivies ou activées, triées par date de sortie décroissante.
  - Avec `q='mam'` : trouve MAMO, insensible à la casse, 50 au plus.
  - `followers` compte les demandes.
  - Contrôle d'accès admin.
- [ ] **Step 2:** → FAIL. **Step 3:** Implémenter. **Step 4:** → PASS (Unit, Integration, Functional), outils propres.
- [ ] **Step 5:** Commit `feat(catalog): liste des extensions pour l'administration`.

### Task 5: Lien heuristique — égalité et lien orphelin

**Files:**
- Modify: `api/src/Pricing/Domain/Port/MarketProductRepository.php` (`bestExpansionFor` prend le nombre de versions), ses deux adaptateurs, `api/src/Pricing/Domain/Matching/NameAndOrderMatcher.php`, le handler qui enregistre le résultat de la correspondance (celui de `RefreshPrices`, ou le service qu'il appelle), `api/src/Pricing/Domain/Port/SetMarketLinkRepository.php` (`remove(string $setId): void` s'il n'existe pas)
- Test: `api/tests/Unit/Pricing/Domain/Matching/NameAndOrderMatcherTest.php`, le contrat de `MarketProductRepository`, le test du rafraîchissement

**Interfaces:**
- Produces: `bestExpansionFor(string $game, array $names, int $printingCount): ?array{expansionId: int, matchedNames: int}`. En cas d'égalité sur `matchedNames`, on prend le plus petit `abs(productCount - printingCount)`, puis le plus petit `expansionId`.

- [ ] **Step 1: Write the failing tests.**
  - Test nommé `test_tie_prefers_the_expansion_whose_size_matches_the_set` (cas LC06) :
    - une extension 2066 de 30 produits et une extension 2067 de 5 produits contiennent toutes deux les 5 noms ;
    - l'extension a 5 versions → 2067.
  - Égalité parfaite → le plus petit identifiant.
  - Le rafraîchissement supprime un lien `heuristic` quand aucune extension ne passe le seuil, et garde un lien `manual`.
- [ ] **Step 2:** → FAIL. **Step 3:** Implémenter (SQL : `count(*)` des produits par extension parmi les ex aequo).
- [ ] **Step 4:** → PASS ; outils propres. Rayer les deux points correspondants dans `2026-12-21-reprise-reste-a-faire.md` et `2026-12-20-plan-4-reste-a-faire.md` (ligne « Fait au plan 5 »).
- [ ] **Step 5:** Commit `fix(pricing): départage du lien heuristique et lien orphelin retiré`.

### Task 6: Lecture et actions d'administration des cotes

**Files:**
- Create: `api/src/Pricing/Application/Query/GetSetPricingAdmin{,Handler}.php`, `api/src/Pricing/Application/Query/{SetPricingAdmin,ExpansionCandidate,PrintingMappingView}.php`, `api/src/Pricing/Application/Query/ListExpansionProducts{,Handler}.php`, `api/src/Pricing/Application/Command/UnlinkSetExpansion{,Handler}.php`
- Modify: `MarketProductRepository` (`expansionCandidates`, `productsOfExpansion`, `namesOf`), `LinkSetToExpansionHandler` (met `RefreshPrices` en file), `AdminPricingController`, OpenAPI et types web
- Test: unitaires des handlers, contrat Doctrine, `api/tests/Functional/Pricing/AdminSetPricingTest.php`

**Interfaces:**
- Consumes: `CatalogContract` (`GetSetSummaries`, `GetSetPrintings` existants), `AsyncCommandBus`.
- Produces:
  - `GET /api/admin/pricing/sets/{setId}` → 200 `{link, candidates, printings}`, ou 404 `not_found` :
    - `link` : `{expansionId, origin: 'heuristic'|'manual'} | null` ;
    - `candidates` : liste de `{expansionId, matchedNames, productCount, sampleNames: string[3 max]}` ;
    - `printings` : liste de `{printingId, cardNumber, englishName, rarityCode, finish, mapping: {productId, productName (?string), variant, origin} | null}`, triée par numéro puis ordre de rareté.
  - `GET /api/admin/pricing/games/{game}/expansions/{expansionId}/products` → 200 `[{productId, name}]`, trié par identifiant ; 404 pour un jeu sans module de prix.
  - `DELETE /api/admin/pricing/sets/{setId}/expansion` → 204 :
    - il retire le lien seulement s'il est `manual`, sinon il ne fait rien ;
    - dans les deux cas, `RefreshPrices(game, [setId])` part dans la file.
  - `PUT /api/admin/pricing/sets/{setId}/expansion` (existant) met maintenant aussi `RefreshPrices(game, [setId])` dans la file.
  - Ports :
    - `expansionCandidates(string $game, array $names, int $limit): list<array{expansionId:int, matchedNames:int, productCount:int, sampleNames:list<string>}>` ;
    - `productsOfExpansion(string $game, int $expansionId): list<array{productId:int, name:string}>` ;
    - `namesOf(string $game, list<int> $productIds): array<int,string>`.

- [ ] **Step 1: Write the failing tests.**
  - Lecture avec un lien manuel, des candidates triées par `matchedNames` décroissant puis par la règle de la Task 5, et des correspondances avec le nom du produit.
  - Extension sans produit chargé → `link: null, candidates: [], printings` avec `mapping: null` (Review Focus 4).
  - Pose ou retrait du lien → un message `RefreshPrices` avec `setIds === [setId]` est bien dans le transport `async`. C'est la mise en file réelle, point reporté du plan 4 : vérifier avec le transport de test, pas avec un double.
  - Contrôle d'accès admin.
- [ ] **Step 2:** → FAIL. **Step 3:** Implémenter. **Step 4:** → PASS ; outils propres ; `make openapi`.
- [ ] **Step 5:** Commit `feat(pricing): administration des liens et correspondances d'une extension`.

### Task 7: Interface — zone d'administration et corrections

**Files:**
- Create: `web/src/features/admin/AdminLayout.tsx` (onglets Comptes / Catalogue / Corrections), `web/src/features/admin/AdminCorrectionsPage.tsx`, `web/src/features/admin/useAdminCorrections.ts`, tests `*.test.tsx`
- Modify: `web/src/app/router.tsx`, `web/src/app/AppShell.tsx` (le lien « Administration » mène à `/admin`), `web/src/i18n/fr.json`
- Test: `web/src/features/admin/AdminCorrectionsPage.test.tsx`

**Interfaces:**
- Routes, sous `RequireAdmin` + `AdminLayout` :
  - `/admin` redirige vers `/admin/corrections` ;
  - `/admin/comptes` (page existante) ;
  - `/admin/catalogue` et `/admin/catalogue/:setId` (Task 8) ;
  - `/admin/corrections`.
- La page Corrections affiche :
  - un filtre « En attente » / « Toutes » ;
  - une ligne par proposition : code et numéro, nom anglais, nom actuel → nom proposé, langue, auteur, date ;
  - un champ prérempli avec le nom proposé, modifiable ;
  - les boutons « Accepter » (envoie `name` seulement s'il a été modifié) et « Refuser » ;
  - la pagination à 20.
  - Après une action, la liste se recharge. Un 409 affiche « Déjà traitée » et recharge.

- [ ] **Step 1: Write the failing tests** (Vitest + Testing Library, réponses API simulées comme dans `AdminUsersPage.test.tsx`) :
  - la liste s'affiche ;
  - accepter sans modification envoie `{}` ; accepter avec modification envoie `{name}` ;
  - refuser ;
  - un 409 affiche le message ;
  - les onglets mènent aux bonnes routes.
- [ ] **Step 2:** `cd web && npx vitest run src/features/admin` → FAIL. **Step 3:** Implémenter. **Step 4:** → PASS ; `npm run lint` et `npx tsc --noEmit` propres.
- [ ] **Step 5:** Commit `feat(web): zone d'administration et traitement des corrections`.

### Task 8: Interface — catalogue et cotes d'une extension

**Files:**
- Create: `web/src/features/admin/AdminCatalogPage.tsx`, `web/src/features/admin/AdminSetPricingPage.tsx`, leurs hooks et tests
- Modify: `web/src/i18n/fr.json`

**Interfaces:**
- **Catalogue (`/admin/catalogue`) :**
  - un champ de recherche, avec un délai de 300 ms et au moins 2 caractères, et une liste `AdminSetView` (code, nom, sortie, badge d'état, suiveurs, dernière synchro, erreur) ;
  - les boutons « Resynchroniser » (202 → « Mise en file ») et « Activer » / « Désactiver » ;
  - un lien « Cotes » vers `/admin/catalogue/:setId` ;
  - en haut, « Resynchroniser la liste des extensions » (jeu `yugioh`) et « Rafraîchir les cotes du jeu ».
- **Cotes d'une extension (`/admin/catalogue/:setId`) :**
  - **Le lien actuel :** son origine, et « Revenir à l'automatique » s'il est manuel.
  - **Les candidates :** identifiant, noms en commun, produits, exemples, et un bouton « Lier ». S'y ajoute un champ « Identifiant d'extension » pour un lien libre.
  - **Le tableau des versions :** numéro, nom, rareté, finition, produit lié et origine, avec un menu des produits de l'extension liée (`ListExpansionProducts`) et « Fixer » / « Retirer ».
  - Après chaque action, la page se recharge. Le texte « Les cotes seront mises à jour par la prochaine tâche » s'affiche après un changement de lien.
  - Sans lien ni candidate : « Aucune extension Cardmarket trouvée ».

- [ ] **Step 1: Write the failing tests.**
  - La recherche n'appelle l'API qu'à partir de 2 caractères.
  - « Activer » envoie `{enabled: true}`.
  - « Lier » envoie `PUT …/expansion {expansionId}`.
  - « Fixer » envoie `PUT …/mapping {productId, variant: 'normal'}`.
  - « Retirer » envoie `DELETE`.
  - L'état vide s'affiche.
- [ ] **Step 2:** → FAIL. **Step 3:** Implémenter. Mobile : pas de défilement horizontal de la page ; le tableau défile dans son conteneur. **Step 4:** → PASS ; lint et tsc propres.
- [ ] **Step 5:** Commit `feat(web): administration du catalogue et des cotes`.

### Task 9: Interface — proposer un nom depuis le zoom

**Files:**
- Modify: `web/src/features/binder/CardZoom.tsx`, `web/src/features/account/AccountPage.tsx` (section « Mes propositions »), `web/src/i18n/fr.json`
- Create: `web/src/features/binder/NameCorrectionForm.tsx`, `web/src/features/binder/useNameCorrections.ts`, tests

**Interfaces:**
- **Dans le zoom,** un lien « Proposer une correction du nom » ouvre un petit formulaire :
  - la langue est par défaut la langue des cartes de l'utilisateur ; le choix va de `fr` à `pt`, avec des libellés français ;
  - le nom est prérempli avec le nom actuel dans cette langue, ou vide.
  - « Envoyer » appelle `POST /api/catalog/cards/{id}/name-corrections`.
  - Les messages : 201 → « Merci, ta proposition sera relue » ; 409 → « Tu as déjà une proposition en attente pour cette langue » ; 422 `same_name` → « C'est déjà le nom affiché » ; 429 → le message de débit existant.
  - Si l'utilisateur a une proposition en attente pour cette carte (`GET /api/me/name-corrections`, mis en cache par TanStack Query), le zoom affiche « Proposition en attente : <nom> ».
- **Dans « Mon compte »,** la liste des propositions : carte, langue, nom proposé, statut (En attente / Acceptée / Refusée).

- [ ] **Step 1: Write the failing tests.** Envoi nominal, chacun des messages d'erreur, affichage de la proposition en attente, liste dans « Mon compte ».
- [ ] **Step 2:** → FAIL. **Step 3:** Implémenter. **Step 4:** → PASS (toute la suite web), lint et tsc propres.
- [ ] **Step 5:** Commit `feat(web): proposer un nom de carte depuis le zoom`.

### Task 10: Parcours de bout en bout et documentation

**Files:**
- Create: `web/e2e/admin.spec.ts`
- Modify: `web/e2e/global-setup.ts` ou les helpers (créer un compte admin par `app:user:grant-admin`, comme les autres commandes lancées par `execFileSync`), `docs/glossaire.md`, `README.md` (section Administration : comment devenir admin, ce que font les écrans), `docs/superpowers/plans/2026-12-19-plan-1-reste-a-faire.md` (rayer « écran d'administration sans test de bout en bout »)

- [ ] **Step 1: Write the failing test.** Parcours Playwright :
  1. un utilisateur suit l'extension de démonstration et propose `fr = 'Nom e2e'` pour une carte depuis le zoom ;
  2. un administrateur ouvre `/admin/corrections`, voit la proposition et l'accepte ;
  3. l'utilisateur rouvre le classeur et voit « Nom e2e ».
  
  Un deuxième test : l'admin ouvre `/admin/catalogue`, cherche l'extension de démonstration, ouvre « Cotes » et voit le tableau des versions.
- [ ] **Step 2:** Lancer le parcours **sur la pile e2e de la CI ou une pile isolée, jamais sur la pile de dev** → FAIL.
- [ ] **Step 3:** Compléter les helpers si besoin ; mettre à jour le glossaire et le README.
- [ ] **Step 4:** Parcours → PASS ; toutes les suites PHP (par parties : Unit, Integration, Functional), web, PHPStan, CS, Deptrac et lint propres.
- [ ] **Step 5:** Commit `test(e2e): parcours d'administration et documentation`.
