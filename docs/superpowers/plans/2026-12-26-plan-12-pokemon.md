# Plan 12 — Pokémon : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ajouter Pokémon comme troisième jeu, lu sur TCGdex, avec :
- des versions distinctes (base, holo, reverse, Poké Ball, Master Ball, Cosmos) ;
- des cotes Cardmarket exactes ;
- une saisie rapide propre au jeu ;
- un affichage adapté.

**Architecture:**
- **Tâche 1 : généralisations neutres du cœur.** Nouvelles finitions ; identifiant Cardmarket porté par la version ; règle de champ de cote « produit partagé = champs brillants » ; lecture des champs `-holo` du guide Cardmarket.
- **Tâches 2 et 3 : module de jeu.** `src/Catalog/Infrastructure/Game/Pokemon/` (règles, analyseur, source TCGdex, source de démonstration), sur le modèle de Magic (ADR 0003, tag `app.game_module`).
- **Tâche 4 : cotes.** Le contexte Pricing reçoit `PokemonPricing` (jeu Cardmarket 6, `ExactMatcher`).
- **Tâche 5 : interface.** Format des images, couleurs de raretés, aide de saisie, e2e.

**Tech Stack:** Symfony 8.2 / PHP 8.5, Doctrine (XML), Messenger, PHPUnit, Deptrac ; React/TS, Vitest, Playwright (CI seulement).

**Spec:** `docs/superpowers/specs/2026-12-26-pokemon-design.md`. Modèle : `docs/superpowers/plans/2026-12-21-plan-6-magic.md`. ADR : `docs/adr/0003-modules-de-jeu-et-perimetre-de-synchronisation.md`.

## Global Constraints

### Spec
- **Code du jeu :** `pokemon`. Nom affiché : « Pokémon ».
- **Ordre des onglets de jeu** (priorité du tag) : Yu-Gi-Oh! 20, Magic 10, Pokémon 5.
- **Source :** TCGdex `https://api.tcgdex.net/v2/{fr|en}/…`, User-Agent `Classeur/1.0 (+https://github.com/MasterKafey/classeur-tcg)`, `Accept: application/json`, le `ThrottledHttpClient` existant (100 ms par hôte). Jamais l'e-mail de l'auteur.
- **Extensions :** toutes celles de `GET /v2/fr/sets`, **sauf celles de la série `tcgp`** (Pokémon TCG Pocket).
- **Code d'extension :** `abbreviation.localized`, sinon `abbreviation.official`, sinon l'identifiant TCGdex en majuscules. En cas de collision dans le jeu, l'identifiant TCGdex en majuscules.
- **Référence d'extension :** l'identifiant TCGdex, stable (`hasStableSetRefs()` vrai). Pour les seules sources à références stables, la liste des extensions retrouve une extension connue par sa référence d'abord (elle garde son code), puis par son code ; une extension trouvée par code avec une autre référence est ignorée avec un avertissement. Yu-Gi-Oh! (référence = nom de l'extension) garde la recherche par code seul.
- **Nom d'extension :** le nom français, avec repli sur l'anglais. **Référence source :** l'identifiant TCGdex (`sv10`). **Nombre déclaré :** `cardCount.total`.
- **Carte :**
  - numéro = `localId` tel quel ;
  - noms `fr` et `en` (le nom anglais remplace le français s'il manque) ;
  - attributs : `category`, `hp`, `types`, `stage`, `illustrator`, `regulationMark` ;
  - image française `{image}/high.jpg` (servie en `image/jpeg` : le téléchargeur n'accepte que le JPEG et les images sont stockées en `.jpg`), avec repli sur l'image anglaise ;
  - `printingImages()` renvoie null.
- **Nouvelles valeurs de `Finish` :** `holo`, `reverse`, `pokeball`, `masterball`, `cosmos`. La colonne est `VARCHAR(16)`, ces valeurs y tiennent.
- **Correspondance version TCGdex → finition :**

  | Version TCGdex | Finition |
  |---|---|
  | `Normal` | `normal` |
  | `Holo` sans `foil`, carte sans `Normal` | `normal` |
  | `Holo` sans `foil`, carte avec `Normal` | `holo` |
  | `Reverse` sans `foil` | `reverse` |
  | `Reverse` + `foil` « Pokéball » | `pokeball` |
  | `Reverse` + `foil` « Masterball » | `masterball` |
  | `Holo` + `foil` « Cosmos » | `cosmos` |

  - `Normal` ou `Holo` avec un `foil` inconnu (le `Holo` + « Or » des Hyper rares) devient la version `normal`, avec son identifiant Cardmarket, quand la carte n'a ni `Normal` ni `Holo` sans motif (la première seulement).
  - Toute autre combinaison est ignorée avec un avertissement dans les journaux de synchronisation.
  - Une carte dont toutes les versions sont ignorées (ou sans aucun drapeau) garde une version `normal`, avec sa vraie rareté et sans identifiant Cardmarket.
  - Un doublon (même finition) garde la première entrée.
  - Sans `variants_detailed`, les drapeaux `variants.normal|holo|reverse` passent par la même table, sans identifiant Cardmarket.
  - Sans rareté, on prend `C`.
- **Raretés** (code, libellé, libellé court, ordre, prestige) :

  | Code | Libellé | Court | Ordre | Prestige |
  |---|---|---|---|---|
  | C | Commune | C | 10 | non |
  | U | Peu commune | U | 20 | non |
  | R | Rare | R | 30 | non |
  | RH | Holo rare | RH | 35 | non |
  | ACE | ACE SPEC | ACE | 40 | non |
  | RR | Double rare | RR | 50 | non |
  | UR | Ultra rare | UR | 60 | non |
  | IR | Illustration rare | IR | 70 | oui |
  | SSR | Shiny rare | SSR | 75 | non |
  | SIR | Illustration spéciale rare | SIR | 80 | oui |
  | SR | Shiny ultra rare | SR | 85 | oui |
  | HR | Hyper rare | HR | 90 | oui |
  | BWR | Black White Rare | BWR | 95 | oui |

  - Libellés sources reconnus, sans tenir compte de la casse, en français **et** en anglais. Par exemple :
    - « Commune » et « Common » ;
    - « Peu Commune » et « Uncommon » ;
    - « Double rare » et « Double Rare » ;
    - « Illustration spéciale rare » et « Special Illustration Rare » ;
    - « Hyper rare » et « Hyper Rare » ;
    - « ACE SPEC Rare » ;
    - « Holo Rare » et « Rare Holo ».
  - Un libellé inconnu crée la rareté à la volée, avec l'ordre 900, par le mécanisme existant.
- **Saisie rapide :** `numéro [finition] [*quantité]`.
  - Finitions : `r`/`reverse`, `h`/`holo`, `pb`/`pokeball`, `mb`/`masterball`, `c`/`cosmos`. Sans finition, c'est la base (`normal`).
  - Numéro : zéros de tête facultatifs, casse ignorée.
  - Séparateurs : ceux de Magic.
  - Finition absente de la carte : erreur existante `finish_not_in_card`.
- **Cotes :**
  - Cardmarket jeu **6** (`products_singles_6.json`, `price_guide_6.json`).
  - Le lecteur du guide prend les champs `-foil` et, s'ils manquent, les `-holo`.
  - Règle (neutre, dans `ExactMatcher`) : une version lit les champs **normaux** si sa finition est `normal`, ou si son produit diffère de celui de la version `normal` de la même carte. Sinon, elle lit les champs **brillants** (foil). Une carte sans version `normal` lit les champs brillants pour toutes ses versions, ce qui garde le comportement Magic des cartes vendues seulement en foil.
  - Une correspondance `manuelle` n'est jamais écrasée.
- **Liens marché :** comme `MagicRules::marketLinks`.
  - Cardmarket : `https://www.cardmarket.com/fr/Pokemon/Products/Search?searchString=<nom anglais>`.
  - eBay : ventes conclues, avec « nom anglais + CODE + numéro ».
- **Interface :**
  - ratio des images Pokémon : `600 / 825` ;
  - libellés de finitions : « Holo », « Reverse », « Reverse Poké Ball », « Reverse Master Ball », « Holo Cosmos » ;
  - abréviations : `H`, `R`, `PB`, `MB`, `C`.

### Règles du projet
- Ajouter un jeu ne modifie ni le `Domain` ni l'`Application` du catalogue pour le jeu lui-même. On n'écrit aucun `if ($game === 'pokemon')` hors du module. Les généralisations de la tâche 1 sont neutres vis-à-vis du jeu.
- Aucun test n'appelle une vraie API. Les réponses TCGdex sont enregistrées dans `api/tests/Fixtures/tcgdex/`, en version réduite à quelques cartes.
- Code en anglais, textes d'interface en français dans `web/src/i18n/fr.json`.
- Trailer de commit : exactement `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Pas d'images de cartes ni de données de collection dans le dépôt. La démo réutilise le placeholder existant (`api/fixtures/catalog/magic/placeholder.jpg`, à copier).
- Playwright jamais en local ; suites PHP par parties (Unit, Integration, Functional).
- Ne jamais changer de branche dans le checkout principal (branche `pokemon`).
- Régénérer l'OpenAPI à la main : `docker compose exec -T -e APP_ENV=test php bin/console nelmio:apidoc:dump --format=json > web/src/api/openapi.json`, puis `cd web && npm run api:types`.

## Review Focus

1. **Magic inchangé :**
   - une carte Magic non-foil + foil (même produit) garde normal → champs normaux et foil → champs foil ;
   - une carte vendue seulement en foil garde les champs foil ;
   - une carte gravée garde les champs foil.

   Test à la tâche 1.
2. **Carte holo seule** (par exemple `sv10-231`, une seule version `Holo`) : une seule version `normal`, cotée sur les champs normaux de son produit, jamais vide. Tests aux tâches 3 et 4.
3. **Extension sans abréviation française** (`sv08.5` n'a que `official`) et **collision de code** : le code retombe sur l'abréviation officielle, puis sur l'identifiant TCGdex, et la synchronisation ne casse pas sur l'index unique `(game, code)`. Test à la tâche 3.
4. **Numéros non numériques** (`TG05`, `SWSH001`, `GG01`) et zéros de tête : `tg05` et `3` retrouvent `TG05` et `003`. Le nom de fichier d'image reste valide et unique. Test à la tâche 2.
5. **Réponse TCGdex incomplète** (carte en 404 en français, `variants_detailed` absent, `rarity` absente, motif inconnu) : la carte est quand même importée avec repli, et la synchronisation ne passe pas en « Échec ». Test à la tâche 3.

---

### Task 1: Généralisations neutres du cœur (finitions, identifiant par version, règle de champ de cote, champs `-holo`)

**Files:**
- Modify:
  - `api/src/Catalog/Domain/Finish.php` : cas `Holo='holo'`, `Reverse='reverse'`, `Pokeball='pokeball'`, `Masterball='masterball'`, `Cosmos='cosmos'` ;
  - `api/src/Catalog/Domain/Port/SourcePrinting.php` : ajouter `public ?int $cardmarketId = null` en dernier paramètre ;
  - `api/src/Catalog/Domain/Printing.php` et `Card.php`. `addPrinting(RarityCode $rarity, Finish $finish, ?int $cardmarketId = null): ?Printing`. Une version existante met à jour son identifiant quand le nouveau n'est pas null, comme `refreshCardmarketId` ;
  - `api/src/Catalog/Infrastructure/Persistence/Doctrine/mapping/Printing.orm.xml`, plus une migration : `ALTER TABLE catalog_printing ADD cardmarket_id INT DEFAULT NULL` ;
  - `api/src/Catalog/Application/Command/SyncSetContentHandler.php`, qui transmet `SourcePrinting::cardmarketId` jusqu'à `addPrinting` ;
  - la lecture des détails de version (`DoctrineCardRepository`, `PrintingDetails`, `PrintingView`) : `cardmarketId` = celui de la version, sinon celui de la carte ;
  - `api/src/Pricing/Domain/Matching/ExactMatcher.php`, avec la règle de champ de cote des Global Constraints. Le docblock est mis à jour ;
  - `api/src/Pricing/Infrastructure/Cardmarket/CardmarketFileReader.php` : chaque champ brillant lit `X-foil`, puis `X-holo`, puis null ;
  - les énumérations `finish` des attributs OpenAPI (`AdminPricingController` et tous les autres `enum: ['normal', 'foil', 'etched']` de `api/src`), puis `openapi.json` et `schema.d.ts` régénérés ;
  - `web/src/i18n/fr.json` : les deux maps `finish` reçoivent les libellés des Global Constraints, et `finishShort` reçoit `holo: "H"`, `reverse: "R"`, `pokeball: "PB"`, `masterball: "MB"`, `cosmos: "C"`.
- Test:
  - `api/tests/Unit/Pricing/Domain/Matching/ExactMatcherTest.php` ;
  - le test unitaire du lecteur Cardmarket ;
  - `api/tests/Integration/Catalog/...CardRepository...` (aller-retour de `cardmarket_id` sur une version et d'une nouvelle finition) ;
  - le test unitaire du handler de synchronisation.

**Interfaces:**
- Produces :
  - `Finish::{Holo, Reverse, Pokeball, Masterball, Cosmos}` ;
  - `new SourcePrinting(RarityCode $rarity, Finish $finish, ?string $sourceLabel = null, ?int $cardmarketId = null)` ;
  - `Card::addPrinting(RarityCode, Finish, ?int $cardmarketId = null)` ;
  - `PrintingView->cardmarketId` = celui de la version, sinon celui de la carte.

- [ ] **Step 1: Write the failing tests**
  - `ExactMatcherTest` :
    - `test_magic_foil_sharing_the_normal_product_reads_foil_fields` : normal 1990001 → `Normal`, foil 1990001 → `Foil` ;
    - `test_card_without_normal_printing_reads_foil_fields` : seule une foil 1990009 → `Foil` ;
    - `test_etched_sharing_the_product_reads_foil_fields` ;
    - `test_printing_with_its_own_product_reads_normal_fields` : normal 805390, reverse 805390, pokeball 806408 → `Normal`, `Foil`, `Normal` ;
    - `test_holo_only_card_reads_normal_fields` : normal 826105 → `Normal`.
  - Lecteur Cardmarket : `test_holo_fields_fill_the_foil_price_when_foil_fields_are_absent`, avec l'entrée réelle `{"idProduct":825875,"avg":0.03,…,"trend-holo":0.17,"avg30-holo":0.21}`. La cote brillante a `trend` 17 centimes et `avg30` 21 centimes. Une entrée avec `-foil` et `-holo` garde `-foil`.
  - Synchronisation : une `SourcePrinting` avec `cardmarketId: 806408` produit une version dont la vue a `cardmarketId` 806408. Une version sans identifiant hérite de celui de la carte.
  - Dépôt (intégration) : une version `pokeball` avec `cardmarket_id` 806408 se relit à l'identique.
- [ ] **Step 2:** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3:** implémenter.
- [ ] **Step 4:** lancer :
  - `tests/Unit` en entier ;
  - `tests/Integration/Catalog`, `tests/Integration/Pricing` ;
  - `tests/Functional/Pricing` et `tests/Functional/Catalog` ;
  - phpstan, deptrac (les deux configurations) et cs-fixer ;
  - côté web, après régénération de l'OpenAPI : lint, tsc et vitest.

  Tout doit passer.
- [ ] **Step 5:** commit `feat: finitions neutres, identifiant Cardmarket par version et cotes brillantes -holo`.

### Task 2: Règles Pokémon, saisie rapide, source de démonstration et module

**Files:**
- Create :
  - `api/src/Catalog/Infrastructure/Game/Pokemon/PokemonRules.php` (`GAME = 'pokemon'`) ;
  - `api/src/Catalog/Infrastructure/Game/Pokemon/PokemonQuickEntryParser.php` ;
  - `api/src/Catalog/Infrastructure/Game/Pokemon/PokemonVariants.php`, la correspondance version TCGdex → `Finish` partagée par les deux sources ;
  - `api/src/Catalog/Infrastructure/Game/Pokemon/FixturePokemonSource.php` ;
  - `api/src/Catalog/Infrastructure/Game/Pokemon/PokemonSourceSelector.php`, qui choisit `tcgdex` (défaut) ou `fixture` selon `POKEMON_CATALOG_SOURCE` ;
  - `api/src/Catalog/Infrastructure/Game/Pokemon/PokemonModule.php` (« Pokémon ») ;
  - `api/fixtures/catalog/pokemon/sets.json` : une extension `{"code": "PKD", "name": "Démo Pokémon", "release_date": "2026-04-10", "card_count": 6}` ;
  - `api/fixtures/catalog/pokemon/PKD.json`, avec six cartes au format TCGdex réduit (`id`, `localId`, `names`, `rarity`, `variants_detailed` avec `type`/`foil`/`cardmarket`) :
    - 001 C Normal+Reverse (2990001) ;
    - 002 U Normal+Reverse (2990002) + Pokéball (2990102) + Masterball (2990202) ;
    - 003 RR Holo seule (2990003) ;
    - 004 R Holo+Reverse (2990004) + Holo Cosmos (2990104) ;
    - 005 SIR Holo (2990005) ;
    - TG01 UR Holo (2990006) ;
  - `api/fixtures/catalog/pokemon/placeholder.jpg`, copie du placeholder Magic.
- Modify :
  - `api/config/services.yaml` : module `{ name: app.game_module, priority: 5 }`, sélecteur et sources, comme Magic. La source TCGdex est déclarée à la tâche 3 ; en attendant, le sélecteur ne connaît que `fixture` ;
  - `POKEMON_CATALOG_SOURCE` : `fixture` dans `api/.env.test` et dans `.github/workflows/ci.yml`, partout où `MAGIC_CATALOG_SOURCE: fixture` apparaît. La valeur `tcgdex` va dans `api/.env`, `compose.yaml`, `compose.prod.yaml` et `.env.prod.dist` à la tâche 3.
- Test : `api/tests/Unit/Catalog/Infrastructure/Game/Pokemon/PokemonRulesTest.php`, `PokemonQuickEntryParserTest.php`, `PokemonVariantsTest.php`, et un test fonctionnel de synchronisation de `PKD` (sur le modèle du test Magic de la démo).

**Interfaces:**
- Consumes : tâche 1 (`Finish`, `SourcePrinting(..., cardmarketId)`).
- Produces :
  - `PokemonVariants::finishesOf(list<array{type: string, foil?: ?string, cardmarket?: ?int}> $variants): list<array{finish: Finish, cardmarketId: ?int}>` ;
  - `PokemonVariants::fromFlags(array{normal?: bool, holo?: bool, reverse?: bool} $flags): list<array{finish: Finish, cardmarketId: null}>` ;
  - `PokemonRules::rarityCodeFor(string $sourceRarity): ?RarityCode`. Le libellé français ou anglais donne un code de la table, un libellé inconnu donne un code dérivé du libellé pour la création à la volée, `''` donne null ;
  - le jeu `pokemon` est exposé par `GET /api/catalog/games`.

- [ ] **Step 1: Write the failing tests**
  - `PokemonVariantsTest` :
    - les sept lignes de la table des Global Constraints, une par cas ;
    - `test_unknown_pattern_is_skipped` (`Reverse` + `foil` « Etoile ») ;
    - `test_duplicate_finish_keeps_first` ;
    - `test_flags_without_details` : `{normal: true, reverse: true}` → `normal`, `reverse` ; `{holo: true}` → `normal`.
  - `PokemonRulesTest` :
    - les treize raretés avec leurs ordres et leur prestige ;
    - « Peu Commune », « Uncommon » et « peu commune » → `U` ;
    - « Illustration spéciale rare » et « Special Illustration Rare » → `SIR` ;
    - un libellé inconnu « Rare Holo VMAX » donne un code non null hors de la table ;
    - `defaultRarity()` → `C` ;
    - `marketLinks` donne `https://www.cardmarket.com/fr/Pokemon/Products/Search?searchString=Pikachu` pour « Pikachu ».
  - `PokemonQuickEntryParserTest`, sur l'extension PKD :
    - `003*2` → 003 `normal` ×2 ;
    - `1 r` → 001 `reverse` ;
    - `2 pb*3` → 002 `pokeball` ×3 ;
    - `2 mb` → 002 `masterball` ;
    - `4 c` → 004 `cosmos` ;
    - `4 h` → erreur `finish_not_in_card`, car 004 a une base holo `normal` et pas de `holo` ;
    - `tg01` → TG01 `normal` ;
    - `001, 002 r; 003` → trois lignes.
  - Fonctionnel :
    - la synchronisation de PKD donne six cartes ;
    - 002 a quatre versions (`normal`, `reverse`, `pokeball`, `masterball`), avec les identifiants 2990002, 2990002, 2990102 et 2990202 ;
    - 003 a une seule version `normal` ;
    - l'extension passe à `ready` avec `declaredCardCount` 6 ;
    - `GET /api/catalog/games` liste `yugioh`, `magic` et `pokemon`, dans cet ordre.
- [ ] **Step 2:** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3:** implémenter. Séparateurs et structure du parseur : ceux de `MagicQuickEntryParser`. Le numéro se compare sans tenir compte de la casse et sans les zéros de tête des deux côtés.
- [ ] **Step 4:** lancer `tests/Unit`, `tests/Functional/Catalog`, phpstan, deptrac (les deux configurations) et cs-fixer, puis vérifier que tout passe.
- [ ] **Step 5:** commit `feat(catalog): Pokémon, règles, saisie rapide et extension de démonstration`.

### Task 3: Source TCGdex

**Files:**
- Create :
  - `api/src/Catalog/Infrastructure/Game/Pokemon/TcgdexSource.php` (`implements CatalogSource`) ;
  - `api/tests/Fixtures/tcgdex/`, avec des réponses réelles réduites :
    - `sets-fr.json` (quelques extensions, dont une de `tcgp`, `sv08.5` sans `localized`, et deux extensions au même `localized`) ;
    - `set-sv10-fr.json` et `set-sv10-en.json` (quatre cartes) ;
    - `card-sv10-001-fr.json` (Normal + Reverse, avec identifiants) et `card-sv10-231-fr.json` (Holo seule) ;
    - `card-sv08.5-033-fr.json` (Holo, Reverse, Pokéball, Masterball, Holo Cosmos) ;
    - `card-swsh1-001-fr.json` (sans `variants_detailed`) ;
    - une carte sans `rarity`.
- Modify :
  - `api/config/services.yaml` : client HTTP `tcgdex.client`, avec la base `https://api.tcgdex.net/v2/`, les en-têtes des Global Constraints et la limitation existante ; la source dans le sélecteur ;
  - `POKEMON_CATALOG_SOURCE=tcgdex` dans `api/.env`, `compose.yaml` (les deux services), `compose.prod.yaml` et `.env.prod.dist`.
- Test : `api/tests/Unit/Catalog/Infrastructure/Game/Pokemon/TcgdexSourceTest.php`, avec `MockHttpClient` qui sert les fichiers ci-dessus.

**Interfaces:**
- Consumes : tâche 2 (`PokemonVariants`, `PokemonRules`).
- Produces : `TcgdexSource::listSets(): list<SourceSet>`, `fetchSet(SourceSet|string $sourceRef, string $code): list<SourceCard>`, `imageUrl(SourceCard|string $sourceCardId): string`.

- [ ] **Step 1: Write the failing tests**
  - `test_lists_sets_without_tcgp` ;
  - `test_set_code_falls_back_to_official_then_id` : `sv10` → `RVD` ; `sv08.5`, sans `localized`, → son `abbreviation.official` tel qu'enregistré. Pour deux extensions au même `localized`, la seconde (dans l'ordre de la source) prend son identifiant TCGdex en majuscules ;
  - `test_set_name_is_french_and_ref_is_tcgdex_id` ;
  - `test_fetch_set_gives_french_and_english_names` (`Scarabrute de Luth` / nom anglais de `set-sv10-en.json`) ;
  - `test_card_versions_carry_their_cardmarket_id` (sv10-001 : `normal` 825875 et `reverse` 825875 ; sv08.5-033 : base `normal`, `reverse`, `pokeball` 806…, `masterball`, `cosmos` 858733) ;
  - `test_holo_only_card_has_one_normal_version` (sv10-231 → `normal` 826105) ;
  - `test_card_without_detailed_variants_uses_flags` ;
  - `test_card_without_rarity_gets_default` ;
  - `test_card_missing_in_french_uses_english` : le détail français répond 404 ; on lit le détail anglais, nom français = nom anglais ;
  - `test_image_url_is_french_high_jpg_with_english_fallback` : `https://assets.tcgdex.net/fr/sv/sv10/001/high.jpg`, et l'URL anglaise quand la carte n'a pas d'`image` en français ;
  - `test_unavailable_source_throws` : une erreur 5xx lève `CatalogSourceUnavailable`.
- [ ] **Step 2:** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3:** implémenter. Appels par extension : `sets/{id}` en français, `sets/{id}` en anglais, puis `cards/{id}` en français pour chaque carte. Pas de parallélisme : la limitation par hôte suffit.
- [ ] **Step 4:** lancer `tests/Unit`, phpstan, deptrac (les deux configurations) et cs-fixer, puis vérifier que tout passe.
- [ ] **Step 5:** commit `feat(catalog): source TCGdex pour Pokémon`.

### Task 4: Cotes Pokémon

**Files:**
- Create :
  - `api/src/Pricing/Infrastructure/Game/PokemonPricing.php` (`code()` `pokemon`, `cardmarketGameId()` 6, `ExactMatcher`) ;
  - `api/fixtures/cardmarket/products_6.json` et `price_guide_6.json`, couvrant les produits de PKD :
    - 2990001 : normal `trend` 0,10 €, `trend-holo` 0,50 € ;
    - 2990002 : normal 0,20 €, `-holo` 0,80 € ;
    - 2990102 : 3,00 € ;
    - 2990202 : 25,00 € ;
    - 2990003 : 1,50 €, `-holo` null ;
    - 2990004 : 0,40 €, `-holo` 1,20 € ;
    - 2990104 : 2,00 € ;
    - 2990005 : 60,00 € ;
    - 2990006 : 8,00 €.

    Format des fichiers Magic de démonstration, champs `-holo` comme le vrai guide.
- Modify : la source Cardmarket de démonstration, si elle liste les jeux à charger.
- Test : un test fonctionnel Pricing, sur le modèle du test Magic exact.

**Interfaces:**
- Consumes : tâches 1 et 2.

- [ ] **Step 1: Write the failing tests**
  - Après synchronisation de PKD et rafraîchissement des cotes de démonstration :
    - 001 `normal` → 10 centimes, 001 `reverse` → 50 ;
    - 002 `pokeball` → 300, `masterball` → 2500 ;
    - 003 `normal` → 150 ;
    - 004 `cosmos` → 200 ;
    - toutes les correspondances ont l'origine `exact`.
  - Une correspondance `manuelle` posée sur 001 `reverse` n'est pas écrasée par un nouveau rafraîchissement.
- [ ] **Step 2:** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3:** implémenter (module tagué `app.pricing_module` par l'autoconfiguration existante).
- [ ] **Step 4:** lancer `tests/Unit`, `tests/Functional/Pricing`, phpstan, deptrac (les deux configurations) et cs-fixer, puis vérifier que tout passe.
- [ ] **Step 5:** commit `feat(pricing): cotes Cardmarket Pokémon`.

### Task 5: Interface et parcours de bout en bout

**Files:**
- Modify :
  - `web/src/features/binder/cardImage.ts` : `pokemon: { width: 600, height: 825 }` ;
  - `web/src/features/binder/binder.css` : `.binder:where([data-game="pokemon"])`, avec `--card-ratio: 600 / 825` et des couleurs de raretés. Les règles existantes servent de palette :
    - C, U, R et RH en tons neutres ;
    - ACE, RR et UR en argent ou or ;
    - IR, SIR, SR, HR et BWR avec les fonds les plus riches, sans nouvelle couleur hors des jetons ;
    - SSR en argent hachuré.
  - `web/src/i18n/fr.json` : `games.pokemon.quickEntrySyntax`, avec la structure de `games.magic.quickEntrySyntax` : `{ "one": "{{number}}", "copies": "{{number}}*3", "finish": "{{number}} r", "finishCaption": "reverse (r), holo (h), Poké Ball (pb), Master Ball (mb), Cosmos (c)" }`, plus le nom du jeu si une clé `games.<jeu>.name` existe.
- Create : `web/e2e/pokemon.spec.ts`, sur le modèle de `magic.spec.ts`.
- Test : vitest (le test de `cardImageSize`, et un test du dialogue de saisie sur une extension `pokemon` qui affiche la légende Pokémon), plus l'e2e ci-dessus en CI.

**Interfaces:**
- Consumes : tâches 1 à 4 (jeu `pokemon`, extension PKD, finitions).

- [ ] **Step 1: Write the failing tests**
  - Vitest :
    - `cardImageSize('pokemon')` vaut `{ width: 600, height: 825 }` ;
    - le dialogue de saisie d'une extension `pokemon` montre « reverse (r), holo (h), Poké Ball (pb), Master Ball (mb), Cosmos (c) » ;
    - une pastille `pokeball` affiche « PB ».
  - E2e `pokemon.spec.ts` :
    - un compte suit « Démo Pokémon » dans l'onglet « Pokémon » et attend « Prête » ;
    - il saisit `1 r, 2 pb*2` ;
    - le classeur montre 001 et 002 possédées ;
    - la valeur de la collection affiche « 6,50 € », soit 0,50 + 2 × 3,00, après le rafraîchissement de démonstration s'il existe dans les autres e2e de cotes. Sinon, cette étape vérifie seulement les quantités.
- [ ] **Step 2:** lancer vitest et constater que les tests échouent.
- [ ] **Step 3:** implémenter.
- [ ] **Step 4:** lancer `npm run lint`, `npx tsc --noEmit` et `npx vitest run`, puis vérifier que tout passe. Relire les sélecteurs e2e (onglets de jeu avec trois jeux) dans `web/e2e/*.ts` : un sélecteur qui visait l'onglet « Magic » par position doit rester juste.
- [ ] **Step 5:** commit `feat(web): Pokémon, images, raretés, aide de saisie et parcours e2e`.
