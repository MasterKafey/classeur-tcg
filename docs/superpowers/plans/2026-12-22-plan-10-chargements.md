# Plan 10 — Chargements soignés : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remplacer chaque « Chargement… » textuel, et chaque attente sans indication, par des éléments visuels soignés :
- un écran de démarrage ;
- des silhouettes animées qui ont la forme du contenu ;
- des images de cartes qui apparaissent en fondu ;
- les étapes d'une extension en préparation ;
- un indicateur dans les boutons pendant une action.

**Architecture:**
- Des composants partagés dans `web/src/components/loading/`, avec une feuille `web/src/styles/loading.css` construite sur les jetons de `tokens.css` (clair et sombre).
- Les pages remplacent leurs textes de chargement par ces composants.
- Aucun changement d'API.

**Tech Stack:** React 19, TypeScript, CSS, Vitest + Testing Library.

**Spec (demande utilisateur du 2026-12-22, approuvée par « Go ») :** la proposition faite dans la conversation.
- **Démarrage :** un écran « Classeur » avec une animation de cartes qui se retournent.
- **Silhouettes :** au tableau de bord, au classeur, aux cotes, aux listes, au compte et à l'administration.
- **Images :** une silhouette au format de la carte, puis un fondu à l'arrivée de l'image.
- **Extension en préparation :** une barre d'étapes (en file, puis synchronisation, puis prête).
- **Boutons :** un indicateur dans le bouton pendant une action.
- **Contraintes :** mode sombre respecté ; animations coupées si `prefers-reduced-motion: reduce`.

## Global Constraints

- **Accessibilité :**
  - Chaque zone en chargement a `role="status"` ou `aria-busy="true"`, avec un libellé lisible par un lecteur d'écran. Le libellé reste le texte i18n existant (`app.loading`, `binder.loadingHoldings`, `price.loading`…), masqué visuellement mais présent dans le DOM.
  - Les silhouettes sont `aria-hidden="true"`.
- **Pas de flash :** une silhouette ou un indicateur n'apparaît qu'après 150 ms d'attente. Une réponse plus rapide n'affiche rien.
- **Animation :**
  - Le scintillement des silhouettes est un dégradé qui glisse en 1,4 s, en boucle.
  - Le retournement de cartes de l'écran de démarrage boucle en 1,8 s.
  - Le fondu des images dure 200 ms.
  - Avec `prefers-reduced-motion: reduce`, tout est figé : silhouettes en couleur `--slot` unie, pas de retournement, pas de fondu.
- **Couleurs :** seulement les jetons de `tokens.css` (`--slot`, `--panel-2`, `--line`, `--gold`, `--muted`…). Aucune couleur en dur hors de ces jetons.
- **Libellés à conserver :** les textes utilisés par les e2e restent visibles et inchangés, notamment « Prête » (statut d'extension) et les titres de page.
- **Format des silhouettes de carte :** celui de `cardImageSize(game)`, donc les mêmes dimensions que les tuiles réelles. Le classeur en chargement montre autant de silhouettes que `declaredCardCount` quand il est connu, sinon 12.
- **Rappels :**
  - textes d'interface dans `fr.json` ;
  - commentaires de code en anglais ;
  - trailer de commit exactement `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` ;
  - Playwright jamais en local ;
  - ne jamais changer de branche dans le checkout principal.

## Review Focus

1. **Requête rapide :** une réponse en moins de 150 ms n'affiche aucune silhouette, sans clignotement. Couvert à la tâche 1, avec des timers simulés.
2. **Mouvements réduits :** aucune animation CSS active, ni boucle, ni transition. Couvert à la tâche 1 par une vérification de la feuille de style : chaque `animation` et chaque `transition` de `loading.css` est neutralisée sous `prefers-reduced-motion: reduce`.
3. **Image en erreur :** elle ne reste pas en silhouette animée pour toujours. Elle passe à l'état vide actuel (`tile__empty`). Couvert à la tâche 2.
4. **Extension qui échoue (`failed`) :** la barre d'étapes montre l'étape en erreur avec le libellé existant, sans animation. Couvert à la tâche 3.
5. **Bouton occupé :** il reste désactivé, garde son libellé lisible et annonce son état (`aria-busy`). Couvert à la tâche 3.

---

### Task 1: Composants de chargement partagés et écran de démarrage

**Files:**
- Create: `web/src/components/loading/Skeleton.tsx` : `Skeleton` (variantes `line`, `block`, `card`), `SkeletonText`, `CardSkeletonGrid`.
- Create: `web/src/components/loading/SplashScreen.tsx`.
- Create: `web/src/components/loading/Spinner.tsx`.
- Create: `web/src/components/loading/useDelayedFlag.ts`.
- Create: `web/src/components/loading/Loading.tsx`, la zone accessible qui enveloppe une silhouette.
- Create: `web/src/styles/loading.css`, importé là où `app.css` l'est.
- Modify: `web/src/app/RequireAuth.tsx`, qui affiche `SplashScreen` pendant la vérification de session.
- Test: `web/src/components/loading/loading.test.tsx`.

**Interfaces:**
- `useDelayedFlag(active: boolean, delayMs = 150): boolean`.
- `<Loading label: string; children: ReactNode>` : `role="status"`, libellé masqué visuellement (classe `visually-hidden`, à créer si elle n'existe pas), enfants `aria-hidden`. Le contenu n'est rendu qu'une fois `useDelayedFlag` vrai, mais le libellé l'est tout de suite.
- `<Skeleton variant="line" | "block" | "card"; width?; height?>`.
- `<CardSkeletonGrid count: number; game: string>` : même liste et même grille que `BinderGrid`, mêmes dimensions de tuile (`cardImageSize`).
- `<SplashScreen label?: string>` : plein écran, mot « Classeur » en `--f-display` et trois cartes qui se retournent en décalé.
- `<Spinner size?: 'sm' | 'md'>` : décoratif (`aria-hidden`).

- [ ] **Step 1 :** écrire les tests :
  - `useDelayedFlag` reste faux avant 150 ms et devient vrai à 150 ms ; il redevient faux immédiatement quand `active` passe à faux ;
  - `Loading` expose son libellé via `getByRole('status')` tout de suite, et ne rend ses enfants qu'après 150 ms ;
  - `CardSkeletonGrid count={5}` rend 5 silhouettes `aria-hidden` ;
  - `RequireAuth` en chargement rend `SplashScreen`, avec le libellé « Chargement… » accessible ;
  - la feuille `loading.css`, lue comme texte : chaque sélecteur qui déclare `animation` ou `transition` est neutralisé dans un bloc `@media (prefers-reduced-motion: reduce)`.
- [ ] **Step 2 :** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** lancer `npm run lint`, `npx tsc --noEmit` et `npx vitest run`, puis vérifier que tout passe.
- [ ] **Step 5 :** commit `feat(web): composants de chargement et écran de démarrage`.

### Task 2: Silhouettes dans les pages et fondu des images

**Files:**
- Modify:
  - `web/src/features/dashboard/DashboardPage.tsx` (silhouettes des tuiles et des sections) ;
  - `web/src/features/binder/BinderPage.tsx` et `BinderHeader.tsx` : `CardSkeletonGrid` pendant le chargement de l'extension, silhouette de l'en-tête et des quantités pendant `loadingHoldings` ;
  - `web/src/features/binder/BinderGrid.tsx` (image : silhouette puis fondu) ;
  - `web/src/features/pricing/PricePanel.tsx` (silhouette du graphique) ;
  - `web/src/features/catalog/SetsPage.tsx` (lignes de résultats) ;
  - `web/src/features/account/AccountPage.tsx` ;
  - les pages `web/src/features/admin/*Page.tsx` qui chargent une liste (lignes de tableau en silhouette) ;
  - les CSS concernés.
- Test: les tests existants de chacune de ces pages, plus les cas ajoutés.

**Interfaces:**
- Consumes : Task 1 (`Loading`, `Skeleton`, `SkeletonText`, `CardSkeletonGrid`).
- Image de tuile : la classe `tile__img--loading` est présente jusqu'à `onLoad`, puis remplacée par `tile__img--loaded` (fondu de 200 ms). En cas d'`onError`, la tuile retombe sur `tile__empty`.

- [ ] **Step 1 :** écrire les tests :
  - chaque page en chargement expose son libellé i18n existant via `role="status"` et, après 150 ms, rend des silhouettes `aria-hidden` ;
  - aucune page n'affiche plus le texte brut « Chargement… » en paragraphe ;
  - une image de tuile porte `tile__img--loading`, puis `tile__img--loaded` après `fireEvent.load` ;
  - après `fireEvent.error`, la tuile affiche `tile__empty`.
- [ ] **Step 2 :** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** lancer `npm run lint`, `npx tsc --noEmit` et `npx vitest run`, puis vérifier que tout passe.
- [ ] **Step 5 :** commit `feat(web): silhouettes de chargement et fondu des images`.

### Task 3: Étapes d'une extension en préparation et boutons occupés

**Files:**
- Create: `web/src/components/loading/SetProgress.tsx`, qui affiche les étapes « En file », « Synchronisation » et « Prête ».
- Create: `web/src/components/BusyButton.tsx`, ou un prop `busy` sur les boutons existants si un composant bouton existe déjà.
- Modify:
  - `web/src/features/binder/BinderPage.tsx` (vue d'une extension en préparation) ;
  - la liste des extensions suivies (`SetsPage.tsx`, `SetRow`) ;
  - les boutons d'action : Suivre et Ne plus suivre, Envoyer (proposition de nom), Accepter et Refuser (corrections), les actions d'administration (`AdminCatalogPage`, `AdminSetPricingPage`, `AdminUsersPage`), l'ajout rapide et l'annulation dans le classeur ;
  - `fr.json` pour les libellés d'étapes, en réutilisant `catalog.status.*` quand il existe.
- Test: `SetProgress.test.tsx`, `BusyButton.test.tsx`, et les tests des pages modifiées.

**Interfaces:**
- `<SetProgress status: 'listed' | 'queued' | 'syncing' | 'ready' | 'failed'>` :
  - trois étapes ; l'étape courante est animée (barre indéterminée), les étapes passées sont cochées ;
  - `failed` marque l'étape de synchronisation en erreur avec le libellé existant `catalog.status.failed`, sans animation ;
  - le libellé textuel du statut reste rendu tel quel (« Prête », « Synchronisation… », etc.).
- `<BusyButton busy: boolean; ...ButtonHTMLAttributes>` : quand `busy` est vrai, le bouton est `disabled` et `aria-busy="true"`, garde son libellé, et ajoute un `Spinner` décoratif avant le texte.

- [ ] **Step 1 :** écrire les tests :
  - chaque statut rend le bon nombre d'étapes cochées, courantes et en attente ;
  - `failed` porte la classe d'erreur, n'a pas d'animation et affiche le libellé d'échec ;
  - `ready` montre le texte « Prête » ;
  - `BusyButton` occupé est désactivé, porte `aria-busy`, garde son nom accessible et contient un `Spinner` `aria-hidden` ;
  - le bouton Suivre est occupé pendant la mutation.
- [ ] **Step 2 :** lancer ces tests et constater qu'ils échouent.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** lancer `npm run lint`, `npx tsc --noEmit` et `npx vitest run`, et vérifier que les textes utilisés par les e2e (`web/e2e/*.ts`) sont toujours présents.
- [ ] **Step 5 :** commit `feat(web): étapes de préparation d'une extension et boutons occupés`.
