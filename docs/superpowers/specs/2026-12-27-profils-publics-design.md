# Profils publics — conception

## Intention

Chacun doit pouvoir montrer sa collection : la consulter soi-même comme un visiteur, la faire voir à ses proches, ou la laisser ouverte à tous. Le choix est volontairement simple : un profil est **public ou privé**. Pas d'amis, pas de lien secret, pas d'annuaire : l'adresse du profil suffit (`/u/{pseudo}`).

## Objectifs

- Un réglage « Profil public » par compte, **désactivé par défaut**.
- Un **pseudo** unique et stable par compte, qui forme l'adresse `/u/{pseudo}`.
- Une page de profil en lecture seule, accessible **sans compte** : nom affiché, extensions suivies en tuiles magazine (éventail de couverture, complétion), et pour chaque extension le classeur en lecture seule (grille, filtres, regroupement, zoom avec versions et quantités).
- Dans « Mon compte » : choisir son pseudo, activer ou non le profil public, copier l'adresse, « Voir mon profil ».

## Non-objectifs

- Amis, abonnements, liens partageables, commentaires, messagerie, échanges.
- Liste ou recherche des profils publics.
- Référencement (balises par profil, sitemap) : la page reste une page de l'application.
- Redirection d'un ancien pseudo vers le nouveau.

## Anti-objectifs (échec même si « ça marche »)

- Un visiteur voit l'e-mail, la **valeur** (cotes, total, historique de valeur), l'historique des saisies, les corrections de noms ou quoi que ce soit d'administration.
- Un visiteur peut **modifier** quoi que ce soit, ou déclencher une écriture.
- On peut deviner qu'un compte privé existe : un profil privé et un pseudo inconnu répondent exactement pareil (404, même corps).
- Le profil expose une extension que le propriétaire ne suit pas.

## Approches envisagées

1. **Lectures publiques dédiées** `/api/profiles/{pseudo}/…` qui réutilisent les requêtes existantes (elles acceptent déjà un `userId` arbitraire) en ne renvoyant que les champs autorisés — **retenue** : la frontière entre « ce que je modifie » et « ce que je regarde » reste nette, et la liste des champs exposés est explicite.
2. Ajouter un paramètre « propriétaire » aux routes actuelles de collection — écartée : mélange lecture d'autrui et écriture de soi dans les mêmes contrôleurs, risque de fuite (valeur, historique) au moindre oubli.
3. Pages publiques rendues côté serveur — écartée : doublerait tout l'affichage du classeur déjà fait en React.

## Ce qui a été décidé

### Compte (contexte Identity)

- `identity_user` gagne `handle` (texte, unique, minuscules) et `profile_public` (booléen, défaut `false`).
- Pseudo : 3 à 30 caractères, `^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$`, pas de `--`. Mots réservés refusés : `admin`, `api`, `compte`, `extensions`, `connexion`, `inscription`, `u`, `moi`, `classeur`, `aide`, `support`.
- Pseudo initial, à l'inscription et par la migration pour les comptes existants : le nom affiché translittéré (accents retirés), minuscules, autres caractères → `-`, tronqué à 30 ; s'il est trop court ou réservé, `collectionneur` ; en cas de collision, suffixe `-2`, `-3`… La migration et l'inscription produisent le même pseudo pour un même nom (fonction de domaine unique).
- `PATCH /api/me` accepte `handle` et `profilePublic` (null = inchangé, comme les champs actuels). Pseudo déjà pris → 409 problem+json ; invalide ou réservé → 422.
- `GET /api/me` expose `handle` et `profilePublic`.
- Changer de pseudo prend effet immédiatement ; l'ancienne adresse répond 404.

### Lectures publiques (contexte Collection, s'appuie sur Identity et Catalog)

Routes **ouvertes sans session** (ajoutées à `access_control`), limitées par IP (nouveau limiteur `public_profile`, 120 requêtes par minute, 429 au-delà) :

- `GET /api/profiles/{handle}` → `{ handle, displayName, cardLanguage, followedSets: [{ id, game, code, name, releaseDate, declaredCardCount, status, ownedCardCount, cover }] }` — mêmes extensions et même couverture que `GET /api/collection/followed-sets`, plus le nombre de cartes distinctes possédées pour afficher la complétion ; pas de `followedAt`.
- `GET /api/profiles/{handle}/sets/{setId}` → le détail de l'extension (comme `GET /api/catalog/sets/{id}`) et les possessions (comme `GET /api/collection/sets/{setId}/holdings` : `printingId`, `language`, `quantity`). 404 si l'extension n'est pas suivie par le propriétaire.
- Profil privé, pseudo inconnu, extension non suivie : **404 identique**.
- Le propriétaire connecté voit son propre profil même privé (aperçu) ; la page le signale par un bandeau « Ton profil est privé : toi seul le vois ».
- Les images de cartes (`/api/catalog/images/…`) deviennent publiques : ce sont des données de catalogue, pas des données de compte.
- Aucune route de prix, de valeur, de lots ou de corrections n'est ouverte.
- Une requête Identity `FindPublicProfile(handle, viewerId?)` renvoie l'identifiant du propriétaire si le profil est visible pour ce visiteur, sinon rien ; Collection la pose via le `QueryBus` (règle Deptrac existante).

### Site (web)

- Routes `/u/:handle` et `/u/:handle/:setId`, **hors** `RequireAuth`. En-tête : la barre habituelle si le visiteur est connecté, sinon une barre minimale (logo, « Classeur », « Se connecter »).
- Page profil : nom affiché, nombre d'extensions et de cartes, tuiles magazine (`SetTile`) qui mènent à `/u/:handle/:setId`. Aucune extension suivie → « Aucune extension pour l'instant ».
- Classeur public : `BinderPage` en mode lecture seule, alimenté par la route publique. Sont absents : valeur, « Ajout rapide », historique, boutons + / −, panneau de cote, correction de nom. Fil d'Ariane : « {nom affiché} › {extension} ». Les noms de cartes suivent la langue du propriétaire (`cardLanguage` du profil).
- 404 de l'API → page « Ce profil n'existe pas ou n'est pas public. »
- « Mon compte », nouvelle section « Profil public » : champ pseudo (avec aperçu de l'adresse), interrupteur « Rendre mon profil public », bouton « Copier l'adresse », lien « Voir mon profil ».

## Contraintes

- Architecture hexagonale existante et Deptrac ; TDD ; OpenAPI régénérée et types web.
- Libellés en français dans `fr.json`, commentaires en anglais, jetons CSS uniquement.
- Aucun libellé e2e existant ne change.
- e2e (CI seulement) : un compte suit DEMO1, choisit un pseudo, rend son profil public ; un visiteur sans session ouvre `/u/{pseudo}`, voit la tuile, ouvre le classeur en lecture seule sans « Ajout rapide » ni valeur ; le profil repassé en privé répond « n'existe pas ou n'est pas public ».

## Laissé au constructeur

- Découpage en tâches, noms internes des classes, emplacement exact des composants.
- Forme exacte de la barre minimale et du bandeau d'aperçu, dans le style existant.
- Comment `BinderPage` reçoit ses données en mode public (props, hooks paramétrés) tant que les écritures sont impossibles par construction.
