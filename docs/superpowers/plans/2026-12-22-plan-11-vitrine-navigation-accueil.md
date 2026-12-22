# Plan 11 : vitrine, navigation et Accueil (plan d'implémentation)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** premier des trois plans de la vitrine. Il livre :
- la nouvelle barre de navigation, avec la page active, le menu Compte et le menu mobile ;
- le fil d'Ariane, à la place des liens de retour ;
- l'Accueil en vitrine : tes trois meilleures cartes en éventail, tes chiffres, le graphe de valeur et tes extensions ;
- l'API `GET /api/collection/showcase`.

**Architecture :**
- **API :** une requête `GetShowcase` (contexte Collection) combine trois sources, chacune en une seule requête SQL, sans N+1 :
  - les quantités possédées (`HoldingRepository::quantitiesByPrinting`) ;
  - les cotes (`GetLatestPrices`, contexte Pricing) ;
  - une nouvelle requête Catalog, `GetPrintingDisplays`, qui donne l'affichage de chaque version.
  Le classement se fait en PHP.
- **Web :**
  - nouveaux composants `TopNav`, `Breadcrumbs` et `CardFan` ;
  - `AppShell` utilise `TopNav` ;
  - `DashboardPage` reçoit un bandeau vitrine.

**Tech Stack :** Symfony 8.2 / PHP 8.5 (hexagonal, QueryBus, DBAL, Nelmio OpenAPI), React 19 / TypeScript, Vitest, Playwright (CI seulement).

**Spec :** `docs/superpowers/specs/2026-12-22-vitrine-design.md`. Sections concernées : Navigation, Accueil, Ordre de rareté, Données utilisées, API (`showcase` seulement), Aspect, et Libellés e2e qui changent.

## Global Constraints

- **Accueil, choix des meilleures :** trois cartes **différentes**, chacune représentée par sa meilleure version possédée.
  - Une version est possédée quand la somme de ses quantités, toutes langues confondues, vaut au moins 1.
  - Seules les versions avec une image comptent : celle de la version, sinon celle de la carte.
- **Ordre de classement des versions :**
  1. les versions avec une cote passent avant les versions sans cote ;
  2. cote décroissante ;
  3. rareté décroissante selon `catalog_rarity.sort_order`, une rareté sans ordre valant 900 ;
  4. numéro de carte croissant, comparé comme texte ;
  5. identifiant de version croissant, pour un ordre déterministe.
- **Cote d'une version :** la même règle que la valeur de la collection, c'est-à-dire la `reference` de `PriceView` renvoyée par `GetLatestPrices`.
- **Forme de la réponse :** `GET /api/collection/showcase` renvoie `{ "cards": [ { printingId, setId, setCode, setName, number, names, rarity, imageUrl, priceCents } ] }`.
  - La liste contient de 0 à 3 éléments.
  - `imageUrl` suit la même forme relative que le détail d'une extension (`/api/catalog/images/...`).
  - `priceCents` peut être `null`.
  - Une session est requise : sans elle, la réponse est 401 au format problem+json, comme les autres routes Collection.
- **Barre du haut :**
  - logo et « Classeur » forment un lien vers `/` ;
  - les liens sont des `NavLink` : « Accueil » (actif seulement sur `/`), « Extensions » (actif sur `/extensions` et ses sous-pages), « Compte » (`/compte`) et, pour un admin, « Administration » (actif sur `/admin/*`) ;
  - la page active est en couleur `--ink`, soulignée d'or (`--gold`), avec `aria-current="page"`. Les autres liens sont en `--muted`, sans soulignement.
- **Menu Compte :**
  - un bouton à côté du lien « Compte », de libellé accessible « Menu du compte », avec `aria-expanded` et `aria-haspopup="menu"` ;
  - il ouvre un menu contenant « Mon compte » (lien vers `/compte`) et « Se déconnecter » (bouton) ;
  - le menu se ferme par Échap, qui rend le focus au bouton, et par un clic à l'extérieur.
- **Mobile (moins de 640 px) :**
  - seuls le logo et un bouton « Menu » (`aria-expanded`) restent visibles ;
  - ce bouton ouvre un panneau avec tous les liens et « Se déconnecter » ;
  - aucun défilement horizontal à 375 px.
- **Fil d'Ariane :**
  - `nav` avec `aria-label="Fil d'Ariane"`, contenant une liste ordonnée ;
  - le dernier élément n'est pas un lien et porte `aria-current="page"` ;
  - sur la page d'une extension : « Extensions › <nom> » ;
  - sur la page des cotes d'une extension : « Administration › Catalogue › <code> <nom> » ;
  - il remplace les liens « ← Mes extensions » et « ← Catalogue », qui disparaissent.
- **Libellés :**
  - « Mes extensions » devient « Extensions » dans la barre, mais le titre de page `h1` reste « Mes extensions » ;
  - « Mon compte » devient « Compte » dans la barre ;
  - les tests e2e concernés (`web/e2e/*.ts`) sont mis à jour dans la même tâche.
- **Couleurs :** uniquement les jetons de `web/src/styles/tokens.css`. Un jeton nouveau doit être défini en clair et en sombre.
- **Composants de chargement (plan 10) :** `Loading`, `Skeleton`, l'anti-flash de 150 ms et `BusyButton` restent utilisés pour tout état de chargement.
- **Mouvements réduits :** aucune animation ni transition. Les règles d'animation vont dans `loading.css` ou dans une feuille testée de la même façon, avec le bloc `prefers-reduced-motion` en dernier.
- **Rappels :**
  - textes d'interface dans `fr.json` ;
  - commentaires de code en anglais ;
  - trailer exactement `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` ;
  - Playwright jamais en local ;
  - suites PHP lancées par parties ;
  - ne jamais changer de branche dans le checkout principal (branche `vitrine`).

## Review Focus

1. **Collection avec des centaines de versions possédées dont aucune n'a de cote :** le classement retombe sur la rareté puis le numéro, sans erreur. Couvert à la tâche 1.
2. **Une carte possédée en trois versions avec les trois meilleures cotes :** elle n'apparaît qu'une fois, dans sa meilleure version, et les places suivantes vont à d'autres cartes. Couvert à la tâche 1.
3. **Le menu Compte au clavier :** Tab atteint le bouton, Entrée l'ouvre, le focus va au premier élément, Échap le ferme et rend le focus au bouton. Couvert à la tâche 2.
4. **Sous-pages :** « Extensions » reste actif sur `/extensions/:setId`, et « Accueil » n'est pas actif sur les autres pages. Couvert à la tâche 2.
5. **Accueil avec 0, 1 ou 2 cartes possédées :** l'invitation « Ton classeur est vide » s'affiche avec 0 carte, et l'éventail montre seulement les cartes existantes avec 1 ou 2. Couvert à la tâche 3.

---

### Task 1 : API `GET /api/collection/showcase`

**Files:**
- Create :
  - `api/src/Catalog/Application/Query/GetPrintingDisplays.php` et `GetPrintingDisplaysHandler.php`, `PrintingDisplayView.php` ;
  - une méthode de lecture DBAL sur le dépôt Catalog adéquat (`CardRepository` ou un nouveau port de lecture, au choix de l'implémenteur, en respectant deptrac) ;
  - `api/src/Collection/Application/Query/GetShowcase.php`, `GetShowcaseHandler.php`, `ShowcaseCardView.php` ;
  - `api/src/Collection/Presentation/Http/ShowcaseController.php` et `ShowcaseResponse.php` ;
  - les tests unitaires du handler, le test d'intégration de la lecture DBAL et le test fonctionnel `api/tests/Functional/Collection/ShowcaseTest.php`.
- Modify : `web/src/api/openapi.json` et `web/src/api/schema.d.ts` (régénérés comme d'habitude), plus un alias dans `web/src/api/types.ts` si c'est l'usage.

**Interfaces:**
- `GetPrintingDisplays(list<string> $printingIds)` renvoie `array<string, PrintingDisplayView>`, indexé par identifiant de version.
  - `PrintingDisplayView` contient : `printingId`, `cardId`, `setId`, `setCode`, `setName`, `game`, `number`, `names` (`array<string,string>`), `rarity` (code), `raritySortOrder` (`int`, 900 si nul), `imageKey` (`?string`, celui de la version, sinon celui de la carte).
  - L'ensemble tient en une seule requête SQL.
- `GetShowcase(string $userId)` renvoie `list<ShowcaseCardView>`, au plus trois.
  - `ShowcaseCardView` contient : `printingId`, `setId`, `setCode`, `setName`, `number`, `names`, `rarity`, `imageKey`, `priceCents` (`?int`).
- `ShowcaseResponse::fromViews` construit `imageUrl` en faisant `'/api/catalog/images/' . imageKey`, avec le même préfixe que `SetDetailResponse`.

- [ ] **Step 1 :** écrire les tests unitaires de `GetShowcaseHandler`, avec des faux pour les ports et le QueryBus.
  - `test_ranks_priced_before_unpriced_then_price_desc` ;
  - `test_one_entry_per_card_using_its_best_printing` : une carte en trois versions aux trois meilleures cotes donne une seule entrée ;
  - `test_unpriced_fall_back_to_rarity_then_number` : avec un ordre de rareté GMR 90, UR 40 et C 10, et les numéros « 002 » et « 010 » ;
  - `test_ignores_printings_without_image_and_zero_quantity` ;
  - `test_at_most_three_and_empty_when_nothing_owned` ;
  - `test_quantity_summed_across_languages` : 1 en FR et 0 en EN, la version compte.
- [ ] **Step 2 :** écrire le test d'intégration DBAL de `GetPrintingDisplays`. Il doit couvrir :
  - l'image de la version prioritaire sur celle de la carte ;
  - `sort_order` nul qui donne 900 ;
  - `names` décodé ;
  - un identifiant inconnu absent du résultat.
- [ ] **Step 3 :** écrire le test fonctionnel `ShowcaseTest`. Il doit couvrir :
  - 401 sans session ;
  - `{"cards":[]}` sans collection ;
  - avec des holdings et des cotes en base, l'ordre et la forme exacte, dont `imageUrl` et `priceCents` à `null` ;
  - un autre utilisateur ne voit pas ces cartes.
- [ ] **Step 4 :** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 5 :** implémenter. La route est `#[Route('/api/collection/showcase', name: 'api_collection_showcase', methods: ['GET'])]`, avec les attributs OpenAPI dans le style de `ProgressController`.
- [ ] **Step 6 :** lancer les suites `tests/Unit` (Catalog et Collection), `tests/Integration/Catalog`, `tests/Functional/Collection`, puis phpstan, deptrac (les deux configurations CI) et cs-fixer. Régénérer l'OpenAPI et les types, puis lancer `npx tsc --noEmit` dans `web/`.
- [ ] **Step 7 :** commit `feat(collection): API vitrine, les trois plus belles cartes`.

### Task 2 : barre de navigation, menu Compte, menu mobile, fil d'Ariane

**Files:**
- Create :
  - `web/src/components/nav/TopNav.tsx` ;
  - `web/src/components/nav/AccountMenu.tsx` ;
  - `web/src/components/nav/Breadcrumbs.tsx` ;
  - `web/src/styles/nav.css`, importé comme `app.css` ;
  - les tests `web/src/components/nav/*.test.tsx`.
- Modify :
  - `web/src/app/AppShell.tsx`, qui utilise `TopNav` ;
  - `web/src/features/binder/BinderPage.tsx`, où le lien `catalog.back` est remplacé par `Breadcrumbs` ;
  - `web/src/features/admin/AdminSetPricingPage.tsx`, où le lien `admin.pricing.back` est remplacé par `Breadcrumbs` ;
  - `web/src/i18n/fr.json` : `nav.sets` vaut « Extensions », `nav.account` vaut « Compte », et on ajoute `nav.accountMenu` (« Menu du compte »), `nav.myAccount` (« Mon compte »), `nav.menu` (« Menu ») et `nav.breadcrumb` (« Fil d'Ariane ») ; les clés de retour devenues inutiles sont supprimées ;
  - les tests existants touchés (`AppShell.test.tsx` et ceux qui cherchent les liens de retour) ;
  - les tests e2e :
    - `web/e2e/auth.spec.ts` et `csp.spec.ts` : le lien « Mon compte » devient « Compte » ;
    - `web/e2e/catalog-helpers.ts` : le lien « Mes extensions » devient « Extensions », le titre reste « Mes extensions » ;
    - la déconnexion passe par le menu (« Menu du compte » puis « Se déconnecter ») dans `catalog-helpers.ts` et `auth.spec.ts` ;
    - `admin.spec.ts` : vérifier les liens « Catalogue », dans les onglets d'administration et le fil d'Ariane, en évitant les doublons en mode strict (utiliser `exact` ou limiter la recherche à la bonne zone).

**Interfaces:**
- `<Breadcrumbs items: { label: string; to?: string }[] />` : le dernier élément n'a pas de `to` et reçoit `aria-current="page"`.
- `<TopNav />` lit `useSession()` pour savoir si l'utilisateur est admin et pour la déconnexion. Après la déconnexion, la redirection vers `/connexion` reste celle d'aujourd'hui.

- [ ] **Step 1 :** écrire les tests.
  - **Lien actif :** sur `/extensions/abc`, le lien « Extensions » porte `aria-current="page"` et « Accueil » ne le porte pas. Sur `/`, seul « Accueil » le porte.
  - **Administration :** le lien est absent pour un non-admin et présent pour un admin.
  - **Menu Compte :** il s'ouvre au clic et au clavier, et `aria-expanded` passe à `true`. Le focus va sur « Mon compte ». Échap ferme le menu et rend le focus au bouton. Un clic à l'extérieur le ferme. « Se déconnecter » appelle la déconnexion puis redirige vers `/connexion`.
  - **Menu mobile :** le bouton « Menu » bascule le panneau, qui contient tous les liens. Le test porte sur la présence et sur `aria-expanded` ; la mise en page CSS n'est pas testée.
  - **Fil d'Ariane :** le rendu est correct, avec des liens sauf pour le dernier élément, qui porte `aria-current`. La page d'une extension affiche « Extensions › <nom> » et n'a plus de lien « ← Mes extensions ». La page des cotes affiche « Administration › Catalogue › … ».
- [ ] **Step 2 :** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** lancer `npm run lint`, `npx tsc --noEmit` et `npx vitest run`. Ensuite, chercher dans `web/e2e/*.ts` chaque libellé de lien et de bouton modifié, et confirmer que chaque sélecteur résout un seul élément.
- [ ] **Step 5 :** commit `feat(web): barre de navigation, menu Compte et fil d'Ariane`.

### Task 3 : Accueil en vitrine

**Files:**
- Create :
  - `web/src/components/CardFan.tsx` et son test ;
  - `web/src/features/dashboard/useShowcase.ts` ;
  - `web/src/features/dashboard/ShowcaseHero.tsx` et son test ;
  - les styles dans `web/src/features/dashboard/dashboard.css` ; l'animation de survol de l'éventail va dans `loading.css`, ou dans une feuille couverte par le test des mouvements réduits.
- Modify :
  - `web/src/features/dashboard/DashboardPage.tsx`, qui reçoit le bandeau vitrine et les chiffres ;
  - `web/src/i18n/fr.json`, avec `dashboard.showcase.*`.

**Interfaces:**
- Consomme la tâche 1 : `GET /api/collection/showcase`. Le type vient de `schema.d.ts`.
- `<CardFan images: { src: string; alt: string }[]; size?: 'sm' | 'md' | 'lg' />` :
  - de 0 à 3 images ; avec 3, celle du centre est l'image d'indice 0 (la meilleure) ;
  - inclinaisons −10°, 0° et +10°, celle du centre au premier plan ;
  - avec 1 image, elle est seule et droite ; avec 2, inclinaisons −6° et +6° ;
  - plan 12 le réutilisera pour les couvertures d'extension.
- Nom affiché : `cardName({ names, number }, langue préférée)`, la fonction existante de `binderFilters.ts`. La langue préférée est celle qu'utilise déjà le classeur ; à défaut, `undefined`, ce qui donne l'anglais puis le numéro.

- [ ] **Step 1 :** écrire les tests.
  - **`CardFan` :**
    - 3 images rendent 3 `img` avec leurs `alt`, et la première a la classe du centre ;
    - 2 images donnent la disposition à deux ;
    - 0 image ne rend rien.
  - **`ShowcaseHero` et `DashboardPage` :**
    - avec 3 cartes, l'éventail apparaît avec l'étiquette « Tes plus belles cartes », ainsi que le nom, le code de l'extension et la rareté de la meilleure, et sa cote formatée si elle existe ;
    - avec 0 carte, on voit « Ton classeur est vide » et le lien « Choisir des extensions » vers `/extensions`, sans éventail ;
    - avec 1 carte, une seule image ;
    - pendant le chargement, une zone `Loading` avec une silhouette d'éventail, selon les règles du plan 10 ;
    - en cas d'erreur de l'API vitrine, le bandeau est simplement absent et le reste de l'Accueil s'affiche.
  - **Chiffres :** les cartes possédées sont la somme de `ownedCards` de la progression, la valeur est `totalCents` formaté, et la complétion est la somme de `ownedCards` divisée par la somme de `cardCount`, arrondie au pourcent. Sans extension suivie, aucun chiffre ne s'affiche.
- [ ] **Step 2 :** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3 :** implémenter.
  - Le graphe de valeur et la liste des extensions suivies restent sous le bandeau, en gardant les cartes d'extension actuelles. Le plan 12 les remplacera par les tuiles à couverture.
  - Le bandeau a un fond dégradé fait de jetons : réutiliser `--gold-soft` et `--panel`, ou ajouter un jeton en clair et en sombre.
  - L'éventail est à droite sur ordinateur et au-dessus sur mobile, sans débordement à 375 px.
- [ ] **Step 4 :** lancer `npm run lint`, `npx tsc --noEmit` et `npx vitest run`, puis vérifier les tests e2e qui passent par l'Accueil, en particulier `getByRole('link', { name: 'Accueil', exact: true })` et le texte des cartes d'extension.
- [ ] **Step 5 :** commit `feat(web): Accueil en vitrine, les trois plus belles cartes`.
