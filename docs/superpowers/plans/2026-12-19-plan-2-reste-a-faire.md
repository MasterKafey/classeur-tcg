# Plan 2 — points reportés aux plans suivants

Relevés pendant les relectures du plan 2 et volontairement reportés. Chaque plan concerné les reprend.

## Plan 3 (collection)
- ~~`SetPage` : la fenêtre de 2 min pendant laquelle la page réinterroge l'API pour les images manquantes démarre au montage, pas au passage à `ready`. Une extension ouverte pendant sa préparation et prête plus de 2 min après garde ses images génériques jusqu'au rechargement.~~ Fait au plan 3 : le classeur (`BinderPage`) démarre la fenêtre à la première réponse « prête ».
- ~~Le suivi d'une extension compte chaque tentative dans le limiteur, même un re-suivi idempotent (règle du plan, à réévaluer à l'usage).~~ — fait au plan 7
- ~~L'erreur de suivi n'est pas effacée au changement d'onglet ou de recherche.~~ Fait au plan 3.

## Synchronisation du catalogue
- ~~`RefreshTrackedSets` relance chaque jour `DownloadSetImages` pour une extension dont une image est introuvable à la source (404) ou dont un numéro de carte fait 11 à 16 caractères : prévoir un marqueur « image indisponible » ou une date de dernière tentative.~~ — fait au plan 7
- ~~Les colonnes bornées autres que le numéro (`source_card_id` VARCHAR(64), noms…) font encore échouer toute la fusion d'une extension si la source envoie une valeur trop longue : appliquer le même « ignorer et journaliser ».~~ — fait au plan 7
- ~~Une extension en échec `source_empty` après le repli sur la base complète est retentée chaque jour (un téléchargement complet par jour).~~ — fait au plan 7
- ~~`HttpImageFetcher` suit les redirections sans revérifier le schéma : `max_redirects: 0` ou nouvelle vérification.~~ — fait au plan 7
- ~~Deux `SyncSetList` concurrents peuvent se heurter sur la contrainte d'unicité.~~ — fait au plan 7
- ~~Les codes `X-` de rareté se confondent au-delà de 40 caractères ; un libellé de rareté `X-` peut être dégradé par une mise à jour sans libellé.~~ — fait au plan 7
- ~~Commande `app:catalog:sync-sets` : trace brute en cas d'erreur de la source.~~ — fait au plan 7

## Plan 4 (Cardmarket)
- ~~Déplacer `ThrottledHttpClient` dans `Shared` quand un deuxième contexte appellera l'extérieur.~~ — fait au plan 7 (il vit dans `Shared\Infrastructure\Http`, avec `Sleeper`)

## Mise en ligne
- ~~Mention « produit non officiel » (spec §3) maintenant que des images de cartes sont affichées.~~ — fait au plan 7
- ~~Le planificateur suppose un seul worker (pas de verrou).~~ — fait au plan 8 (verrous consultatifs PostgreSQL, `LOCK_DSN`)

## Qualité / outillage
- ~~Recherche d'extensions : index btree inutilisable pour `contains`, deux allers-retours.~~ — fait au plan 7 (index GIN `pg_trgm`, une seule requête)
- ~~Tests : `SystemSleeper` fait de vraies pauses dans les tests noyau ; pas de test de consommation réelle de `UserDeleted` depuis le transport ; pas de test que la synchronisation admin d'un jeu passe par la file.~~ — fait au plan 7 (`NullSleeper` dans le noyau de test)
- La PR #1 porte encore la porte Deptrac « contextes » cassée (`-c` ignoré) : corrigée seulement à partir de la branche du plan 2. — gardé : ne concerne que l'historique de la PR #1, sans objet une fois la pile fusionnée.
