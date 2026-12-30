# Cyberpunk TCG : quatrième jeu du classeur

*Design du 2026-12-30, demandé par l'utilisateur (« Nice, on ajoute le jeu cyberpunk maintenant ? ») et lancé par « go », sans réponse aux questions de cadrage : les choix ouverts sont ceux de Claude et sont marqués *Choix de Claude*.*

## 1. Intention

L'utilisateur veut suivre ses cartes Cyberpunk TCG dans le même classeur que ses cartes Yu-Gi-Oh!, Magic et Pokémon. Il veut aussi les saisir vite et voir sa progression. Le jeu est récent : première extension `MS01` « Welcome to Night City », sortie le 2026-11-06, deux decks de démarrage et quelques promos.

La spec d'origine (`2026-12-19-classeur-multi-tcg-design.md`, §1) promet qu'« ajouter un jeu doit demander au plus un peu de code (un adaptateur + ses règles), sans toucher au cœur ». Cyberpunk est le quatrième test de cette promesse. Ses cotes demandent en plus deux généralisations neutres du contexte Pricing (§5.6).

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Un jeu `cyberpunk`, nom affiché « Cyberpunk TCG ».
- Les extensions sont :
  - celles de `GET /api/v1/cyberpunk/sets` ;
  - plus les extensions promotionnelles déduites des impressions (§5.2).
- Comme pour les autres jeux, l'utilisateur suit les extensions qu'il veut, et seules les extensions suivies chargent leurs cartes.
- Une extension suivie se synchronise automatiquement (cartes, versions, raretés, images) puis passe à « Prête ».
- **Chaque impression Deckodex (`cardId`) est une version distincte, avec ses propres quantités :**
  - l'impression normale ;
  - la Beta, version de la même carte dans la même extension, libellée « Beta » ;
  - les illustrations alternatives et les Iconic, qui ont leur propre numéro, donc leur propre carte (§5.3).
- Saisie rapide propre au jeu (§5.5).
- Ordre des raretés pour la vitrine, les filtres et les effets visuels (§5.4).
- Lien vers Deckodex et mention de l'éditeur en pied de page (§5.8).
- **Cotes Cardmarket** (jeu Cardmarket 23), comme les trois autres jeux : tuile « Valeur de la collection », panneau « Cote » du zoom, vitrine, historique, administration des correspondances (§5.6). Couverture mesurée sur les fichiers réels : 501 versions rattachées sur 513, dont 489 cotées (§5.6).
  *Ajouté le 2026-12-30 à la demande de l'utilisateur (« Je veux bien les cotes maintenant. Fait la total »).*

**Non-objectifs (v1)**
- Les noms dans d'autres langues que l'anglais : la source n'en a pas.
- Les images propres aux Beta : 38 Beta ont un fichier image à elles, mais la version Beta s'affiche avec l'image de sa carte (§5.7).
- La recherche par coût, puissance, RAM ou trait. Ces attributs sont stockés, mais pas filtrables.
- Le texte d'effet des cartes, qui n'est pas stocké.
- Les tier lists (`/meta`).

**Anti-objectifs**
- Aucun `if ($game === 'cyberpunk')` ni `game === 'cyberpunk'` hors du module de jeu et des tables par jeu existantes (`cardImage.ts`, `[data-game]` du CSS, `games.<jeu>` de `fr.json`). Les généralisations nécessaires restent neutres vis-à-vis du jeu :
  - la finition `beta` ;
  - le lien Cardmarket facultatif ;
  - les images WebP ;
  - les éditions séparées dans les cotes et l'appariement par nom entre cartes (§5.6).
- Aucune régression Yu-Gi-Oh!, Magic ou Pokémon, ni sur les données existantes.
- Aucune image de carte ni donnée de collection dans le dépôt public. Les réponses enregistrées pour les tests sont réduites, sans le champ `effect`.
- Aucun secret, rien qui identifie l'auteur, aucune adresse e-mail personnelle.

## 3. Contraintes

- Contraintes du projet inchangées :
  - Symfony 8.2 / PHP 8.5 hexagonal, React 19/TS ;
  - textes d'interface dans `fr.json`, code et commentaires en anglais, CSS par jetons ;
  - Playwright en CI seulement ;
  - aucun test qui appelle une vraie API : réponses enregistrées sous `api/tests/Fixtures/deckodex/` ;
  - User-Agent `Classeur/1.0 (+https://github.com/MasterKafey/classeur-tcg)` ;
  - le `ThrottledHttpClient` existant impose 100 ms par hôte.
- Modèle à suivre : le travail Pokémon (spec du 2026-12-26, plan 12, commits `c690b37..3e7667d`) et l'ADR 0003 (modules de jeu, tag `app.game_module`).

## 4. Source : Deckodex (vérifiée le 2026-12-30)

L'API publique de Deckodex (`https://deckodex.com/developers`) est la seule source structurée connue pour ce jeu. Tous les appels ci-dessous ont été faits le 2026-12-30 avec le User-Agent du projet.

### 4.1 Ce que dit Deckodex

- JSON en lecture seule, sans clé, CORS ouvert, cache en périphérie d'une heure (`Cache-Control: public, s-maxage=3600, stale-while-revalidate=86400`, derrière Cloudflare).
- Page développeurs, « Usage, caching and attribution » :
  - « Download the full per-game JSON once and cache it locally rather than polling per user request » ;
  - « Link back when displaying data in a bot, tool or site ».
- Chaque réponse porte `attribution` : « Served by Deckodex (https://deckodex.com/developers). Card names, game text and art belong to their respective publishers. »
- Éditeurs, selon Deckodex (FAQ et conditions, §08) : **WeirdCo** et **CD PROJEKT RED**.
- Schéma : `GET /api/v1/openapi.json` (OpenAPI 3.1).
  - Dans `Print`, `rarity`, `setCode`, `setName` et `imageUrl` peuvent être `null`.
  - Dans `Card`, `color`, `cost` et `effect` peuvent être `null`.
- **Conditions d'utilisation** (`/terms`, mises à jour le 2026-12-07), §04 : « don't scrape or bulk-extract data by automated means ». Cette clause contredit en apparence la page développeurs, qui invite à télécharger le JSON complet. Voir le §7, risque 1.

### 4.2 Extensions : `GET /api/v1/cyberpunk/sets`

`count` 3 :

| code | name | type | releaseDate | cardCount |
|---|---|---|---|---|
| MS01 | Welcome to Night City | booster | 2026-11-06 | 140 |
| SD01 | The Heist | starter | 2026-11-06 | 5 |
| SD02 | Embracing Power | starter | 2026-11-06 | 5 |

`cardCount` ne compte que les cartes dont le `cardNumber` commence par le code. Il ne compte ni les réimpressions, ni les numéros au-delà de 140.

### 4.3 Cartes : `GET /api/v1/cyberpunk/cards`

- `count` 153 cartes, 513 impressions au total.
- Le filtre `?set=X` garde les cartes qui ont au moins une impression dans `X` :
  - 140 cartes pour `MS01` ;
  - 20 pour `SD01` ;
  - 18 pour `NCB01`.

  Il renvoie toujours toutes les impressions de ces cartes. Il n'économise donc rien, et la source lit la liste complète une seule fois.
- **Carte :**
  - toujours présents : `cardNumber` (« MS01-001 », « MS01-005A », « SD01-001 », « PRM01-004A », « EOR01-055 »), `name` (anglais), `type`, `color`, `cost`, `url`, `isSpoiler`, `hasFaq`, `effect`, `keywords`, `triggers`, `prints`, `isEddiable` ;
  - souvent présents : `trait`, `traits`, `ram` (151 cartes sur 153), `power` (99).
- **Types :** Unit 73, Program 34, Legend 28, Gear 18.
- **Couleurs :** red 39, blue 39, green 38, yellow 37.
- **Langues :** aucune donnée de langue. Tout est en anglais.
- **Impression :** `cardId`, `rarity`, `setCode`, `setName`, `isAltArt`, `imageUrl`.
- **Raretés observées** (nombre d'impressions) :
  - Common 158, Uncommon 90, Rare 86 ;
  - Nova Rare 69, Epic 40 ;
  - Iconic Legend 36, Iconic Other 18 ;
  - Secret 8, Iconic Secret 8.
- **`setCode` observés** (nombre d'impressions) :

  | setCode | Impressions | Présent dans `/sets` | `setName` |
  |---|---|---|---|
  | MS01 | 344 | oui | « Welcome to Night City » et « … (Beta) » |
  | SD01 | 40 | oui | « Starter Deck: The Heist » et « … (Beta) » |
  | SD02 | 40 | oui | « Starter Deck: Embracing Power » et « … (Beta) » |
  | NCB01 | 36 | non | « Night City Brawl Season 1 » |
  | PRR | 21 | non | « Pre-Release » et « Pre-Release (Beta) » |
  | EOR01 | 15 | non | « Edgerunner Open Season 1 » |
  | TOP | 12 | non | « Box Toppers » et « Box Toppers (Beta) » |
  | PRM01 | 4 | non | « Set 1 Promos » |
  | JDG | 1 | non | « Judge Promos » |

- **Forme des `cardId`** : `<cardNumber>` seul, ou `<cardNumber>_<étiquette>-<numéro>`. Exemples :
  - `MS01-001` : normale ;
  - `MS01-001_b-b001` : Beta de 001 ;
  - `MS01-001_r-141` : illustration Iconic numérotée 141 dans MS01 ;
  - `MS01-001_b-b141` : sa Beta ;
  - `MS01-005A_r-005b` et `MS01-005A_b-b005b` : illustration alternative 005b et sa Beta ;
  - `MS01-047_sd01-003` et `MS01-047_sd01b-b003` : réimpression numéro 003 dans SD01, et sa Beta ;
  - `MS01-001_pre-001` et `MS01-001_preb-001` : Pre-Release normale et Beta ;
  - `MS01-012_ncb-001`, `SD01-001_eor-040`, `SD01-001_top-002`, `MS01-001_prm-008`, `MS01-118_jdg-037` : promos.
- **Beta :** une impression est Beta si et seulement si son `setName` finit par « (Beta) » (218 impressions). Le numéro des Beta est préfixé de `b` (`b001`, `b141`, `b005a`), sauf dans `PRR` (`preb-001`). Le `setName` est donc le seul indicateur fiable.
- **Numérotation des Beta du Pre-Release :** dans `PRR`, les Beta ont leur propre numérotation. `MS01-004_preb-002` est la Beta 002, alors que la Pre-Release normale 002 est `MS01-002_pre-002`, une autre carte. Huit impressions sont dans ce cas (`MS01-004/036/039/040/071/073/075/108_preb-*`).
- **Images :**
  - toutes en WebP (513 sur 513), sur `https://img.deckodex.com/<fichier>-a1.webp`, servies en `image/webp` ;
  - 600 × 838 pixels (vérifié sur cinq fichiers), avec canal alpha (`VP8X` + `ALPH`) et profil ICC, de 90 à 120 ko ;
  - une Beta sans illustration propre pointe vers l'image de la normale : `MS01-001_b-b001` → `MS01-001-a1.webp`. 38 Beta ont leur propre fichier.
- **Aucun prix, aucun identifiant Cardmarket** dans l'API Deckodex. Les cotes viennent donc des fichiers publics de Cardmarket, comme pour les autres jeux.

**Faits Cardmarket vérifiés** sur `products_singles_23.json` (créé le 2026-12-29) et `price_guide_23.json` (2026-12-30) :
- **Jeu 23**, catégorie « Cyberpunk Single » : 629 produits, 665 entrées de prix (36 hors cartes à l'unité).
- **Noms** au format « Adam Smasher - Ender of Legends », là où Deckodex écrit « Adam Smasher: Ender of Legends ». `ProductName::key` les rend égaux (`adamsmasherenderoflegends`). Aucun numéro dans le produit. Une illustration alternative est un produit de même nom.
- **Expansions par paires**, une pour la Beta et une pour l'édition normale, avec les mêmes noms et le même nombre de produits :

  | Extension | Beta (ajoutée le 28/08) | Normale (ajoutée le 30/10) | Produits |
  |---|---|---|---|
  | `MS01` | 6714 | 6761 | 172 |
  | `SD01` | 6715 | 6762 | 20 |
  | `SD02` | 6716 | 6763 | 20 |
  | `TOP` | 6717 | 6764 | 6 |
  | `PRR` | 6718 | 6765 | 11 |

  Le sens de la paire est vérifié par les prix Cardmarket qu'affiche le site Deckodex pour chaque impression : la Beta `MS01-001_b-b001` (0,96 €) et son Iconic `b141` (148,86 €) sont les produits 905088 et 905229 de 6714 (`trend-foil` 0,96 et 148,86) ; la Pre-Release normale `MS01-001_pre-001` (3,08 €) est le produit 920517 de 6765.
- **Autres expansions :** 6719 (4 produits, `PRM01`), 6953 (37 : les 36 de `NCB01` et la carte de `JDG`), 6955 (55, ajoutée le 14/12, contient `EOR01`), et 6720, 6721, 6722, 6952, 6954, 7011, sans extension Deckodex correspondante aujourd'hui.
- **Champ de prix selon la rareté**, sur les 501 versions rattachées : les C et U n'ont que des prix normaux (246 sur 246) ; les R, E, S, IO, IL, IS et NR n'ont que des prix `-foil` (234), sauf 5 qui ont aussi un prix normal, plus bas, et 12 sans aucun prix.

## 5. Ce qui a été décidé

### 5.1 Source et configuration

- **Variable :** `CYBERPUNK_CATALOG_SOURCE`, `deckodex` (défaut) ou `fixture` (CI, démos). *Choix de Claude.*
- **Client HTTP :** client limité `deckodex.client`, de base `https://deckodex.com/api/v1/` :
  - en-têtes `User-Agent` du projet et `Accept: application/json` ;
  - deux nouvelles tentatives sur erreur passagère, comme TCGdex ;
  - rythme du `ThrottledHttpClient` (100 ms par hôte, `deckodex.com` comme `img.deckodex.com`).
- **Un seul téléchargement de la liste complète :** `GET cyberpunk/cards` est gardé une heure dans le pool `cache.catalog_source`, conformément à la demande de Deckodex et à la durée de son propre cache. *Choix de Claude.*
  - La liste des extensions coûte `GET cyberpunk/sets`, plus la liste des cartes (mise en cache).
  - La synchronisation d'une extension relit la liste en cache et filtre par `setCode`.
  - Les images retrouvent leur URL dans cette même liste.
  - Une synchronisation quotidienne de la liste plus le contenu des extensions suivies font donc au plus quelques appels par heure.
  - Seule une réponse valide est mise en cache.
- **Réponse invalide** (JSON illisible, `cards` ou `sets` absent, `game` différent de `cyberpunk`) : `InvalidSourceData`. 5xx ou erreur de transport après les nouvelles tentatives : `CatalogSourceUnavailable`.

### 5.2 Extensions

- **Extensions de `/sets` :**
  - code = `code` (`MS01`) ;
  - nom = `name` (« Welcome to Night City », « The Heist ») ;
  - date = `releaseDate` ;
  - référence source = `code`.
- **Extensions promotionnelles :** chaque `setCode` d'impression absent de `/sets` devient une extension (`NCB01`, `PRR`, `EOR01`, `TOP`, `PRM01`, `JDG` aujourd'hui). *Choix de Claude.*
  - Nom : le `setName` de sa première impression, sans le suffixe « (Beta) » (« Pre-Release », « Box Toppers »).
  - Date de sortie : la plus ancienne `releaseDate` des extensions de `/sets` dont le code est le préfixe du `cardNumber` d'une carte imprimée dans la promo. Exemples :
    - `NCB01` reprend des cartes de MS01 et SD02, d'où 2026-11-06 ;
    - `EOR01` contient `EOR01-055` (préfixe inconnu) et des cartes de MS01 et SD01, d'où 2026-11-06.

    Sans préfixe connu, la date est null. C'est une approximation, la source n'ayant pas mieux : un Pre-Release précède en réalité la sortie.
  - Une impression sans `setCode` est ignorée avec un avertissement.
- **Références stables :** le `setCode` ne change pas et n'est jamais partagé, donc `hasStableSetRefs()` vaut vrai.
- **Nombre de cartes déclaré :** le nombre de cartes que donne le §5.3 pour l'extension, Iconic, illustrations alternatives et réimpressions comprises. La complétion compte donc ce que l'utilisateur peut posséder. C'est la même logique que `cardCount.total` pour Pokémon. Avec les données du 2026-12-30 :

  | MS01 | SD01 | SD02 | NCB01 | PRR | EOR01 | TOP | PRM01 | JDG |
  |---|---|---|---|---|---|---|---|---|
  | 172 | 20 | 20 | 36 | 19 | 15 | 6 | 4 | 1 |

  Une extension de `/sets` sans aucune impression garde son `cardCount`. *Choix de Claude.*

### 5.3 Cartes et versions

- **Numéro dans l'extension** (dérivé du `cardId` de l'impression) :
  - sans `_` : la partie après le premier `-` (`MS01-005A` → `005A`, `PRM01-004A` → `004A`) ;
  - avec `_` : le numéro après le `-` du suffixe, sans le `b` initial quand il est suivi d'un chiffre, en majuscules :
    - `_r-141` → `141` ;
    - `_b-b141` → `141` ;
    - `_r-005b` → `005B` ;
    - `_sd01b-b003` → `003` ;
    - `_preb-002` → `002`.
- **Une carte par numéro dans l'extension.** Ses versions sont ses impressions, et la finition distingue la normale de la Beta.
  - **Normale :** finition `normal`.
  - **Beta :** finition `beta`, nouvelle valeur neutre du domaine. La clé d'une version reste (carte, rareté, finition). *Choix de Claude.*
  - Exemples dans MS01 :
    - `001` a `normal` et `beta` en Epic ;
    - `141` a `normal` et `beta` en Iconic Legend ;
    - `005B` a `normal` et `beta` en Rare.
  - **Beta à numérotation propre :** quand le numéro d'une Beta est déjà pris dans l'extension par une impression normale d'une **autre** carte Deckodex, la Beta devient une carte à part, numérotée `B` + numéro (`B002`). Seul le Pre-Release est concerné aujourd'hui : `B002`, `B003`, `B004`, `B005`, `B006`, `B007`, `B008` et `B010`. *Choix de Claude.*
  - Une carte qui n'a que des Beta (`PRR` `011`, `B002`…) a pour seule version sa Beta.
  - Vérification sur les données complètes du 2026-12-30 : les 513 impressions donnent 293 cartes et 513 versions. Aucune collision de (extension, numéro, finition), et une seule rareté et un seul nom par carte.
  - Si deux impressions donnent quand même la même version, la première est gardée et un avertissement est journalisé. La synchronisation continue.
- **Identifiant source de la carte :** le `cardId` de son impression normale, sinon celui de sa Beta. C'est lui qui donne l'image.
- **Noms :** `names.en` = `name` de la carte. Pas de `names.fr`.
- **Repli de langue :** l'interface montre déjà le nom dans la langue des cartes de l'utilisateur, sinon l'anglais, sinon le numéro (`cardName()`, `binderFilters.ts`). C'est le comportement des cartes Magic jamais imprimées en français.
  - Un utilisateur dont la langue des cartes est `fr` voit donc les noms anglais.
  - Ses exemplaires sont enregistrés dans la langue choisie à la saisie, `fr` par défaut, comme pour les autres jeux. Rien à changer.
- **Attributs :**
  - `family` : `type` en minuscules (`legend`, `unit`, `program`, `gear`), `other` pour un type inconnu ;
  - `tags` : `[color]` quand la couleur est connue ;
  - `cost`, `power`, `ram`, `traits` et `keywords` quand ils sont présents et non nuls.

  `family` et `tags` alimentent le filtre « Famille » et le zoom, comme pour Yu-Gi-Oh! et Magic. *Choix de Claude.*
- **Rareté absente** (`rarity` null) : la rareté par défaut du jeu, `C`.
- **Rareté inconnue :** créée à la volée par le mécanisme existant (code `X-<slug>`, ordre 900).

### 5.4 Raretés

Les libellés de la source sont reconnus sans tenir compte de la casse. Les libellés affichés restent les noms anglais du jeu, faute de traduction officielle. *Choix de Claude.*

| Code | Libellé source et affiché | Court | Ordre | Prestige |
|---|---|---|---|---|
| C | Common | C | 10 | non |
| U | Uncommon | U | 20 | non |
| R | Rare | R | 30 | non |
| E | Epic | E | 40 | non |
| S | Secret | S | 50 | non |
| IO | Iconic Other | IO | 55 | non |
| IL | Iconic Legend | IL | 60 | oui |
| IS | Iconic Secret | IS | 70 | oui |
| NR | Nova Rare | NR | 80 | oui |

- **Ordre :** du plus courant au plus recherché, selon la structure de MS01. Les Iconic sont les illustrations alternatives numérotées au-delà de 140, et les Nova Rare les promos de tournoi et d'événement. *Choix de Claude, à corriger si l'utilisateur connaît l'ordre officiel.*
- **Effets visuels :** mécanismes génériques existants. Le drapeau `prestige` donne la pastille distincte ; les classes `r-<CODE>`, `side-rarity--<CODE>` et `fx-<CODE>` sous `[data-game="cyberpunk"]` donnent les couleurs, uniquement avec les jetons CSS existants.

### 5.5 Saisie rapide

- **Syntaxe :** `numéro [b] [*quantité]`.
- **Finition :** `b` ou `beta`. Sans finition, c'est la normale si la carte en a une, sinon sa seule version (une carte qui n'a que des Beta).
- **Numéros :**
  - casse ignorée ;
  - zéros de tête facultatifs, aussi avec une lettre devant ou derrière : `7` → `007`, `5a` → `005A`, `b2` → `B002` ;
  - le numéro est cherché avant la finition, comme pour Pokémon : `5b` est la carte `005B` (illustration alternative), et `1b` la Beta de `001` faute de carte `001B`.
- **Exemples dans MS01 :**
  - `1` : une normale ;
  - `1 b` : une Beta ;
  - `141*2` : deux Iconic Legend ;
  - `5b b` : la Beta de l'illustration alternative `005B`.
- **Exemples dans PRR :** `b2` (la carte `B002`, sa Beta) et `11`.
- **Séparateurs :** ceux de Magic et Pokémon (virgule, point-virgule, `+`, retour à la ligne).
- **Erreurs :**
  - finition absente de la carte : erreur existante `finish_not_in_card` ;
  - mot inconnu : `unknown_finish`.
- **Aide de l'interface :** syntaxe Cyberpunk (`games.cyberpunk.quickEntrySyntax`), légende « Beta (b) ».

### 5.6 Cotes Cardmarket

Le Cyberpunk TCG a un `PricingModule` comme les autres jeux : `CyberpunkPricing`, code `cyberpunk`, jeu Cardmarket **23**. Il se branche sur la mécanique générique (chargement des produits, correspondances, relevé quotidien, `PricingSchedule`, administration). Le cœur du contexte Pricing ne contient aucune condition sur le jeu : deux généralisations neutres suffisent, plus une stratégie de correspondance.

**Pourquoi pas `NameAndOrderMatcher` tel quel.** Il convient à moitié :
- sa règle d'ordre (« produits par identifiant = versions par rareté, si les nombres sont égaux ») est juste pour ce jeu : sur les 81 groupes de même nom, l'ordre des raretés ne contredit jamais l'ordre des numéros ;
- mais il apparie par **carte**, et refuse deux cartes de l'extension qui partagent un nom. Or une illustration alternative du Cyberpunk a son propre numéro, donc sa propre carte (§5.3) : « V: Streetkid » est trois cartes (`005A`, `005B`, `144`) pour trois produits. Mesuré : il rattacherait au plus 349 versions sur 513 ;
- il ne choisit qu'une expansion par extension, alors que la Beta et la normale sont dans deux expansions ;
- il lit toujours les champs normaux, alors que les raretés R et plus n'ont que des prix `-foil`.

**Décisions** (*Choix de Claude*) :

1. **Éditions séparées (généralisation neutre).** Un module de cotes déclare les finitions qui forment une édition à part sur Cardmarket : `separateEditions()`, `[Finish::Beta]` pour le Cyberpunk, `[]` pour les trois autres jeux.
   - `RefreshPricesHandler::mapSet` découpe les versions d'une extension en groupes : un par finition déclarée, dans l'ordre déclaré, puis le reste. Sans finition déclarée, il n'y a qu'un groupe et le comportement actuel est inchangé.
   - Chaque groupe a son lien d'expansion : `SetMarketLink` reçoit une `edition` facultative (`null` = le groupe principal, comme aujourd'hui). Migration : colonne `edition` (`''` pour le groupe principal), clé primaire `(set_id, edition)`. Les liens existants deviennent ceux du groupe principal.
   - Un groupe ne peut pas reprendre l'expansion déjà prise par un groupe précédent de la même extension : la stratégie reçoit la liste des expansions prises.
   - Avec la règle d'égalité existante (le plus de noms, puis le nombre de produits le plus proche, puis le plus petit identifiant), la Beta, traitée en premier, prend l'expansion au plus petit identifiant de la paire (6714…6718, ajoutées en août), et la normale l'autre (6761…6765). C'est vrai pour les cinq paires d'aujourd'hui et vérifié par les prix (§4). Pour une paire future dans l'autre sens, l'administrateur fixe le lien à la main (point 5).
2. **Appariement par nom entre cartes : nouvelle stratégie neutre `NameGroupMatcher`**, dans `Pricing/Domain/Matching`, sans nom de jeu :
   - expansion : le lien manuel du groupe, sinon la meilleure expansion non prise, gardée seulement si elle porte au moins la moitié des noms (même seuil que `NameAndOrderMatcher`) ;
   - les versions de même nom normalisé (`ProductName::key`), **toutes cartes confondues**, sont appariées aux produits de ce nom dans l'expansion, par identifiant croissant ;
   - les versions sont triées par ordre de rareté, puis par **numéro** dans l'ordre naturel (`005A` < `005B` < `144`, `B002` après les numéros sans préfixe), puis par identifiant. Le numéro départage les versions de même rareté : 21 groupes réels sont dans ce cas (`005A`/`005B` de `MS01`, les doubles Nova Rare `001`/`019` de `NCB01`). `PrintingToMatch` reçoit donc le numéro de la carte ;
   - seulement si les nombres sont égaux. Sinon tout le groupe reste sans correspondance : pas de cote plutôt qu'une fausse ;
   - les versions à correspondance manuelle et leurs produits sont écartés, comme ailleurs.
3. **Champ de prix par rareté.** La stratégie reçoit la liste des raretés lues dans les champs `-foil` : R, E, S, IO, IL, IS et NR pour le Cyberpunk, déclarée dans `CyberpunkPricing`. C et U lisent les champs normaux. Mesuré : aucune version rattachée ne recevrait un prix vide à cause du mauvais champ.
4. **`NameAndOrderMatcher` reste inchangé** pour Yu-Gi-Oh!, sauf l'argument « expansions prises », qu'il respecte et qui vaut toujours `[]` pour ce jeu.
5. **Repli manuel**, déjà générique, étendu aux éditions :
   - la page « Cotes » d'une extension montre un bloc de lien par édition (« Extension Cardmarket des versions Beta »), avec ses candidats et le choix d'un identifiant libre ;
   - la liste de produits d'une version est celle de l'expansion de son édition ;
   - `PUT` et `DELETE /api/admin/pricing/sets/{setId}/expansion` acceptent une `edition` facultative, refusée (`unknown_edition`) si le module ne la déclare pas ;
   - une correspondance manuelle vers n'importe quel produit du jeu reste possible (`MapPrintingManuallyHandler` vérifie seulement que le produit existe pour le jeu).

**Couverture mesurée** sur les fichiers réels (Deckodex au 2026-12-30, Cardmarket du 2026-12-29 et du 2026-12-30), avec un script qui reproduit exactement ces règles :

| Extension | Versions | Expansion normale / Beta | Rattachées | Cotées | Sans correspondance |
|---|---|---|---|---|---|
| `MS01` | 344 | 6761 / 6714 | 344 | 344 | — |
| `SD01` | 40 | 6762 / 6715 | 38 | 38 | `018` « Tetratronic Rippler » : aucun produit de ce nom, dans les deux éditions |
| `SD02` | 40 | 6763 / 6716 | 40 | 40 | — |
| `TOP` | 12 | 6764 / 6717 | 12 | 12 | — |
| `PRR` | 21 | 6765 / 6718 | 21 | 21 | — |
| `NCB01` | 36 | 6953 | 34 | 34 | `015`/`033` « Maman Brigitte » : 3 produits pour 2 versions (le troisième est celui de `JDG`) |
| `EOR01` | 15 | 6955 | 11 | 0 | 4 cartes avec 2 produits chacune ; expansion ajoutée le 14/12, presque sans prix |
| `PRM01` | 4 | 6719 | 1 | 0 | « Rebecca » `005`/`007` : 1 produit pour 2 ; `004A` sans produit |
| `JDG` | 1 | 6953 | 0 | 0 | 3 produits de ce nom dans 6953 |
| **Total** | **513** | | **501 (97,7 %)** | **489 (95,3 %)** | 12 |

Les 12 versions sans correspondance se règlent à la main (point 5). Aucune n'est mal rattachée par le script ; le seul contrôle possible sans numéro, l'ordre des prix dans les groupes de même nom, est cohérent dans 78 groupes sur 79 (l'exception est `005A`/`005B`, deux Rare à 0,28 et 0,15 €).

**Conséquences dans l'interface** (aucune retouche propre au jeu) :
- **Tuile « Valeur de la collection »**, vitrine, historique : les exemplaires Cyberpunk cotés comptent comme les autres.
- **Panneau « Cote » du zoom :** il affiche la cote. « Pas encore de cote pour cette version. » reste pour les 24 versions sans cote.
- **Lien Cardmarket :** `MarketLinks::$cardmarketUrl` devient tout de même facultatif (retouche neutre) et vaut `null` pour le Cyberpunk. L'adresse de recherche Cardmarket du jeu n'a pas pu être vérifiée (Cloudflare répond 403), et un lien deviné serait pire que pas de lien. Le panneau masque alors le bouton « Voir sur Cardmarket ».
- **eBay :** ventes conclues, `https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=` + « Cyberpunk TCG <nom anglais> ».
- **Administration, page « Catalogue » :** « Rafraîchir les cotes du jeu » fonctionne pour ce jeu. Le message « Ce jeu n'a pas de cotes. » de la première version du plan est abandonné : plus aucun jeu n'est sans module.

### 5.7 Images

- **Image d'une carte :** le `imageUrl` de son impression de référence (§5.3), lu dans la liste en cache. Le domaine est vérifié : seule une URL `https://img.deckodex.com/…` est acceptée. Une impression absente, une `imageUrl` nulle ou une source injoignable donnent `ImageUnavailable` : la tentative est enregistrée et les autres cartes continuent.
- **Le téléchargeur n'accepte aujourd'hui que le JPEG** pour l'image d'une carte (`HttpImageFetcher::fetch`, stockage brut en `.jpg`), et le PNG ou le JPEG pour les images de versions (`fetchAny`, puis `GdImageConverter`). Il est généralisé de façon neutre :
  - `fetch()` et `fetchAny()` acceptent aussi le WebP (`RIFF….WEBP`) ;
  - `GdImageConverter` décode le WebP (gd du conteneur : `WebP Support` vrai, vérifié, et `install-php-extensions gd` du `Dockerfile` est commun au dev et à la prod) ;
  - nouveau `ImageConverter::ensureJpeg(bytes, maxWidth)` : un JPEG est rendu **intact**, un PNG ou un WebP est décodé, réduit à `maxWidth` et réencodé en JPEG ;
  - `DownloadSetImagesHandler` passe chaque image par `ensureJpeg(…, 600)`. Les images Yu-Gi-Oh!, Magic et Pokémon, déjà en JPEG, sont stockées octet pour octet comme aujourd'hui.
- **Transparence :** l'alpha des coins arrondis est aplati sur blanc, comme pour les PNG de Yugipedia aujourd'hui.
- **Stockage :** `cyberpunk/<CODE>/<numéro>.jpg` (`ImageFileName`), servi par notre API. La CSP (`img-src 'self' data:`) ne change pas : le navigateur ne voit jamais `img.deckodex.com`.
- **Images par version :** aucune, `printingImages()` renvoie null. Les 38 Beta à image propre montrent l'image de leur carte (non-objectif v1).
- **Format des tuiles :** `600 × 838`.

### 5.8 Attribution et mentions

- **Pied de page** (`LegalNotice`, sur toutes les pages) :
  - `app.legal` ajoute « WeirdCo ni CD PROJEKT RED » à la liste des éditeurs ;
  - une seconde ligne, « Données Cyberpunk TCG : Deckodex », avec un lien vers `https://deckodex.com/developers` (`rel="noopener noreferrer"`, nouvel onglet).

  *Choix de Claude :* c'est le lien en retour minimal que demande Deckodex.
- **Pas de lien par carte vers Deckodex en v1.**
  - Il demanderait de faire passer l'identifiant source de la carte par `PrintingDetails`, `MarketLinkInput` et l'API des liens. Pour une réimpression, la page Deckodex est celle de la carte d'origine (`SD01` `003` → `MS01-047`).
  - C'est une suite possible, neutre, si l'utilisateur la veut.

### 5.9 Interface

- **Rien de spécifique hors des tables par jeu existantes :**
  - « Cyberpunk TCG » dans le choix des jeux, onglet après Pokémon (priorité de tag 2) ;
  - finition « Beta », abréviation « β » sur les pastilles ;
  - familles : « Légende », « Unité », « Programme », « Équipement », « Autre » ;
  - couleurs : « Rouge », « Bleu », « Vert », « Jaune » ;
  - ratio `600 / 838` et couleurs de raretés par jetons.
- **Contrats :**
  - les énumérations `finish` de l'OpenAPI (saisie rapide, lots, administration des cotes), `schema.d.ts` et les clés `finish` et `finishShort` de `fr.json` reçoivent `beta` ;
  - `cardmarketUrl` des liens d'une version devient nullable.

  La colonne `finish` est une chaîne `VARCHAR(16)` sans contrainte d'énumération : aucune migration.

### 5.10 Démonstration et e2e

- **Source de démonstration** `FixtureCyberpunkSource`, au format Deckodex : `api/fixtures/catalog/cyberpunk/sets.json` et `cards.json`, noms inventés, image factice `placeholder.webp`. Le WebP exerce la conversion du §5.7.
  - **Extension** `CPD` « Démo Cyberpunk », 2026-11-06, `cardCount` 6.
  - **Impressions :**
    - normale et Beta (`001`) ;
    - Legend avec Iconic `007` et sa Beta ;
    - numéro à lettre `004A` ;
    - Secret `005` ;
    - une promo `CPP` « Promos démo », absente de `sets.json`, avec une Nova Rare.
  - **Résultat attendu :** sept cartes dans `CPD`, d'où 7 cartes déclarées et non 6, plus l'extension promotionnelle déduite `CPP`.
- **E2e** `cyberpunk.spec.ts`, sur le modèle de `pokemon.spec.ts` :
  - suivre `CPD`, attendre « Prête » ;
  - ajout rapide `1 b, 7*2` ;
  - vérifier le classeur, l'image (le placeholder WebP converti) et l'absence du bouton Cardmarket au zoom ;
  - rafraîchir les cotes et vérifier la valeur de la collection (0,20 + 2 × 3,00 = 6,20 €).
- **Cotes de démonstration** `api/fixtures/cardmarket/products_23.json` et `price_guide_23.json`, noms inventés de `CPD` : une expansion Beta (9230, la plus petite), une normale (9231) et une promo (9232, « Glitch Daemon » pour `CPP`).
- **Activation :** `globalSetup` exige `CYBERPUNK_CATALOG_SOURCE=fixture` en CI et lance `app:catalog:sync-sets cyberpunk`.

## 6. Ce qui reste au builder

- Le contenu exact des réponses enregistrées. Le plan fixe la sélection de cartes réelles et les résultats attendus.
- La palette exacte des raretés, parmi les jetons existants.
- L'ordre des raretés, si l'utilisateur le corrige.
- L'adresse de recherche Cardmarket du jeu, si l'utilisateur la confirme depuis son navigateur : les règles la donneraient alors au lieu de `null`.

## 7. Risques

1. **Conditions de Deckodex.** La page développeurs invite à télécharger le JSON complet et à le garder en cache. Les conditions générales (§04) interdisent l'extraction automatisée en masse. On suit la page développeurs (un téléchargement par heure au plus, cache local, lien en retour), mais l'ambiguïté demeure.

   **À faire confirmer par l'utilisateur**, voire à clarifier avec Deckodex, avant la mise en production. Repli possible : les instantanés hebdomadaires publiés par Deckodex (`github.com/deckodex/tcg-data`, npm `@deckodex/tcg-data`), non évalués ici.
2. **Images.** L'API donne les URL, mais rien n'autorise ou n'interdit explicitement leur copie. Les illustrations appartiennent aux éditeurs. Posture identique aux autres jeux : téléchargées une fois, servies par nous, jamais commitées. Environ 300 images au total aujourd'hui.
3. **Conventions non documentées.** La dérivation du numéro (suffixe du `cardId`, préfixe `b`) et la détection des Beta (« (Beta) » dans `setName`) reposent sur des conventions observées, pas sur le schéma. Un changement de convention pourrait renuméroter des cartes. Les numéros non stockables sont déjà écartés avec un avertissement, et rien n'est jamais supprimé.
4. **Numéros physiques inconnus.** On ne sait pas ce qui est imprimé sur une réimpression de deck de démarrage (`SD01` `003` ou `MS01-047` ?), ni sur une Beta du Pre-Release (`B002` est notre convention). La saisie rapide pourrait ne pas correspondre à ce que lit l'utilisateur.
5. **Ordre des raretés** déduit, pas officiel (§5.4).
6. **Source unique, maintenue par un particulier, jeune.** Elle peut disparaître ou changer de forme. Le module isole cette dépendance.
7. **Correspondances sans numéro.** Cardmarket ne donne pas de numéro : l'appariement repose sur l'ordre des identifiants de produits, constaté et non garanti. Il est sûr quand les raretés diffèrent (vérifié sur les prix), plus fragile pour les 21 groupes de même rareté (`005A`/`005B`, doubles Nova Rare de `NCB01`), où une inversion donnerait la cote de la jumelle, de valeur proche. Repli : correspondance manuelle.
8. **Sens des paires d'expansions.** La Beta prend la plus petite expansion de la paire par la règle d'égalité existante, vrai aujourd'hui mais non garanti pour les extensions futures. Une paire inversée échangerait les cotes Beta et normales de toute l'extension : à vérifier sur la page « Cotes » à chaque nouvelle extension, lien manuel par édition sinon.
9. **Expansions Cardmarket récentes et peu cotées.** `EOR01` (6955) n'a presque pas de prix : ses versions rattachées affichent « Pas encore de cote ». Les expansions 6720, 6721, 6722, 6952, 6954 et 7011 n'ont pas d'extension Deckodex en face aujourd'hui.
10. **Numérotation `B` des Beta dépendante du contenu listé.** Une Beta ne devient `B` + numéro (`B002`) que si, au moment de la synchronisation, une impression **normale d'une autre carte** occupe ce numéro dans l'extension. La règle ne lit pas l'étiquette du `cardId` : `MS01-004_preb-002` (Royce, devient `B002`) et `MS01-001_preb-001` (Adam Smasher, reste la Beta de `001`) ont la même étiquette `preb`, seule la présence de la normale `002` de Dexter DeShawn les distingue. Aucune règle déterministe tirée de l'étiquette ne reproduit les 293 cartes / 513 versions d'aujourd'hui. Conséquences :
    - si Deckodex ajoute plus tard la normale qui occupe le numéro, la Beta déjà stockée sous `002` (version Beta de la carte `002`) devient une carte `B002` à la synchronisation suivante ; l'ancienne version reste (rien n'est supprimé) et ses exemplaires ne sont pas déplacés ;
    - à l'inverse, si Deckodex retire cette normale, une nouvelle synchronisation range la Beta sous `002`.

    Repli : contrôler les avertissements de synchronisation et la page « Cotes » d'une extension après un changement de Deckodex ; corriger les exemplaires à la main.
11. **Groupe principal d'une extension de réimpressions.** Les noms d'un deck de démarrage sont surtout des réimpressions de `MS01` : l'heuristique pourrait préférer une expansion de `MS01` à celle du deck quand le compte de produits ne départage pas. La garde de paire (une édition séparée n'est rattachée que si deux expansions passent le seuil, sinon ni elle ni le groupe principal) protège d'une paire incomplète, pas de ce cas : deux expansions de `MS01` forment une « paire » valide. D'après la mesure du §5.6, `SD01`, `SD02` et `TOP` prennent bien leurs expansions (6762/6715, 6763/6716, 6764/6717). Repli : lien manuel par édition.
