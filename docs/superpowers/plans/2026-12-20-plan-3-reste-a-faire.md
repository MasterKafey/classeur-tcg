# Plan 3 — points reportés aux plans suivants

Relevés pendant les relectures du plan 3 (collection) et volontairement reportés. Chaque plan concerné les reprend.

## Avant le plan 5 (Magic)
- ✅ Fait au plan 6 : la limite de 200 morceaux et les séparateurs de la saisie rapide sont des règles Yu-Gi-Oh : `ParseQuickEntryHandler` compte les morceaux avec les séparateurs Yu-Gi-Oh. Les passer derrière `GameRules` avant d'ajouter un deuxième jeu.
- ✅ Fait au plan 6 : Infection doit couvrir aussi `src/Catalog/Infrastructure/Game` (l'analyseur de saisie rapide et les règles de jeu y vivent).

## Qualité / UX
- ~~Notification « Annuler » inaccessible au clavier depuis une boîte de dialogue ouverte (le focus reste piégé dans la boîte).~~ — fait au plan 7
- ~~Point d'accès d'aperçu de la saisie rapide : pas de limiteur, et l'extension est rechargée à chaque frappe analysée.~~ — fait au plan 7
- ~~`ProblemResponse` (Shared) documente le membre `rejected`, propre à la collection.~~ — fait au plan 7
- ~~Rejeu par identifiant de requête : le type de commande n'est pas comparé, et la validation passe avant la recherche du rejeu (bizarreries documentées).~~ — fait au plan 7
- ~~Le test du limiteur ne prouve pas la valeur 120.~~ — fait au plan 7
- ~~Progression : identifiants d'extension en majuscules non testés.~~ — fait au plan 7
- ~~Un clic sur une barre de rareté enregistre les préférences.~~ — fait au plan 7
- ~~`readySince` n'est pas remis à zéro quand l'extension repasse en synchronisation.~~ — fait au plan 7
- ~~Textes en `content` CSS (« EXTENDED ART », « GMR · /100 ») hors de `fr.json`.~~ — fait au plan 7
- ~~`storePrefs` écrit à chaque frappe de la recherche.~~ — fait au plan 7
- ~~Rappel de syntaxe : l'exemple « même carte » peut reprendre la rareté de la première carte.~~ — fait au plan 7
- ~~Notification refermée automatiquement même sous le pointeur.~~ — fait au plan 7
- ~~Filtres de statut actifs dans l'état neutre.~~ — fait au plan 7
- ~~Pas de blocage du défilement derrière les boîtes de dialogue.~~ — fait au plan 7
- ~~Zoom : l'instantané de la carte affichée n'est pas rafraîchi après un rechargement.~~ — fait au plan 7
- ~~Focus perdu quand la vignette ouverte sort des filtres.~~ — fait au plan 7
- ~~Repli des familles / étiquettes inconnues (`defaultValue`) non testé.~~ — fait au plan 7
- ~~Avertissement avant de ne plus suivre ignoré tant que la progression n'est pas chargée.~~ — fait au plan 7
- ~~Tableau de bord : saut de mise en page à l'arrivée des anneaux de progression.~~ — fait au plan 7
- ~~`DashboardPage.test` : `getByText` fragiles.~~ — fait au plan 7
- ~~T1 : `$previous` est affecté avant les vérifications.~~ — fait au plan 7
- ~~`QUICK_HINT_MAX_LENGTH` inutilisé.~~ — fait au plan 7
- ~~T2 : boucle de lecture / dédoublonnage des identifiants dupliquée.~~ — fait au plan 7
- ~~Doublures `Detached` sans `#[\Override]`.~~ — fait au plan 7
- ~~Un texte de saisie non chaîne est lu comme vide.~~ — fait au plan 7
- ~~Saisie rapide : une quantité collée à un alias non ancré (`034 2ext`, `034 2ghost`, `034 25sr`) est absorbée par la rareté et la ligne passe à ×1. Règle à adopter : couper la quantité si le reste après les chiffres est une rareté, garder le texte entier seulement sinon.~~ — fait au plan 7
- ~~`UuidTest::test_generated_id_embeds_current_millisecond_timestamp` échoue parfois dans la suite complète (identifiant en avance d'environ 850 ms sur l'horloge) et passe seul : état du générateur partagé entre tests ou tolérance trop serrée.~~ — fait au plan 7 (horloge figée dans le test)

## Processus
- (pour mémoire, rien à coder) TDD : l'étape « test qui échoue » a été sautée aux tâches 2 et 8. Pour la tâche 8 (zoom), contrôle par mutation après coup : inverser la condition « moins désactivé à zéro », casser le bouclage des flèches et retirer le rechargement après un 409 font chacun échouer `CardZoom.test.tsx` (détail dans le rapport de correction finale du plan 3).
