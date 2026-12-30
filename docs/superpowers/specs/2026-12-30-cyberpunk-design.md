# Cyberpunk TCG : quatrième jeu du classeur

*Design du 2026-12-30, demandé par l'utilisateur (« Nice, on ajoute le jeu cyberpunk maintenant ? ») et lancé par « go », sans réponse aux questions de cadrage : les choix ouverts sont ceux de Claude et sont marqués *Choix de Claude*.*

## 1. Intention

L'utilisateur veut suivre ses cartes Cyberpunk TCG dans le même classeur que ses cartes Yu-Gi-Oh!, Magic et Pokémon. Il veut aussi les saisir vite et voir sa progression. Le jeu est récent : première extension `MS01` « Welcome to Night City », sortie le 2026-11-06, deux decks de démarrage et quelques promos.

La spec d'origine (`2026-12-19-classeur-multi-tcg-design.md`, §1) promet qu'« ajouter un jeu doit demander au plus un peu de code (un adaptateur + ses règles), sans toucher au cœur ». Cyberpunk est le quatrième test de cette promesse, et le premier sans cote.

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

**Non-objectifs (v1)**
- **Les cotes.** Deckodex ne donne aucun prix ni aucun identifiant Cardmarket, et l'identifiant de jeu Cardmarket du Cyberpunk TCG n'est pas connu. Les cartes restent sans cote (§5.6).
- Les noms dans d'autres langues que l'anglais : la source n'en a pas.
- Les images propres aux Beta : 38 Beta ont un fichier image à elles, mais la version Beta s'affiche avec l'image de sa carte (§5.7).
- La recherche par coût, puissance, RAM ou trait. Ces attributs sont stockés, mais pas filtrables.
- Le texte d'effet des cartes, qui n'est pas stocké.
- Les tier lists (`/meta`).

**Anti-objectifs**
- Aucun `if ($game === 'cyberpunk')` ni `game === 'cyberpunk'` hors du module de jeu et des tables par jeu existantes (`cardImage.ts`, `[data-game]` du CSS, `games.<jeu>` de `fr.json`). Les généralisations nécessaires restent neutres vis-à-vis du jeu :
  - la finition `beta` ;
  - le lien Cardmarket facultatif ;
  - les images WebP.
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
- **Aucun prix, aucun identifiant Cardmarket** dans l'API.
  - Le site Deckodex affiche des prix TCGplayer, CardTrader et Cardmarket pour ce jeu : Cardmarket le vend donc.
  - La page Cardmarket du jeu n'a pas pu être vérifiée (Cloudflare répond 403 aux requêtes automatiques).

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

### 5.6 Cotes : aucune en v1

Le comportement actuel d'un jeu sans module de cotes a été vérifié dans le code. Il reste tel quel, sauf deux retouches neutres.

- **Synchronisation des cotes :**
  - aucun `PricingModule` `cyberpunk`, donc `PricingSchedule` ne planifie rien pour ce jeu ;
  - `OnSetContentSyncedRefreshPrices` met bien en file un `RefreshPrices('cyberpunk')`, que `RefreshPricesHandler` ignore avec le journal `pricing.game_without_module`.
- **Tuile « Valeur de la collection » :** les exemplaires Cyberpunk n'ont pas de cote. Ils ne comptent pas dans le total et apparaissent dans « N exemplaires sans cote » (`GetCollectionValueHandler`).
- **Vitrine de l'Accueil :** une version sans cote passe après les versions cotées, puis selon l'ordre de rareté (`GetShowcaseHandler`). Les Cyberpunk n'y figurent que si l'utilisateur a peu de cartes cotées.
- **Panneau « Cote » du zoom :**
  - il affiche « Pas encore de cote pour cette version. », libellé inchangé, accepté pour la v1 ;
  - il affiche le lien eBay ;
  - **retouche neutre :** `MarketLinks::$cardmarketUrl` devient facultatif. Les règles d'un jeu donnent `null` quand aucune page Cardmarket n'est connue, et le panneau masque alors le bouton « Voir sur Cardmarket ». Les autres jeux gardent leur lien.
- **Liens marché Cyberpunk :**
  - Cardmarket : `null` ;
  - eBay : ventes conclues, `https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=` + « Cyberpunk TCG <nom anglais> ».
- **Administration, page « Catalogue » :**
  - « Rafraîchir les cotes du jeu » répond 404 `not_found` pour ce jeu ;
  - **retouche neutre :** la page affiche alors « Ce jeu n'a pas de cotes. » au lieu de « Élément introuvable. ».
- **Administration, page « Cotes » d'une extension :**
  - elle s'ouvre sans candidat, faute de produits Cardmarket chargés pour ce jeu ;
  - une correspondance manuelle est refusée (`market_product_not_found`), et elle ne donnerait de toute façon aucune cote sans module.

  La correspondance manuelle n'est donc pas possible en v1. C'est accepté, faute d'identifiant de jeu Cardmarket.
- **Suite possible** (hors v1) : un `CyberpunkPricing` (identifiant de jeu Cardmarket à trouver, `NameAndOrderMatcher`), à la manière de Yu-Gi-Oh!.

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
  - vérifier le classeur, l'image (le placeholder WebP converti) et l'absence du bouton Cardmarket au zoom.
- **Activation :** `globalSetup` exige `CYBERPUNK_CATALOG_SOURCE=fixture` en CI et lance `app:catalog:sync-sets cyberpunk`.

## 6. Ce qui reste au builder

- Le contenu exact des réponses enregistrées. Le plan fixe la sélection de cartes réelles et les résultats attendus.
- La palette exacte des raretés, parmi les jetons existants.
- L'ordre des raretés, si l'utilisateur le corrige.

## 7. Risques

1. **Conditions de Deckodex.** La page développeurs invite à télécharger le JSON complet et à le garder en cache. Les conditions générales (§04) interdisent l'extraction automatisée en masse. On suit la page développeurs (un téléchargement par heure au plus, cache local, lien en retour), mais l'ambiguïté demeure.

   **À faire confirmer par l'utilisateur**, voire à clarifier avec Deckodex, avant la mise en production. Repli possible : les instantanés hebdomadaires publiés par Deckodex (`github.com/deckodex/tcg-data`, npm `@deckodex/tcg-data`), non évalués ici.
2. **Images.** L'API donne les URL, mais rien n'autorise ou n'interdit explicitement leur copie. Les illustrations appartiennent aux éditeurs. Posture identique aux autres jeux : téléchargées une fois, servies par nous, jamais commitées. Environ 300 images au total aujourd'hui.
3. **Conventions non documentées.** La dérivation du numéro (suffixe du `cardId`, préfixe `b`) et la détection des Beta (« (Beta) » dans `setName`) reposent sur des conventions observées, pas sur le schéma. Un changement de convention pourrait renuméroter des cartes. Les numéros non stockables sont déjà écartés avec un avertissement, et rien n'est jamais supprimé.
4. **Numéros physiques inconnus.** On ne sait pas ce qui est imprimé sur une réimpression de deck de démarrage (`SD01` `003` ou `MS01-047` ?), ni sur une Beta du Pre-Release (`B002` est notre convention). La saisie rapide pourrait ne pas correspondre à ce que lit l'utilisateur.
5. **Ordre des raretés** déduit, pas officiel (§5.4).
6. **Source unique, maintenue par un particulier, jeune.** Elle peut disparaître ou changer de forme. Le module isole cette dépendance.
7. **Pas de cotes.** C'est le premier jeu sans prix. L'interface le supporte (§5.6), mais la vitrine et la valeur de la collection ignorent ces cartes.
