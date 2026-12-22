# Images par version (Yu-Gi-Oh) — conception courte

## Intention

Filtré sur « Extended Art », le classeur MAMO montre l'image de l'Ultra Rare pour toutes les cartes. L'ancien site montrait le vrai scan de chaque version (UR, Extended Art, Secret, Starlight, GMR), récupéré sur Yugipedia (`site/outils/images_raretes.py`). La refonte ne garde qu'une image par carte, celle de YGOPRODeck, partagée par toutes ses raretés. Le but est de retrouver l'image propre à chaque version, pour toutes les extensions Yu-Gi-Oh suivies, pas seulement MAMO.

## Objectifs

- **Image propre à une version** (carte + rareté) : elle s'affiche quand il y en a une. Cela couvre la tuile du classeur en vue par version (filtre sur une rareté, regroupement « par version ») et le zoom quand la version choisie a son image.
- **Image de repli :** sans image propre, la version affiche l'image de la carte, avec l'effet et la mention de rareté actuels.
- **Téléchargement en tâche de fond,** pour toute extension Yu-Gi-Oh suivie et prête, après les images des cartes.
- **Nouvelles tentatives,** selon la même règle que les images des cartes : une image introuvable n'est retentée qu'une fois par semaine, et une synchronisation forcée retente tout.

## Hors périmètre

- **Magic :** Scryfall donne déjà une image par impression, et une finition ne change pas l'illustration.
- **Reprise des 182 images de l'ancien site.**
- **Choix manuel d'une image** par un administrateur.

## Anti-objectifs

- **Charge sur Yugipedia :** pas de requêtes en rafale. Il faut un délai d'au moins une seconde entre deux requêtes à Yugipedia, un User-Agent générique sans adresse e-mail, et aucune redirection suivie.
- **Images d'autres langues ou d'une mauvaise rareté :** pas d'image d'une autre langue que l'anglais ou l'européen quand l'une des deux existe, ni d'image « OP » (proxy officiel), ni d'image d'une autre rareté que celle de la version.
- **Dépôt public :** il ne contient toujours aucune image de carte.

## Approches

- **A. Yugipedia comme source d'images par version (retenue).**
  - Avantages : générique, couvre les extensions futures.
  - Inconvénients : nouvelle source externe, correspondance par noms de fichiers, couverture partielle.
- **B. Import unique des 182 images de l'ancien site.** Rapide, mais limité à MAMO et figé.

Choix de l'utilisateur : A.

## Ce qui est décidé

### Source et nommage

**Fichiers Yugipedia :** ils s'appellent `<NomAnglaisSansPonctuation>-<SET>-<RÉGION>-<RARETÉ>[-<ÉDITION>][-EA].<ext>`, par exemple `DarkMagicianthePharaohsServant-MAMO-EN-UR-1E-EA.png`.

**Recherche :**
- elle se fait par l'API MediaWiki : `list=allimages` avec `aiprefix`, puis `prop=imageinfo` et `iiurlwidth=420` pour obtenir une miniature ;
- **préférence de région :** EN, puis EU, puis aucune autre ;
- **préférence d'édition :** 1E, puis UE, puis LE, puis sans édition ;
- les images `OP` et `artwork` sont ignorées.

**Correspondance des raretés** (code Classeur → rareté Yugipedia, et suffixe `-EA` exigé ou interdit) :

| Classeur | Yugipedia | Suffixe `-EA` |
|---|---|---|
| C | C | interdit |
| R | R | interdit |
| SR | SR | interdit |
| UR | UR | interdit |
| EA | UR | exigé |
| UTR | UtR | interdit |
| SCR | ScR | interdit |
| GR | GR | interdit |
| PRSR | PScR | interdit |
| PSCR | PlScR | interdit |
| QCSR | QCScR | interdit |
| CR | CR | interdit |
| STR | StR | interdit |
| GMR | GMR | interdit |

### Stockage

- **Encodage :** la miniature (PNG ou JPEG) est réencodée en JPEG, sur 420 px de large au plus, avec l'extension PHP `gd`, ajoutée à l'image Docker.
- **Clé :** `<game>/<SET>/<fichier>-<RARETÉ>.jpg`. Le nom de fichier d'une image passe de 10 à 16 caractères au plus, dans la clé d'image et dans la route `/api/catalog/images/...`.
- **Table :** une nouvelle table `catalog_printing_image` (`printing_id` en clé primaire, `image_key` nullable, `attempted_at` nullable). Elle est hors de l'agrégat Card, pour que la synchronisation du contenu n'y touche pas.

### API et interface

- **API :** chaque version de `GET /api/catalog/sets/{id}` porte `imageUrl` (nullable).
- **Interface :** la tuile d'une version utilise `printing.imageUrl ?? card.imageUrl`. Avec une image propre, la mention de rareté dessinée par CSS n'est pas ajoutée, puisque le scan la montre déjà. Le zoom affiche l'image de la version choisie.

### CI et fixtures

Avec `CATALOG_SOURCE=fixture`, la source d'images par version est une fixture (aucun appel à Yugipedia). Elle donne une image à la version SCR de DEMO1 006 (cartes UR + SCR).

## Laissé à l'implémentation

- Les noms des classes.
- Le découpage du job.
- Les messages de journal.

## Amendements

- 2026-12-22 : Yugipedia refuse `iiurlwidth` (403 `thumbsize-blocked`) ; on télécharge l'original (`iiprop=url`) et gd le réduit à 420 px. Ne pas remettre `iiurlwidth` (remplace toute mention de `iiurlwidth=420` ci-dessus).
- 2026-12-22 : la tuile utilise l'image de la version montrée, quel que soit le regroupement (en vue par carte, la version montrée est celle de la rareté filtrée, sinon la plus rare possédée) ; sans image propre, image de la carte et `data-label` (remplace la restriction à la vue par version ci-dessus).
- 2026-12-22 : les originaux par version (PNG GMR de 5,6 à 8,5 Mo, 1475 x 2191) dépassaient le plafond de 5 Mo : `HttpImageFetcher::fetchAny` a son propre plafond de 15 Mo (`fetch` des images de carte reste à 5 Mo) ; la liste `allimages` demande `aiprop=size` et écarte, avant tout téléchargement, les fichiers de plus de 15 Mo ou de plus de 8 000 000 de pixels (absents du résultat : tentative enregistrée, rien téléchargé) ; `GdImageConverter` refuse au-delà de 8 000 000 de pixels (mémoire du worker, 128 Mo) ; le préfixe de liste est `<Nom>-<SET>-` (une requête par carte) ; le zoom ouvert depuis une tuile sélectionne la version de cette tuile.
