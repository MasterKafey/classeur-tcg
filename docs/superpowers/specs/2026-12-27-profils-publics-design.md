# Profils publics — conception

## Intention

Chacun doit pouvoir montrer sa collection : la consulter soi-même comme un visiteur, la faire voir à ses proches, ou la laisser ouverte à tous. Le choix est volontairement simple : un profil est **public ou privé**. Pas d'amis, pas de lien secret, pas d'annuaire : l'adresse du profil suffit (`/u/{pseudo}`).

## Objectifs

Deux volets livrés ensemble : les profils publics, et une reprise de la page d'une extension (que le profil public réutilise en lecture seule).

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

- Un visiteur voit l'e-mail, la **valeur** de la collection (total, valeur d'une extension, historique de valeur, quantité × cote), l'historique des saisies, les corrections de noms ou quoi que ce soit d'administration. La cote d'une carte, version par version, est permise (décision de l'utilisateur, 2026-12-30) : c'est une donnée de marché, pas la valeur de la collection.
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
- Un pseudo abandonné (changement ou suppression du compte) se libère immédiatement et peut être repris par un autre compte (décision de l'utilisateur, 2026-12-27).
- Changements de pseudo limités par compte (nouveau limiteur `handle_change`, 10 par heure, 429 au-delà). *Choix du concepteur.*
- Le 409 « pseudo déjà pris » révèle qu'un compte porte ce pseudo, même privé : c'est accepté. L'anti-objectif « deviner qu'un compte privé existe » porte sur les routes `/api/profiles/…` seulement. *Choix du concepteur.*

### Lectures publiques (contexte Collection, s'appuie sur Identity et Catalog)

Routes **ouvertes sans session** (ajoutées à `access_control`), limitées par IP (nouveau limiteur `public_profile`, 120 requêtes par minute, 429 au-delà) :

- `GET /api/profiles/{handle}` → `{ handle, displayName, cardLanguage, followedSets: [{ id, game, code, name, releaseDate, declaredCardCount, status, cardCount, ownedCardCount, cover }] }` — mêmes extensions et même couverture que `GET /api/collection/followed-sets` ; `cardCount` (cartes réellement au catalogue, comme `GetSetCardCounts`) et `ownedCardCount` (cartes distinctes possédées) donnent la même complétion que celle que voit le propriétaire sur sa tuile ; pas de `followedAt`. *Choix du concepteur.*
- `GET /api/profiles/{handle}/sets/{setId}` → le détail de l'extension (comme `GET /api/catalog/sets/{id}`) et les possessions (comme `GET /api/collection/sets/{setId}/holdings` : `printingId`, `language`, `quantity`). 404 si l'extension n'est pas suivie par le propriétaire.
- Profil privé, pseudo inconnu, compte non confirmé ou **bloqué** par un administrateur, extension non suivie : **404 identique**. Bloquer reste la façon de retirer un pseudo ou un nom affiché injurieux. *Choix du concepteur.*
- Le propriétaire connecté voit son propre profil même privé (aperçu) ; la page le signale par un bandeau « Ton profil est privé : toi seul le vois ».
- Les images de cartes (`/api/catalog/images/…`) deviennent publiques : ce sont des données de catalogue, pas des données de compte.
- `GET /api/profiles/{handle}/sets/{setId}/prices` → `{ priceDate, prices: { printingId: PriceView } }`, la dernière cote Cardmarket de chaque version de l'extension, comme `GET /api/pricing/sets/{setId}/prices` (même limiteur, mêmes 404 que la route de l'extension : seulement une extension prête que le propriétaire suit). Ajoutée le 2026-12-30 (décision de l'utilisateur) : cote par version seulement, jamais de total, de valeur d'extension, d'historique ni de quantité × cote.
- Aucune autre route de prix, ni de valeur, de lots ou de corrections n'est ouverte.
- Une requête Identity `FindPublicProfile(handle, viewerId?)` renvoie l'identifiant du propriétaire si le profil est visible pour ce visiteur, sinon rien ; Collection la pose via le `QueryBus` (règle Deptrac existante).

### Site (web)

- Routes `/u/:handle` et `/u/:handle/:setId`, **hors** `RequireAuth`. En-tête : la barre habituelle si le visiteur est connecté, sinon une barre minimale (logo, « Classeur », « Se connecter »).
- Page profil : nom affiché, nombre d'extensions suivies et nombre de cartes distinctes possédées (somme des `ownedCardCount`), tuiles magazine (`SetTile`) qui mènent à `/u/:handle/:setId`. Aucune extension suivie → « Aucune extension pour l'instant ».
- Classeur public : `BinderPage` en mode lecture seule, alimenté par la route publique. Sont absents : valeur, « Ajout rapide », historique, boutons + / −, correction de nom. Le zoom d'une carte montre la cote de chaque version et le panneau « Cote » de la version choisie en lecture seule (dernière cote et son détail, sans courbe d'évolution ni liens de marché), alimentés par la route publique des cotes ; sans réponse de cette route, pas de cote du tout. Fil d'Ariane : « {nom affiché} › {extension} ». Les noms de cartes suivent la langue du propriétaire (`cardLanguage` du profil).
- 404 de l'API → page « Ce profil n'existe pas ou n'est pas public. »
- « Mon compte », nouvelle section « Profil public » : champ pseudo (avec aperçu de l'adresse), interrupteur « Rendre mon profil public », bouton « Copier l'adresse », lien « Voir mon profil ».

### Reprise de la page d'une extension (propriétaire et profil public)

Retour de l'utilisateur après le plan 14 : grandes marges de chaque côté, panneau de détail qui resserre la grille, trois barres de défilement qui coupent le design.

- **Pleine largeur** : la page d'une extension n'est plus limitée à 1320 px ; elle occupe toute la largeur avec une gouttière de 24 px (16 px sous 900 px). La grille gagne des colonnes.
- **Panneau de détail en surimpression** (≥ 900 px) : il glisse depuis la droite **par-dessus** la page (position fixe, sous la barre du haut, environ 380 px, ombre), la grille ne se resserre plus et la troisième colonne disparaît. Il reste non modal : pas de fond assombri, la partie visible de la grille reste cliquable, cliquer une autre carte change son contenu, Échap et « Fermer » le referment, le focus revient à la tuile. Sous 900 px, inchangé : tiroir modal du bas.
- **Défilement** :
  - la colonne de résumé n'a plus sa propre barre : collante en haut si elle tient dans la hauteur de l'écran, sinon elle défile avec la page ;
  - le panneau garde son défilement interne, avec `overscroll-behavior: contain` pour ne pas entraîner la page ;
  - barres fines aux couleurs du thème sur tout le site (`scrollbar-width: thin`, `scrollbar-color` à partir de jetons, équivalent `::-webkit-scrollbar`), en clair comme en sombre.
- Les comportements du plan 14 restent (Ajout rapide qui suspend le panneau, Échap ciblé, flèches, tiroir mobile), ainsi que les libellés e2e.

## Contraintes

- Architecture hexagonale existante et Deptrac ; TDD ; OpenAPI régénérée et types web.
- Libellés en français dans `fr.json`, commentaires en anglais, jetons CSS uniquement.
- Aucun libellé e2e existant ne change.
- e2e (CI seulement) : un compte suit DEMO1, choisit un pseudo, rend son profil public ; un visiteur sans session ouvre `/u/{pseudo}`, voit la tuile, ouvre le classeur en lecture seule sans « Ajout rapide » ni valeur ; le profil repassé en privé répond « n'existe pas ou n'est pas public ».

## Laissé au constructeur

- Découpage en tâches, noms internes des classes, emplacement exact des composants.
- Forme exacte de la barre minimale et du bandeau d'aperçu, dans le style existant.
- Comment `BinderPage` reçoit ses données en mode public (props, hooks paramétrés) tant que les écritures sont impossibles par construction.
