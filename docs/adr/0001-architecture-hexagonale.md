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

Ces règles seront vérifiées automatiquement par Deptrac en intégration continue.

## Conséquences

- Les tests du domaine et de l'application s'exécutent sans I/O (dépôts en mémoire).
- Un peu plus de code d'infrastructure (mappers, adaptateurs) en échange d'un domaine isolé.
