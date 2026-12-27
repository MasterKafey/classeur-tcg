# Plan 14 : page d'une extension, colonne de résumé et panneau latéral (plan d'implémentation)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** troisième et dernier plan de la vitrine. Sur ordinateur, la page `/extensions/:setId` passe en deux colonnes : une colonne de résumé collante à gauche et la grille à droite. Le zoom devient un panneau latéral non modal ; sur mobile, c'est un tiroir modal qui monte du bas.

**Architecture :** web seulement, aucune API nouvelle.
- **Colonne :** `BinderSidebar` remplace `BinderHeader` et la partie filtres de `BinderToolbar`. `BinderToolbar` ne garde que la recherche, la famille et le tri, en haut de la zone de droite.
- **Panneau :** `SidePanel` (composant générique) remplace `Dialog` dans `CardZoom`. Le mode est donné par un nouveau hook `useMediaQuery('(min-width: 900px)')` : non modal sur ordinateur, modal (tiroir) en dessous.
- La logique existante ne change pas : `buildItems`, préférences mémorisées, `moveZoom`, retour du focus et mutations.

**Tech Stack :** React 19 / TypeScript, CSS à jetons (`tokens.css`), Vitest + Testing Library, Playwright (CI seulement).

**Spec :** `docs/superpowers/specs/2026-12-22-vitrine-design.md`. Sections : Page d'une extension, Aspect, Anti-objectifs, Libellés e2e qui changent.

## Global Constraints

- **Point de rupture :** 900 px. `≥ 900 px` donne deux colonnes et un panneau non modal ; `< 900 px` donne le résumé en haut et un tiroir modal.
- **Colonne de gauche (ordinateur) :** environ 260 px, `position: sticky` sous la barre du haut, `max-height` égale à la hauteur visible, `overflow-y: auto`. Dans l'ordre :
  1. le fil d'Ariane existant ;
  2. l'éventail de couverture ;
  3. le titre `h1` avec le code en or ;
  4. le jeu et `SetProgress` ;
  5. `ProgressRing`, « possédées / total », doubles, valeur et date de cote ;
  6. les filtres de statut en liste verticale avec compteurs ;
  7. les raretés en liste verticale avec « possédées / total », cliquables comme filtre (même comportement que `selectRarity` aujourd'hui) ;
  8. le regroupement « Par carte » / « Par version » ;
  9. le bouton « Ajout rapide » ;
  10. l'historique des saisies dans un `<details>` replié par défaut.
- **Couverture de la colonne :** la `cover` de l'extension dans `GET /api/collection/followed-sets` (déjà en cache). Une extension non suivie, ou une `cover` vide, montre `CardFanBacks`.
- **Zone de droite :** recherche, famille et tri en haut, puis la grille existante (`BinderGrid`, badges et désaturation inchangés).
- **Panneau latéral (ordinateur) :**
  - environ 340 px à droite ; `role="dialog"`, `aria-modal="false"`, `aria-labelledby` vers son titre (nom de la carte) ;
  - la grille reste cliquable et se resserre (moins de colonnes) au lieu d'être recouverte ;
  - cliquer une autre carte change le contenu ; précédent / suivant par boutons et flèches gauche / droite ;
  - fermeture par Échap et par « Fermer », le focus revient à la tuile d'origine ;
  - pas de verrou du défilement, pas de piège du focus ; le focus va dans le panneau à l'ouverture ;
  - les notifications vont dans la zone globale.
- **Tiroir (mobile) :**
  - monte du bas, `aria-modal="true"`, hauteur au plus 85 % de l'écran ;
  - focus piégé, défilement de la page verrouillé, emplacement de notifications inscrit comme dans `Dialog` ;
  - fermeture par Échap, par « Fermer » ou par un glissement vers le bas de plus de 80 px depuis la poignée ou l'en-tête (événements de pointeur, sans dépendance).
- **Résumé (mobile) :** une ligne compacte (petit éventail, titre, anneau, valeur). Les statuts et les raretés deviennent des puces défilantes horizontalement dans leur propre conteneur (`overflow-x: auto`). Aucun défilement horizontal de la page à 375 px.
- **Libellés e2e inchangés :**
  - « Ajout rapide », le dialogue « Ajout rapide » et « Cartes à ajouter » ;
  - la liste « Cartes », `data-testid="card-number"`, « Manquante » et « ×N » ;
  - la liste « Versions », « Fermer » et Échap.
  - `getByRole('dialog')` reste unique quand le panneau est ouvert ; la région « Notifications » est inchangée.
  - Aucun libellé e2e ne change dans ce plan.
- **Aspect :** jetons uniquement, `--radius` / `--line` / `--panel`. Animations d'ouverture du panneau et du tiroir désactivées avec `prefers-reduced-motion: reduce`.
- Textes dans `fr.json`, commentaires de code en anglais. Trailer de commit : `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Playwright ne tourne qu'en CI.

## Review Focus

1. **Ajout rapide ouvert pendant que le panneau est ouvert :** un seul `dialog` visible ; Échap ferme d'abord l'Ajout rapide, pas le panneau. Test : Task 2.
2. **Passage de 900 px pendant que le panneau est ouvert** (rotation, redimensionnement) : le panneau bascule en tiroir ou inversement, sans perdre la carte affichée ni laisser le défilement verrouillé. Test : Task 2.
3. **La carte affichée quitte les filtres** (on change de statut pendant que le panneau est ouvert) : le panneau reste sur sa carte, et précédent / suivant repartent de sa place, comme `moveZoom` aujourd'hui. Test : Task 2.
4. **Extension non suivie ou pas encore prête :** la colonne montre les dos et l'état de préparation, et « Ajout rapide » reste désactivé avec sa note. Test : Task 1.
5. **Colonne plus haute que l'écran** (beaucoup de raretés) : elle défile seule et ne pousse pas la grille. Contrôle visuel dans le rapport ; test vitest de la classe et du style collant.

---

### Task 1 : colonne de résumé et zone de droite

**Files:**
- Create: `web/src/hooks/useMediaQuery.ts`, `web/src/hooks/useMediaQuery.test.ts`
- Create: `web/src/features/binder/BinderSidebar.tsx`, `web/src/features/binder/BinderSidebar.test.tsx`
- Modify: `web/src/features/binder/BinderPage.tsx`, `BinderToolbar.tsx`, `QuickEntryDialog.tsx` (l'historique passe dans la colonne), `binder.css`
- Delete: `web/src/features/binder/BinderHeader.tsx` si plus rien ne l'utilise ; son contenu passe dans `BinderSidebar`.
- Modify tests: `BinderPage.test.tsx`, `QuickEntryDialog.test.tsx`, `BatchHistory.test.tsx` selon les déplacements
- Modify: `web/src/i18n/fr.json`

**Interfaces:**
- Produces :
  - `export function useMediaQuery(query: string): boolean` : `matchMedia`, mis à jour sur `change` ; `false` si `matchMedia` est absent.
  - `export function BinderSidebar(props: { set: SetDetail; cover: FollowedSet['cover'] | undefined; summary: BinderSummary; rarities: RarityCount[]; statusCounts: Record<StatusFilter, number> | null; prefs: BinderPrefs; holdings: 'ready' | 'loading' | 'unavailable'; value: { cents: number | null; priceDate: string | null }; quickEntry: ReactNode; onChange(patch: Partial<BinderPrefs>): void; onSelectRarity(code: string): void })`.
  - `BinderToolbar` ne garde que recherche, famille et tri. Mêmes libellés : « Rechercher… » (`binder.search`), `binder.family`, `binder.sort.label`.
  - Mise en page : `<div className="binder-layout">` avec `<aside className="binder-side">` et `<div className="binder-main">`. Task 2 ajoute la classe `binder-layout--panel` et l'emplacement du panneau.

- [ ] **Step 1 : tests rouges**
  - `useMediaQuery.test.ts` : un faux `matchMedia` qui renvoie `matches: true` puis émet `change` à `false` → le hook passe de `true` à `false` ; sans `matchMedia` → `false`.
  - `BinderSidebar.test.tsx` :
    - une `cover` de 3 → trois images décoratives ; `cover` absente ou vide → `.card-back` ×3 ;
    - `h1` contient le code et le nom ;
    - filtres de statut : groupe « Statut » (libellé existant `binder.status.label`), boutons `aria-pressed`, compteurs ; `statusCounts` nul → désactivés ;
    - raretés : un bouton par rareté avec « possédées/total », clic → `onSelectRarity(code)` ;
    - regroupement : clic « Par version » → `onChange({ group: 'version' })` ;
    - le contenu passé en `quickEntry` est rendu ;
    - l'historique est un `<details>` fermé par défaut, de résumé « Historique » ;
    - `holdings: 'loading'` → silhouette, pas d'anneau ; `set.status: 'syncing'` → étapes de `SetProgress` visibles.
  - `BinderPage.test.tsx` : la page rend `.binder-layout`, `aside.binder-side` et `.binder-main` ; les tests existants (filtres, rareté, quantités, zoom, ajout rapide) restent verts en suivant les nouveaux emplacements.

Run: `cd web && npx vitest run src/hooks src/features/binder` — Expected : FAIL.

- [ ] **Step 2 : implémenter**
  - CSS :
    - `≥ 900px` : `.binder-layout { display: grid; grid-template-columns: 260px minmax(0, 1fr); gap }` ; `.binder-side { position: sticky; top: <hauteur de la barre>; max-height: calc(100vh - <barre> - marge); overflow-y: auto }`.
    - `< 900px` : un bloc ; `.binder-side` compact en haut, statuts et raretés dans `.binder-side__chips { display: flex; overflow-x: auto; flex-wrap: nowrap }`.
  - Lire la hauteur réelle de la barre dans `TopNav` ou les styles existants, ou poser un jeton `--topnav-h` dans `tokens.css` s'il n'existe pas.
  - La couverture vient de `useFollowedSets().data?.find(...)?.cover`, déjà lu dans `Binder`.
  - « Ajout rapide » reste un bouton `btn primary`, avec la même désactivation et la même note.

Run Step 1 — Expected : PASS.

- [ ] **Step 3 : vérifications** — `npm run lint && npx tsc --noEmit && npx vitest run` verts. Contrôle visuel sur la pile de dev (`http://localhost:5173`, compte `manual17192@exemple.fr` / `perf-check-123456`, extension RVD ou MAMO) à 1280 px et 375 px : pas de défilement horizontal, colonne collante, résultat noté dans le rapport.

- [ ] **Step 4 : commit** — `feat(web): page d'extension en deux colonnes avec résumé collant`

---

### Task 2 : panneau latéral et tiroir mobile

**Files:**
- Create: `web/src/components/SidePanel.tsx`, `web/src/components/SidePanel.test.tsx`
- Modify: `web/src/features/binder/CardZoom.tsx` (utilise `SidePanel`), `CardZoom.test.tsx`
- Modify: `web/src/features/binder/BinderPage.tsx` (emplacement du panneau, `binder-layout--panel`), `BinderPage.test.tsx`
- Modify: `web/src/components/Dialog.tsx` (extraire et exporter le verrou du défilement et le piège du focus pour les partager), `web/src/styles/app.css`, `web/src/features/binder/binder.css`
- Modify: `web/e2e/collection.spec.ts` (un pas en plus, voir Step 4)

**Interfaces:**
- Consumes : `useMediaQuery` (Task 1), `.binder-layout` (Task 1).
- Produces :
  - `export function SidePanel(props: { title: ReactNode; subtitle?: ReactNode; modal: boolean; onClose(): void; className?: string; children: ReactNode })`.
    - `modal=false` : `<section role="dialog" aria-modal="false" aria-labelledby>`, focus mis sur le panneau à l'ouverture. Échap le ferme quand le focus est dans le panneau ou dans `.binder-main`, sauf si un `Dialog` modal est ouvert ou si l'événement est déjà traité (`defaultPrevented`).
    - `modal=true` : fond, verrou du défilement, piège du focus, emplacement de notifications inscrit (mêmes mécanismes que `Dialog`, partagés et pas copiés), poignée de glissement.
  - `CardZoom` garde ses props, avec en plus `modal: boolean`.

- [ ] **Step 1 : tests rouges**
  - `SidePanel.test.tsx` :
    - `modal=false` : `role="dialog"` et `aria-modal="false"`, nommé par le titre ; le focus va dans le panneau ; un bouton hors du panneau reste cliquable, et `document.body.style.overflow` n'est pas touché ; Échap → `onClose` ; « Fermer » → `onClose`.
    - `modal=true` : `aria-modal="true"` ; Tab reste dans le tiroir ; défilement verrouillé puis rendu au démontage ; Échap → `onClose`.
    - Glissement : pointerdown sur la poignée, pointermove de +100 px puis pointerup → `onClose` ; +40 px → pas de fermeture.
    - Un `Dialog` modal ouvert par-dessus : Échap le ferme, lui seulement ; le panneau reste ouvert.
  - `BinderPage.test.tsx`, avec `matchMedia` simulé :
    - à 1280 px, clic sur une tuile → panneau non modal et `.binder-layout--panel` ; clic sur une autre tuile → le titre change, toujours un seul `dialog` ; Échap → fermé, focus sur la tuile d'origine ;
    - la carte affichée quitte les filtres (statut « Possédées ») → le panneau reste sur elle, puis « Suivante » part de sa place ;
    - « Ajout rapide » pendant que le panneau est ouvert → Échap ferme l'Ajout rapide seul ;
    - bascule de `matchMedia` de 1280 à 375 px pendant que le panneau est ouvert → `aria-modal="true"`, même carte ; retour à 1280 px → défilement rendu.
  - `CardZoom.test.tsx` : les tests existants (versions, quantités, langue, cote, précédent / suivant, flèches) passent avec `modal` à `false` et à `true`.

Run: `cd web && npx vitest run src/components/SidePanel.test.tsx src/features/binder` — Expected : FAIL.

- [ ] **Step 2 : implémenter**
  - **`SidePanel` :**
    - le verrou du défilement et le piège du focus sortent de `Dialog.tsx` en fonctions exportées (`lockPageScroll`, `trapTab`), que `Dialog` et `SidePanel` utilisent tous deux ;
    - pour savoir si une fenêtre modale est ouverte, exporter depuis `Dialog.tsx` un compteur `hasOpenModal()` basé sur `openDialogs` ;
    - **ordinateur :** `.binder-layout--panel` passe la grille à `260px minmax(0, 1fr) 340px` et le panneau est la 3ᵉ colonne, collante comme la colonne de gauche ;
    - **tiroir :** `position: fixed; inset: auto 0 0 0; max-height: 85vh; border-radius: var(--radius) var(--radius) 0 0`, avec une animation de montée seulement sous `prefers-reduced-motion: no-preference`.
  - **`CardZoom` :** remplacer `<Dialog …className="zoom">` par `<SidePanel modal={modal} …className="zoom">`. Le contenu est réorganisé pour 340 px : image en haut, pleine largeur, puis les infos en une colonne.
  - **`BinderPage` :** `const wide = useMediaQuery('(min-width: 900px)')` ; le panneau est rendu dans `.binder-layout` ; `modal={!wide}`.

Run Step 1 — Expected : PASS.

- [ ] **Step 3 : vérifications** — `npm run lint && npx tsc --noEmit && npx vitest run` verts. Contrôle visuel sur la pile de dev à 1280 px (panneau, grille resserrée, clic d'une autre carte) et 375 px (tiroir, glissement), noté dans le rapport.

- [ ] **Step 4 : e2e (CI seulement, ne pas lancer)** — dans `web/e2e/collection.spec.ts`, au pas « Zoom d'une carte », avant Échap, ajouter : `await tile('002').getByRole('button').first().click(); await expect(page.getByRole('dialog')).toHaveCount(1);`. Ce pas tourne à la taille par défaut de Playwright, au moins 900 px de large : le panneau change de carte sans se fermer.

- [ ] **Step 5 : commit** — `feat(web): panneau latéral non modal et tiroir mobile pour le zoom`
