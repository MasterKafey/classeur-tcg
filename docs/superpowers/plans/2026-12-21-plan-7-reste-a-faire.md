# Plan 7 — points reportés

Relevés pendant les relectures du plan 7 et volontairement reportés. Les lignes propres à la production sont sous « Mise en ligne » : elles alimentent le plan 8.

## Relevé au plan 7

### Événements et comptes
- L'événement `UserDeleted` peut être perdu entre le commit et la mise en file : une panne à cet instant laisse les données des autres contextes. Une outbox est à envisager.
- La purge et la réinitialisation du mot de passe peuvent se croiser : pas de verrou de ligne sur le compte.
- La purge traite tous les comptes d'un coup, sans traitement par lots.
- Un rollback avalé (journalisé) peut laisser la connexion « en transaction ».
- Quand plusieurs gestionnaires d'un événement échouent, un seul est relancé.
- Les caractères invisibles U+2060 et U+180E ne sont pas retirés des noms.
- L'enregistrement lit le contenu d'extension en cache pendant 60 s (une saisie peut s'appuyer sur un contenu un peu ancien).
- Le suivi ou l'activation d'une extension par un utilisateur remet en file une extension en `source_empty` : voulu (action explicite).
- Le message « source indisponible : » peut s'afficher avec une raison vide (cosmétique : on retombe sur le message précédent).
- La règle SQL du libellé de rareté `X-` est couplée à `Rarity::unknown` (un test de contrat la verrouille).
- Le calcul des cotes du jour (`pricedToday`) charge toutes les correspondances en mémoire ; un test porte un nom imprécis.
- Le fichier Cardmarket en cache est relu en entier (analyse en flux) à chaque lecture ; ne coûte que du CPU, côté worker ou console.
- Le jeton n'est pas vérifié dans les fixtures de l'enregistrement rapide.
- Le cache de l'enregistrement rapide (60 s) peut être périmé d'un conteneur à l'autre (`var` propre à chaque conteneur en développement) et après un changement de nom (validation, correction acceptée) : à revoir avec plusieurs workers au plan 8.
- `Uuid::useClock` est un crochet statique du domaine, utilisé seulement par les tests ; `useClock(null)` remet à zéro l'état monotone, ce qui peut produire un identifiant plus petit dans la même milliseconde.
- Test intermittent de `BatchesTest` (ordre des lots, identifiants UUIDv7 de la même milliseconde ?) : OUVERT, cause inconnue. Il a échoué une fois pendant la tâche 3 et n'a pas pu être reproduit ; le générateur est pourtant déjà monotone. À surveiller en CI.
- Aucun test du comportement des caractères `%` et `_` dans les recherches `LIKE`.
- Le contrôle de l'en-tête `Host` de Vite n'est testé qu'en GET.
- L'image Docker sans apcu n'a pas été reconstruite localement (la CI construit le Dockerfile).
- Les index GIN sont déclarés comme index simples dans le mapping `Set.orm.xml` : un `schema:create` ou un futur `migrations:diff` depuis zéro produirait des index btree (à signaler par un commentaire renvoyant à `Version20261222004217`).

### Collection et cotes
- Les re-suivis d'une extension ne sont pas plafonnés.
- Le rattrapage de 14 h est sauté si une cote partielle du jour existe déjà.

### Interface
- Le contour de focus de la liste `ul tabIndex=-1` n'est pas traité.
- Un `setTimeout(0)` subsiste dans `BinderPage.test`.
- Un import croisé de `debounce` entre composants reste à nettoyer.
- Les régions `aria-live` ne sont testées que sur « mot de passe oublié ».
- Les paragraphes `.form-ok` vides occupent une place dans la pile du formulaire (pas de règle `:empty` ; `display: none` peut gêner l'annonce, un masquage visuel est plus sûr).
- `LineChart` : l'indicateur de pointeur (`focusedByPointer`) peut rester vrai si l'appui se termine hors du tracé ; à remettre à zéro au `blur`.

### Outillage
- `CODES_NOT_IN_OPENAPI` est tenu à la main.
- Les anciens codes de rareté `X-` tronqués ne sont pas migrés.

## Mise en ligne
- Rien de nouveau propre à la production : les points ci-dessus relèvent du code applicatif. Les entrées du plan 8 sont les sections « Mise en ligne » des autres fichiers `*-reste-a-faire.md`. — gardé : simple renvoi, sans ligne à faire ; les limites qui comptent en production sont dans `docs/deploiement.md` (« Limites connues »).
