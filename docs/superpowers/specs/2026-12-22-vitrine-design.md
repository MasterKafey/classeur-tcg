# Vitrine de collection : conception

## Intention

L'interface générale dérange l'utilisateur. Plusieurs défauts s'additionnent :
- **Liens :** les liens de la barre sont bleus et soulignés (style par défaut du navigateur), sans repère de la page active.
- **Pages :** elles se réduisent à un grand titre au-dessus de blocs empilés.
- **Retours :** il n'y a qu'un retour fixe, « ← Mes extensions ».
- **Cartes :** elles n'apparaissent que dans le classeur.

Il veut que le site soit une **vitrine de sa collection** : les cartes mises en valeur, pas seulement listées. Les maquettes ont été choisies dans le compagnon visuel le 2026-12-22 :
- **Liste des extensions :** le style « Magazine » ;
- **Page d'une extension :** la direction « B » (colonne de résumé et panneau latéral), avec l'éventail de trois cartes de la direction « Galerie ».

## Objectifs

- **Une identité visuelle cohérente :** polices Chakra Petch et IBM Plex, accents dorés, mêmes jetons de couleur en clair et en sombre.
- **Une navigation lisible :** la page active est visible, et un fil d'Ariane indique où l'on est et ramène à la page parente.
- **Des cartes en premier plan :** à l'Accueil (les trois meilleures), dans la liste des extensions (trois cartes en couverture) et sur la page d'une extension (éventail et grille).
- **Des fonctions inchangées :** suivre ou ne plus suivre, filtres, raretés, regroupement, recherche, quantités, cote, proposition de nom, saisie rapide, historique et annulation, administration.

## Hors périmètre

- **Pages d'authentification :** connexion, inscription et mot de passe gardent leur structure. Elles reprennent seulement le nouvel en-tête de marque si c'est trivial.
- **Administration :** contenu inchangé. Elle reçoit seulement la nouvelle barre de navigation et le fil d'Ariane.
- **Mode classeur double page avec pochettes** (direction « B » du premier écran) : non retenu.
- **Nouvelles fonctions de collection** (listes de souhaits, échanges, statistiques avancées).

## Anti-objectifs

- **Aucune régression fonctionnelle :** les tests vitest et e2e existants restent verts. Un test e2e ne change que si un libellé change volontairement, et ce changement est listé.
- **Aucun ralentissement :** l'Accueil et la liste des extensions ne chargent pas le détail complet des extensions. Les couvertures et les meilleures cartes viennent du serveur en une requête.
- **Aucune perte d'accessibilité :**
  - navigation au clavier, ordre de focus et libellés accessibles ;
  - le panneau latéral se comporte comme une boîte de dialogue non modale ;
  - le tiroir mobile se comporte comme une boîte de dialogue modale ;
  - mouvements réduits respectés.
- **Pas de couleur en dur :** uniquement les jetons de `tokens.css`, sauf le dégradé du logo, qui existe déjà.
- **Pas de défilement horizontal à 375 px.**

## Approches

1. **Refonte sur la base actuelle (retenue).**
   - React et le CSS actuel avec ses jetons, dont les composants de chargement du plan 10.
   - On refait l'agencement et l'habillage des pages, le zoom devient un panneau latéral, et deux ajouts côté serveur.
   - Les fonctions et les tests restent en place.
2. **Bibliothèque d'interface** (Tailwind avec composants tout faits). Écartée : elle réécrirait tout le style, casserait le mode sombre et les jetons, et ferait courir un gros risque de régression pour peu de gain.
3. **Tout côté navigateur.** Écartée : il faudrait charger le détail de chaque extension suivie à chaque visite de l'Accueil, ce qui serait lent.

Choix de l'utilisateur : 1.

## Ce qui est décidé

### Navigation

- **Barre du haut :**
  - à gauche, le logo et « Classeur », qui forment un lien vers l'Accueil ;
  - ensuite les liens texte « Accueil », « Extensions », « Compte » et, pour les admins seulement, « Administration » ;
  - la page active est en couleur d'encre et soulignée d'or ; les autres liens sont en couleur atténuée, sans soulignement ;
  - les liens sont des `NavLink`. Ils portent `aria-current="page"` sur la page exacte et restent actifs sur les sous-pages (« Extensions » est actif sur `/extensions/:setId`).
- **Renommages :**
  - « Mes extensions » devient « Extensions » dans la barre ; le titre de la page reste « Mes extensions » ;
  - « Mon compte » devient « Compte » ;
  - ces renommages sont listés pour la mise à jour des tests e2e.
- **Déconnexion :** elle quitte la barre et passe dans un menu « Compte ».
  - Le lien « Compte » (un `NavLink`) mène à `/compte`.
  - Juste à côté, un petit bouton flèche (libellé accessible « Menu du compte ») ouvre au clic un menu avec « Mon compte » et « Se déconnecter ».
  - Le menu se ferme par Échap ou par un clic à l'extérieur.
- **Mobile (moins de 640 px) :** la barre garde le logo à gauche et un bouton menu à droite. Le menu ouvre la liste des liens et « Se déconnecter ».
- **Fil d'Ariane** (`nav` avec `aria-label="Fil d'Ariane"`) sur les pages profondes :
  - « Extensions › <nom de l'extension> » sur la page d'une extension ;
  - « Administration › Catalogue › <extension> » sur la page des cotes d'une extension.
  - Il remplace les liens « ← Mes extensions » et « ← Catalogue ».
  - Le retour du navigateur garde son comportement naturel.

### Accueil (`/`)

- **Bandeau vitrine :**
  - les trois meilleures cartes de l'utilisateur en éventail, la meilleure au centre et en avant, les deux autres inclinées de part et d'autre ;
  - à côté, une étiquette « Tes plus belles cartes », puis le nom, l'extension et la rareté de la meilleure.
- **« Meilleures » :** trois cartes différentes, chacune représentée par sa meilleure version possédée (quantité ≥ 1). On classe les versions par cote, on garde la première version de chaque carte, puis les trois premières cartes. *(Choix de l'utilisateur : pas deux fois la même carte.)* Pour départager, et pour les versions sans cote, l'ordre de rareté défini plus bas. Seules les versions avec une image (de la version ou de la carte) comptent.
- **Chiffres :** cartes possédées, valeur de la collection, complétion globale. Ce sont les données existantes de progression et de valeur.
- **Tuiles des extensions suivies :** le même composant que la liste des extensions.
- **États :**
  - sans aucune carte possédée, le bandeau est remplacé par une invitation : « Ton classeur est vide », avec le bouton « Choisir des extensions » ;
  - avec moins de trois cartes, l'éventail montre celles qui existent.
- **Graphe de valeur :** le graphe actuel (`ValueSummary`) reste, sous les chiffres.

### Liste des extensions (`/extensions`)

- **Extensions suivies :** une grille de tuiles. Chaque tuile montre :
  - une couverture de trois cartes en éventail ;
  - le nom et le code (en or) ;
  - le jeu ;
  - la barre de complétion avec « possédées / total » ;
  - les étapes de préparation (`SetProgress` compact) tant que l'extension n'est pas prête ;
  - le bouton « Ne plus suivre », placé dans la tuile, discret.
  - Toute la tuile est un lien vers la page de l'extension.
- **Ajouter une extension :** la recherche, les onglets de jeu et les résultats restent sous les tuiles, dans un style aligné (lignes plus aérées, code en or, bouton « Suivre »).
- **Couverture d'une extension :** trois versions de l'extension qui ont une image (celle de la version, sinon celle de la carte).
  - On prend d'abord les versions possédées, de la plus rare à la moins rare, puis on complète avec les plus rares non possédées. *(Choix de l'utilisateur : la possession passe avant la rareté.)*
  - Départage : numéro de carte croissant, comparé comme texte, puisque les numéros sont de longueur fixe dans une extension.
  - Une même carte peut apparaître sous deux versions.
  - Une extension non prête, ou sans image, montre des dos de carte stylisés (jetons dorés, comme l'écran de démarrage).

### Page d'une extension (`/extensions/:setId`)

**Ordinateur** (au moins 900 px) : deux colonnes.

- **Colonne de gauche** (environ 260 px, collée en haut au défilement, et défilant elle-même si elle dépasse) :
  - le fil d'Ariane, puis l'éventail des trois cartes de couverture de l'extension ;
  - le titre et le code ;
  - le jeu et l'état de préparation ;
  - l'anneau de progression, « possédées / total », les doubles et la valeur ;
  - les filtres de statut en liste verticale (Toutes, Possédées, Manquantes, Doubles), avec leurs compteurs ;
  - les raretés en liste verticale, avec « possédées / total » ; elles sont cliquables comme filtre, comme les barres de rareté actuelles ;
  - le regroupement (« Par carte » ou « Par version ») ;
  - le bouton « Saisie rapide » ;
  - l'historique des saisies, en dessous, repliable.
- **Zone de droite :**
  - la recherche en haut ;
  - la grille des cartes : les cartes possédées portent un badge de quantité en or, et une petite étiquette de rareté quand la vue est par version ;
  - les manquantes sont désaturées et assombries, avec leur numéro par-dessus ;
  - les images apparaissent en fondu (plan 10).
- **Panneau latéral** (environ 340 px, à droite) :
  - **Ouverture :** il s'ouvre au clic sur une carte et remplace la boîte de dialogue du zoom. La grille reste visible et cliquable : cliquer une autre carte change le contenu du panneau.
  - **Contenu :** celui du zoom actuel, réorganisé : grande image, nom et numéro, versions (puces), quantités +/− par version, langue, cote et graphe, proposition de nom.
  - **Navigation :** carte précédente et suivante dans l'ordre de la grille filtrée, au clavier (flèches) et par boutons.
  - **Fermeture :** par Échap et par un bouton « Fermer ». Le focus revient alors à la tuile d'origine.
  - **Accessibilité :** `role="dialog"`, `aria-modal="false"`, titre lié par `aria-labelledby`.
  - **Place de la grille :** quand le panneau est ouvert, la grille se resserre (moins de colonnes) plutôt que d'être recouverte.

**Mobile** (moins de 900 px) :
- **Colonne de résumé :** elle passe en haut, compacte. Une ligne réunit l'éventail réduit, le titre, l'anneau et la valeur. Les filtres et les raretés deviennent des puces défilantes horizontalement, dans leur propre conteneur, sans défilement de la page.
- **Panneau :** il devient un tiroir qui monte du bas, modal (`aria-modal="true"`), haut de 85 % de l'écran au plus, et fermable par Échap, par un bouton ou par un glissement vers le bas.

### Ordre de rareté

L'ordre de rareté est celui du catalogue : `catalog_rarity.sort_order` décroissant, du plus rare au plus commun. Il est déjà utilisé par la page d'une extension et la saisie rapide.

Pour Yu-Gi-Oh, cela donne aujourd'hui GMR > STR > CR > QCSR > PSCR > PRSR > GR > SCR > UTR > EA > UR > SR > R > C. Une rareté sans `sort_order` vaut 900 comme ailleurs (`COALESCE(r.sort_order, 900)`) ; on ne crée aucun nouvel ordre. *(Réponse à la relecture : le catalogue fait foi.)*

### Données utilisées *(précisions apportées après relecture)*

- **Image d'une version :**
  - c'est l'image propre de la version (`catalog_printing_image.image_key` non nul), sinon l'image de la carte (`catalog_card.image_key` non nul) ;
  - une clé non nulle signifie que le fichier a été téléchargé et stocké ;
  - l'URL renvoyée est la même forme relative que dans le détail d'une extension (`/api/catalog/images/...`) ;
  - une version sans aucune clé est ignorée.
- **Possession :** une version est possédée quand la somme de `collection_holding.quantity` de l'utilisateur pour cette version, toutes langues confondues, vaut au moins 1.
- **Cote d'une version :** sa cote la plus récente, `COALESCE(trend, avg30, avg)` à la date la plus récente de `pricing_daily_price`. C'est la même règle que la valeur de la collection.
  - Une version avec cote passe toujours avant une version sans cote.
  - Entre versions sans cote, on départage par l'ordre de rareté, puis par le numéro de carte croissant.
- **Nom d'une carte :** l'API renvoie la table `names` (par langue), comme le détail d'une extension. L'interface choisit le nom avec la fonction existante `cardName` (langue préférée, sinon anglais, sinon numéro).
- **Chiffres de l'Accueil :** ce sont les sommes faites côté interface sur `GET /api/collection/progress` (par extension suivie) et `GET /api/collection/value`, qui existent déjà. Aucun autre ajout d'API n'est nécessaire.

### API (deux ajouts, aucune rupture)

- **`GET /api/collection/followed-sets` :**
  - chaque élément gagne `cover`, une liste de 0 à 3 éléments `{ imageUrl: string, rarity: string, number: string }` ;
  - la liste est calculée avec la règle de couverture ci-dessus, pour l'utilisateur courant ;
  - elle est vide si l'extension n'est pas prête.
- **`GET /api/collection/showcase`** (nouveau) :
  - il renvoie `{ cards: [{ printingId, setId, setCode, setName, number, names, rarity, imageUrl, priceCents|null }] }`, de 0 à 3 éléments ;
  - la liste suit la règle des « meilleures » ci-dessus ;
  - la session est requise, et seule la collection de l'utilisateur courant compte ;
  - le nom est donné par `names`, la table par langue.
- **Contrat :** les deux sont décrits dans `openapi.json`, et `schema.d.ts` est régénéré.
- **Performance :** une requête SQL par appel, sans N+1. La cote utilisée est la dernière connue, la même que pour la valeur de la collection.

### Aspect

- **Couleurs :** uniquement les jetons existants. Si un jeton manque (par exemple un fond de bandeau dégradé), on l'ajoute à `tokens.css`, en clair et en sombre.
- **Éventails :** trois images. La centrale, de 0°, est au-dessus. Les latérales sont inclinées de −10° et +10° et légèrement plus bas. Toutes ont une ombre portée. Avec mouvements réduits, aucune animation. Sans mouvements réduits, l'éventail s'ouvre légèrement au survol.
- **Tuiles et cartes :** coins arrondis (`--radius`), bordure `--line` et fond `--panel`. Au survol, une élévation légère, désactivée avec mouvements réduits.
- **Chargements :** les composants du plan 10 restent utilisés : silhouettes, anti-flash de 150 ms, boutons occupés. Les silhouettes suivent les nouvelles formes : tuiles avec éventail, colonne de résumé.

## Laissé à l'implémentation

- **Composants :** leurs noms et leur découpage (par exemple `CardFan`, `SetTile`, `SidePanel`, `Breadcrumbs`, `TopNav`).
- **Valeurs fines :** espacements, tailles et nombre de colonnes de la grille selon la largeur, tant que la page ne déborde pas à 375 px.
- **Glissement vers le bas pour fermer le tiroir mobile :** il est écrit à la main avec les événements de pointeur, sans nouvelle dépendance.
- **Panneau latéral :** s'il réutilise des morceaux de `CardZoom` ou s'il le remplace entièrement.
- **Découpage en plans.** Proposition :
  - a) navigation, fil d'Ariane, Accueil et API `showcase` ;
  - b) liste des extensions et API `cover` ;
  - c) page d'une extension avec colonne et panneau latéral.

## Libellés e2e qui changent (à mettre à jour avec la refonte)

- **Lien de la barre :** « Mon compte » devient « Compte ». « Accueil » et « Administration » sont inchangés.
- **Retours :** les liens « ← Mes extensions » et « ← Catalogue » disparaissent au profit du fil d'Ariane (« Extensions », « Catalogue »).
- **Zoom :** le contenu de la boîte de dialogue reste, mais son rôle change (panneau non modal sur ordinateur). Les e2e qui cherchent `getByRole('dialog')` le trouvent toujours, et « Fermer » reste.
  - Les e2e ferment le zoom par Échap (`collection.spec.ts`) ; le panneau garde ce comportement.
  - Aucun e2e ne clique sur le fond pour fermer.
  - Pendant que le panneau est ouvert, aucun autre `dialog` ne doit être visible, pour que `getByRole('dialog')` reste unique.
