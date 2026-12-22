# ADR 0003 — Modules de jeu et périmètre de synchronisation

- Statut : accepté
- Date : 2026-12-19

## Contexte

Le catalogue (jeux, extensions, cartes, versions) est commun à tous les comptes et alimenté automatiquement par des sources externes (YGOPRODeck pour Yu-Gi-Oh!, Scryfall pour Magic). Le projet vise plusieurs jeux à terme : il faut que l'ajout d'un jeu soit local, et que la synchronisation reste respectueuse des sources, qui sont des services publics gratuits.

## Décision

### Un module par jeu dans `Infrastructure/Game`

Chaque jeu est un module `src/Catalog/Infrastructure/Game/<Jeu>/` qui implémente le port `GameModule` (`Domain/Port`) et rassemble tout ce qui lui est propre :

- ses **règles** (`GameRules`) : numéro d'une carte, noms, correspondance des raretés de la source, règles particulières d'une extension, attributs, rareté par défaut ;
- sa **source** (`CatalogSource`) : où et comment lire extensions et cartes ;
- ses **raretés** (table de référence, recopiée en base au début de chaque synchronisation).

Les modules sont découverts par le tag de service `app.game_module` et exposés par `GameRegistry` (port d'`Application`, implémenté par `TaggedGameRegistry`). Le `Domain` et l'`Application` du catalogue ne connaissent que les ports : **ajouter un jeu ne modifie ni l'un ni l'autre**, et aucun `if ($game === 'yugioh')` n'apparaît hors du module du jeu. Deptrac vérifie la direction des dépendances ; la règle « pas de test sur le code de jeu » est une règle de revue.

Une rareté que la source mentionne mais que le module ne connaît pas n'est jamais rejetée : elle devient une rareté générée `X-<slug>` (ordre 900, non prestigieuse).

### Magic : la source Scryfall

Le module `Magic` lit l'[API publique de Scryfall](https://scryfall.com/docs/api), choisie par `MAGIC_CATALOG_SOURCE` (`scryfall` par défaut, `fixture` pour la CI et les démos). Une version est une finition d'une impression (normale, foil, gravée) ; l'identifiant Cardmarket que Scryfall fournit relie directement la version à son produit Cardmarket (correspondance exacte, sans heuristique).

Scryfall demande de respecter son étiquette, que le client applique :

- un `User-Agent` et un `Accept` explicites sur chaque requête ;
- au moins 100 ms entre deux requêtes (le client partagé est limité par hôte) ;
- aucune adresse e-mail dans le `User-Agent` ;
- les images sont téléchargées une seule fois depuis `cards.scryfall.io`, puis servies par notre API, sans jamais être commitées.

### Périmètre de la synchronisation (décidé par l'auteur)

- La **liste des extensions** de chaque jeu est synchronisée chaque jour, pour toutes les extensions.
- Le **contenu** (cartes, versions, images) n'est chargé que pour une extension *suivie* : suivie par au moins un utilisateur, ou activée par un administrateur.
- Une extension suivie est **rafraîchie chaque semaine** (ou aussitôt en cas d'erreur).
- Une extension qui n'est plus suivie n'est **plus rafraîchie**.
- **Rien n'est jamais supprimé** par une synchronisation : ni extension, ni carte, ni version.

### Stratégie anti-abus envers les sources

- Au moins **100 ms entre deux requêtes** vers un même hôte.
- User-Agent du projet (`Classeur/1.0 (+https://github.com/MasterKafey/classeur-tcg)`), **sans adresse e-mail**.
- Les **images sont téléchargées une seule fois** puis servies par notre API ; le navigateur n'appelle jamais le serveur de la source.
- Un **utilisateur ne déclenche jamais d'appel direct** à une source : tout passe par la file de messages, traitée par le worker.
- Le suivi est borné : **300 extensions par compte** et **30 suivis par heure**.
- Quand le filtrage par extension de la source échoue, la base complète de repli est téléchargée puis **gardée en cache 24 h**.

## Conséquences

- Une nouvelle source ou un nouveau jeu se branche sans toucher au cœur ; le coût est un module à écrire et à tester avec des réponses enregistrées (aucun appel réseau dans les tests).
- Un utilisateur qui suit une extension attend la fin de la file avant de voir son contenu (statut « En préparation »).
- Les données de la source qui disparaissent restent chez nous : un nettoyage éventuel serait une décision séparée.
