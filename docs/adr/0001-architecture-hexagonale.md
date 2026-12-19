# ADR 0001 — Architecture hexagonale par contextes

## Statut

Acceptée.

## Contexte

Classeur est un site de gestion de collections de cartes multi-TCG. Le domaine (comptes, catalogue, collection, cotes) doit rester testable sans framework ni base de données, et évoluer contexte par contexte.

## Décision

Le code de `api/src` est organisé par **contextes** (`Identity`, puis `Catalog`, `Collection`, … et `Shared`), chacun découpé en quatre couches :

- `Domain` : entités, objets-valeurs, événements, ports (interfaces). PHP pur.
- `Application` : cas d'usage (commandes, requêtes, gestionnaires) qui orchestrent le domaine via les ports.
- `Infrastructure` : adaptateurs (Doctrine, e-mail, horloge système…). Mapping Doctrine en XML dans `Infrastructure/Persistence/Doctrine/mapping/`.
- `Presentation` : points d'entrée (contrôleurs HTTP, commandes console).

## Règles de dépendance

- `Domain` ne dépend que de PHP et de `src/Shared/Domain` : aucun `use Symfony\…`, `Doctrine\…`, aucun attribut de framework.
- `Application` dépend de `Domain` (et de `Shared`), jamais de `Infrastructure` ni de `Presentation`.
- `Infrastructure` et `Presentation` dépendent de `Application` et de `Domain`.
- Un contexte n'accède à un autre que par sa couche `Application` (requêtes) ou ses événements d'intégration.
- Identifiants UUID v7 générés dans le domaine ; horloge injectée via le port `Shared\Domain\Clock`.

Ces règles sont vérifiées automatiquement par Deptrac en intégration continue : `api/deptrac.yaml` pour les couches, `api/deptrac.contexts.yaml` pour les contextes (`Shared` ne dépend d'aucun contexte ; un contexte n'atteint un autre que par sa couche `Application` ou ses événements `Domain/Event`).

Les exceptions d'un contexte sont traduites en `problem+json` par un `ExceptionProblemMapper` de sa couche `Presentation` (par exemple `IdentityProblemMapper`), que l'écouteur partagé collecte par étiquette : `Shared` ne connaît aucune exception de contexte. Les gestionnaires de sécurité qui produisent des réponses HTTP (succès/échec de connexion, point d'entrée, accès refusé) vivent dans `Presentation/Http/Security` ; l'`Infrastructure` ne dépend pas de la `Presentation`.

## Conséquences

- Les tests du domaine et de l'application s'exécutent sans I/O (dépôts en mémoire).
- Un peu plus de code d'infrastructure (mappers, adaptateurs) en échange d'un domaine isolé.
