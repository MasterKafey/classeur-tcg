# Plan 9 — Images par version (Yu-Gi-Oh) : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Chaque version Yu-Gi-Oh (carte + rareté) peut avoir sa propre image, téléchargée depuis Yugipedia. Le classeur et le zoom l'affichent ; à défaut, ils gardent l'image de la carte.

**Architecture:**
- **Catalogue :** nouveau port `PrintingImageSource`, fourni par chaque module de jeu : Yugipedia ou une fixture pour Yu-Gi-Oh, aucun pour Magic. Un job asynchrone `DownloadPrintingImages` suit `DownloadSetImages`.
- **Stockage :** les images vont dans le même `ImageStorage` et sont réencodées en JPEG avec `gd`. Leur état est suivi dans une table `catalog_printing_image`, hors de l'agrégat Card.
- **API et interface :** l'API expose `imageUrl` pour chaque version, et l'interface la préfère à l'image de la carte.

**Tech Stack:** Symfony 8.2 (HttpClient, Messenger), PHP `gd`, Doctrine DBAL, PostgreSQL 17, React/TS, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-22-images-par-version-design.md`, qui fait autorité, dans le cadre de `docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md`.

## Global Constraints

- **Correspondance des raretés :** la table de la conception (§ « Source et nommage ») est reprise telle quelle. Le code Classeur `EA` correspond à Yugipedia `UR` avec le suffixe `-EA` exigé ; tous les autres codes l'interdisent.
- **Choix d'un fichier Yugipedia :**
  - la région est EN, puis EU, puis aucune autre ;
  - l'édition préférée est 1E, puis UE, puis LE, puis sans édition ;
  - les fichiers contenant `-OP` ou `artwork` sont ignorés ;
  - le préfixe de recherche est le nom anglais privé de tout caractère hors `[A-Za-z0-9]`.
- **Respect de Yugipedia :**
  - hôtes `yugipedia.com` (API) et `img.yugipedia.com` (images) uniquement ;
  - au moins 1 s entre deux requêtes à un même hôte Yugipedia ;
  - User-Agent du projet, sans adresse e-mail ;
  - `max_redirects: 0` ;
  - miniature demandée à 420 px (`iiurlwidth=420`).
- **Format des images :**
  - JPEG, 420 px de large au plus, réencodé par `gd`, en refusant toute entrée de plus de 5 Mo ou qui n'est ni PNG ni JPEG ;
  - clé `<game>/<SET>/<fichier>-<RARETÉ>.jpg` ;
  - nom de fichier de 1 à 16 caractères `[A-Za-z0-9-]`, dans `ImageKey` comme dans la route `api_catalog_image` et son OpenAPI.
- **Nouvelles tentatives :**
  - une version sans image dont la tentative date de moins de 7 jours n'est pas retentée par `RefreshTrackedSets` ;
  - le job, lui, retente toute version sans image.
- **CI :** avec `CATALOG_SOURCE=fixture`, aucun appel réseau. La fixture donne une image à DEMO1 006 SCR seulement.
- **Dépôt et rappels :**
  - le dépôt public ne contient aucune image de carte ; la fixture réutilise `fixtures/catalog/yugioh/placeholder.jpg` ;
  - les textes d'interface vont dans `fr.json` ;
  - trailer de commit exactement `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` ;
  - suites PHP lancées par parties ;
  - Playwright jamais en local ;
  - ne jamais changer de branche dans le checkout principal, car la pile de dev le monte.

## Review Focus

1. **Nom avec ponctuation ou accents :** « Number 39: Utopia, Emissary of Light » ou « Kuriboh - Multiply! » doivent donner le bon préfixe Yugipedia. Couvert à la tâche 2, par un test du préfixe.
2. **Plusieurs fichiers pour une même rareté :** les éditions 1E et UE, ou les régions EN et EU, ne choisissent qu'un fichier, selon les préférences. Une image `-EA` n'est jamais prise pour la version UR, et inversement. Couvert à la tâche 2.
3. **Yugipedia en panne ou réponse invalide** (HTML, PNG corrompu, image trop grande) : la version est notée « tentée » et le reste du job continue. Couvert à la tâche 3.
4. **Pagination de `allimages` :** une carte très réimprimée dépasse une page de résultats, et la page suivante est bien lue. Couvert à la tâche 2.
5. **Version qui gagne son image après coup :** le classeur affiche le scan au prochain chargement, et le zoom montre le scan de la version choisie, pas celui de la première. Couvert à la tâche 5.

---

### Task 1: Stockage des images par version et API

**Files:**
- Create: migration `api/migrations/Version<horodatage>.php`, qui crée la table `catalog_printing_image` :
  - `printing_id uuid PRIMARY KEY REFERENCES catalog_printing(id) ON DELETE CASCADE` ;
  - `image_key varchar(64) NULL` ;
  - `attempted_at timestamp(0) with time zone NULL`.
- Create: `api/src/Catalog/Application/Port/PrintingImageRepository.php`, implémenté par `api/src/Catalog/Infrastructure/Persistence/Doctrine/DbalPrintingImageRepository.php`.
- Modify:
  - `api/src/Catalog/Domain/ImageKey.php` ;
  - `api/src/Catalog/Presentation/Http/ImagesController.php` (route et OpenAPI) ;
  - `api/src/Catalog/Application/Query/SetDetail.php` et `GetSetHandler.php` ;
  - `api/src/Catalog/Presentation/Http/SetDetailResponse.php` ;
  - `web/src/api/openapi.json` et `web/src/api/schema.d.ts`, régénérés.
- Test:
  - `api/tests/Unit/Catalog/Domain/ImageKeyTest.php` ;
  - `api/tests/Integration/Catalog/DbalPrintingImageRepositoryTest.php` ;
  - `api/tests/Functional/Catalog/` (détail d'extension et route d'image).

**Interfaces:**
- Produces `PrintingImageRepository` :
  - `attach(PrintingId $id, string $imageKey): void` : met `image_key` et efface `attempted_at` ;
  - `recordAttempt(PrintingId $id, \DateTimeImmutable $at): void` : ne touche pas à une `image_key` existante ;
  - `imageKeysOfSet(SetId $set): array<string, string>`, indexé par l'id de la version ;
  - `printingsWithoutImage(SetId $set): list<PrintingId>` ;
  - `setIdsWithMissingPrintingImages(list<SetId> $sets, \DateTimeImmutable $staleBefore): list<SetId>` : uniquement les extensions du jeu yugioh. Une version sans ligne, ou sans image et dont la tentative est antérieure à `$staleBefore`, compte comme manquante.
- Produces dans `SetDetail` : chaque `SetPrintingView` gagne `imageKey: string|null`. Dans la réponse HTTP, chaque version gagne `imageUrl: string|null`, construit avec le même préfixe que l'image de la carte.

- [ ] **Step 1 :** écrire les tests :
  - `ImageKey` accepte `yugioh/MAMO/h-1a2b3c4d-QCSR.jpg` (16 caractères) et refuse 17 caractères ;
  - `GET /api/catalog/images/yugioh/MAMO/001-EA.jpg` sert un fichier stocké ;
  - le repository passe les scénarios `attach`, `recordAttempt` (sans écraser une image) et `setIdsWithMissingPrintingImages` (tentative récente exclue, ancienne incluse, jeu magic exclu) ;
  - le détail d'une extension renvoie `imageUrl: null` pour une version sans image, et l'URL pour une version avec image.
- [ ] **Step 2 :** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3 :** implémenter, puis régénérer l'OpenAPI et les types web (commandes de `docs/`).
- [ ] **Step 4 :** relancer les tests jusqu'à PASS, puis phpstan, deptrac et cs-fixer.
- [ ] **Step 5 :** commit `feat(catalog): images par version, stockage et API`.

### Task 2: Source Yugipedia (et fixture)

**Files:**
- Create: `api/src/Catalog/Domain/Port/PrintingImageSource.php`.
- Create: `api/src/Catalog/Infrastructure/Game/YuGiOh/YugipediaPrintingImageSource.php`.
- Create: `api/src/Catalog/Infrastructure/Game/YuGiOh/FixturePrintingImageSource.php`.
- Create: `api/src/Catalog/Infrastructure/Game/YuGiOh/YugipediaRarity.php`, la table de correspondance.
- Modify:
  - `api/src/Catalog/Domain/Port/GameModule.php` : ajout de `printingImages(): ?PrintingImageSource` ;
  - `YuGiOhModule` (source choisie par `CATALOG_SOURCE`, comme `YuGiOhSourceSelector`) ;
  - `MagicModule` (renvoie `null`) ;
  - `api/config/services.yaml` ;
  - `api/config/packages/framework.yaml` : client à portée `yugipedia.client`, `base_uri https://yugipedia.com/`, `Accept: application/json` ;
  - le délai par hôte de `ThrottledHttpClient` : 1 s pour `yugipedia.com` et `img.yugipedia.com`.
- Test:
  - `api/tests/Unit/Catalog/Infrastructure/Game/YuGiOh/YugipediaPrintingImageSourceTest.php` (MockHttpClient) ;
  - `YugipediaRarityTest.php` ;
  - `FixturePrintingImageSourceTest.php`.

**Interfaces:**
- Produces `PrintingImageSource::imageUrls(string $setCode, string $englishName, list<RarityCode> $rarities): array<string, string>`.
  - Le résultat est indexé par code de rareté, avec l'URL d'une miniature `https://img.yugipedia.com/...`. Une rareté introuvable est absente du résultat.
  - Lève `ImageUnavailable` si Yugipedia ne répond pas, ou par une réponse illisible.
- Produces `YugipediaRarity::forCode(string $code): ?array{rarity: string, extendedArt: bool}`.

- [ ] **Step 1 :** écrire les tests :
  - préfixe `Number39UtopiaEmissaryofLight` pour « Number 39: Utopia, Emissary of Light » ;
  - pour les noms de `DarkMagicianthePharaohsServant` (liste réelle ci-dessous), `UR` donne `…-MAMO-EN-UR-1E.png`, `EA` donne `…-MAMO-EN-UR-1E-EA.png` et `GMR` donne `…-MAMO-EN-GMR-1E.png`. `STR` est absent ;
  - un fichier EU n'est retenu que sans EN, et un fichier `-UE-OP` n'est jamais retenu ;
  - une réponse avec `continue` déclenche une deuxième requête qui porte `aicontinue` ;
  - `prop=imageinfo&iiurlwidth=420` est demandé en une seule requête pour tous les fichiers retenus (`titles` séparés par `|`), et c'est `thumburl` qui est renvoyée ;
  - HTTP 500 ou JSON invalide → `ImageUnavailable` ;
  - la fixture renvoie `file://…/placeholder.jpg` pour (`DEMO1`, carte de DEMO1 006, `SCR`) et rien d'autre.

  Liste réelle des fichiers de `DarkMagicianthePharaohsServant`, relevée le 2026-12-22 :

  ```
  DarkMagicianthePharaohsServant-DA01-AE-UE-OP-EA.png
  DarkMagicianthePharaohsServant-LOCH-JP-UR-EA.png
  DarkMagicianthePharaohsServant-MADU-EN-VG-EA.png
  DarkMagicianthePharaohsServant-MAMO-EN-GMR-1E.png
  DarkMagicianthePharaohsServant-MAMO-EN-UE-OP.png
  DarkMagicianthePharaohsServant-MAMO-EN-UR-1E-EA.png
  DarkMagicianthePharaohsServant-MAMO-EN-UR-1E.png
  DarkMagicianthePharaohsServant-MAMO-EU-UE-OP.png
  ```

- [ ] **Step 2 :** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3 :** implémenter.
  - Motif d'un fichier : `/^<prefixe>-<SET>-(EN|EU)-<RARETÉ>(?:-(1E|UE|LE))?(-EA)?\.(png|jpg)$/i`, après exclusion de `-OP` et de `artwork`.
  - La fixture prend la carte par son nom anglais dans `DEMO1.json`.
- [ ] **Step 4 :** relancer les tests jusqu'à PASS, puis phpstan et deptrac (le port est dans le Domain et les adaptateurs dans l'Infrastructure).
- [ ] **Step 5 :** commit `feat(catalog): source Yugipedia des images par version`.

### Task 3: Réencodage JPEG et job de téléchargement

**Files:**
- Modify: `api/Dockerfile`, pour ajouter `gd` à `install-php-extensions` (toutes les cibles, dev comprise).
- Create:
  - `api/src/Catalog/Application/Port/ImageConverter.php` ;
  - `api/src/Catalog/Infrastructure/Image/GdImageConverter.php` ;
  - `api/src/Catalog/Application/Command/DownloadPrintingImages.php` et son handler.
- Modify:
  - `HttpImageFetcher` : nouvelle méthode `fetchAny(string $url): string`, qui applique les mêmes contrôles (schéma, taille, pas de redirection, `file://` limité aux fixtures) mais accepte PNG ou JPEG ;
  - `SyncSetContentHandler` et `RefreshTrackedSetsHandler` : dispatch du nouveau job ;
  - le routage Messenger (async).
- Test:
  - `api/tests/Unit/Catalog/Infrastructure/Image/GdImageConverterTest.php` (PNG 800 px → JPEG 420 px ; JPEG 300 px gardé à 300 px ; octets invalides → `ImageUnavailable`) ;
  - `api/tests/Unit/Catalog/Application/Command/DownloadPrintingImagesHandlerTest.php` ;
  - le test existant de `RefreshTrackedSetsHandler`.

**Interfaces:**
- Consumes : Task 1 (`PrintingImageRepository`) et Task 2 (`GameModule::printingImages()`, `PrintingImageSource`).
- Produces :
  - `ImageConverter::toJpeg(string $bytes, int $maxWidth): string`, qui lève `ImageUnavailable` ;
  - `DownloadPrintingImages(string $setId)`.
- Comportement du handler :
  - ne fait rien pour un jeu sans `printingImages()` ;
  - pour chaque carte ayant au moins une version sans image, fait un appel à `imageUrls` avec ces seules raretés ;
  - pour chaque URL : récupère les octets, les convertit, les stocke sous `<game>/<SET>/<ImageFileName>-<RARETÉ>.jpg`, puis appelle `attach` ;
  - toute rareté absente ou en échec est notée `recordAttempt`, et le job continue ;
  - une carte sans nom anglais est notée tentée.
- Dispatch :
  - `SyncSetContentHandler` envoie le job après `DownloadSetImages` ;
  - `RefreshTrackedSetsHandler` l'envoie pour `setIdsWithMissingPrintingImages(trackedReadySetIds, now − 7 jours)`.

- [ ] **Step 1 :** écrire les tests (conversion ; handler avec des fakes : une rareté trouvée attachée, une absente tentée, une conversion en échec tentée puis la suivante traitée, jeu Magic ignoré ; Refresh dispatch).
- [ ] **Step 2 :** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3 :** implémenter, puis reconstruire l'image de dev (`docker compose build php worker`, puis `up -d`) pour avoir `gd`. Vérifier avec `php -m | grep gd`.
- [ ] **Step 4 :** lancer les tests Unit et Integration (Catalog), puis phpstan, deptrac et cs-fixer.
- [ ] **Step 5 :** commit `feat(catalog): téléchargement des images par version`.

### Task 4: Interface — tuile et zoom

**Files:**
- Modify:
  - `web/src/features/binder/binderFilters.ts` (type `Printing`) ;
  - `BinderGrid.tsx` ;
  - `CardZoom.tsx` ;
  - `testData.ts`.
- Test: `web/src/features/binder/BinderGrid.test.tsx` et `CardZoom.test.tsx`.

**Interfaces:**
- Consumes `printing.imageUrl: string | null` (Task 1, types régénérés).

- [ ] **Step 1 :** écrire les tests :
  - en vue par version, la tuile d'une version avec `imageUrl` affiche cette image. Elle n'a pas d'attribut `data-label`, mais garde sa classe `fx-…` ;
  - une version sans `imageUrl` affiche l'image de la carte, avec son `data-label` ;
  - en vue par carte, la tuile affiche l'image de la carte ;
  - le zoom affiche l'image de la version choisie, et passe à celle d'une autre version quand on la choisit. Une version sans image propre affiche l'image de la carte.
- [ ] **Step 2 :** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** lancer `npm run lint`, `npx tsc --noEmit` et `npx vitest run`, puis vérifier que tout passe.
- [ ] **Step 5 :** commit `feat(web): image propre de chaque version au classeur et au zoom`.

### Task 5: e2e, documentation et vérification sur la pile de dev

**Files:**
- Modify: `web/e2e/catalog.spec.ts`, ou un nouveau `web/e2e/printing-images.spec.ts` : DEMO1, filtre sur la rareté SCR, la tuile de 006 affiche une image dont l'URL finit par `006-SCR.jpg`.
- Modify: `docs/` (glossaire ou README du catalogue : source Yugipedia, règle de nouvelle tentative).
- Modify: `docs/superpowers/plans/2026-12-22-plan-9-reste-a-faire.md`, créé avec les points mineurs.

- [ ] **Step 1 :** écrire le parcours e2e. Il ne tourne qu'en CI.
- [ ] **Step 2 :** sur la pile de dev, lancer `bin/console app:catalog:sync-set` (synchronisation forcée) pour MAMO, attendre le worker, puis contrôler en SQL le nombre de versions EA avec image. Noter ce nombre dans le rapport ; aucun seuil n'est exigé.
- [ ] **Step 3 :** commit `test(e2e): image propre d'une version ; docs`.

## Amendements

- 2026-12-22 : Yugipedia refuse `iiurlwidth` (403 `thumbsize-blocked`) ; on télécharge l'original (`iiprop=url`) et gd le réduit à 420 px. Ne pas remettre `iiurlwidth` (remplace toute mention de `iiurlwidth=420` ci-dessus).
- 2026-12-22 : la tuile utilise l'image de la version montrée, quel que soit le regroupement (en vue par carte, la version montrée est celle de la rareté filtrée, sinon la plus rare possédée) ; sans image propre, image de la carte et `data-label` (remplace la restriction à la vue par version ci-dessus).
- 2026-12-22 : les originaux par version (PNG GMR de 5,6 à 8,5 Mo, 1475 x 2191) dépassaient le plafond de 5 Mo : `HttpImageFetcher::fetchAny` a son propre plafond de 15 Mo (`fetch` des images de carte reste à 5 Mo) ; la liste `allimages` demande `aiprop=size` et écarte, avant tout téléchargement, les fichiers de plus de 15 Mo ou de plus de 8 000 000 de pixels (absents du résultat : tentative enregistrée, rien téléchargé) ; `GdImageConverter` refuse au-delà de 8 000 000 de pixels (mémoire du worker, 128 Mo) ; le préfixe de liste est `<Nom>-<SET>-` (une requête par carte) ; le zoom ouvert depuis une tuile sélectionne la version de cette tuile.
