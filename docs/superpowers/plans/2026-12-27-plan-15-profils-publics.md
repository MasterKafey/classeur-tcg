# Profils publics et reprise de la page extension — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rendre la page d'une extension pleine largeur avec un panneau de détail en surimpression et des barres de défilement propres, puis permettre à chacun de rendre son profil public à l'adresse `/u/{pseudo}` (extensions suivies et classeurs en lecture seule, sans valeur ni historique).

**Architecture:** Web d'abord (reprise de la page, sans API). Ensuite Identity gagne un pseudo et un réglage public, puis une requête `FindPublicProfile`. Collection expose deux lectures publiques `/api/profiles/{handle}…` qui réutilisent `ListFollowedSets`, `GetSet`, `GetSetHoldings`, `GetSetCardCounts`. Enfin le site ajoute la section du compte, la page profil et le classeur en lecture seule.

**Tech Stack:** Symfony 8.2 / PHP 8.5 (hexagonal, Doctrine DBAL/ORM XML, QueryBus, Nelmio OpenAPI, RateLimiter), Postgres 17, React 19 / TS / Vite, TanStack Query, Vitest, Playwright (CI seulement).

**Spec:** `docs/superpowers/specs/2026-12-27-profils-publics-design.md`

## Global Constraints

- Point de rupture : 900 px. Gouttière de la page d'une extension : 24 px (16 px sous 900 px), plus de largeur maximale.
- Panneau de détail ≥ 900 px : `position: fixed`, à droite, sous la barre du haut, environ 380 px, ombre ; non modal, pas de fond assombri ; la grille ne se resserre plus. Sous 900 px : tiroir modal du bas inchangé.
- Colonne de résumé : pas de défilement propre ; collante seulement si elle tient dans la hauteur de l'écran. Panneau : `overscroll-behavior: contain`. Barres fines partout : `scrollbar-width: thin` + `scrollbar-color` depuis des jetons, équivalent `::-webkit-scrollbar`, en clair et en sombre.
- Pseudo : 3 à 30 caractères, `^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$`, pas de `--`. Réservés : `admin`, `api`, `compte`, `extensions`, `connexion`, `inscription`, `u`, `moi`, `classeur`, `aide`, `support`. Repli : `collectionneur`. Collision : suffixe `-2`, `-3`…
- `profile_public` défaut `false`. Pseudo abandonné : libre immédiatement.
- Limiteurs : `handle_change` 10 par heure par compte ; `public_profile` 120 par minute par IP ; 429 au-delà.
- Profil privé, pseudo inconnu, compte non confirmé ou bloqué, extension non suivie : **404 identique** (`not_found`, même corps). Le propriétaire connecté voit son profil même privé.
- Jamais exposé publiquement : e-mail, valeur, cotes, historique de valeur, lots/historique des saisies, corrections de noms, administration. Aucune écriture depuis la vue publique.
- Images de cartes `/api/catalog/images/…` publiques ; aucune autre route catalogue, prix, valeur, lots ou corrections ouverte.
- Libellés e2e existants inchangés : « Ajout rapide », dialogue « Ajout rapide », « Cartes à ajouter », liste « Cartes », `data-testid="card-number"`, « Manquante », « ×N », liste « Versions », « Fermer », Échap.
- Textes dans `fr.json`, commentaires en anglais, jetons CSS uniquement ; OpenAPI régénérée (`docker compose exec -T -e APP_ENV=test php bin/console nelmio:apidoc:dump --format=json > web/src/api/openapi.json` puis `cd web && npm run api:types`) ; Deptrac vert ; trailer `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Jamais de Playwright en local ; suites PHP lancées par parties.

## Review Focus

1. Un visiteur sans session sur un classeur public dont une carte n'a pas d'image : la tuile garde son dos de carte, pas d'erreur 401 sur les images (test Task 4 : `/api/catalog/images/…` répond sans session).
2. Profil public dont le propriétaire ne suit aucune extension, ou suit une extension pas encore prête : page « Aucune extension pour l'instant » / tuile avec son statut, classeur public d'une extension non prête répond 404 (test Task 4).
3. Le propriétaire change de pseudo pendant qu'un visiteur a la page ouverte : l'ancienne adresse donne la page « n'existe pas ou n'est pas public » au rechargement (test Task 4 : ancien pseudo → 404).
4. Fenêtre redimensionnée de part et d'autre de 900 px avec le panneau ouvert : passage surimpression ↔ tiroir sans verrou de défilement resté posé, même carte (test Task 1).
5. Nom affiché avec accents, emoji ou uniquement des symboles (« ★★★ ») à l'inscription et dans la migration : pseudo valide (`collectionneur` en repli), jamais d'erreur 500 (tests Task 2).

---

### Task 1: Page d'extension pleine largeur, panneau en surimpression, barres de défilement

**Files:**
- Modify: `web/src/features/binder/binder.css` (retirer la largeur maximale de `main` via `:has(.binder)`, gouttières, `.binder-layout--panel` à 3 colonnes supprimé, aside sans `overflow-y`/`max-height`)
- Modify: `web/src/components/SidePanel.tsx`, `web/src/styles/app.css` (panneau non modal en `position: fixed`)
- Modify: `web/src/styles/tokens.css` (jetons `--scrollbar-thumb`, `--scrollbar-track` clair et sombre), `web/src/styles/app.css` (règles globales de barres)
- Create: `web/src/hooks/useFitsViewport.ts`
- Modify: `web/src/features/binder/BinderSidebar.tsx` (classe `binder-side--sticky` quand la colonne tient)
- Modify: `web/src/features/binder/BinderPage.tsx` (plus de classe `binder-layout--panel`)
- Test: `web/src/hooks/useFitsViewport.test.ts`, `web/src/features/binder/BinderPage.test.tsx`, `web/src/components/SidePanel.test.tsx`

**Interfaces:**
- Produces: `useFitsViewport(ref: RefObject<HTMLElement | null>, offset?: number): boolean` — vrai si `ref.current.offsetHeight + offset <= window.innerHeight`, recalculé sur `resize` et via `ResizeObserver` quand disponible.
- Produces: `BinderPage` garde sa signature ; le panneau reste rendu par `CardZoom` → `SidePanel` (props inchangées).

- [ ] **Step 1: Tests en échec**
  - `useFitsViewport.test.ts` : `it('vrai quand l’élément tient dans la fenêtre')` (offsetHeight 500, innerHeight 800 → true) ; `it('faux quand il dépasse, et se met à jour au redimensionnement')` (offsetHeight 900 → false ; innerHeight 1000 puis `resize` → true).
  - `BinderPage.test.tsx` : `it('le panneau ouvert ne resserre plus la grille')` → après ouverture d'une carte à 1280 px, `.binder-layout` n'a pas la classe `binder-layout--panel` et le panneau a la classe `side-panel--overlay`.
  - `BinderPage.test.tsx` : `it('la colonne de résumé est collante seulement si elle tient')` → avec `offsetHeight` mocké à 600 et `innerHeight` 800 : `aside.binder-side` a `binder-side--sticky` ; à 1200 : non.
  - `SidePanel.test.tsx` : `it('en mode non modal, le panneau est en surimpression sans fond assombri')` → classe `side-panel--overlay`, aucun `.side-panel-backdrop`, `document.body.style.overflow === ''`.
  - `BinderPage.test.tsx` (Review Focus 4) : `it('passer de 1280 à 375 puis 1280 panneau ouvert ne laisse pas de verrou')` → même titre de carte, `body.style.overflow` `hidden` à 375 puis `''` à 1280.
- [ ] **Step 2:** `cd web && npx vitest run src/hooks/useFitsViewport.test.ts src/features/binder/BinderPage.test.tsx src/components/SidePanel.test.tsx` → les nouveaux tests échouent.
- [ ] **Step 3: Implémenter**
  - `SidePanel` non modal : classe `side-panel--overlay` ; CSS `position: fixed; top: var(--topnav-h, 72px); right: 0; bottom: 0; width: min(380px, 100vw); overflow-y: auto; overscroll-behavior: contain; box-shadow: var(--shadow); z-index: 30`. Mesurer la hauteur réelle de `.topnav` une fois (variable CSS `--topnav-h` posée sur `:root` par `TopNav` via `ResizeObserver`) si 72 px ne correspond pas.
  - binder.css : `main:has(.binder)` sans `max-width`, `padding-inline: 24px` (16 px sous 900 px) ; `.binder-layout` reste `260px minmax(0, 1fr)` ; `.binder-side` sans `max-height` ni `overflow-y` ; `.binder-side--sticky { position: sticky; top: 16px }` seulement ≥ 900 px.
  - Barres : `html { scrollbar-width: thin; scrollbar-color: var(--scrollbar-thumb) var(--scrollbar-track) }` et `::-webkit-scrollbar { width: 8px; height: 8px }`, pouce arrondi `var(--scrollbar-thumb)`, piste `var(--scrollbar-track)` ; jetons clair (`#c5c9d8` / `transparent`) et sombre (`#2e3552` / `transparent`) dans les trois blocs de thème de tokens.css.
  - Les puces mobiles défilantes horizontalement gardent leur défilement, barre fine.
- [ ] **Step 4:** `cd web && npm run lint && npx tsc --noEmit && npx vitest run` → tout vert.
- [ ] **Step 5:** Vérification visuelle sur la pile de dev (http://localhost:5173, compte manual17192@exemple.fr / perf-check-123456, RVD) à 1280 px, 1600 px et 375 px : pas de grandes marges, panneau par-dessus la grille, une seule barre de défilement sur la page (plus celle du panneau quand il déborde), aucun défilement horizontal à 375 px.
- [ ] **Step 6: Commit** `feat(web): page d'extension pleine largeur, panneau en surimpression et barres fines`

### Task 2: Pseudo et profil public dans Identity

**Files:**
- Create: `api/src/Identity/Domain/Handle.php`, `api/src/Identity/Domain/HandleSuggester.php`, `api/src/Identity/Domain/Exception/InvalidHandle.php`, `api/src/Identity/Domain/Exception/HandleAlreadyUsed.php`
- Modify: `api/src/Identity/Domain/User.php` (champs `handle`, `profilePublic`, méthodes), `api/src/Identity/Domain/Port/UserRepository.php` (`findByHandle`, `handleExists`), repository Doctrine + `User.orm.xml`, `InMemoryUserRepository` des tests
- Modify: `RegisterUserHandler.php` (pseudo initial), `UpdateProfile.php` / `UpdateProfileHandler.php` (`?string $handle`, `?bool $profilePublic`), `AccountController.php` (PATCH /api/me + limiteur), `MeResponse.php` + `SecurityUser.php` (exposer `handle`, `profilePublic`), `IdentityProblemMapper.php`
- Create: `api/migrations/Version20261227100000.php` (colonnes + remplissage des comptes existants + index unique)
- Create: `api/src/Identity/Application/Query/FindPublicProfile.php`, `FindPublicProfileHandler.php`, `PublicProfileView.php`
- Modify: `api/config/packages/rate_limiter.yaml` (`handle_change`)
- Test: `api/tests/Unit/Identity/Domain/HandleTest.php`, `HandleSuggesterTest.php`, `UserTest.php`, `api/tests/Unit/Identity/Application/…UpdateProfileHandlerTest.php`, `…FindPublicProfileHandlerTest.php`, `api/tests/Functional/Identity/AccountTest.php`, `RegistrationTest.php`, `api/tests/Integration/…` migration/repository

**Interfaces:**
- Produces: `final readonly class Handle { public static function fromString(string $value): self; public function toString(): string }` — lève `InvalidHandle` (format, longueur, réservé).
- Produces: `final class HandleSuggester { public static function base(string $displayName): string }` — translittération (`\Transliterator::create('Any-Latin; Latin-ASCII; Lower()')`), tout autre caractère → `-`, tirets fusionnés et rognés, tronqué à 30 ; si invalide ou réservé → `collectionneur`. La collision est résolue par l'appelant : `base`, puis `base-2`, `base-3`… (tronquer la base pour que le suffixe tienne dans 30).
- Produces: `User::changeHandle(Handle $handle): void`, `User::handle(): Handle`, `User::makeProfilePublic(): void`, `User::makeProfilePrivate(): void`, `User::isProfilePublic(): bool` ; `User::register(...)` reçoit un `Handle` en plus.
- Produces: `UserRepository::findByHandle(Handle $handle): ?User`, `UserRepository::handleExists(Handle $handle): bool` ; `save()` lève `HandleAlreadyUsed` sur violation d'unicité (comme `EmailAlreadyUsed`).
- Produces: `FindPublicProfile(string $handle, ?string $viewerId)` → `?PublicProfileView { string $userId; string $handle; string $displayName; string $cardLanguage }` — non nul si le compte existe, est `Active`, et (`profilePublic` ou `viewerId === userId`). Pseudo invalide → null (pas d'exception).
- Produces: `GET /api/me` ajoute `handle: string`, `profilePublic: bool` ; `PATCH /api/me` accepte `handle?: string`, `profilePublic?: bool`. Erreurs : `HandleAlreadyUsed` → 409 `handle_taken` ; `InvalidHandle` → 422 violation `handle` / `invalid_handle`.

- [ ] **Step 1: Tests en échec**
  - `HandleTest` : valides `etoily`, `jean-2`, `abc`, 30 caractères ; invalides `ab`, 31 caractères, `-jean`, `jean-`, `je--an`, `Jean`, `jé`, `admin`, `u`, `support`.
  - `HandleSuggesterTest` : `Etoily` → `etoily` ; `Anne-Sophie Cousteix` → `anne-sophie-cousteix` ; `Ça brûle !` → `ca-brule` ; `★★★` → `collectionneur` ; `Al` → `collectionneur` ; `Admin` → `collectionneur` ; nom de 40 caractères → 30 caractères sans tiret final.
  - `UserTest` : un nouvel utilisateur a `isProfilePublic() === false` ; `makeProfilePublic` / `makeProfilePrivate` ; `changeHandle`.
  - `RegistrationTest` (fonctionnel) : deux inscriptions « Jean Dupont » → pseudos `jean-dupont` puis `jean-dupont-2` (via `GET /api/me` après confirmation).
  - `AccountTest` : `PATCH /api/me {"handle":"mon-pseudo","profilePublic":true}` → 200 et `GET /api/me` les renvoie ; pseudo d'un autre compte → 409 `handle_taken` ; `"handle":"Admin!"` → 422 `invalid_handle` ; 11ᵉ changement dans l'heure → 429.
  - `FindPublicProfileHandlerTest` : public actif → vue ; privé → null ; privé mais `viewerId` = propriétaire → vue ; bloqué public → null ; en attente public → null ; pseudo inconnu ou invalide → null.
  - Migration (intégration) : comptes existants « Etoily », « Etoily » → `etoily`, `etoily-2`, `profile_public = false`, index unique présent.
- [ ] **Step 2:** lancer ces tests par parties (`docker compose exec -T php bin/phpunit tests/Unit/Identity`, puis les fichiers fonctionnels) → échecs attendus.
- [ ] **Step 3: Implémenter** dans l'ordre domaine → persistance (colonnes `handle VARCHAR(30) NOT NULL UNIQUE`, `profile_public BOOLEAN NOT NULL DEFAULT false` ; la migration remplit `handle` en PHP avec `HandleSuggester` et la résolution des collisions, puis pose `NOT NULL` et l'index) → application → HTTP → limiteur `handle_change` (`sliding_window`, 10 / 1 heure, clé = id du compte, consommé seulement quand `handle` est fourni et diffère de l'actuel).
- [ ] **Step 4:** `docker compose exec -T php bin/phpunit tests/Unit/Identity`, `tests/Functional/Identity`, `tests/Integration/Identity` ; `composer phpstan` ; `vendor/bin/php-cs-fixer fix --dry-run` ; `vendor/bin/deptrac` → verts. Régénérer OpenAPI et types web ; `cd web && npx tsc --noEmit`.
- [ ] **Step 5: Commit** `feat(identity): pseudo unique et réglage de profil public`

### Task 3: Lectures publiques des profils

**Files:**
- Create: `api/src/Collection/Application/Query/GetPublicProfile.php`, `GetPublicProfileHandler.php`, `PublicProfileSetsView.php`, `GetPublicSet.php`, `GetPublicSetHandler.php`, `PublicSetView.php`
- Create: `api/src/Collection/Presentation/Http/PublicProfilesController.php`, `PublicProfileResponse.php`, `PublicProfileSetResponse.php`, `PublicSetResponse.php`
- Create: `api/src/Collection/Application/Exception/PublicProfileNotFound.php` (→ 404 `not_found` dans `CollectionProblemMapper`)
- Modify: `api/config/packages/security.yaml` (`^/api/profiles/` et `^/api/catalog/images/` en `PUBLIC_ACCESS`, avant la règle `^/api`), `api/config/packages/rate_limiter.yaml` (`public_profile`)
- Test: `api/tests/Functional/Collection/PublicProfilesTest.php`, `api/tests/Functional/Identity/AccessControlTest.php`, unitaires des deux handlers

**Interfaces:**
- Consumes: `FindPublicProfile` (Task 2) ; `ListFollowedSets(userId)`, `GetSetCardCounts`, `GetSetHoldings(userId, setId)`, `IsSetFollowed`, `GetSet(setId)` existants.
- Produces: `GET /api/profiles/{handle}` → `PublicProfileResponse { handle, displayName, cardLanguage, followedSets: PublicProfileSetResponse[] }`, `PublicProfileSetResponse { id, game, code, name, releaseDate, declaredCardCount, status, cardCount, ownedCardCount, cover }` (`cover` = même forme que `FollowedSetResponse.cover`).
- Produces: `GET /api/profiles/{handle}/sets/{setId}` → `PublicSetResponse { set: SetDetailResponse, holdings: HoldingResponse[] }` (formes existantes réutilisées) ; 404 si l'extension n'est pas suivie ou pas prête.
- Les contrôleurs passent `CurrentUser` optionnel comme `viewerId` (null sans session).

- [ ] **Step 1: Tests en échec** (`PublicProfilesTest`)
  - `test_public_profile_is_readable_without_session` : A suit DEMO1, possède 2 cartes, profil public → sans session `GET /api/profiles/{pseudo}` 200, `followedSets[0].ownedCardCount === 2`, `cardCount === 12`, et le JSON ne contient ni `email`, ni `value`, ni `price`, ni `followedAt`.
  - `test_private_unknown_blocked_and_unconfirmed_answer_the_same_404` : les quatre cas → 404 avec corps strictement identiques.
  - `test_owner_sees_own_private_profile`.
  - `test_public_set_returns_detail_and_holdings` ; `test_unfollowed_or_not_ready_set_is_404` (Review Focus 2).
  - `test_old_handle_is_404_after_change` (Review Focus 3).
  - `test_card_images_are_served_without_session` (Review Focus 1) : une image de fixture répond 200 sans session.
  - `test_public_profile_rate_limit` : 121ᵉ requête dans la minute → 429.
  - `test_no_price_value_batch_or_correction_route_is_public` dans `AccessControlTest` : sans session, `/api/pricing/sets/{id}/prices`, `/api/collection/value`, `/api/collection/batches`, `/api/catalog/sets/{id}` → 401.
- [ ] **Step 2:** `docker compose exec -T php bin/phpunit tests/Functional/Collection/PublicProfilesTest.php` → échecs.
- [ ] **Step 3: Implémenter** handlers (assemblent les requêtes existantes via le `QueryBus`), exception → 404, contrôleur avec attributs OpenAPI, règles `access_control`, limiteur `public_profile` (`sliding_window`, 120 / 1 minute, clé = IP cliente).
- [ ] **Step 4:** tests Collection et Identity par parties, phpstan, cs-fixer, deptrac ; régénérer OpenAPI et types web.
- [ ] **Step 5: Commit** `feat(collection): lectures publiques des profils`

### Task 4: Section « Profil public » du compte et pages publiques

**Files:**
- Modify: `web/src/features/account/AccountPage.tsx` (section `PublicProfileSection`), `web/src/i18n/fr.json`
- Create: `web/src/features/profile/ProfilePage.tsx`, `PublicBinderPage.tsx`, `usePublicProfile.ts`, `PublicHeader.tsx`, `profile.css`
- Modify: `web/src/app/router.tsx` (`/u/:handle`, `/u/:handle/:setId` hors `RequireAuth`)
- Modify: `web/src/features/catalog/SetTile.tsx` (prop `to?: string`, défaut `/extensions/${set.id}` ; `onUnfollow` optionnel : sans lui, pas de bouton « Ne plus suivre »)
- Modify: `web/src/features/binder/BinderPage.tsx` → extraire `BinderView` (affichage pur : reçoit `set`, `holdings`, `followed`, `language`, `breadcrumbs`, `readOnly: boolean`, et en option `value`, `prices`, `quickEntry`) ; `Binder` (propriétaire) la nourrit avec ses hooks actuels, `PublicBinderPage` avec `usePublicSet`.
- Modify: `web/src/features/binder/CardZoom.tsx`, `BinderSidebar.tsx` (prop `readOnly` : pas de `PricePanel`, `NameCorrectionForm`, stepper, prix, valeur, historique, « Ajout rapide »)
- Modify: `web/e2e/collection.spec.ts` ou Create: `web/e2e/public-profile.spec.ts`
- Test: `web/src/features/profile/ProfilePage.test.tsx`, `PublicBinderPage.test.tsx`, `web/src/features/account/AccountPage.test.tsx`, `SetTile.test.tsx`

**Interfaces:**
- Consumes: `GET /api/me` `handle`/`profilePublic`, `PATCH /api/me` (Task 2) ; `GET /api/profiles/{handle}`, `GET /api/profiles/{handle}/sets/{setId}` (Task 3).
- Produces: `usePublicProfile(handle: string)`, `usePublicSet(handle: string, setId: string)` (TanStack Query, `retry: false` sur 404) ; aucune mutation n'est importée par `features/profile`.

- [ ] **Step 1: Tests en échec**
  - `AccountPage.test` : la section « Profil public » montre le pseudo, l'aperçu `…/u/{pseudo}`, l'interrupteur « Rendre mon profil public » ; l'enregistrer envoie `PATCH /api/me {handle, profilePublic}` ; 409 → « Ce pseudo est déjà pris. » ; « Copier l'adresse » écrit `${location.origin}/u/{pseudo}` dans le presse-papiers ; lien « Voir mon profil » vers `/u/{pseudo}`.
  - `ProfilePage.test` : nom affiché, « 2 extensions · 14 cartes », une `SetTile` par extension qui mène à `/u/{pseudo}/{setId}`, aucun bouton « Ne plus suivre » ; liste vide → « Aucune extension pour l'instant » ; 404 → « Ce profil n'existe pas ou n'est pas public. » ; propriétaire avec profil privé → bandeau « Ton profil est privé : toi seul le vois. ».
  - `PublicBinderPage.test` : liste « Cartes » rendue, aucun bouton « Ajout rapide », aucune valeur, pas d'« Historique » ; zoom ouvert : liste « Versions » sans bouton d'ajout ni de retrait, ni « Cote », ni « Proposer un nom » ; fil d'Ariane « {nom affiché} › {extension} » ; aucune requête vers `/api/collection/`, `/api/pricing/`, `/api/catalog/sets/` (vérifié avec `mockApi`).
  - Visiteur sans session : `PublicHeader` affiche le logo, « Classeur » et « Se connecter » ; connecté : la barre habituelle.
  - Les tests existants de `BinderPage` (propriétaire) restent verts sans modification de leurs attentes.
- [ ] **Step 2:** `cd web && npx vitest run src/features/profile src/features/account src/features/catalog` → échecs.
- [ ] **Step 3: Implémenter** (textes dans `fr.json`) ; `PublicBinderPage` passe `readOnly` et ne fournit ni `value`, ni `prices`, ni `quickEntry`.
- [ ] **Step 4: e2e** `web/e2e/public-profile.spec.ts` : `registerAndLogin` → `followDemo1UntilReady` → ajout rapide de 2 cartes → « Mon compte » : pseudo `e2e-{run}`, profil public, enregistrer → nouveau contexte sans session : `/u/e2e-{run}` montre la tuile DEMO1 ; ouvrir → liste « Cartes », pas de bouton « Ajout rapide » ; retour propriétaire : décocher → visiteur rechargé voit « Ce profil n'existe pas ou n'est pas public. ». Ne pas l'exécuter localement.
- [ ] **Step 5:** `cd web && npm run lint && npx tsc --noEmit && npx vitest run` ; vérification visuelle sur la pile de dev (profil public du compte de test, fenêtre privée sans session, 1280 et 375 px).
- [ ] **Step 6: Commit** `feat(web): profil public et classeur en lecture seule`
