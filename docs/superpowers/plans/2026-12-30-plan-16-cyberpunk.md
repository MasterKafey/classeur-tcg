# Plan 16 — Cyberpunk TCG : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ajouter Cyberpunk TCG comme quatrième jeu, lu sur l'API publique de Deckodex, avec :
- une version par impression (normale, Beta) ;
- les extensions promotionnelles déduites ;
- les images WebP converties ;
- une saisie rapide propre au jeu ;
- les cotes Cardmarket (jeu 23), la Beta et la normale lues dans deux expansions distinctes.

**Architecture:**
- **Tâches 1 et 2 : généralisations neutres du cœur.** La finition `beta` et le lien Cardmarket facultatif (tâche 1), puis les images WebP (tâche 2).
- **Tâches 3 et 4 : module de jeu** `src/Catalog/Infrastructure/Game/Cyberpunk/`, sur le modèle de Pokémon (ADR 0003, tag `app.game_module`). Tâche 3 : règles, saisie rapide, lecture d'une réponse Deckodex (`DeckodexCatalog`), source de démonstration. Tâche 4 : source HTTP avec cache.
- **Tâche 5 : interface et e2e.** Tables par jeu du web, pied de page avec l'attribution, parcours Playwright.
- **Tâche 6 : éditions séparées dans les cotes (neutre).** Un module de cotes déclare les finitions qui sont une édition à part sur Cardmarket ; chaque édition d'une extension a son lien d'expansion, calculé ou manuel. Aucun jeu ne l'utilise encore.
- **Tâche 7 : cotes Cyberpunk.** `CyberpunkPricing` (jeu 23), nouvelle stratégie neutre `NameGroupMatcher`, fichiers Cardmarket de démonstration et réponses réelles réduites, e2e de la valeur.

**Tech Stack:** Symfony 8.2 / PHP 8.5, Doctrine, Messenger, Symfony Cache et HttpClient, gd (WebP), PHPUnit, Deptrac, PHPStan, PHP-CS-Fixer ; React 19/TS, Vitest, Playwright (CI seulement).

**Spec:** `docs/superpowers/specs/2026-12-30-cyberpunk-design.md`. Modèles :
- `docs/superpowers/plans/2026-12-26-plan-12-pokemon.md`, commits `c690b37..3e7667d` ;
- `docs/adr/0003-modules-de-jeu-et-perimetre-de-synchronisation.md`.

## Global Constraints

### Spec
- **Jeu :** code `cyberpunk`, nom affiché « Cyberpunk TCG ».
- **Ordre des onglets** (priorité du tag `app.game_module`) : Yu-Gi-Oh! 20, Magic 10, Pokémon 5, Cyberpunk 2. `GET /api/catalog/games` donne `yugioh`, `magic`, `pokemon`, `cyberpunk`.
- **Source :** `CYBERPUNK_CATALOG_SOURCE`, `deckodex` (défaut) ou `fixture`.
  - Client `deckodex.client`, de base `https://deckodex.com/api/v1/`, en-têtes `User-Agent: Classeur/1.0 (+https://github.com/MasterKafey/classeur-tcg)` et `Accept: application/json`.
  - `retry_failed` : `max_retries: 2`, `delay: 1000`.
  - Rythme du `ThrottledHttpClient` existant, 100 ms par hôte, sans réglage propre.
  - Jamais d'adresse e-mail.
- **Appels :** `GET cyberpunk/sets` et `GET cyberpunk/cards`. La liste des cartes est gardée **3600 s** dans `cache.catalog_source`, sous la clé `deckodex_cyberpunk_cards`, et seule une réponse valide y entre. Le paramètre `?set=` n'est jamais utilisé.
- **Réponses :**
  - invalide (JSON illisible, `sets` ou `cards` qui n'est pas une liste, `game` ≠ `cyberpunk`) : `InvalidSourceData` ;
  - 5xx ou erreur de transport après les nouvelles tentatives : `CatalogSourceUnavailable`.
- **Extensions :**
  - Celles de `/sets` : code = référence = `code`, nom = `name`, date = `releaseDate`.
  - Plus un `setCode` d'impression absent de `/sets` :
    - nom = `setName` de sa première impression, sans le suffixe `/\s*\(Beta\)\s*$/i` ;
    - date = la plus ancienne `releaseDate` des extensions de `/sets` dont le code est le préfixe (avant le premier `-`) du `cardNumber` d'une carte imprimée dans cette extension, sinon null.
  - Ordre de `listSets()` : celles de `/sets` dans l'ordre de la source, puis les promos par code croissant.
  - `hasStableSetRefs()` : vrai.
- **Nombre déclaré :** le nombre de cartes que `cardsOf(code)` donne pour l'extension. Pour une extension de `/sets` sans aucune impression, son `cardCount`.
- **Numéro d'une impression** (`CyberpunkRules::numberFromSourceCode(cardId)`) :
  - sans `_` : ce qui suit le premier `-` ;
  - sinon : ce qui suit le premier `-` du suffixe (après le premier `_`), sans un `b` initial suivi d'un chiffre.

  Résultat en majuscules : `MS01-005A` → `005A`, `MS01-001_r-141` → `141`, `MS01-001_b-b141` → `141`, `MS01-005A_r-005b` → `005B`, `MS01-047_sd01b-b003` → `003`, `MS01-004_preb-002` → `002`.
- **Beta :** `setName` correspond à `/\(Beta\)\s*$/i`. Finition `beta`, sinon `normal`.
- **Une carte par numéro dans l'extension :**
  - Une Beta dont le numéro est pris dans l'extension par une impression **normale** d'une autre carte Deckodex (`cardNumber` différent) prend le numéro `B` + numéro (`B002`).
  - Identifiant source de la carte : le `cardId` de son impression normale, sinon celui de sa première Beta.
  - Les versions d'une carte : ses impressions (rareté, finition), normale d'abord.
  - Un doublon (même numéro, même finition) : la première impression est gardée, avec un avertissement journalisé.
- **Entrées écartées avec un avertissement, la synchronisation continue :** impression sans `setCode`, carte sans `name`.
- **Noms :** `['en' => name]`, normalisé (espaces repliés, `trim`).
- **Attributs :**
  - `family` = `type` en minuscules s'il vaut `legend`, `unit`, `program` ou `gear`, sinon `other` ;
  - `tags` = `[color]` quand `color` est une chaîne non vide, sinon `[]` ;
  - plus `cost`, `power`, `ram`, `traits` et `keywords` quand ils sont présents et non nuls.

  Le texte d'effet n'est jamais stocké.
- **Raretés** (code, libellé et libellé court, ordre, prestige). Libellé source reconnu sans tenir compte de la casse :

  | Code | Libellé (= source) | Court | Ordre | Prestige |
  |---|---|---|---|---|
  | C | Common | C | 10 | non |
  | U | Uncommon | U | 20 | non |
  | R | Rare | R | 30 | non |
  | E | Epic | E | 40 | non |
  | S | Secret | S | 50 | non |
  | IO | Iconic Other | IO | 55 | non |
  | IL | Iconic Legend | IL | 60 | oui |
  | IS | Iconic Secret | IS | 70 | oui |
  | NR | Nova Rare | NR | 80 | oui |

  - `rarity` null ou vide : `C`.
  - Libellé inconnu : `RarityCode::generatedFrom()`, avec création à la volée (ordre 900).
  - Pas d'alias, de mot-clé eBay ni d'aide de saisie (`''`, `''`, `null`), comme Pokémon.
- **Saisie rapide :** `numéro [b|beta] [*quantité]`.
  - Quantité : `*`, `x` ou `×`.
  - Séparateurs : `/[+\n,;]/u`.
  - Le numéro est cherché avant la finition. Casse ignorée, zéros de tête facultatifs autour d'une lettre de tête ou de queue (`7` → `007`, `5a` → `005A`, `b2` → `B002`).
  - Sans finition : `normal` si la carte l'a, sinon sa première finition.
  - Erreurs existantes : `finish_not_in_card`, `unknown_finish`, `unknown_number`, `invalid_quantity`.
- **Liens marché :**
  - `cardmarketUrl` : `null` ;
  - `ebayUrl` : `https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=` + `rawurlencode('Cyberpunk TCG '.$englishName)`.
- **Images :**
  - URL : le `imageUrl` de l'impression dont le `cardId` est l'identifiant source de la carte, accepté seulement s'il commence par `https://img.deckodex.com/`. Sinon `ImageUnavailable`, aussi quand la liste est injoignable ou invalide.
  - `printingImages()` : null.
  - Images de cartes converties par `ensureJpeg(…, 600)`.
  - Ratio web : `600 / 838`.
- **Cotes (spec §5.6) :**
  - `CyberpunkPricing` : code `cyberpunk`, jeu Cardmarket `23`, éditions séparées `[Finish::Beta]`, stratégie `new NameGroupMatcher(foilRarities: ['R', 'E', 'S', 'IO', 'IL', 'IS', 'NR'])` ;
  - Yu-Gi-Oh!, Magic et Pokémon : éditions séparées `[]`, stratégies et résultats inchangés ;
  - aucune condition sur le jeu dans `Pricing/Domain` ni `Pricing/Application` : la connaissance du jeu (identifiant, raretés `-foil`, édition Beta) reste dans `CyberpunkPricing` ;
  - `MarketLinks::$cardmarketUrl` devient `?string` (tâche 1) et vaut null pour le Cyberpunk : l'adresse de recherche Cardmarket du jeu n'est pas vérifiée ;
  - aucun message « Ce jeu n'a pas de cotes » : les quatre jeux ont un module.
- **Finition `beta` :** `Finish::Beta = 'beta'`, libellé « Beta », abréviation « β ».
- **Attribution :**
  - `app.legal` = « Classeur est un projet personnel non officiel, sans lien avec Konami, Wizards of the Coast, Nintendo, The Pokémon Company, WeirdCo ni CD PROJEKT RED. Les images de cartes appartiennent à leurs ayants droit. » ;
  - seconde ligne : « Données Cyberpunk TCG : » suivi du lien « Deckodex » vers `https://deckodex.com/developers`, `target="_blank"`, `rel="noopener noreferrer"`.
- **Démonstration :** `api/fixtures/catalog/cyberpunk/`, au format des réponses Deckodex, détaillée à la tâche 3. Les noms sont inventés et l'image est `placeholder.webp`.

### Règles du projet
- Ajouter un jeu ne modifie ni le `Domain` ni l'`Application` du catalogue pour le jeu lui-même. On n'écrit aucun `if ($game === 'cyberpunk')` ni `game === 'cyberpunk'` hors du module et des tables par jeu existantes (`cardImage.ts`, `[data-game]` de `binder.css`, `games.<jeu>` de `fr.json`). Les tâches 1 et 2 sont neutres vis-à-vis du jeu.
- Aucun test n'appelle une vraie API. Les réponses Deckodex enregistrées vont dans `api/tests/Fixtures/deckodex/`, réduites et **sans le champ `effect`**.
- Textes d'interface en français dans `web/src/i18n/fr.json` ; code et commentaires en anglais ; CSS avec les jetons existants uniquement (aucune nouvelle couleur littérale).
- Pas d'images de cartes, de données de collection, de secrets, de nom d'auteur ni d'adresse e-mail personnelle dans le dépôt.
- **Playwright jamais en local :** les e2e tournent en CI seulement.
- **Suites PHP par parties**, dans le conteneur : `docker compose exec -T php bin/phpunit <chemin>`.
  - Le conteneur `php` de dev exporte les vraies variables `*_CATALOG_SOURCE`, qui priment sur `.env.test`. La tâche 3 ajoute donc `CYBERPUNK_CATALOG_SOURCE` **et** le `POKEMON_CATALOG_SOURCE` manquant aux `<server … force="true">` de `api/phpunit.dist.xml`.
  - Avant cette tâche, ou pour une commande hors PHPUnit, passer `-e CYBERPUNK_CATALOG_SOURCE=fixture` à `docker compose exec`.
- **Vérifications de chaque tâche :**
  - `docker compose exec -T php composer phpstan` ;
  - `docker compose exec -T php vendor/bin/php-cs-fixer fix --dry-run --diff` ;
  - `docker compose exec -T php php -d error_reporting=24575 vendor/bin/deptrac analyse --config-file=deptrac.yaml --no-progress`, puis la même commande avec `--config-file=deptrac.contexts.yaml` ;
  - côté web : `cd web && npm run lint && npm run typecheck && npm test`.
- **OpenAPI régénéré dès que l'API change :** `cd web && npm run api:dump && npm run api:types`, puis commit de `web/src/api/openapi.json` et `web/src/api/schema.d.ts`. La CI compare les deux fichiers.
- **Commits** en français, terminés par le trailer exact `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Ne jamais changer de branche dans le checkout principal (branche `jeu-cyberpunk`) : la pile `classeur` le monte.

## Review Focus

1. **Images des trois autres jeux inchangées :** une image de carte JPEG est stockée octet pour octet, sans passer par gd, comme avant. Test à la tâche 2.
2. **Pre-Release et numérotation propre des Beta :**
   - `MS01-004_preb-002` devient la carte `B002`, au nom de Royce, et non une version de `002` (Dexter DeShawn) ;
   - `MS01-001_preb-001` reste la Beta de `001` ;
   - `MS01-025_preb-011` est une carte `011` qui n'a qu'une Beta.

   Tests à la tâche 3.
3. **Champs nuls ou inconnus du schéma Deckodex** (`setCode` null, `rarity` null, rareté inconnue, `color` ou `cost` null, type inconnu, carte sans nom, doublon) : la carte est importée avec repli ou écartée seule, et l'extension ne passe pas en « Échec ». Tests aux tâches 3 et 4.
4. **Saisie ambiguë :**
   - `5b` donne la carte `005B` et non la Beta de `005A` ;
   - `1b` donne la Beta de `001` ;
   - `b2` donne `B002` ;
   - `5a b` est refusé (`finish_not_in_card`).

   Tests à la tâche 3.
5. **Deckodex en panne ou qui répond mal :** l'échec n'empoisonne pas le cache, et l'appel suivant retélécharge. Une image introuvable ou hors de `img.deckodex.com` donne `ImageUnavailable`, jamais une exception qui tuerait le job. Tests à la tâche 4.
6. **Cotes des trois autres jeux inchangées :** sans édition déclarée, `mapSet` appelle la stratégie une seule fois, avec le même lien et `takenExpansions` vide ; la migration garde les liens existants comme liens du groupe principal ; `NameAndOrderMatcher` passe toujours par `bestExpansionFor` quand rien n'est pris. Les suites Pricing existantes passent sans modification de leurs attentes (tâche 6).
7. **Beta et normale jamais mélangées :** la Beta prend 6714 et la normale 6761, jamais la même expansion ; un lien manuel d'une édition ne touche pas l'autre ; supprimer le lien d'une édition ne supprime pas celui du groupe principal. Tests aux tâches 6 et 7.
8. **Pas de fausse cote :** un groupe de même nom dont le nombre de produits diffère du nombre de versions n'a aucune correspondance ; les jumelles de même rareté (`005A`/`005B`) sont départagées par le numéro, pas par l'identifiant aléatoire de la version ; les C et U lisent les champs normaux, les autres les champs `-foil`. Tests à la tâche 7.

---

### Task 1: Finition `beta` et lien Cardmarket facultatif (neutres)

**Files:**
- Modify :
  - `api/src/Catalog/Domain/Finish.php` : `case Beta = 'beta';`, après `Cosmos` ;
  - les énumérations `finish` des attributs OpenAPI : ajouter `'beta'` dans `api/src/Catalog/Presentation/Http/QuickEntryResponse.php:30`, `api/src/Collection/Presentation/Http/BatchResponse.php:46` et `api/src/Pricing/Presentation/Http/AdminPricingController.php:158` ;
  - `api/src/Catalog/Domain/MarketLinks.php` et `api/src/Catalog/Application/Query/PrintingLinks.php` : `public ?string $cardmarketUrl`, avec un docblock (« null when no Cardmarket page is known for the game ») ;
  - `api/src/Catalog/Presentation/Http/PrintingLinksController.php` : propriété `cardmarketUrl` `nullable: true` (toujours dans `required`), description mise à jour ;
  - `web/src/features/pricing/PricePanel.tsx` : le bouton Cardmarket n'est rendu que si `links.data.cardmarketUrl` n'est pas null ;
  - `web/src/i18n/fr.json` : `beta: "Beta"` dans `admin.pricing.finish` et `catalog.finish`, `beta: "β"` dans `catalog.finishShort` ;
  - `web/src/api/openapi.json` et `web/src/api/schema.d.ts` (régénérés).
- Test :
  - `api/tests/Contract/Catalog/CardRepositoryContract.php` ;
  - `web/src/features/pricing/PricePanel.test.tsx`.

**Interfaces:**
- Produces :
  - `Finish::Beta` ;
  - `new MarketLinks(?string $cardmarketUrl, string $ebayUrl)` ;
  - `PrintingLinks->cardmarketUrl: ?string` ;
  - `GET /api/catalog/printings/{id}/links` → `{cardmarketUrl: string|null, ebayUrl: string}`.

- [ ] **Step 1: Write the failing tests**
  - Contrat : `test_a_beta_printing_reads_back_with_its_finish`. Une carte avec `addPrinting(R, Finish::Normal)` et `addPrinting(R, Finish::Beta)` se relit avec deux versions, et `printingDetails` donne `[Finish::Normal, Finish::Beta]`.
  - Vitest, `PricePanel.test.tsx`, `it('hides the Cardmarket button when the game has no Cardmarket link')` : la réponse des liens vaut `{ cardmarketUrl: null, ebayUrl: 'https://www.ebay.fr/…' }`. Aucun lien « Voir sur Cardmarket ↗ » ; le lien « Ventes eBay ↗ » est présent.
- [ ] **Step 2:** lancer ces tests et constater qu'ils échouent :
  - `docker compose exec -T php bin/phpunit tests/Integration/Catalog` (le contrat tourne sur le dépôt Doctrine) et `tests/Unit/Catalog` ;
  - `cd web && npx vitest run src/features/pricing`.
- [ ] **Step 3:** implémenter, puis régénérer l'OpenAPI et les types web.
- [ ] **Step 4:** lancer les commandes suivantes, puis vérifier que tout passe :
  - `tests/Unit` en entier ;
  - `tests/Integration/Catalog` ;
  - `tests/Functional/Catalog` (dont `PrintingLinksControllerTest`, inchangé) ;
  - `tests/Functional/Collection` ;
  - `tests/Functional/Pricing` ;
  - phpstan, cs-fixer, les deux deptrac ;
  - lint, typecheck et vitest côté web.
- [ ] **Step 5:** commit `feat: finition Beta neutre et lien Cardmarket facultatif`, avec le trailer.

### Task 2: Images WebP (neutre)

**Files:**
- Modify :
  - `api/src/Catalog/Infrastructure/Http/HttpImageFetcher.php` : `fetch()` et `fetchAny()` acceptent JPEG, PNG et WebP. WebP = `RIFF` aux octets 0 à 3 et `WEBP` aux octets 8 à 11. Le refus devient `not a JPEG, PNG or WebP`. Plafonds inchangés (5 Mo et 15 Mo) ;
  - `api/src/Catalog/Application/Port/ImageFetcher.php` : docblocks (« JPEG, PNG or WebP bytes ») ;
  - `api/src/Catalog/Application/Port/ImageConverter.php` : `toJpeg` accepte aussi le WebP, et nouvelle méthode `ensureJpeg` ;
  - `api/src/Catalog/Infrastructure/Image/GdImageConverter.php` : `IMAGETYPE_WEBP` accepté, et `ensureJpeg` ;
  - `api/src/Catalog/Application/Command/DownloadSetImagesHandler.php` : nouvelle dépendance `ImageConverter`, constante `public const MAX_WIDTH = 600`, stockage de `ensureJpeg($bytes, self::MAX_WIDTH)`. Le docblock est mis à jour ;
  - `api/tests/Catalog/FakeImageConverter.php` : `ensureJpeg` rend intact ce qui commence par `\xFF\xD8\xFF`, sinon `'jpeg'.$maxWidth.':'.$bytes` ;
  - `api/tests/Catalog/FakeImageFetcher.php` : `public array $bodies = []` (URL → octets servis à la place de `bytesFor()`).
- Test :
  - `api/tests/Unit/Catalog/Http/HttpImageFetcherTest.php` ;
  - `api/tests/Unit/Catalog/Infrastructure/Image/GdImageConverterTest.php` ;
  - `api/tests/Unit/Catalog/Application/DownloadSetImagesHandlerTest.php`.

**Interfaces:**
- Produces :
  - `ImageConverter::ensureJpeg(string $bytes, int $maxWidth): string`. Un JPEG est rendu intact, jamais réduit. Un PNG ou un WebP est réencodé par `toJpeg($bytes, $maxWidth)`. Tout autre contenu lève `ImageUnavailable` ;
  - `DownloadSetImagesHandler::MAX_WIDTH = 600`.

- [ ] **Step 1: Write the failing tests**
  - `HttpImageFetcherTest` : `test_fetch_any_accepts_png_and_jpeg_but_fetch_still_wants_a_jpeg` devient `test_fetch_and_fetch_any_accept_jpeg_png_and_webp`. Le WebP est un en-tête `"RIFF\x00\x00\x00\x00WEBPVP8X"`. Ajouter `test_a_gif_is_refused` (`GIF89a…` → `ImageUnavailable`).
  - `GdImageConverterTest` :
    - `test_a_webp_with_alpha_becomes_a_jpeg_flattened_on_white` : WebP 1200 × 1676 transparent, produit par `imagewebp`, réduit à 600 de large ; le pixel (0,0) est blanc ;
    - `test_ensure_jpeg_keeps_a_jpeg_byte_for_byte` : même chaîne en sortie, même pour un JPEG plus large que `maxWidth` ;
    - `test_ensure_jpeg_converts_a_webp` : sortie commençant par `\xFF\xD8\xFF`, de 600 pixels de large ;
    - `test_ensure_jpeg_refuses_other_bytes`.

    Les tests WebP portent `#[RequiresFunction('imagewebp')]`.
  - `DownloadSetImagesHandlerTest` :
    - `test_a_jpeg_card_image_is_stored_byte_for_byte` : le stockage contient exactement `FakeImageFetcher::bytesFor($url)` ;
    - `test_a_webp_card_image_is_stored_converted` : `$fetcher->bodies[$url] = "RIFF....WEBP…"`, et le stockage contient `'jpeg600:'.$bytes` sous `<game>/<CODE>/<numéro>.jpg`.
- [ ] **Step 2:** `docker compose exec -T php bin/phpunit tests/Unit/Catalog`, et constater que les nouveaux tests échouent.
- [ ] **Step 3:** implémenter. `ensureJpeg` reconnaît le JPEG par son en-tête, sans décoder.
- [ ] **Step 4:** lancer les commandes suivantes, puis vérifier que tout passe (les tests existants de `DownloadPrintingImagesHandler` et de `HttpImageFetcher` compris) :
  - `tests/Unit` en entier ;
  - `tests/Integration/Catalog` ;
  - `tests/Functional/Catalog` ;
  - phpstan, cs-fixer, les deux deptrac.
- [ ] **Step 5:** commit `feat(catalog): images WebP acceptées et converties en JPEG`, avec le trailer.

### Task 3: Module Cyberpunk, lecture Deckodex et extension de démonstration

**Files:**
- Create, dans `api/src/Catalog/Infrastructure/Game/Cyberpunk/` :
  - `CyberpunkRules.php` (`GAME = 'cyberpunk'`) ;
  - `CyberpunkQuickEntryParser.php` ;
  - `DeckodexCatalog.php` : lecture d'une réponse `/cards` (et `/sets`) selon les Global Constraints, partagée par les deux sources ;
  - `FixtureCyberpunkSource.php` ;
  - `CyberpunkSourceSelector.php` : `fixture` seulement pour l'instant, `deckodex` à la tâche 4. Message d'erreur sur le modèle de Pokémon ;
  - `CyberpunkModule.php` (« Cyberpunk TCG », `printingImages()` null).
- Create, données :
  - `api/fixtures/catalog/cyberpunk/sets.json` : `{"version":"v1","game":"cyberpunk","count":1,"sets":[{"code":"CPD","name":"Démo Cyberpunk","type":"booster","releaseDate":"2026-11-06","cardCount":6}]}` ;
  - `api/fixtures/catalog/cyberpunk/cards.json`, au format `/cards`. Noms inventés, `imageUrl` quelconque (la source de démonstration sert le placeholder). Cartes et impressions (`cardId` rareté, `setName`) :
    - `CPD-001` « Neon Courier », Unit, red :
      - `CPD-001` Common « Démo Cyberpunk » ;
      - `CPD-001_b-b001` Common « Démo Cyberpunk (Beta) ».
    - `CPD-002` « Chrome Fixer », Legend, blue :
      - `CPD-002` Epic ;
      - `CPD-002_r-007` Iconic Legend ;
      - `CPD-002_b-b007` Iconic Legend (Beta).
    - `CPD-003` « Glitch Daemon », Program, green :
      - `CPD-003` Uncommon ;
      - `CPD-003_cpp-001` Nova Rare, `setCode` `CPP`, `setName` « Promos démo ».
    - `CPD-004A` « Street Samurai », Gear, yellow : `CPD-004A` Rare.
    - `CPD-005` « Data Heist », Program, red : `CPD-005` Secret.
    - `CPD-006` « Ripper Clinic », Unit, yellow :
      - `CPD-006` Rare ;
      - `CPD-006_b-b006` Rare (Beta).
  - `api/fixtures/catalog/cyberpunk/placeholder.webp` : WebP uni de 60 × 84 avec alpha, produit une fois par `imagewebp` dans le conteneur, sans illustration ;
  - `api/tests/Fixtures/deckodex/sets.json` : réponse réelle de `GET https://deckodex.com/api/v1/cyberpunk/sets`, téléchargée avec le User-Agent du projet ;
  - `api/tests/Fixtures/deckodex/cards.json` : réponse réelle de `GET …/cyberpunk/cards`, réduite aux cartes `MS01-001`, `MS01-002`, `MS01-004`, `MS01-005A`, `MS01-012`, `MS01-025`, `MS01-047`, `SD01-001`, `PRM01-004A` et `EOR01-055`. Champ `effect` retiré, `count` à 10 ;
  - `api/tests/Fixtures/deckodex/cards-edge.json` : réponse **synthétique**, signalée comme telle dans son nom de test, extension `EDG` absente de `sets.json`, contenant :
    - une impression `setCode` null ;
    - une impression `rarity` null ;
    - une impression « Mythic Chrome » ;
    - une carte `type` « Agent », `color` null, `cost` null ;
    - une carte `name` "" ;
    - deux impressions normales de même numéro (`EDG-002` et `EDG-002_x-002`) ;
    - une impression `imageUrl` null ;
    - une impression `imageUrl` `https://example.org/x.webp`.
- Modify :
  - `api/config/services.yaml` : `CyberpunkModule` `{ name: app.game_module, priority: 2 }`, `app.catalog.cyberpunk_source` par le sélecteur sur `%env(CYBERPUNK_CATALOG_SOURCE)%`, et `FixtureCyberpunkSource` avec `$directory: '%kernel.project_dir%/fixtures/catalog/cyberpunk'`. Le commentaire d'ordre des onglets est mis à jour ;
  - `CYBERPUNK_CATALOG_SOURCE=fixture` dans :
    - `api/.env.test` ;
    - `api/.env`, provisoirement, avec le commentaire « deckodex (task 4) or fixture ». Sans valeur, le conteneur de dev ne pourrait plus construire le module. Si la tâche planifiée liste les extensions entre les tâches 3 et 4, l'extension de démonstration `CPD` peut apparaître dans la base de dev : c'est sans effet tant que personne ne la suit ;
  - `api/phpunit.dist.xml` : `<server name="POKEMON_CATALOG_SOURCE" value="fixture" force="true" />` et `<server name="CYBERPUNK_CATALOG_SOURCE" value="fixture" force="true" />` ;
  - `api/tests/Functional/Catalog/CatalogReadTest.php:41-48` et `PokemonDemoSyncTest.php:91` : ordre `['yugioh', 'magic', 'pokemon', 'cyberpunk']`, test renommé `…_then_pokemon_then_cyberpunk` ;
  - `api/tests/Unit/Catalog/Game/RulesRaritiesFitTheirColumnsTest.php` : `yield 'cyberpunk' => [new CyberpunkRules()]`.
- Test :
  - dans `api/tests/Unit/Catalog/Infrastructure/Game/Cyberpunk/` : `CyberpunkRulesTest.php`, `CyberpunkQuickEntryParserTest.php`, `DeckodexCatalogTest.php` et `FixtureCyberpunkSourceTest.php` ;
  - `api/tests/Functional/Catalog/CyberpunkDemoSyncTest.php`.

**Interfaces:**
- Consumes : tâche 1 (`Finish::Beta`, `MarketLinks` à `cardmarketUrl` nullable).
- Produces :
  - `CyberpunkRules::numberFromSourceCode(string $cardId): string` ;
  - `CyberpunkRules::rarityCodeFor(string $label): ?RarityCode` ;
  - `CyberpunkRules::attributesFrom(array $deckodexCard): array` ;
  - `DeckodexCatalog::fromCards(array $cardsPayload, CyberpunkRules $rules, LoggerInterface $logger = new NullLogger()): self`, qui lève `InvalidSourceData` ;
  - `DeckodexCatalog->sets(array $setsPayload): list<SourceSet>`, qui lève `InvalidSourceData` ;
  - `DeckodexCatalog->cardsOf(string $setCode): list<SourceCard>`, une carte par numéro, versions en `SourcePrinting(rarity, finish, sourceLabel)` ;
  - `DeckodexCatalog->imageUrlOf(string $cardId): ?string`, le `imageUrl` brut de l'impression, ou null ;
  - le jeu `cyberpunk` dans `GET /api/catalog/games`.

- [ ] **Step 1: Write the failing tests**
  - `CyberpunkRulesTest` :
    - les neuf raretés, avec leurs ordres et leur prestige ;
    - « iconic legend » et « Iconic Legend » → `IL` ;
    - « Mythic Chrome » → `X-mythic-chrome` ;
    - `''` → null ;
    - `defaultRarity()` → `C` ;
    - `numberFromSourceCode`, avec les six exemples des Global Constraints plus `MS01-005A_b-b005a` → `005A` et `PRM01-004A` → `004A` ;
    - `attributesFrom` sur la carte `MS01-001` réelle → `['family' => 'legend', 'tags' => ['red'], 'cost' => 9, 'power' => 9, 'ram' => 2, 'traits' => ['Arasaka', 'Merc'], 'keywords' => ['Go Solo', 'Sell']]` ; un type « Agent » sans couleur → `family` `other`, `tags` `[]`, sans `cost` ;
    - `marketLinks` pour « Neon Courier » → `cardmarketUrl` null et `ebayUrl` `https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=Cyberpunk%20TCG%20Neon%20Courier`.
  - `DeckodexCatalogTest`, sur `tests/Fixtures/deckodex/` :
    - `test_sets_include_promo_sets_derived_from_prints` :
      - codes `['MS01', 'SD01', 'SD02', 'EOR01', 'NCB01', 'PRM01', 'PRR', 'TOP']` ;
      - nombres déclarés `[12, 2, 1, 2, 2, 2, 5, 1]` ;
      - `PRR` nommée « Pre-Release » et `TOP` « Box Toppers » ;
      - toutes datées du 2026-11-06 ;
      - `sourceRef` = code.
    - `test_a_card_has_its_normal_and_beta_versions` : MS01 `001` → `[E normal, E beta]`, identifiant source `MS01-001`.
    - `test_iconic_and_alternative_arts_are_cards_of_their_own` :
      - MS01 `141` → `[IL normal, IL beta]`, identifiant source `MS01-001_r-141` ;
      - MS01 `005B` → `[R normal, R beta]`, identifiant source `MS01-005A_r-005b` ;
      - MS01 a 12 cartes.
    - `test_a_reprint_takes_its_number_in_the_starter_deck` : SD01 `003`, nom « Heywood Ripperdoc », `[U normal, U beta]`.
    - `test_pre_release_betas_with_their_own_numbering` :
      - PRR numéros `['001', '002', '003', '011', 'B002']` ;
      - `001` → `[E normal, E beta]` ;
      - `B002` → `[R beta]`, nom « Royce: Psycho on the Edge », identifiant source `MS01-004_preb-002` ;
      - `011` → `[NR beta]`.
    - `test_image_url_is_the_print_one` : `imageUrlOf('MS01-001_b-b001')` → `https://img.deckodex.com/MS01-001-a1.webp`, `imageUrlOf('NOPE')` → null.
    - `test_edge_payload_falls_back_or_skips_without_failing`, sur `cards-edge.json` :
      - l'impression sans `setCode` et la carte sans nom sont absentes, avec deux avertissements ;
      - `rarity` null → `C` ;
      - « Mythic Chrome » → `X-mythic-chrome`, avec `sourceLabel` « Mythic Chrome » ;
      - le doublon `002` garde la première impression, avec un avertissement.
    - `test_invalid_payload` : `{"game":"gundam","cards":[]}` et `{"game":"cyberpunk"}` → `InvalidSourceData`.
  - `CyberpunkQuickEntryParserTest`, sur un `QuickEntrySet` construit à la main :
    - numéros et versions :
      - `001` C `[normal, beta]` ;
      - `005A` R `[normal]` ;
      - `005B` R `[normal, beta]` ;
      - `007` IL `[normal, beta]` ;
      - `B002` R `[beta]` ;
      - `011` NR `[beta]`.
    - cas :
      - `1` → 001 normal ×1 ;
      - `1 b`, `1b` et `1 beta` → 001 beta ;
      - `7*2` → 007 normal ×2 ;
      - `7 b x3` → 007 beta ×3 ;
      - `5a` → 005A ;
      - `5b` → 005B normal ;
      - `5b b` → 005B beta ;
      - `5a b` → `finish_not_in_card` ;
      - `b2` et `B002` → B002 beta ;
      - `11` → 011 beta ;
      - `1 z` → `unknown_finish` ;
      - `999` → `unknown_number` ;
      - `1, 7 b; 5a + 11` → quatre lignes.
  - `FixtureCyberpunkSourceTest` :
    - `listSets()` donne `CPD` (« Démo Cyberpunk », 7 cartes déclarées) puis `CPP` (« Promos démo », 1, 2026-11-06) ;
    - `imageUrl()` → `file://…/fixtures/catalog/cyberpunk/placeholder.webp` ;
    - `hasStableSetRefs()` vrai.
  - `CyberpunkDemoSyncTest`, sur le modèle de `PokemonDemoSyncTest` :
    - après `SyncSetList('cyberpunk')` et `ForceSetSync` de `CPD`, l'extension est `ready` avec `declaredCardCount` 7 ;
    - numéros `['001', '002', '003', '004A', '005', '006', '007']` ;
    - `001` → `[['C', 'normal'], ['C', 'beta']]` ;
    - `007` → `[['IL', 'normal'], ['IL', 'beta']]` ;
    - `005` → `[['S', 'normal']]` ;
    - `GET /api/catalog/printings/{id}/links?language=fr` de 001 normale → `cardmarketUrl` null ;
    - `GET /api/catalog/games` → `['yugioh', 'magic', 'pokemon', 'cyberpunk']`, avec `['code' => 'cyberpunk', 'name' => 'Cyberpunk TCG']`.
- [ ] **Step 2:** lancer `docker compose exec -T php bin/phpunit tests/Unit/Catalog` et `tests/Functional/Catalog`, et constater que les nouveaux tests échouent.
- [ ] **Step 3:** implémenter.
  - Le parseur reprend la structure de `PokemonQuickEntryParser` (quantité de queue, mot de finition de queue, numéro d'abord). Seule `numberMatching` change : le texte tapé est découpé en lettres de tête, chiffres et lettres de queue (`/^([a-z]*)(\d+)([a-z]*)$/`), et les chiffres sans zéros de tête sont complétés de 0 à 6 zéros.
  - `DeckodexCatalog` calcule d'abord, sur toute la liste, l'occupation des numéros par les impressions normales, puis applique la règle `B`.
  - La source de démonstration lit les deux fichiers et délègue à `DeckodexCatalog`.
- [ ] **Step 4:** lancer les commandes suivantes, puis vérifier que tout passe :
  - `tests/Unit` ;
  - `tests/Functional/Catalog` ;
  - `tests/Functional/Collection` ;
  - phpstan, cs-fixer, les deux deptrac.
- [ ] **Step 5:** commit `feat(catalog): Cyberpunk TCG, règles, saisie rapide, lecture Deckodex et extension de démonstration`, avec le trailer.

### Task 4: Source Deckodex

**Files:**
- Create :
  - `api/src/Catalog/Infrastructure/Game/Cyberpunk/DeckodexSource.php` (`implements CatalogSource`) ;
  - `api/tests/Unit/Catalog/Infrastructure/Game/Cyberpunk/DeckodexSourceTest.php` (`MockHttpClient`, `ArrayAdapter`) ;
  - `api/tests/Integration/Catalog/DeckodexSourceWiringTest.php`, sur le modèle de `TcgdexSourceWiringTest`.
- Modify :
  - `api/config/packages/framework.yaml` : client limité `deckodex.client` selon les Global Constraints, avec un commentaire (la demande de Deckodex de télécharger une fois et de garder en cache) ;
  - `api/config/services.yaml` : `DeckodexSource`, avec `$client: '@deckodex.client'` et `$cache: '@cache.catalog_source'` ;
  - `CyberpunkSourceSelector` : `deckodex` ajouté, message « expected "deckodex" or "fixture" » ;
  - `CYBERPUNK_CATALOG_SOURCE=deckodex` dans `api/.env` (remplace la valeur provisoire) et `.env.prod.dist` ;
  - `CYBERPUNK_CATALOG_SOURCE: ${CYBERPUNK_CATALOG_SOURCE:-deckodex}` dans `compose.yaml` (services `php` et `worker`) et dans `compose.prod.yaml` ;
  - `api/tests/Smoke/run-prod-compose.sh` : en-tête et substitution `sed`, comme `POKEMON_CATALOG_SOURCE` ;
  - `.github/workflows/ci.yml` : `CYBERPUNK_CATALOG_SOURCE: fixture` dans les deux blocs qui ont `POKEMON_CATALOG_SOURCE: fixture` ;
  - `README.md` (tableau des sources, commande de bascule en fixture) et `docs/deploiement.md` (tableau des variables) : ligne `CYBERPUNK_CATALOG_SOURCE`.
    - `deckodex` : API publique de Deckodex, `deckodex.com/api/v1`, images sur `img.deckodex.com` ;
    - `fixture` : extension `CPD`, 7 cartes avec Beta et une promo `CPP`.

**Interfaces:**
- Consumes : tâche 3 (`DeckodexCatalog`, `CyberpunkRules`) et tâche 2 (images WebP).
- Produces :
  - `DeckodexSource::__construct(HttpClientInterface $client, CacheInterface $cache, CyberpunkRules $rules, LoggerInterface $logger = new NullLogger())` ;
  - `listSets(): list<SourceSet>` ;
  - `fetchSet(SourceSet|string $sourceRef, string $code): list<SourceCard>`, `[]` pour une référence inconnue ;
  - `hasStableSetRefs(): true` ;
  - `imageUrl(SourceCard|string $sourceCardId): string`, qui lève `ImageUnavailable`.

- [ ] **Step 1: Write the failing tests**
  - `DeckodexSourceTest`, réponses de `tests/Fixtures/deckodex/` :
    - `test_lists_sets_with_one_download_of_each_list` : 8 extensions (les mêmes que `DeckodexCatalogTest`), requêtes `cyberpunk/sets` et `cyberpunk/cards`, une fois chacune ;
    - `test_fetch_set_and_image_url_reuse_the_cached_card_list` : `listSets()`, `fetchSet('MS01', 'MS01')` (12 cartes), puis `imageUrl('MS01-001_r-141')` (`https://img.deckodex.com/MS01-001_r-141-a1.webp`). Deux requêtes en tout ;
    - `test_image_url_of_a_beta_is_the_one_the_source_gives` : `MS01-004_preb-002` → `https://img.deckodex.com/MS01-004-a1.webp` ;
    - `test_image_url_unavailable` :
      - carte inconnue, `imageUrl` null ou `https://example.org/x.webp` (`cards-edge.json`) → `ImageUnavailable` ;
      - liste en 503 → `ImageUnavailable` et non `CatalogSourceUnavailable` ;
    - `test_server_error_is_unavailable` : 503 sur `cyberpunk/sets` → `CatalogSourceUnavailable` ;
    - `test_invalid_payload_is_invalid_source_data` : corps `pas du json`, et `{"game":"gundam","cards":[]}` ;
    - `test_a_failed_download_is_not_cached` : un premier `fetchSet` en 503 lève l'exception, et un second, sur une réponse valide, retélécharge et réussit ;
    - `test_unknown_set_ref_gives_no_card` : `fetchSet('ZZZ', 'ZZZ')` → `[]`.
  - `DeckodexSourceWiringTest` : sur le conteneur de test, la file `RecordingResponseFactory` donne d'abord 503, puis `{"version":"v1","game":"cyberpunk","count":0,"sets":[]}` et `{"version":"v1","game":"cyberpunk","count":0,"cards":[]}`. Vider `cache.catalog_source` avant. Vérifier :
    - `listSets()` donne `[]` ;
    - URL demandées : `https://deckodex.com/api/v1/cyberpunk/sets` deux fois, puis `…/cyberpunk/cards` ;
    - chaque requête porte le User-Agent du projet et `Accept: application/json`.
- [ ] **Step 2:** lancer `docker compose exec -T php bin/phpunit tests/Unit/Catalog/Infrastructure/Game/Cyberpunk` et `tests/Integration/Catalog/DeckodexSourceWiringTest.php`, et constater qu'ils échouent.
- [ ] **Step 3:** implémenter.
  - La liste des cartes passe par `$cache->get('deckodex_cyberpunk_cards', …)`, avec `expiresAfter(3600)`. Elle est décodée et validée par `DeckodexCatalog::fromCards()` **dans** le rappel : une exception n'écrit rien dans le cache.
  - `imageUrl` convertit `CatalogSourceUnavailable` et `InvalidSourceData` en `ImageUnavailable`.
  - Après modification de `compose.yaml`, recréer `php` et `worker` (`docker compose up -d php worker`) pour qu'ils reçoivent la variable.
- [ ] **Step 4:** lancer les commandes suivantes, puis vérifier que tout passe :
  - `tests/Unit` ;
  - `tests/Integration/Catalog` ;
  - `tests/Functional/Catalog` ;
  - phpstan, cs-fixer, les deux deptrac ;
  - `bash -n api/tests/Smoke/run-prod-compose.sh`.

  Aucun appel réel à Deckodex dans les tests.
- [ ] **Step 5:** commit `feat(catalog): source Deckodex pour Cyberpunk TCG`, avec le trailer.

### Task 5: Interface, attribution et parcours de bout en bout

**Files:**
- Modify :
  - `web/src/features/binder/cardImage.ts` : `cyberpunk: { width: 600, height: 838 }` ;
  - `web/src/features/binder/binder.css` : bloc `.binder:where([data-game="cyberpunk"])` avec `--card-ratio: 600 / 838`. Classes `r-<CODE>`, `side-rarity--<CODE>` et `fx-<CODE>` des neuf raretés, **avec les jetons existants uniquement** :
    - C, U, R en tons neutres (`--faint`, `--silver`, `--muted`) ;
    - E en `--focus` ;
    - S et IO en `--silver` hachuré ;
    - IL en `--gold` / `--gold-soft` ;
    - IS en `--violet` ;
    - NR en `--gold` sur `--violet`.

    Seules IL, IS et NR ont l'effet `fx-` le plus fort, comme les raretés prestige des autres jeux ;
  - `web/src/i18n/fr.json` :
    - `games.cyberpunk.quickEntrySyntax` = `{ "one": "{{number}}", "copies": "{{number}}*3", "finish": "{{number}} b", "finishCaption": "Beta (b)" }` ;
    - `games.cyberpunk.family` = `{ "legend": "Légende", "unit": "Unité", "program": "Programme", "gear": "Équipement", "other": "Autre" }` ;
    - `games.cyberpunk.tags` = `{ "red": "Rouge", "blue": "Bleu", "green": "Vert", "yellow": "Jaune" }` ;
    - `app.legal` selon les Global Constraints ;
    - `app.credits` = « Données Cyberpunk TCG : » et `app.creditsLink` = « Deckodex ».
  - `web/src/components/LegalNotice.tsx` : seconde ligne `<p className="note">{t('app.credits')} <a href={DECKODEX_URL} target="_blank" rel="noopener noreferrer">{t('app.creditsLink')}</a></p>`, avec la constante `DECKODEX_URL = 'https://deckodex.com/developers'` ;
  - `web/src/app/AppShell.test.tsx:18` : nouveau texte légal ;
  - `web/e2e/global-setup.ts` : bloc `CYBERPUNK_CATALOG_SOURCE` sur le modèle de Pokémon (`app:catalog:sync-sets cyberpunk`, `E2E_CYBERPUNK_FIXTURE`, échec en CI), plus la phrase du commentaire d'en-tête ;
  - `README.md` : phrase du parcours Cyberpunk dans le paragraphe des e2e.
- Create :
  - `web/src/features/binder/cyberpunk.test.tsx`, sur le modèle de `pokemon.test.tsx` ;
  - `web/e2e/cyberpunk.spec.ts`, sur le modèle de `pokemon.spec.ts`.
- Test : les deux fichiers ci-dessus, plus `AppShell.test.tsx`.

**Interfaces:**
- Consumes :
  - tâches 1 à 4 : jeu `cyberpunk`, extension `CPD`, finition `beta`, `cardmarketUrl` nullable ;
  - les aides e2e existantes `registerAndLogin`, `followSetUntilReady(page, code, gameTab)` et `unfollowSet(page, game, code)`.

- [ ] **Step 1: Write the failing tests**
  - `cyberpunk.test.tsx` :
    - `cardImageSize('cyberpunk')` vaut `{ width: 600, height: 838 }` ;
    - le dialogue d'ajout rapide d'une extension `cyberpunk` montre « Beta (b) » ;
    - une pastille de version `beta` affiche « β » avec le titre « Beta » ;
    - le zoom d'une carte `{ family: 'legend', tags: ['red'] }` affiche « Légende » et « Rouge ».
  - `AppShell.test.tsx` :
    - le pied de page contient le nouveau `app.legal` ;
    - il contient un lien « Deckodex » vers `https://deckodex.com/developers`, avec `rel="noopener noreferrer"`.
  - `cyberpunk.spec.ts`, ignoré sauf si `E2E_CYBERPUNK_FIXTURE === '1'` :
    - le compte suit `CPD` dans l'onglet `/Cyberpunk TCG/` et attend « Prête » ;
    - le dialogue montre « Beta (b) » ;
    - saisie `1 b, 7*2` : l'aperçu a 2 lignes, `getByTitle('Beta')` affiche « β », et « 3 exemplaires à ajouter » s'affiche ;
    - après « Ajouter », la notification « 3 exemplaires ajoutés » apparaît ;
    - les tuiles affichent `001` ×1 et `007` ×2 ;
    - l'image de la tuile `001` a un `src` qui correspond à `/cyberpunk\/CPD\/001\.jpg$/` (délai 15 s), et un `naturalWidth` > 0 ;
    - le zoom de `007` montre « Ventes eBay ↗ » et aucun « Voir sur Cardmarket ↗ » (la cote elle-même est vérifiée à la tâche 7) ;
    - le pied de page a un lien « Deckodex ».

    Dans le `finally` : `unfollowSet(page, 'cyberpunk', 'CPD')`.
- [ ] **Step 2:** `cd web && npx vitest run src/features/binder/cyberpunk.test.tsx src/app`, et constater que les nouveaux tests échouent.
- [ ] **Step 3:** implémenter.
- [ ] **Step 4:** lancer `cd web && npm run lint && npm run typecheck && npm test`, puis vérifier que tout passe.
  - Relire les sélecteurs des e2e existants qui visent un onglet de jeu (`web/e2e/*.ts`) : avec quatre onglets, un sélecteur par position doit rester juste.
  - **Ne pas lancer Playwright** : la CI exécute `cyberpunk.spec.ts`.
- [ ] **Step 5:** commit `feat(web): Cyberpunk TCG, images, raretés, aide de saisie, attribution Deckodex et parcours e2e`, avec le trailer.

### Task 6: Éditions séparées dans les cotes (neutre)

Aucune ligne de cette tâche ne nomme le Cyberpunk. Elle ne change rien pour les trois jeux existants, qui déclarent `[]`.

**Files:**
- Modify :
  - `api/src/Pricing/Application/Port/PricingModule.php` : `separateEditions(): list<string>`, avec un docblock (« finish codes whose versions are a separate Cardmarket expansion; each one is mapped as its own group, before the other versions ») ;
  - `api/src/Pricing/Infrastructure/Game/YuGiOhPricing.php`, `MagicPricing.php`, `PokemonPricing.php` : `separateEditions()` renvoie `[]` ;
  - `api/src/Pricing/Domain/SetMarketLink.php` : quatrième argument `?string $edition = null`, mis en minuscules, `''` refusé (`InvalidSetMarketLink`) ; `manual()` et `heuristic()` le reçoivent ; accesseur `edition(): ?string` ;
  - `api/src/Pricing/Domain/Port/SetMarketLinkRepository.php` : `get(string $setId, ?string $edition = null)`, `remove(string $setId, ?string $edition = null)`, `save()` écrit sur la clé `(set_id, edition)`, nouvelle `ofSet(string $setId): list<SetMarketLink>` (groupe principal d'abord, puis éditions par ordre alphabétique) ;
  - `api/src/Pricing/Infrastructure/Persistence/Doctrine/DbalSetMarketLinkRepository.php` : colonne `edition`, `''` pour `null` ;
  - `api/src/Pricing/Domain/Matching/MappingStrategy.php` : dernier argument `list<int> $takenExpansions = []` (« expansions already given to another edition of the set: never chosen by the heuristic; a manual link is used as is ») ;
  - `api/src/Pricing/Domain/Matching/ExactMatcher.php` : accepte l'argument et l'ignore ;
  - `api/src/Pricing/Domain/Matching/NameAndOrderMatcher.php` : le choix de l'expansion passe par `HeuristicExpansion::choose()`. Rien d'autre ne change ;
  - `api/src/Pricing/Domain/Matching/PrintingToMatch.php` : dernier argument `public string $number = ''` (le numéro de la carte, pour les stratégies qui en ont besoin) ;
  - `api/src/Pricing/Application/Command/RefreshPricesHandler.php` : `mapSet` découpe par édition (détail plus bas) et passe `$view->number` à `PrintingToMatch` ;
  - `api/src/Pricing/Application/Command/LinkSetToExpansion.php`, `UnlinkSetExpansion.php` et leurs handlers : `?string $edition = null`. Une édition que le module du jeu ne déclare pas lève `UnknownEdition` (nouvelle exception d'application) ;
  - `api/src/Pricing/Application/Query/SetPricingAdmin.php` et `GetSetPricingAdminHandler.php` : nouveau champ `editions` (voir Interfaces). Pour un jeu sans édition déclarée, `editions` vaut `[]` et les autres champs sont identiques à aujourd'hui ;
  - `api/src/Pricing/Presentation/Http/AdminPricingController.php` : `PUT /api/admin/pricing/sets/{setId}/expansion` lit `edition` (facultatif) dans le corps ; `DELETE` le lit dans la requête (`?edition=beta`) ; `UnknownEdition` → 422 `unknown_edition` ; `GET /api/admin/pricing/sets/{setId}` expose `editions` ;
  - `web/src/features/admin/useAdminSetPricing.ts` : `link(expansionId, edition?)` et `unlink(edition?)` ;
  - `web/src/features/admin/AdminSetPricingPage.tsx` : le bloc de lien actuel (expansion, candidats, identifiant libre) devient un composant `ExpansionLinkPanel` du même fichier, rendu une fois pour le groupe principal puis une fois par entrée de `editions`, titré `admin.pricing.editionTitle`. Une version dont la finition a une entrée dans `editions` liste les produits de l'expansion de cette entrée, les autres ceux du lien principal ;
  - `web/src/i18n/fr.json` : `admin.pricing.editionTitle` = « Extension Cardmarket des versions {{finish}} » ;
  - `web/src/api/openapi.json` et `web/src/api/schema.d.ts` régénérés.
- Create :
  - `api/migrations/Version20261231100000.php` :
    - `up` : `ALTER TABLE pricing_set_link ADD edition VARCHAR(16) DEFAULT '' NOT NULL`, suppression de la clé primaire, puis `PRIMARY KEY (set_id, edition)` ;
    - `down` : `DELETE FROM pricing_set_link WHERE edition <> ''`, retour à `PRIMARY KEY (set_id)`, suppression de la colonne ;
  - `api/src/Pricing/Domain/Matching/HeuristicExpansion.php` : la règle du choix d'expansion, extraite de `NameAndOrderMatcher` ;
  - `api/src/Pricing/Application/Command/UnknownEdition.php` ;
  - `api/src/Pricing/Application/Query/EditionLinkView.php` ;
  - `api/tests/Unit/Pricing/Domain/Matching/HeuristicExpansionTest.php`.
- Test : `HeuristicExpansionTest.php`, `NameAndOrderMatcherTest.php`, `tests/Unit/Pricing/Application/Command/RefreshPricesHandlerTest.php`, `ManualLinksHandlersTest.php`, `UnlinkSetExpansionHandlerTest.php`, `tests/Integration/Pricing/DbalSetMarketLinkRepositoryTest.php`, `tests/Functional/Pricing/AdminPricingControllerTest.php`, `web/src/features/admin/AdminSetPricingPage.test.tsx`.

**Interfaces:**
- Produces :
  - `PricingModule::separateEditions(): list<string>` ;
  - `SetMarketLink(string $setId, int $expansionId, MappingOrigin $origin, ?string $edition = null)` ;
  - `MappingStrategy::match(list<PrintingToMatch> $printings, ?SetMarketLink $link, list<PriceMapping> $manual, MarketProductRepository $products, string $game, list<int> $takenExpansions = []): MatchResult` ;
  - `HeuristicExpansion::choose(MarketProductRepository $products, string $game, list<string> $names, int $printingCount, list<int> $taken): ?int` :
    - sans expansion prise : `bestExpansionFor`, exactement comme aujourd'hui ;
    - sinon : `expansionCandidates($game, $names, \count($taken) + 1, $printingCount)`, première expansion non prise ;
    - dans les deux cas, gardée seulement si elle porte au moins `max(1, intdiv(count($names), 2))` noms ;
  - `EditionLinkView(string $edition, ?int $expansionId, ?string $origin, list<ExpansionCandidate> $candidates)` : une entrée par édition déclarée qui a au moins une version dans l'extension, candidats calculés sur les noms de ces versions seulement ;
  - `GET /api/admin/pricing/sets/{setId}` → champ `editions: [{edition, expansionId, origin, candidates}]` en plus des champs actuels ;
  - `PUT /api/admin/pricing/sets/{setId}/expansion` `{expansionId, edition?}` ; `DELETE …/expansion?edition=beta`.
- **`mapSet`, pas à pas :**
  1. Lire les versions, comme aujourd'hui.
  2. Former les groupes : une liste par code de `separateEditions()`, dans l'ordre déclaré, avec les versions de cette finition ; puis le groupe principal (`edition` null) avec toutes les autres.
  3. Pour chaque groupe non vide, dans cet ordre : lien `links->get($setId, $edition)` ; correspondances manuelles gardées restreintes aux versions du groupe ; `match(…, $taken)` ; lien heuristique enregistré, ou retiré s'il est périmé, avec la même règle qu'aujourd'hui et la même `edition` ; l'expansion du résultat, si elle existe, rejoint `$taken`.
  4. Pour une édition déclarée sans aucune version, un lien heuristique qui traîne est retiré, un lien manuel reste.
  5. Un seul `replaceComputed($setId, …)` avec les correspondances de tous les groupes. Le nombre de cartes sans correspondance est la somme des groupes.

  Sans édition déclarée, l'étape 2 donne un seul groupe et l'appel à la stratégie est identique à aujourd'hui (même lien, mêmes manuelles, `$taken` vide).

- [ ] **Step 1: Write the failing tests**
  - `HeuristicExpansionTest` (`InMemoryMarketProductRepository`) :
    - sans expansion prise, le résultat est celui de `bestExpansionFor` ;
    - deux expansions aux mêmes noms et au même nombre de produits, 100 et 200 : `choose(…, [])` donne 100, `choose(…, [100])` donne 200 ;
    - l'expansion restante porte moins de la moitié des noms : null.
  - `NameAndOrderMatcherTest`, `test_a_taken_expansion_is_never_chosen_again`. Les tests existants ne changent pas.
  - `RefreshPricesHandlerTest`, avec un module de test déclaré dans le fichier (code `demo`, `separateEditions()` = `['beta']`, stratégie `NameAndOrderMatcher`) et deux expansions 100 et 200 aux mêmes noms :
    - `test_each_separate_edition_is_mapped_to_its_own_expansion` : les versions `beta` vont dans 100, les normales dans 200 ; deux liens heuristiques sont enregistrés, `beta` → 100 et principal → 200 ;
    - `test_a_manual_edition_link_is_kept_and_its_expansion_not_given_to_the_other_group` : lien manuel `beta` → 200 ; les Beta sont dans 200, les normales dans 100 ;
    - `test_without_separate_edition_the_strategy_is_called_once_as_before` : une stratégie espionne reçoit une seule fois toutes les versions, le lien principal et `[]` ;
    - `test_a_stale_heuristic_edition_link_is_removed_when_the_edition_has_no_version`.
  - `DbalSetMarketLinkRepositoryTest` :
    - un lien principal et un lien `beta` de la même extension coexistent ; `get($setId)` rend le principal, `get($setId, 'beta')` l'autre ;
    - `remove($setId, 'beta')` laisse le principal ; `remove($setId)` laisse le `beta` ;
    - `ofSet` rend le principal puis `beta`.
  - `ManualLinksHandlersTest` et `UnlinkSetExpansionHandlerTest` : une édition non déclarée par le module lève `UnknownEdition` ; une édition déclarée est enregistrée ou retirée sans toucher au lien principal.
  - `AdminPricingControllerTest` :
    - `PUT …/expansion` avec `{"expansionId": 9961, "edition": "beta"}` sur l'extension Pokémon de démonstration → 422 `unknown_edition` ;
    - `GET /api/admin/pricing/sets/{id}` de cette extension → `editions` vaut `[]`.
  - `AdminSetPricingPage.test.tsx`, `it('shows one expansion panel per separate edition and lists the products of the edition')` : la réponse a `link.expansionId` 200 et `editions: [{ edition: 'beta', expansionId: 100, … }]` ; la page montre « Extension Cardmarket des versions Beta » ; la liste de produits d'une version `beta` vient de `GET …/expansions/100/products`, celle d'une version normale de `…/200/products`.
- [ ] **Step 2:** lancer `docker compose exec -T php bin/phpunit tests/Unit/Pricing`, `… tests/Integration/Pricing` et `… tests/Functional/Pricing`, puis `cd web && npx vitest run src/features/admin`. Constater que les nouveaux tests échouent.
- [ ] **Step 3:** implémenter, puis `docker compose exec -T php bin/console doctrine:migrations:migrate -n`.
- [ ] **Step 4:** relancer les mêmes suites et vérifier que tout passe, **y compris tous les tests Pricing existants, sans modification de leurs attentes**. Lancer les vérifications des Global Constraints, puis régénérer l'OpenAPI et les types web.
- [ ] **Step 5:** commit `feat(cotes): éditions séparées par finition, avec un lien d'expansion par édition (neutre)`, avec le trailer.

### Task 7: Cotes Cyberpunk (jeu Cardmarket 23)

**Files:**
- Create :
  - `api/src/Pricing/Domain/Matching/NameGroupMatcher.php`, stratégie neutre :
    - expansion : `$link?->expansionId()`, sinon `HeuristicExpansion::choose(…, $takenExpansions)` sur les noms anglais des versions ;
    - versions regroupées par `ProductName::key($englishName)`, **toutes cartes confondues** ; produits de l'expansion par `productsOf($game, $expansionId, $names)` ;
    - dans un groupe, versions triées par `raritySortOrder`, puis par numéro dans l'ordre naturel (préfixe de lettres, partie numérique comme entier, suffixe : `005A` < `005B` < `144` < `B002`), puis par `printingId` ; produits par identifiant croissant ; appariement un pour un **seulement si les nombres sont égaux**, sinon les `cardId` du groupe sont sans correspondance ;
    - versions à correspondance manuelle et leurs produits écartés avant de compter ;
    - variante `PriceVariant::Foil` si `rarityCode` est dans `$foilRarities`, sinon `Normal` ; origine heuristique ;
    - docblock en anglais : la règle, et pourquoi le numéro départage (une illustration alternative est une autre carte du même nom) ;
  - `api/src/Pricing/Infrastructure/Game/CyberpunkPricing.php` : code `cyberpunk`, `cardmarketGameId()` 23, `separateEditions()` `['beta']`, `mappingStrategy()` `new NameGroupMatcher(foilRarities: ['R', 'E', 'S', 'IO', 'IL', 'IS', 'NR'])`. Taggé `app.pricing_module` par l'autoconfiguration existante ;
  - `api/fixtures/cardmarket/products_23.json` et `price_guide_23.json`, au format des fichiers réels (`version`, `createdAt`, `products` / `priceGuides`, champs `-foil`), noms de `CPD` :

    | Produit | Nom | Expansion | Prix |
    |---|---|---|---|
    | 2330001 | Neon Courier | 9230 (Beta) | `trend` 0,20 |
    | 2330002 | Chrome Fixer | 9230 | `trend-foil` 9,00 |
    | 2330003 | Ripper Clinic | 9230 | `trend-foil` 0,80 |
    | 2330011 | Neon Courier | 9231 (normale) | `trend` 0,10 |
    | 2330012 | Chrome Fixer | 9231 | `trend-foil` 1,50, `trend` 0,01 |
    | 2330013 | Chrome Fixer | 9231 | `trend-foil` 3,00, `trend` 0,01 |
    | 2330014 | Glitch Daemon | 9231 | `trend` 0,05 |
    | 2330015 | Street Samurai | 9231 | `trend-foil` 0,40 |
    | 2330016 | Data Heist | 9231 | `trend-foil` 2,00 |
    | 2330017 | Ripper Clinic | 9231 | `trend-foil` 0,30 |
    | 2330021 | Glitch Daemon | 9232 (promo) | `trend-foil` 5,00 |

    Les champs `avg`, `low`, `avg1`, `avg7` et `avg30` suivent `trend`. Le `trend` à 0,01 de Chrome Fixer piège une lecture du mauvais champ ;
  - `api/tests/Fixtures/cardmarket/cyberpunk/products.json` et `price_guide.json` : extrait **réel** réduit des fichiers du jeu 23, les 26 produits des expansions 6714, 6761, 6718 et 6765 nommés « Adam Smasher - Ender of Legends », « Dexter DeShawn - Off the Grid », « Royce - Psycho on the Edge », « V - Streetkid » et « Mantis Blades », avec leurs entrées de prix. Rien d'autre ;
  - `api/tests/Unit/Pricing/Domain/Matching/NameGroupMatcherTest.php` ;
  - `api/tests/Functional/Pricing/CyberpunkRefreshTest.php`, sur le modèle de `PokemonRefreshTest.php`.
- Modify :
  - `web/e2e/cyberpunk.spec.ts` : partie cotes (Step 1) ;
  - `README.md` : les cotes couvrent les quatre jeux ; `docs/` si une page liste les jeux cotés (vérifier avec `grep -rn "Pokémon" docs/*.md README.md`).
- Test : `NameGroupMatcherTest.php`, `CyberpunkRefreshTest.php`, `cyberpunk.spec.ts` (CI).

**Interfaces:**
- Consumes : tâche 6 (`separateEditions`, `$takenExpansions`, `HeuristicExpansion`, `PrintingToMatch::$number`, lien par édition) ; tâches 3 et 5 (extension `CPD`, finition `beta`, `cyberpunk.spec.ts`).
- Produces :
  - `NameGroupMatcher(list<string> $foilRarities = [])`, qui implémente `MappingStrategy` ;
  - `CyberpunkPricing` (`cyberpunk`, 23).

- [ ] **Step 1: Write the failing tests**
  - `NameGroupMatcherTest`. Les versions sont construites dans le test avec les vrais noms Deckodex (« Adam Smasher: Ender of Legends »…), numéros et raretés ; les produits viennent de l'extrait réel chargé dans `InMemoryMarketProductRepository` ; les `printingId` sont tirés au hasard pour que leur ordre ne coïncide pas avec les numéros.
    - `test_beta_versions_of_ms01_map_to_6714`, groupe Beta de `MS01`, `$taken` vide → expansion 6714 et :

      | Version | Produit | Variante |
      |---|---|---|
      | `001` E | 905088 | Foil |
      | `141` IL | 905229 | Foil |
      | `002` R | 905089 | Foil |
      | `142` IL | 905230 | Foil |
      | `004` R | 905091 | Foil |
      | `143` IL | 905231 | Foil |
      | `005A` R | 905092 | Foil |
      | `005B` R | 905093 | Foil |
      | `144` IL | 905232 | Foil |
      | `025` C | 905113 | Normal |

    - `test_normal_versions_of_ms01_map_to_6761_once_6714_is_taken`, mêmes versions en finition normale, `$taken` = `[6714]` → expansion 6761 et, dans le même ordre, 920398, 920648, 920419, 920649, 920421, 920650, 920422, 920423, 920651, 920463 (Normal pour `025`, Foil pour les autres) ;
    - `test_pre_release_editions_map_to_6718_and_6765` : Beta `001` E, `B002` R (Royce), `011` NR (Mantis Blades) → 6718 : 905037, 905038, 905047, toutes Foil ; puis normales `001`, `002`, `003` avec `$taken` = `[6718]` → 6765 : 920517, 920518, 920519 ;
    - `test_twins_of_the_same_rarity_are_ordered_by_number_not_by_printing_id` : `005B` reçoit 920423 quel que soit l'ordre des `printingId` ;
    - `test_a_name_group_with_a_product_count_mismatch_gets_nothing` : sans la version `144`, ni `005A` ni `005B` n'a de correspondance, et leurs `cardId` sont dans `unmatchedCardIds` ; les autres groupes sont rattachés ;
    - `test_a_manually_mapped_version_and_its_product_are_left_out` : `141` manuellement sur 920648 ; `001` reçoit 920398 ;
    - `test_a_manual_link_is_used_even_if_taken` : lien manuel 6714 pour les normales → mappées dans 6714 ;
    - `test_without_foil_rarities_every_mapping_reads_the_normal_fields`.
  - `CyberpunkRefreshTest` (sources `fixture`) :
    - après synchronisation et suivi de `CPD` et `CPP`, puis `RefreshPrices('cyberpunk')` : lien principal de `CPD` 9231 et lien `beta` 9230, tous deux heuristiques ; lien principal de `CPP` 9232 ;
    - cotes du jour : Beta de `001` 0,20 ; `002` 1,50 ; `007` 3,00 ; Beta de `007` 9,00 ; `003` 0,05 ; `CPP` `001` 5,00 ;
    - `GET /api/admin/pricing/sets/{CPD}` : `editions` contient `beta` avec l'expansion 9230 ;
    - aucune version de `CPD` sans correspondance.
  - `cyberpunk.spec.ts`, après les vérifications du classeur :
    - `refreshPrices('cyberpunk')`, avec le commentaire « Cotes du jour (fichiers de test) : 0,20 + 2 × 3,00 » ;
    - la région « Valeur de la collection » affiche `value-total` `/^6,20\s€$/` ;
    - le panneau « Cote » du zoom de `007` n'affiche plus « Pas encore de cote pour cette version. ».
- [ ] **Step 2:** lancer `docker compose exec -T php bin/phpunit tests/Unit/Pricing/Domain/Matching/NameGroupMatcherTest.php` et `… tests/Functional/Pricing/CyberpunkRefreshTest.php`, et constater les échecs.
- [ ] **Step 3:** implémenter.
- [ ] **Step 4:** relancer ces suites, puis `… tests/Unit/Pricing`, `… tests/Integration/Pricing` et `… tests/Functional/Pricing` en entier, et vérifier que tout passe. Lancer les vérifications des Global Constraints. **Ne pas lancer Playwright** : la CI exécute `cyberpunk.spec.ts`.
  - Contrôle manuel facultatif, sur la pile de dev avec `PRICE_SOURCE=cardmarket` : `bin/console app:pricing:refresh cyberpunk`, puis la page « Cotes » de `MS01` doit montrer 6761 en lien principal et 6714 en lien Beta (spec §5.6). Ne rien commiter de ce qui est téléchargé.
- [ ] **Step 5:** commit `feat(cotes): cotes Cardmarket du Cyberpunk TCG (jeu 23, Beta dans sa propre expansion)`, avec le trailer.
