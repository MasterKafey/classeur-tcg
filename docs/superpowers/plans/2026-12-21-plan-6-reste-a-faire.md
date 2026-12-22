# Plan 6 — points reportés aux plans suivants

Relevés pendant les relectures du plan 6 (Magic, deuxième jeu) et volontairement reportés.

## À vérifier en CI
- Infection mute désormais `src/Catalog/Infrastructure/Game` (analyseur de saisie rapide et règles des jeux). Le score (MSI) n'a pas pu être mesuré en local (délais dépassés) : à contrôler au premier envoi en CI, et à compléter par des tests si les seuils ne sont pas tenus.
- Le parcours e2e Magic (`web/e2e/magic.spec.ts`) n'a jamais tourné en local, par prudence pour la base de développement : il s'exécute pour la première fois en CI.

## Saisie rapide
- ~~La limite de morceaux est vérifiée après la recherche de l'extension (sans conséquence, mais l'ordre pourrait être inversé).~~ — fait au plan 7
- ~~Le test des séparateurs de saisie ne vérifie qu'à moitié le comportement (il constate surtout l'absence d'exception).~~ — fait au plan 7 (le test découpe une saisie réelle et vérifie chaque morceau)
- ~~La recherche d'une carte par son numéro (`numberMatching`) n'a pas de test unitaire direct.~~ — fait : `QuickEntrySetTest` la teste directement (vérifié au plan 7)
- ~~Quand une finition est refusée, le morceau signalé est le numéro de la carte plutôt que la saisie complète.~~ — fait au plan 7
- Cas limite de lecture de la quantité : `2 x 3` est lu comme la carte 2 en quantité 3 (la grammaire canonique est `numéro [finition] [*quantité]`). — gardé : comportement documenté et testé.
- ~~L'historique des saisies (BatchHistory) n'affiche pas la finition : une saisie normale et une foil de la même carte se lisent pareil.~~ — fait au plan 7

## Catalogue et images
- Collision possible, très improbable, du hachage sur 32 bits servant aux noms de fichiers d'images des numéros spéciaux. — gardé : quelques centaines de numéros spéciaux par extension, soit une probabilité de l'ordre de 10^-5 ; une collision ne fait que partager une image.
- ~~Le texte d'un commentaire de code sur l'image de remplacement est à reformuler.~~ — fait au plan 7
- ~~Le repli sur la ligne de type d'une carte à deux faces n'est pas testé.~~ — fait au plan 7
- ~~La source de démonstration appelle une méthode statique de la source Scryfall (couplage à défaire).~~ — fait au plan 7 (`ScryfallCardMapper`)
- ~~Un test d'ordre des clés est fragile.~~ — fait au plan 7

## Cotes
- ~~Migration de la colonne d'identifiant Cardmarket : code répétitif généré, à alléger.~~ — fait au plan 7

## Administration
- ~~Le paramètre d'adresse `?game=` de l'écran d'administration « Catalogue » n'est pas validé par rapport aux jeux connus.~~ — fait au plan 7
- ~~Un `aria-label` est posé sur un simple `span`.~~ — fait au plan 7
- ~~L'initialisation par `?game=` n'a pas de test.~~ — fait au plan 7
- ~~`encodeURIComponent` est répété à plusieurs endroits.~~ — fait au plan 7
