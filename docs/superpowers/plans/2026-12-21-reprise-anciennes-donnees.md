# Reprise des données de l'ancien site : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** une commande console unique et idempotente lit l'ancienne base PostgreSQL (`site/`) sans jamais la modifier. Elle reprend dans Classeur :
- les extensions ;
- les noms français saisis à la main ;
- la collection de l'auteur ;
- l'historique des cotes ;
- les extensions Cardmarket fixées à la main.

**Architecture:**
- **Nouveau contexte `LegacyImport` :** il lit l'ancienne base derrière un port `LegacySource` (adaptateur DBAL en lecture seule). Il orchestre la reprise uniquement par les contrats des autres contextes.
- **Ce que chaque contexte ajoute :**
  - `Catalog` : des noms validés qu'une synchronisation ne remplace pas, une synchronisation immédiate et une recherche par code ;
  - `Collection` : un lot `import` idempotent ;
  - `Pricing` : un import d'historique qui n'écrase rien ;
  - `Identity` : la recherche d'un utilisateur par e-mail.

**Tech Stack:** celle des plans 1 à 4. Aucune dépendance nouvelle.

**Spec:** `docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md`. Sections concernées :
- §8 Reprise des données de l'auteur ;
- §5.3 « une resynchronisation […] ne remplace pas un nom corrigé et validé » ;
- §6 Dépôt public.

**Sorti du plan 6** à la demande de l'auteur (2026-12-21), pour qu'il teste le nouveau site avec sa vraie collection avant la mise en production.

## Global Constraints

Toutes les contraintes globales des plans 1 à 4 s'appliquent :
- hexagonal vérifié par Deptrac, avec `--config-file=` juste après `analyse` ;
- TDD : le test qui échoue est vu avant le code ;
- mapping XML, UUID v7, horloge `Clock` ;
- aucun appel réseau dans les tests ;
- commits terminés par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

S'y ajoutent :
- **L'ancienne base n'est jamais modifiée.** L'adaptateur n'exécute que des `SELECT`, dans une transaction `READ ONLY`. Un test vérifie qu'une écriture y échoue.
- **Dépôt public :**
  - aucune donnée de l'auteur dans le dépôt : ni fixture tirée de sa base, ni e-mail, ni mot de passe ;
  - l'adresse de l'ancienne base vient de la variable `LEGACY_DATABASE_URL`, définie seulement dans `api/.env.local` (ignoré par git) ;
  - `.env` la déclare vide.
- **Idempotence :** relancer la commande ne double rien.
  - Une possession déjà reprise (même utilisateur, version et langue, avec un mouvement d'import) est sautée.
  - Une cote déjà présente pour (version, date) n'est pas remplacée.
  - Un nom déjà validé à l'identique est sauté.
- **On n'écrase jamais une quantité :** l'import ajoute des deltas positifs, dans un lot `import`, sous le verrou `collection.holdings.<userId>`.
- **Frontières (Deptrac contextes) :**
  - nouvelles couches `LegacyImportContract` (`src/LegacyImport/(Application|Domain/Event|Domain/Exception)/.*`) et `LegacyImportInternals` ;
  - `LegacyImport` → Shared, IdentityContract, CatalogContract, CollectionContract, PricingContract ;
  - aucun autre contexte ne dépend de `LegacyImport`.

## Décisions (valeurs fixées)

### Ancienne base (schéma dans `site/base.py`)
- **Tables lues :**
  - `extensions(code, nom, langue, id_cardmarket, etat)` ;
  - `cartes(extension, numero, nom_en, nom_fr, raretes)` ;
  - `possessions(utilisateur_id, extension, numero, rarete, quantite)` ;
  - `cotes(date, extension, numero, rarete, avg, low, trend, avg1, avg7, avg30)`, montants en euros `double precision` ;
  - `utilisateurs(id, identifiant)`.
- **Contenu actuel**, pour information et sans figer de tests dessus : 4 extensions (L5DD, LC06, LCKC, MAMO), 296 lignes de possession, 703 exemplaires, 884 cotes, 229 noms français et 1 utilisateur. Les codes de rareté sont ceux de Classeur (`C`, `R`, `SR`, `UR`, `EA`, `UTR`, `SCR`…).
- **Possessions reprises :** celles de l'utilisateur `--legacy-user=<identifiant>`. Si l'option est absente, il faut que la base n'ait qu'un seul utilisateur ; sinon, erreur listant les identifiants.
- **Accès :** `LEGACY_DATABASE_URL=postgresql://classeur:<mot de passe>@host.docker.internal:5442/classeur?serverVersion=17&charset=utf8`.
  - Connexion DBAL dédiée `legacy`, déclarée seulement si la variable est non vide.
  - Le service `php` de `compose.yaml` gagne `extra_hosts: ["host.docker.internal:host-gateway"]` si ce n'est pas déjà le cas.

### Commande `app:legacy:import --user=<email> [--legacy-user=<identifiant>] [--dry-run]`
1. **Utilisateur Classeur :** `Identity` → `FindUserByEmail(email)` → `?UserView`. Inconnu : code de sortie 1 et « Inscris-toi d'abord sur le site avec cette adresse. » Le compte doit avoir été créé par inscription normale (spec §8).
2. **Extensions :** pour chaque code de l'ancienne base :
   - `Catalog` → `FindSetByCode('yugioh', code)` ;
   - absente du catalogue : `SyncSetList('yugioh')` une fois, puis nouvelle recherche, puis « non rapprochée » ;
   - pas `ready` : `SyncSetNow(setId)` charge son contenu immédiatement, dans le processus ;
   - l'extension est ensuite suivie par l'utilisateur (`Collection` → `FollowSet`, idempotente).
3. **Rapprochement :** la version de Classeur se trouve par (code d'extension, numéro, code de rareté), dans `GetSetPrintings(setId)`. Le numéro est comparé en majuscules, sans espaces. Une ligne sans version est « non rapprochée » et figure au rapport ; elle n'arrête pas la reprise.
4. **Noms français :**
   - pour chaque carte rapprochée dont `nom_fr` n'est pas vide, `Catalog` → `ValidateCardName(cardId, 'fr', nom_fr)` ;
   - un nom identique au nom français actuel est compté « déjà bon », sans écriture ;
   - un nom différent est enregistré comme validé, et une synchronisation ne le remplace plus.
5. **Collection :** `Collection` → `ImportHoldings(userId, lines)`, avec des lignes `{printingId, language: 'fr', quantity}` et seulement les quantités > 0. Le résultat donne `{imported, skippedAlreadyImported}`.
6. **Cotes :**
   - `Pricing` → `ImportPriceHistory(rows)`, chaque ligne étant `{printingId, setId, game, date, avg, low, trend, avg1, avg7, avg30}`, montants en euros convertis par `Price::fromEuros` ;
   - insertion seulement si (version, date) est absent ;
   - résultat `{inserted, skippedExisting}`.
7. **Extensions Cardmarket :** abandonnée à la revue finale : `extensions.id_cardmarket` était calculé automatiquement par l'ancien site (`site/cotes.py`), pas saisi à la main, donc il ne doit pas être repris comme lien `manual` ; Classeur calcule ses propres liens.
8. **Cotes du jour :** `RefreshPrices('yugioh', setIds)` est envoyé en asynchrone, pour que les cotes du jour arrivent avec les correspondances.
9. **Rapport** (tableau console), une ligne par extension :
   - code ;
   - exemplaires dans l'ancienne base / exemplaires repris (cumul des lots d'import de l'utilisateur pour cette extension) ;
   - lignes non rapprochées ;
   - noms validés, et noms déjà bons ;
   - cotes insérées.
   - Puis la liste des lignes non rapprochées (`code numéro rareté ×quantité`) et un total.
   - Code de sortie 0 si tous les exemplaires sont repris, 2 s'il reste des lignes non rapprochées.
- **`--dry-run` :** tout est lu et rapproché, sans aucune écriture dans Classeur, sans `SyncSetNow` ni `SyncSetList`. Une extension pas prête est alors comptée « à charger ».

### Modifications des contextes
- **Catalog**
  - `Card` gagne des noms validés par langue, `validateName(string $language, string $name): bool`, qui renvoie faux si rien ne change. `rename()` (synchronisation) garde les langues validées.
  - Persistance : colonne `validated_names JSON NOT NULL DEFAULT '{}'` sur la table des cartes (`mapping/Card.orm.xml`), plus une migration.
  - Requêtes et commandes de contrat :
    - `FindSetByCode(game, code)` → `?SetSummary` (DTO existant `Catalog\Application\Query\SetSummary`) ;
    - `ValidateCardName(cardId, language, name)` → `bool` ;
    - `SyncSetNow(setId)` : réutilise la logique de `ForceSetSync` (passage en file d'attente forcé) puis exécute `SyncSetContent` dans le processus, sur le bus de commandes synchrone (jamais via `async`).
- **Collection**
  - `BatchKind::Import = 'import'` ; un lot `import` ne s'annule pas (409 `batch_not_undoable`, comme `undo`).
  - Commande `ImportHoldings(userId, list<array{printingId, language, quantity}>)` → `ImportResult{imported, skippedAlreadyImported}`.
  - Une ligne est sautée si l'utilisateur a déjà un mouvement d'un lot `import` pour (printingId, language).
  - Un seul lot par appel, aucun lot si rien n'est importé, `setId` du lot `null`.
  - L'export RGPD liste ces mouvements avec `kind: import`.
- **Pricing**
  - `PriceRepository::insertMissing(list<DailyPrice>): int` (`ON CONFLICT DO NOTHING`).
  - Commande `ImportPriceHistory` → `{inserted, skippedExisting}`.
- **Identity**
  - Requête `FindUserByEmail(string $email)` → `?UserView`, insensible à la casse.

## Review Focus

| Situation | Comportement attendu | Test |
|---|---|---|
| Commande relancée après une première reprise complète | Aucun exemplaire ni cote en double ; le rapport montre tout « déjà repris » | Task 2, Task 4 |
| Ligne de possession sans version correspondante (rareté retirée, numéro différent) | Listée « non rapprochée », la reprise continue, code de sortie 2 | Task 4 |
| Synchronisation quotidienne après la reprise | Les noms français validés restent ; les autres noms suivent la source | Task 1 |
| Une écriture vers l'ancienne base | Refusée (transaction en lecture seule) | Task 4 |
| L'utilisateur Classeur n'existe pas encore | Code 1, message clair, aucune écriture | Task 4 |

---

### Task 1: Catalog — noms validés, synchronisation immédiate, recherche par code

**Files:** `api/src/Catalog/Domain/Card.php`, son mapping et la migration, `api/src/Catalog/Application/Command/{ValidateCardName,ValidateCardNameHandler,SyncSetNow,SyncSetNowHandler}.php`, `api/src/Catalog/Application/Query/{FindSetByCode,FindSetByCodeHandler}.php`, les doublures en mémoire, les tests unitaires, d'intégration et de contrat existants à compléter.

- [ ] **Tests qui échouent :**
  - `validateName('fr', 'Magicien Sombre')` renvoie vrai, puis faux la seconde fois ;
  - `rename()` avec un nom `fr` source différent garde le nom validé et met à jour `en` ;
  - le contrat du dépôt de cartes fait l'aller-retour de `validated_names` ;
  - `SyncSetContentHandlerTest` : un nom validé survit à une resynchronisation ;
  - `SyncSetNowHandlerTest` : une extension `listed` est prête à la fin de l'appel, avec la source factice ;
  - `FindSetByCodeHandlerTest` : trouvée, absente (null), insensible à la casse.
- [ ] **Implémenter, puis lancer la suite Catalog, PHPStan et Deptrac**
- [ ] **Commit** — `feat(catalog): noms validés, synchronisation immédiate et recherche par code`

### Task 2: Collection, Pricing et Identity — imports idempotents

**Files:**
- `api/src/Collection/Domain/BatchKind.php`, `api/src/Collection/Application/Command/{ImportHoldings,ImportHoldingsHandler,ImportResult}.php`, la méthode de dépôt « mouvements d'import existants », avec ses implémentations et son contrat ;
- `api/src/Pricing/Domain/Port/PriceRepository.php` (`insertMissing`) et ses implémentations et contrat, `api/src/Pricing/Application/Command/{ImportPriceHistory,ImportPriceHistoryHandler}.php` ;
- `api/src/Identity/Application/Query/{FindUserByEmail,FindUserByEmailHandler}.php`.

- [ ] **Tests qui échouent :**
  - `ImportHoldings` : 2 lignes donnent 1 lot `import` et des quantités ajoutées à l'existant (5 + 3 = 8) ;
  - relancé, il donne `skippedAlreadyImported = 2`, aucun lot nouveau, quantités inchangées ;
  - une liste vide ne crée aucun lot ;
  - l'annulation d'un lot `import` renvoie 409 `batch_not_undoable` ;
  - l'export RGPD contient `kind: import` ;
  - `insertMissing` ne remplace pas une cote existante et renvoie le nombre de lignes insérées ;
  - `ImportPriceHistory` convertit les euros en centimes ;
  - `FindUserByEmail` trouve l'utilisateur quelle que soit la casse, et renvoie null s'il est inconnu.
- [ ] **Implémenter, puis lancer les suites concernées, PHPStan et Deptrac**
- [ ] **Commit(s)** — `feat(collection): lot d'import idempotent`, `feat(pricing): import d'historique sans écrasement`, `feat(identity): recherche d'un utilisateur par e-mail`

### Task 3: Contexte LegacyImport — source en lecture seule

**Files:** `api/src/LegacyImport/Application/Port/LegacySource.php` (avec les DTO `LegacySet`, `LegacyCard`, `LegacyHolding`, `LegacyPrice`), `api/src/LegacyImport/Infrastructure/Dbal/DbalLegacySource.php`, la connexion `legacy` dans `doctrine.yaml` (conditionnelle), `.env` (`LEGACY_DATABASE_URL=`), `compose.yaml` (`extra_hosts`), `api/deptrac.contexts.yaml`, `docs/glossaire.md` (Reprise → `LegacyImport`), `api/tests/LegacyImport/InMemory/InMemoryLegacySource.php`, `api/tests/Integration/LegacyImport/DbalLegacySourceTest.php`.

- [ ] **Tests qui échouent** (intégration : le test crée le schéma de l'ancien site dans un schéma PostgreSQL temporaire `legacy_test` de la base de test, avec des données synthétiques, et la source y est branchée) :
  - les sets, les cartes (avec `raretes` en tableau), les possessions de l'utilisateur choisi (quantités > 0) et les cotes sont lus ;
  - `utilisateurs()` liste les identifiants ;
  - un `INSERT` tenté par la connexion de la source échoue (lecture seule).
- [ ] **Implémenter, puis lancer le test, PHPStan et les deux Deptrac**
- [ ] **Commit** — `feat(legacy-import): lecture de l'ancienne base en lecture seule`

### Task 4: Commande de reprise et rapport

**Files:** `api/src/LegacyImport/Application/{ImportLegacyData.php,ImportReport.php,SetReport.php}`, `api/src/LegacyImport/Presentation/Console/ImportLegacyCommand.php`, `README.md` (section « Reprendre les données de l'ancien site »), `api/tests/Unit/LegacyImport/ImportLegacyDataTest.php` (source en mémoire, bus de requêtes et de commandes réels avec les doublures en mémoire ou des espions), `api/tests/Functional/LegacyImport/ImportLegacyCommandTest.php` (`CommandTester`, source en mémoire injectée).

- [ ] **Tests qui échouent :**
  - **une reprise complète** sur 2 extensions synthétiques (une `ready`, une `listed`) :
    - l'extension `listed` est chargée par `SyncSetNow` ;
    - les deux extensions sont suivies ;
    - les quantités sont reprises en `fr` ;
    - les noms validés sont enregistrés, et un nom identique est compté « déjà bon » ;
    - les cotes sont insérées ;
    - `RefreshPrices` est envoyé ;
    - le rapport donne exemplaires anciens = exemplaires repris, et le code de sortie est 0 ;
  - **relance :** rien de neuf, et le rapport est identique côté exemplaires ;
  - **ligne non rapprochée** (rareté absente) : elle est listée, les autres lignes sont reprises, et le code de sortie est 2 ;
  - **utilisateur inconnu :** code 1, avec le message exact, et aucune commande envoyée ;
  - **deux utilisateurs dans l'ancienne base sans `--legacy-user` :** erreur listant les identifiants ;
  - **`--dry-run` :** aucune commande d'écriture envoyée, et le rapport est produit.
- [ ] **Implémenter, puis lancer la suite complète en trois parties (Unit, Integration, Functional), PHPStan, CS et les deux Deptrac**
- [ ] **Commit** — `feat(legacy-import): commande de reprise des données de l'ancien site`

### Task 5: Reprise réelle (contrôleur, avec l'auteur)

Pas de code. Étapes :
1. L'auteur crée son compte par inscription sur http://localhost:5173 et le confirme.
2. Écrire `api/.env.local` avec `LEGACY_DATABASE_URL`, à partir de `site/.env`, sans l'afficher.
3. Lancer `app:legacy:import --user=<email> --dry-run`, puis la vraie reprise.
4. Vérifier dans le rapport que les exemplaires par extension sont égaux à ceux de l'ancienne base (L5DD 153, LC06 5, LCKC 30, MAMO 515 ; total 703).
5. Une fois les cotes du jour arrivées, comparer la valeur par extension avec l'ancien calcul (`Σ quantité × coalesce(trend, avg30, avg)` à la dernière date de l'ancienne base). Les écarts éventuels s'expliquent : correspondances différentes, ou cotes d'un autre jour.
