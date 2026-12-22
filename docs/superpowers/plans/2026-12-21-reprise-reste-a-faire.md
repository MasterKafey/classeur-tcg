# Reprise des données — points reportés

## Constaté pendant la reprise réelle (2026-12-21)
- **Lien Cardmarket heuristique en cas d'égalité :** LC06 (5 cartes, toutes rééditées dans LCKC) a été rattachée à l'extension Cardmarket de LCKC. La règle d'égalité choisit le plus petit identifiant, donc la mauvaise extension. Corrigé à la main par un lien `manual` vers la bonne extension. À améliorer : départager par le nombre de produits proche du nombre de cartes, ou par le nom ou le code de l'extension, et offrir l'écran d'administration des liens (plan 6). — fait au plan 5 (Task 5)
- **Exemplaires sans cote :** 17 exemplaires de L5DD et 1 de LCKC. C'est le même nombre dans l'ancien site : il ne s'agit pas d'une régression.

## Qualité
- ~~`ValidateCardNameHandler` : la relecture sous verrou ne relit rien (identity map de Doctrine) ; le commentaire est donc inexact.~~ — fait au plan 7
- ~~`SyncSetNow` ne signale pas un passage en file refusé (le cas ne se produit que pour une extension absente).~~ — fait au plan 7
- ~~`DbalLegacySource` : `rollBack()` dans un `finally` peut masquer l'erreur d'origine si la connexion tombe.~~ — fait au plan 7
- Noms français de l'ancien site : les entités HTML ne sont pas décodées (aucune dans les données réelles). — gardé : la reprise est ponctuelle et déjà faite.
- `FakeClasseur` (tests unitaires de la reprise) reproduit le comportement des autres contextes et peut s'en écarter ; le test fonctionnel couvre les vrais traitements. — gardé tel quel au plan 7 (décision) ; à relire si les contextes changent.
- ~~`LegacySet::$language` est lu mais ignoré : toutes les possessions sont reprises en français. Les 4 extensions réelles sont en français.~~ — fait au plan 7 (avertissement journalisé quand la langue d'une extension n'est pas `fr`)
