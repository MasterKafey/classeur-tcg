# ADR 0002 — Cookie de session et protection CSRF

- Statut : accepté
- Date : 2026-12-19

## Contexte

L'interface React (`web/`) et l'API Symfony (`api/`) sont servies sous la même origine côté navigateur : Vite proxifie `/api` vers PHP en développement, et un reverse proxy fera de même en production. Il faut choisir comment authentifier les appels et comment se protéger du CSRF (une page tierce qui fait émettre au navigateur d'un utilisateur connecté une requête qui modifie son compte ou sa collection).

## Décision

### Session côté serveur dans un cookie, pas de JWT

- L'identité est portée par une **session Symfony** stockée dans PostgreSQL (`PdoSessionHandler`, table `sessions`), référencée par le cookie `classeur_session` (30 jours, `HttpOnly`, `SameSite=Lax`, `Secure` automatique en HTTPS).
- Un JWT stocké dans le navigateur serait lisible par tout script de la page (XSS) ou, dans un cookie, exposerait le même problème CSRF. Surtout, il ne peut pas être révoqué : or nous voulons que le blocage d'un compte ou un changement de mot de passe coupe les autres sessions. Avec une session serveur, `SecurityUser` (`EquatableInterface`) compare id, empreinte du hash du mot de passe et statut à chaque requête : si l'un change, la session tombe.
- La session ne contient que l'id du compte, ses rôles, son statut et une empreinte `crc32c` du hash du mot de passe : ni le hash, ni l'e-mail, ni le nom affiché ne sont écrits dans la table `sessions` ; le compte est rechargé depuis la base à chaque requête.
- Les rôles font partie de la comparaison (`isEqualTo`) : **donner ou retirer le rôle administrateur déconnecte le compte visé** sur tous ses appareils ; il se reconnecte avec ses nouveaux droits. C'est voulu (un retrait de droits prend effet immédiatement) ; l'administrateur qui agit sur un autre compte reste connecté.
- Le coût (une lecture en base par requête authentifiée) est négligeable pour un service à l'échelle d'une communauté de collectionneurs.

### CSRF : `SameSite=Lax` + JSON obligatoire

Deux barrières cumulées, sans jeton CSRF à échanger :

1. `SameSite=Lax` : le navigateur n'envoie pas le cookie sur les requêtes `POST`/`PUT`/`PATCH`/`DELETE` initiées par un autre site.
2. Toute requête `/api` dont la méthode n'est pas `GET`, `HEAD` ou `OPTIONS` doit porter `Content-Type: application/json`, sinon elle est rejetée en **415** (`code: "json_required"`) avant même d'atteindre le pare-feu ; un corps qui n'est pas un objet JSON valide donne **400** (`invalid_json`). Un formulaire HTML ne peut émettre que `application/x-www-form-urlencoded`, `multipart/form-data` ou `text/plain`, et une requête `fetch` avec `application/json` depuis un autre site déclenche une pré-requête CORS que l'API ne autorise pas.

Conséquences :

- les routes `GET` ne doivent **jamais** modifier d'état ;
- l'API n'active pas CORS pour d'autres origines ; si une origine tierce devait un jour être autorisée, cette règle serait à réexaminer ;
- le client web envoie toujours `Content-Type: application/json` (y compris pour `logout`, sans corps) ;
- cette règle est implémentée dans `Shared/Presentation/Http/JsonRequestListener` (priorité supérieure à celle du pare-feu) et testée dans `CsrfAndErrorsTest`.

## Autres choix liés

- Erreurs en `application/problem+json` avec un `code` stable, traduit par l'interface.
- Limites : connexion 5 échecs / 15 min (e-mail + IP), inscription 5 / h / IP et 3 / h / e-mail, renvoi de confirmation et réinitialisation 3 / h / e-mail et 10 / h / IP ; dépassement → 429 `too_many_requests`.
- Anti-énumération : l'inscription et le renvoi de confirmation répondent toujours 202 ; le statut du compte (non confirmé, bloqué) n'est révélé qu'après vérification du mot de passe. Un e-mail inconnu ou mal formé coûte le même temps de hachage qu'un mauvais mot de passe (`EqualizeUnknownUserTimingListener`). Le limiteur de connexion de Symfony normalise l'identifiant (trim, minuscules, NFKD) : les variantes d'un même e-mail partagent le même compteur.
