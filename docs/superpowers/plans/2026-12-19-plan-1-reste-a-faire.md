# Plan 1 — points reportés aux plans suivants

Relevés pendant les relectures du plan 1 et volontairement reportés. Chaque plan concerné les reprend.

## Plan 3 (collection) — avant d'ajouter des abonnés à `UserDeleted`
- ~~`UserDeleted` est publié de façon synchrone après le commit : un abonné en échec renverrait une 500 et laisserait des données. Passer en asynchrone avec reprises, ou en outbox.~~ — fait au plan 7 (transport `async`, 5 reprises à partir d'une minute, ×2)
- ~~`MessengerEventPublisher` ne déballe pas `HandlerFailedException`.~~ — fait au plan 7

## Mise en ligne
- ~~`trusted_proxies` (sinon l'IP du client est celle du proxy et les limiteurs sont partagés).~~ — fait au plan 8 (`TRUSTED_PROXIES`)
- ~~Pool de cache des limiteurs partagé entre instances (aujourd'hui sur le système de fichiers).~~ — fait au plan 8 (`cache.rate_limiter` en base, table `cache_items`)
- ~~Service `worker` dans le compose de production~~ — fait au plan 8 (`compose.prod.yaml`) ; ~~middlewares `doctrine_ping_connection` / `doctrine_close_connection` pour le consommateur~~ — déjà en place (`doctrine_dbal_ping_connection` / `doctrine_dbal_close_connection` sur command.bus et event.bus), vérifié au plan 8.
- ~~Purge planifiée des jetons expirés et des comptes jamais confirmés.~~ — fait au plan 7 (`app:identity:purge`, chaque jour à 4 h)
- ~~En-têtes de sécurité (CSP, HSTS), images Docker de production.~~ — fait au plan 8 (image `frankenphp_prod`, `security-headers.caddy`)
- ~~`Retry-After` sur les réponses 429.~~ — fait au plan 7
- ~~Choisir une licence (composer.json indique `proprietary` en attendant).~~ — fait au plan 8 (MIT : `LICENSE`, `composer.json`, `package.json`)
- Lenteur du montage de fichiers sous Windows : volumes nommés pour `vendor/` (`var/` est déjà hors du montage). — gardé volontairement : dev seulement, sans effet en production ; `vendor/` reste monté pour que l'éditeur et l'analyse de l'hôte le voient.
- ~~Le planificateur suppose un seul worker : un verrou est nécessaire dès qu'il y en a plusieurs.~~ — fait au plan 8 (verrous consultatifs PostgreSQL, `LOCK_DSN`)

## Qualité / outillage
- ~~La liste `API_CODES` de `web/src/api/errors.test.ts` est maintenue à la main : la dériver de l'API.~~ — fait au plan 7
- ~~Mutant survivant : la suppression de `users->save` dans `ChangePasswordHandler` n'est pas détectée.~~ — fait au plan 7
- ~~Le message `invalid_password` mentionne « 10 à 4096 caractères » alors qu'une limite de 4096 octets s'applique aussi.~~ — fait au plan 7
- ~~La règle Deptrac `Vendor` est une liste blanche.~~ — gardée au plan 7 comme choix volontaire, documentée dans `deptrac.yaml`
- ~~`UuidTest` dépend encore de l'horloge réelle ; compteur Uuid par processus/thread.~~ — fait au plan 7 (horloge injectable dans `Uuid`, identifiants strictement croissants dans un processus, test à horloge figée)
- ~~Proxy Vite : en-tête `Host` forcé ; désynchronisation `VITE_PORT` / `APP_WEB_URL` ; `npm ci` à chaque démarrage du conteneur web.~~ — fait au plan 7
- ~~Lenteur du montage de fichiers sous Windows : envisager des volumes nommés pour `vendor/` et `var/`.~~ — déplacée sous « Mise en ligne »
- ~~PHPStan dépend d'un effet de bord du `cache:clear` de composer ; apcu inutilisé ; `HTTP3_PORT` dupliqué.~~ — fait au plan 7 (`composer phpstan`, apcu retiré, `HTTP3_PORT` supprimé)

## Comptes — petits défauts acceptés
- ~~Le jeton est consommé avant l'enregistrement de l'utilisateur (ResetPassword, ConfirmEmail) : en cas d'échec, il faut redemander un lien.~~ — fait au plan 7
- ~~Le mot de passe est vérifié avant le verrou dans DeleteAccount (fenêtre étroite si le mot de passe change en même temps).~~ — fait au plan 7
- Une session volée peut épuiser le quota `current_password` (blocage de 15 minutes) ; le limiteur par adresse à l'inscription permet de bloquer l'inscription d'une adresse pendant une heure. — gardé : c'est le prix de la protection contre la force brute, et les deux blocages sont courts.
- ~~`Security::login()` met à jour `lastLoginAt` lors d'un changement de mot de passe.~~ — fait au plan 7
- ~~`rollBack()` peut masquer l'exception d'origine si la connexion est perdue.~~ — fait au plan 7
- ~~Détection de la violation d'unicité par recherche de texte~~ — fait au plan 7
- `TIMESTAMP(0)` tronque les microsecondes. — gardé : la seconde suffit aux usages ; l'ordre des lots ne dépend que de l'identifiant, strictement croissant.
- ~~Écrans : bouton de connexion reste occupé après succès ; `sent` non réinitialisé dans « Mot de passe oublié » ; pas d'`aria-live` sur le bouton de confirmation ; formulaire de profil initialisé une seule fois ; écran d'administration sans test de bout en bout~~ — fait au plan 5 (Task 10) et au plan 7 (Task 6)
- ~~Tests manquants : cas de conception de `AdminGuardTest`, espaces Unicode dans les noms, format du hash des jetons.~~ — fait au plan 7
