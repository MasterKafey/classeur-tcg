# Pokémon : troisième jeu du classeur

*Design du 2026-12-26, demandé par l'utilisateur (« Tu pourrais ajouter les collections pokemons ? Genre rivalité destinée (ecarlate & violette) ») et approuvé par « Go ».*

## 1. Intention

L'utilisateur collectionne aussi des cartes Pokémon (série Écarlate et Violet, par exemple Rivalités Destinées). Le but :
- les suivre dans le même classeur que ses cartes Yu-Gi-Oh et Magic ;
- les saisir rapidement ;
- voir leurs cotes et sa progression ;
- les retrouver dans la vitrine de l'Accueil.

Le site est en français et l'utilisateur possède des cartes françaises. Noms, nom d'extension, code et image se lisent donc en français d'abord.

La spec d'origine (`2026-12-19-classeur-multi-tcg-design.md`, §1) promet qu'« ajouter un jeu doit demander au plus un peu de code (un adaptateur + ses règles), sans toucher au cœur ». Pokémon est le troisième test de cette promesse, après Yu-Gi-Oh et Magic.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Un jeu `pokemon`, nom affiché « Pokémon », avec toutes les extensions connues de la source (`GET /v2/fr/sets`, environ 200), **sauf la série `tcgp`** : c'est le jeu numérique Pokémon TCG Pocket, pas des cartes physiques. Les extensions sont listées dans « Extensions » et l'utilisateur suit celles qu'il veut, comme pour les autres jeux. Lister coûte un appel ; seules les extensions suivies sont synchronisées carte par carte. *Choix de Claude.*
- Les anciennes extensions et les promos n'ont souvent pas d'identifiant Cardmarket chez TCGdex. Elles restent suivables, mais leurs cartes sont sans cote tant qu'un admin ne crée pas de correspondance manuelle (écran existant). *Choix de Claude.*
- Une extension suivie se synchronise automatiquement (cartes, versions, raretés, images), puis passe à « Prête ».
- **Versions distinctes, chacune avec ses quantités et sa cote :**
  - l'impression de base (normale ou holo selon la carte) ;
  - la reverse ;
  - les reverses à motif Poké Ball et Master Ball, l'holo d'une carte qui existe aussi en normale, et l'holo Cosmos, quand elles existent (détail au §5.3).
- Cotes Cardmarket exactes : l'identifiant de produit vient de la source.
- Saisie rapide propre à Pokémon.
- Ordre officiel des raretés pour la vitrine, les filtres et les effets visuels.

**Non-objectifs (v1)**
- Les éditions « 1re édition » et « Shadowless » des extensions anciennes. L'extension reste suivable avec ses versions normale, holo et reverse. Cardmarket ne cote pas ces éditions à part dans son guide de prix.
- Les cartes en japonais : TCGdex les range dans d'autres extensions, ce qui dépasse le périmètre.
- La recherche de cartes Pokémon par type, PV ou attaque. Les attributs restent stockés mais ne sont pas filtrables.

**Anti-objectifs**
- Aucun `if ($game === 'pokemon')` hors du module de jeu. Les généralisations nécessaires (nouvelles finitions, champs de cote reverse) restent neutres vis-à-vis du jeu.
- Aucune régression Yu-Gi-Oh ou Magic, ni sur les données existantes.
- Aucune image de carte ni donnée de collection dans le dépôt public.

## 3. Contraintes

- Contraintes du projet inchangées :
  - Symfony 8.2 / PHP 8.5 hexagonal, React/TS ;
  - textes d'interface dans `fr.json`, code en anglais ;
  - Playwright en CI seulement ;
  - aucun test qui appelle une vraie API : réponses enregistrées sous `api/tests/Fixtures/tcgdex/` ;
  - User-Agent `Classeur/1.0 (+https://github.com/MasterKafey/classeur-tcg)` ;
  - le `ThrottledHttpClient` existant impose 100 ms par hôte.
- Modèle à suivre : le plan 6 (Magic) et l'ADR 0003 (modules de jeu, tag `app.game_module`).

## 4. Approches

| Approche | Pour | Contre |
|---|---|---|
| **TCGdex** (`api.tcgdex.net/v2`), **retenue** | Gratuit, sans clé, open source. Noms, nom d'extension, code et images en **français** (`/v2/fr/…`) et en anglais. Versions détaillées par carte, avec l'**identifiant Cardmarket** de chacune. | Une requête par carte pour avoir le détail des versions (244 pour Rivalités Destinées), donc une synchronisation de quelques dizaines de secondes. |
| pokemontcg.io | API historique, réponses par extension en une page. | Anglais seulement, clé d'API, identifiant Cardmarket absent ou peu fiable, avenir incertain. |
| Fichiers Cardmarket seuls | Déjà téléchargés pour les cotes. | Pas d'images, pas de noms français fiables, pas de numéros propres. |

L'utilisateur a approuvé TCGdex.

## 5. Ce qui a été décidé

### 5.1 Source (vérifiée le 2026-12-26)

- **Séries :** `GET /v2/{lang}/series`, puis `GET /v2/{lang}/series/{id}`, qui liste les extensions. Exemple pour `sv` : `sv01` « Écarlate et Violet », …, `sv10` « Rivalités Destinées », `sv10.5w` « Flamme Blanche », `sv10.5b` « Foudre Noire ».
- **Extension :** `GET /v2/fr/sets/sv10` renvoie :
  - `name` « Rivalités Destinées » et `releaseDate` « 2025-05-30 » ;
  - `abbreviation` `{official: "DRI", localized: "RVD"}` ;
  - `cardCount` `{official: 182, total: 244}` ;
  - `cards[]` avec `id`, `localId` (« 001 ») et `name`.
- **Carte :** `GET /v2/fr/cards/sv10-001` renvoie `name`, `rarity` (en français : « Peu Commune », « Illustration spéciale rare »…), `variants`, et `variants_detailed[]`. Chaque élément de `variants_detailed` contient `type` (« Normal », « Holo », « Reverse »), un éventuel `foil` (« Pokéball », « Masterball ») et `thirdParty.cardmarket` (identifiant de produit). `image` donne la base de l'URL de l'image ; on ajoute `/high.jpg` (servie en `image/jpeg` ; `/high.webp` et `/high.png` existent aussi, mais le téléchargeur d'images n'accepte que le JPEG).
- **Noms anglais :** `GET /v2/en/sets/{id}` donne le `name` anglais de chaque carte en un appel, ce qui remplit `names.en`, obligatoire dans `SourceCard`.

### 5.2 Extension

- **Code (`catalog_set.code`) :** l'abréviation française imprimée sur les cartes (`localized`, par exemple `RVD`). À défaut, l'abréviation officielle (`DRI`). À défaut, l'identifiant TCGdex en majuscules (`SV10`). En cas de collision dans le jeu, l'identifiant TCGdex.
- **Nom :** le nom français, avec repli sur l'anglais.
- **Référence source :** l'identifiant TCGdex (`sv10`). Cette référence est stable et propre à une extension : la source le déclare (`CatalogSource::hasStableSetRefs()` vaut vrai pour TCGdex et Scryfall, faux pour YGOPRODeck, dont la référence est le nom de l'extension, modifiable et partagé par plusieurs codes). Pour une source à références stables seulement, une extension connue se retrouve d'abord par sa référence source (le code, tiré d'une abréviation modifiable, peut changer) : elle garde alors son code. Sinon elle se retrouve par son code ; si l'extension trouvée par code a une autre référence, l'entrée est toujours ignorée, avec un avertissement, que l'extension qui détient le code soit encore listée ou non. Une source sans références stables (Yu-Gi-Oh!) garde la recherche par code seul, et la liste peut changer la référence d'une extension.
- **Nombre de cartes déclaré :** `cardCount.total`, cartes secrètes comprises. La complétion compte donc les 244 cartes.

### 5.3 Cartes, versions, finitions

- **Numéro :** `localId` tel quel (« 001 », « 231 », « TG05 », « SWSH001 »).
- **Noms :** `fr` et `en`.
- **Attributs :** `category`, `hp`, `types`, `stage`, `illustrator`, `regulationMark`.
- **Image :** une par carte, en français (`{image}/high.jpg`), avec repli sur l'image anglaise si elle manque. Une reverse ne change pas l'illustration, donc `printingImages()` renvoie null, comme pour Magic.
- **Finitions :** les versions d'une carte sont ses finitions. Le domaine gagne des valeurs neutres : `holo`, `reverse`, `pokeball`, `masterball` et `cosmos`. *Choix de Claude, après vérification de `sv08.5-033`, qui a `Holo`, `Reverse`, `Reverse`+`Pokéball`, `Reverse`+`Masterball` et `Holo`+`Cosmos`.*

  | Version TCGdex | Finition | Libellé |
  |---|---|---|
  | `Normal` | `normal` | « Normale » |
  | `Holo` sans motif, quand la carte n'a pas de `Normal` | `normal` (base holo) | « Normale » |
  | `Holo` sans motif, quand la carte a aussi un `Normal` | `holo` | « Holo » |
  | `Reverse` sans motif | `reverse` | « Reverse » |
  | `Reverse` + `Pokéball` | `pokeball` | « Reverse Poké Ball » |
  | `Reverse` + `Masterball` | `masterball` | « Reverse Master Ball » |
  | `Holo` + `Cosmos` | `cosmos` | « Holo Cosmos » |

  - Un `Normal` ou un `Holo` à motif inconnu (le `Holo` + « Or » des Hyper rares de Rivalités Destinées, 239 à 244) devient la version `normal`, avec son identifiant Cardmarket, quand la carte n'a ni `Normal` ni `Holo` sans motif.
  - Toute autre combinaison (motif inconnu, type inconnu) est ignorée, avec un avertissement dans les journaux de synchronisation. Elle n'arrête pas la synchronisation.
  - Une carte dont aucune version n'est retenue garde une version `normal`, avec sa vraie rareté et sans identifiant Cardmarket : la rareté n'est jamais perdue.
  - Deux entrées qui donnent la même finition pour une carte n'en font qu'une, la première ; la clé reste (carte, finition).
- **Carte sans `variants_detailed`** (anciennes extensions, par exemple `swsh1-001`) : les versions viennent des drapeaux `variants` (`normal`, `holo`, `reverse`), avec la même table, et sans identifiant Cardmarket. *Choix de Claude.*
- **Carte sans rareté :** rareté par défaut du jeu, `C`, comme le prévoit `defaultRarity()`.
- **Langue de repli :** si la carte n'existe pas en français, le nom anglais sert aussi de nom français, et la rareté se lit avec le libellé anglais, que la table du §5.4 reconnaît aussi.

### 5.4 Raretés

Les codes et l'ordre ci-dessous servent pour la vitrine et les filtres. TCGdex peut donner un libellé inconnu : la rareté est alors créée à la volée, comme le fait déjà le catalogue, avec l'ordre 900.

| Code | Libellé FR (source) | Ordre |
|---|---|---|
| C | Commune | 10 |
| U | Peu Commune | 20 |
| R | Rare | 30 |
| RH | Holo Rare | 35 |
| ACE | ACE SPEC Rare | 40 |
| RR | Double rare | 50 |
| UR | Ultra Rare | 60 |
| IR | Illustration rare | 70 |
| SSR | Shiny rare | 75 |
| SIR | Illustration spéciale rare | 80 |
| SR | Shiny Ultra Rare | 85 |
| HR | Hyper rare | 90 |
| BWR | Black White Rare | 95 |

- L'ordre suit la valeur habituelle des raretés d'Écarlate et Violet. Les raretés brillantes (SSR, SR) s'intercalent entre les illustrations. *Choix de Claude.*
- Chaque code reconnaît son libellé français **et** son libellé anglais (« Uncommon », « Double Rare », « Special Illustration Rare »…), comparés sans tenir compte de la casse. Les libellés exacts sont relevés sur la source pendant l'implémentation.
- Les raretés des anciennes séries (« Rare Holo V », « Rare Holo VMAX », « Radiant Rare »…) entrent dans le tableau avec un ordre cohérent entre 35 et 60, ou sont créées à la volée.

### 5.5 Saisie rapide

- **Syntaxe :** `numéro [finition] [*quantité]`.
- **Finitions :** `r` ou `reverse` ; `h` ou `holo` ; `pb` ou `pokeball` ; `mb` ou `masterball` ; `c` ou `cosmos`. Sans finition, c'est l'impression de base.
- **Exemples :**
  - `003*2` : deux exemplaires de base ;
  - `087 r` : une reverse ;
  - `045 pb*3` : trois reverses Poké Ball ;
  - `TG05` : une carte de galerie.
- **Numéros :** zéros de tête facultatifs (`3` trouve `003`), casse ignorée.
- **Erreurs :** une finition qui n'existe pas pour la carte est refusée avec le message existant « Cette finition n'existe pas pour cette carte ».
- **Séparateurs :** les mêmes que Magic (virgule, point-virgule, `+`, retour à la ligne).
- **Aide de l'interface :** elle montre la syntaxe Pokémon (`quickEntrySyntax`).

### 5.6 Cotes

- **Module :** `PokemonPricing`, avec l'identifiant de jeu Cardmarket **6** et une stratégie `ExactMatcher`.
- **Fichiers :** `products_singles_6.json` et `price_guide_6.json`. Le guide fait environ 16 Mo, sous la limite de 100 Mo.
- **Lecture du guide :** le guide Pokémon nomme `avg-holo`, `trend-holo`, etc. les champs que Magic nomme `-foil`. Le lecteur prend les `-foil` et, s'ils manquent, les `-holo`. Ce sont les cotes « variante brillante » du produit, quel que soit le jeu.
- **Correspondance des versions :**

  | Version | Champs de cote | Produit |
  |---|---|---|
  | Base (normale ou holo) | normaux | Produit de la carte (une carte holo seule a ses cotes dans les champs normaux, vérifié sur 826105) |
  | Holo, quand la carte a aussi une normale | normaux | Son propre produit s'il diffère de la base, sinon champs `-holo` du produit partagé |
  | Reverse | brillants (`-holo`) | Même produit que la base. Chez Cardmarket, `-holo` désigne la reverse pour toutes les cartes Pokémon |
  | Poké Ball, Master Ball, Cosmos | normaux | Produit propre à la version (par exemple 806408) |

  - **Règle générale** (neutre vis-à-vis du jeu) : une version dont le produit est **partagé** avec la version de base lit les champs brillants ; une version qui a **son propre produit**, ou qui est la base, lit les champs normaux. Pour Magic, c'est exactement le comportement actuel : la foil partage le produit de la non-foil et lit les champs foil. *Choix de Claude.*
  - Cette règle demande que chaque version porte son propre identifiant Cardmarket. Aujourd'hui l'identifiant est porté par la carte (`SourceCard.cardmarketId`). Il passe donc sur la version, avec repli sur celui de la carte. Plusieurs versions qui pointent vers le même produit restent permises, comme pour Magic.
  - L'identifiant de chaque version vient de `variants_detailed[].thirdParty.cardmarket`. Une version sans identifiant reste sans correspondance.
- **Correspondances manuelles :** comme aujourd'hui, une correspondance `manuelle` n'est jamais écrasée.

### 5.7 Liens marché

Comme pour Magic : recherche Cardmarket par nom anglais (`https://www.cardmarket.com/fr/Pokemon/Products/Search?searchString=…`) et recherche eBay des ventes conclues avec nom anglais, code et numéro.

### 5.8 Interface

- **Rien de spécifique hors des libellés :**
  - « Pokémon » dans le choix des jeux ;
  - libellés de finitions ;
  - abréviations courtes `H`, `R`, `PB`, `MB`, `C` sur les tuiles.
- **Nouvelles finitions dans les contrats :** les énumérations `finish` de l'OpenAPI (catalogue, collection, administration des cotes), `schema.d.ts` et les clés `finish` et `finishShort` de `fr.json` reçoivent les nouvelles valeurs. La colonne `finish` est une chaîne en base, sans contrainte d'énumération à migrer, à vérifier par le builder.
- **Tuiles :** les images Pokémon ont le même format que Yu-Gi-Oh, 63 × 88 mm. `cardImageSize('pokemon')` reprend le ratio des cartes standards.
- **Effets de rareté :**
  - les raretés à partir de RR ont l'effet brillant existant ;
  - IR, SIR, HR et SR ont l'effet le plus fort, comme les raretés prestige actuelles.

## 6. Ce qui reste au builder

- Le découpage en tâches et la façon de stocker les nouvelles finitions dans les énumérations TypeScript et OpenAPI.
- Le nombre exact d'appels de synchronisation, dans la limite de 100 ms par hôte. Ordre de grandeur : un appel pour l'extension en français, un en anglais pour les noms, puis un par carte en français, soit environ 250 appels et 30 à 60 s pour Rivalités Destinées. La synchronisation tourne déjà en tâche de fond, avec reprise et statut « Échec » existants ; si la limite de temps du job la coupe, le builder l'augmente pour ce jeu ou découpe le travail.
- La table de raretés des séries antérieures à Écarlate et Violet, à compléter à partir des valeurs réellement renvoyées.
- Le contenu de la source de démonstration (`FixturePokemonSource`) pour la CI : une petite extension de quelques cartes avec base, reverse et Poké Ball.
