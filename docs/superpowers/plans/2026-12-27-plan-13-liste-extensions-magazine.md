# Plan 13 : liste des extensions en magazine (plan d'implémentation)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** deuxième des trois plans de la vitrine. La page « Mes extensions » montre les extensions suivies en grille de tuiles avec une couverture de trois cartes en éventail. L'API `GET /api/collection/followed-sets` gagne `cover`.

**Architecture :**
- **API :**
  - nouvelle requête Catalog `GetSetCovers(setIds, ownedPrintingIds)`, servie par un port `SetCoverReader` en une requête SQL (fonction de fenêtre `ROW_NUMBER() OVER (PARTITION BY set …)`) ;
  - `ListFollowedSetsHandler` (Collection) lit les versions possédées (`HoldingRepository::quantitiesByPrinting`, une requête), demande les couvertures et les ajoute à chaque `FollowedSetView` ;
  - aucun N+1 : trois requêtes au total, quel que soit le nombre d'extensions suivies.
- **Web :**
  - composant `SetTile`, grille `set-tiles` dans `SetsPage` à la place des lignes des extensions suivies ;
  - dos de carte stylisés `CardFanBacks` à côté de `CardFan` ;
  - la recherche et les résultats restent des lignes, plus aérées.

**Tech Stack :** Symfony 8.2 / PHP 8.5 (hexagonal, QueryBus, DBAL, Nelmio OpenAPI), React 19 / TypeScript, Vitest, Playwright (CI seulement).

**Spec :** `docs/superpowers/specs/2026-12-22-vitrine-design.md`. Sections : Liste des extensions, Ordre de rareté, Données utilisées (image, possession), API (`cover` seulement), Aspect, Anti-objectifs.

## Global Constraints

- **Couverture :** au plus trois versions de l'extension qui ont une image, celle de la version (`catalog_printing_image.image_key`), sinon celle de la carte (`catalog_card.image_key`). Une version sans aucune clé est ignorée.
- **Ordre de la couverture :**
  1. les versions possédées avant les autres ;
  2. rareté décroissante, `COALESCE(catalog_rarity.sort_order, 900)` décroissant ;
  3. numéro de carte croissant, comparé comme texte ;
  4. identifiant de version croissant, pour un ordre déterministe.
  Une même carte peut apparaître sous deux versions.
- **Possession :** la somme des quantités de l'utilisateur pour la version, toutes langues confondues, vaut au moins 1.
- **Extension non prête** (statut autre que `ready`) : `cover` vide.
- **Forme :** chaque élément de `GET /api/collection/followed-sets` gagne `cover`, liste obligatoire de 0 à 3 `{ imageUrl: string, rarity: string, number: string }`. `imageUrl` = `/api/catalog/images/` + clé, comme `ShowcaseResponse`. Aucune autre clé ne change. `openapi.json` et `schema.d.ts` sont régénérés.
- **Tuile d'une extension suivie :**
  - couverture en éventail (`CardFan`, images décoratives `alt=""`), ou trois dos stylisés quand `cover` est vide ;
  - le code (en or, `set-row__code`), le nom et le nom du jeu ;
  - la barre de complétion avec « possédées / total » (`ownedCards / cardCount` de `GET /api/collection/progress`) ;
  - le statut (`SetProgress` compact, dont le badge « Prête » reste visible) ;
  - le bouton « Ne plus suivre », discret (`btn ghost`), dans la tuile mais hors du lien.
  - Toute la tuile est cliquable vers `/extensions/:setId` : le lien est étiré sur la tuile (pseudo-élément), pas un lien qui contient le bouton.
- **Libellés et sélecteurs e2e inchangés :** titre « Mes extensions » ; liste « Extensions suivies » dont chaque `listitem` contient le code, le texte « Prête » et un lien dont le nom contient le code ; liste « Résultats de la recherche » avec les boutons « Suivre » / « Ne plus suivre » ; libellé « Rechercher une extension (code ou nom) » ; onglets des jeux.
- **Aspect :** jetons de `tokens.css` uniquement ; coins `--radius`, bordure `--line`, fond `--panel` ; élévation légère au survol et éventail qui s'ouvre légèrement, tous deux désactivés avec `prefers-reduced-motion: reduce`. Pas de défilement horizontal à 375 px.
- **Chargement :** silhouettes de tuiles (avec `CardFanSkeleton`) derrière l'anti-flash existant (`Loading`).
- Textes d'interface dans `fr.json`, commentaires de code en anglais. Trailer de commit : `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Playwright ne tourne qu'en CI.

## Review Focus

1. **Extension prête sans aucune image** (ex. Yu-Gi-Oh! STR, absente de Yugipedia) : `cover` vide, la tuile montre les dos stylisés, sans image cassée. Test : Task 1 (handler), Task 2 (tuile).
2. **Moins de trois versions avec image :** un ou deux éléments, l'éventail à une ou deux cartes. Test : Task 1 (intégration), Task 2.
3. **Versions possédées dans une autre extension, ou possédées à quantité 0 :** elles ne changent pas l'ordre de cette extension. Test : Task 1 (intégration).
4. **Version possédée sans image :** ignorée, la suivante prend sa place. Test : Task 1 (intégration).
5. **Nom d'extension très long à 375 px et navigation au clavier** (Tab atteint le lien puis « Ne plus suivre ») : pas de débordement, ordre de focus logique. Test : Task 2 (vitest sur l'ordre de focus ; la largeur se vérifie à l'œil, dans le rapport).

---

### Task 1 : API `cover` sur les extensions suivies

**Files:**
- Create: `api/src/Catalog/Application/Query/GetSetCovers.php`, `GetSetCoversHandler.php`, `SetCoverView.php`
- Create: `api/src/Catalog/Application/Port/SetCoverReader.php`
- Create: `api/src/Catalog/Infrastructure/Persistence/Doctrine/DbalSetCoverReader.php`
- Modify: `api/config/services.yaml` (alias du port, et alias public dans le bloc `when@test` comme `PrintingDisplayReader`)
- Modify: `api/src/Collection/Application/Query/FollowedSetView.php`, `ListFollowedSetsHandler.php`
- Modify: `api/src/Collection/Presentation/Http/FollowedSetResponse.php`
- Modify: `web/src/api/openapi.json`, `web/src/api/schema.d.ts` (régénérés), fixtures `FollowedSet` des tests web (`cover: []`)
- Test: `api/tests/Integration/Catalog/DbalSetCoverReaderTest.php`, `api/tests/Unit/Collection/Application/Query/ListFollowedSetsHandlerTest.php` (créer ou compléter), `api/tests/Functional/Collection/FollowedSetsTest.php`

**Interfaces:**
- Produces :
  - `final readonly class GetSetCovers { /** @param list<string> $setIds @param list<string> $ownedPrintingIds */ public function __construct(public array $setIds, public array $ownedPrintingIds) }` ; le handler renvoie `array<string, list<SetCoverView>>` indexé par id d'extension (une extension sans couverture est absente) ; ids malformés ignorés (comme `Identifiers`).
  - `final readonly class SetCoverView { public function __construct(public string $printingId, public string $number, public string $rarity, public string $imageKey) }`
  - `interface SetCoverReader { /** @param list<string> $setIds @param list<string> $ownedPrintingIds @return array<string, list<SetCoverView>> */ public function covers(array $setIds, array $ownedPrintingIds): array; }` — une seule requête, extensions `ready` seulement, au plus 3 par extension, ordre des Global Constraints.
  - `FollowedSetView` gagne `public array $cover` (`list<SetCoverView>`, dernier paramètre du constructeur, défaut `[]`).
  - JSON : `cover: [{ imageUrl, rarity, number }]`, propriété requise du schéma `FollowedSetResponse`.

- [ ] **Step 1 : tests d'intégration du lecteur (rouges)**

`DbalSetCoverReaderTest`, sur une extension `ready` construite par les helpers des tests d'intégration Catalog existants (voir `DbalPrintingDisplayReaderTest`) :
- `test_owned_printings_come_first_then_rarer_then_lower_number` : versions 001 (C, possédée), 002 (UR), 003 (SR), 004 (UR) avec images ; possédées = [001] → ordre `001, 002, 004`.
- `test_printing_image_wins_over_card_image_and_printings_without_image_are_skipped` : une version avec image propre renvoie sa clé ; une version possédée sans aucune clé est absente.
- `test_two_printings_of_one_card_may_both_appear`.
- `test_set_not_ready_has_no_cover` (statut `syncing`) et `test_unknown_or_malformed_set_ids_are_ignored`.
- `test_owned_printings_of_another_set_do_not_change_the_order`.
- `test_unknown_rarity_counts_as_900`.

Run: `docker compose exec -T -e APP_ENV=test php vendor/bin/phpunit tests/Integration/Catalog/DbalSetCoverReaderTest.php` — Expected : FAIL (classe absente).

- [ ] **Step 2 : implémenter `SetCoverReader`, `DbalSetCoverReader`, `GetSetCovers(Handler)`, `SetCoverView` et le câblage**

SQL : jointures de `DbalPrintingDisplayReader`, filtre `s.id = ANY(CAST(:sets AS uuid[])) AND s.status = 'ready' AND COALESCE(i.image_key, c.image_key) IS NOT NULL`, rang `ROW_NUMBER() OVER (PARTITION BY s.id ORDER BY (p.id = ANY(CAST(:owned AS uuid[]))) DESC, COALESCE(r.sort_order, 900) DESC, c.number ASC, p.id ASC)`, garder `rang <= 3`. Ordre de comparaison du numéro : `c.number COLLATE "C"` pour une comparaison texte octet par octet, identique à `strcmp`.

Run Step 1 — Expected : PASS.

- [ ] **Step 3 : tests du handler Collection et du fonctionnel (rouges)**

- Unitaire `ListFollowedSetsHandlerTest::test_each_followed_set_carries_its_cover_and_only_positive_holdings_count_as_owned` : `quantitiesByPrinting` renvoie p1 à quantité 2 et p2 à quantité 0 (forme réelle du port, clé `quantity`) → `GetSetCovers` reçoit `ownedPrintingIds = ['p1']` ; la vue de l'extension A porte la couverture renvoyée, celle de B (absente de la réponse) `[]`.
- Unitaire `test_no_holding_still_asks_covers_with_no_owned_printing`.
- Fonctionnel `FollowedSetsTest::test_followed_sets_carry_cover` : DEMO1 prête avec images de démonstration → `cover` de 3 éléments, `imageUrl` commence par `/api/catalog/images/`, clés exactement `imageUrl, rarity, number` ; une extension suivie non prête → `cover: []`.

- [ ] **Step 4 : implémenter `ListFollowedSetsHandler`, `FollowedSetView`, `FollowedSetResponse`**

Une seule lecture des quantités (`quantitiesByPrinting($userId, null)`, garder `quantity > 0`) et un seul `GetSetCovers` pour toutes les extensions suivies. Attribut OpenAPI `cover` : tableau d'objets requis `imageUrl` (exemple `/api/catalog/images/yugioh/MAMO/001.jpg`), `rarity`, `number`, `maxItems: 3`.

Run : les tests des Steps 1 et 3 — Expected : PASS.

- [ ] **Step 5 : contrat et vérifications**

```bash
docker compose exec -T -e APP_ENV=test php bin/console nelmio:apidoc:dump --format=json > web/src/api/openapi.json
cd web && npm run api:types && npx tsc --noEmit && npx vitest run
```
Ajouter `cover: []` aux fixtures `FollowedSet` des tests web que `tsc` signale. Puis, par parties : `tests/Unit`, `tests/Integration/Catalog`, `tests/Functional/Collection`, `composer phpstan`, deptrac (`deptrac.yaml` et `deptrac.contexts.yaml`), php-cs-fixer. Expected : tout vert.

- [ ] **Step 6 : commit** — `feat(api): couverture de trois cartes sur les extensions suivies`

---

### Task 2 : tuiles magazine sur « Mes extensions »

**Files:**
- Create: `web/src/features/catalog/SetTile.tsx`, `web/src/features/catalog/SetTile.test.tsx`
- Modify: `web/src/components/CardFan.tsx` (+ `CardFanBacks`), `web/src/components/CardFan.test.tsx`
- Modify: `web/src/components/loading/Skeleton.tsx` (+ `SetTilesSkeleton`)
- Modify: `web/src/features/catalog/SetsPage.tsx`, `web/src/features/catalog/catalog.test.tsx`
- Modify: `web/src/styles/app.css` (tuiles, lignes de résultats aérées), `web/src/styles/loading.css` (dos `.card-back` partagé avec l'écran de démarrage)
- Modify: `web/src/i18n/fr.json`

**Interfaces:**
- Consumes : `FollowedSet.cover: { imageUrl: string; rarity: string; number: string }[]` (Task 1) ; `useProgress`/`progressBySet` ; `useGames` ; `CardFan`, `CardFanSkeleton` ; `SetProgress`.
- Produces :
  - `export function CardFanBacks({ size }: { size?: CardFanSize })` : trois dos décoratifs (`aria-hidden="true"`), même géométrie que l'éventail à trois, classe `card-back` ;
  - `export function SetTile(props: { set: FollowedSet; gameName: string | undefined; progress: SetProgress | undefined; busy: boolean; working: boolean; unfollowBlocked: boolean; onUnfollow(set: FollowedSet): void })` ;
  - `export function SetTilesSkeleton({ tiles = 3 }: { tiles?: number })`.

- [ ] **Step 1 : tests rouges**

`CardFan.test.tsx` : `test('CardFanBacks : trois dos décoratifs, masqués aux technologies d’assistance')` → trois `.card-back`, conteneur `aria-hidden="true"`, aucun `img`.

`SetTile.test.tsx` :
- `cover` de 3 → trois `img` décoratifs (`alt=""`) dans `.card-fan--3` ; `cover` vide → `CardFanBacks`, aucun `img`.
- le lien a pour nom accessible un texte contenant le code et le nom, et pointe vers `/extensions/<id>` ; le code a la classe `set-row__code` ; le nom du jeu est affiché.
- progression `{ ownedCards: 12, cardCount: 40 }` → texte « 12 / 40 » et barre à `30%` (style `width`) ; progression absente → pas de barre, place réservée.
- statut `syncing` → étapes de `SetProgress` visibles ; `ready` → badge « Prête ».
- le bouton « Ne plus suivre » n'est pas descendant du lien ; `userEvent.tab()` donne le focus au lien puis au bouton ; clic → `onUnfollow(set)` ; `unfollowBlocked` → bouton désactivé.

`catalog.test.tsx` : la liste « Extensions suivies » contient des `listitem` de classe `set-tile` dans un conteneur `set-tiles` ; les tests existants (suivre, ne plus suivre avec confirmation quand on possède des exemplaires, recherche, onglets) restent verts.

Run: `cd web && npx vitest run src/components/CardFan.test.tsx src/features/catalog` — Expected : FAIL.

- [ ] **Step 2 : implémenter `CardFanBacks`, `SetTile`, `SetTilesSkeleton`, et brancher `SetsPage`**

- Section « Extensions suivies » : `<ul className="set-tiles" aria-labelledby=…>` de `SetTile` ; le chargement montre `SetTilesSkeleton` dans `Loading`. Le bouton de la tuile passe par le même `onToggle(set, false)` qu'aujourd'hui, donc la confirmation est conservée.
- Section « Ajouter une extension » : inchangée dans sa structure (`SetRow`), lignes plus aérées.
- `fr.json` : `catalog.ownedOfTotal` = `"{{owned}} / {{total}}"` et `catalog.completion` = `"Complétion"` (libellé accessible de la barre, `aria-hidden` sur la barre elle-même si le texte est présent).
- CSS : `.set-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr)); gap }` ; `.set-tile { position: relative }` ; `.set-tile__link::after { content: ""; position: absolute; inset: 0 }` ; le bouton en `position: relative; z-index: 1` ; focus visible sur la tuile via `.set-tile:has(.set-tile__link:focus-visible)` avec `--focus` ; `.card-back` reprend le dessin de `.splash__face--back` (l'écran de démarrage utilise la même classe, sans changement visuel) ; survol : `translateY(-2px)` et `--shadow`, éventail un peu plus ouvert, les deux sous `@media (prefers-reduced-motion: no-preference)`.

Run Step 1 — Expected : PASS.

- [ ] **Step 3 : vérifications**

```bash
cd web && npm run lint && npx tsc --noEmit && npx vitest run
```
Expected : tout vert. Relire `web/e2e/catalog-helpers.ts` (`followSetUntilReady`) et les specs qui cliquent `followed.getByRole('link', { name: /DEMO1/ })` : les sélecteurs doivent toujours trouver un seul élément. Contrôle visuel sur la pile de dev à 1200 px et 375 px (aucun défilement horizontal), noté dans le rapport.

- [ ] **Step 4 : commit** — `feat(web): extensions suivies en tuiles magazine avec couverture`
