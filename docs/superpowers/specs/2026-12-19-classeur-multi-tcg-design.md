# Classeur multi-TCG — document de conception

Date : 2026-12-19 · Statut : approuvé par l'auteur le 2026-12-19

## 1. Intention

Le « Classeur » est aujourd'hui un site local (Python stdlib + JS vanilla + PostgreSQL dans Docker, dossier `site/`) où son auteur tient sa collection Yu-Gi-Oh (MAMO, LC06, LCKC, L5DD), avec cotes Cardmarket.

On le reconstruit pour deux raisons, qui pèsent autant l'une que l'autre :

1. **Le mettre en ligne plus tard, avec de vrais utilisateurs** qui s'inscrivent eux-mêmes.
2. **En faire une preuve de compétence** : le dépôt sera lu par des recruteurs et des développeurs. La qualité visible (tests, découpage du domaine, outillage, README) est un livrable, pas un bonus.

Et on l'ouvre à **plusieurs jeux de cartes à collectionner** : ajouter un jeu doit demander au plus un peu de code (un adaptateur + ses règles), sans toucher au cœur.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs (v1)**

- Comptes : inscription libre par e-mail avec confirmation, mot de passe oublié, limitation des tentatives (connexion, inscription, réinitialisation), rôles utilisateur / administrateur, suppression de son compte et de toutes ses données (RGPD), export de ses données (JSON).
- Classeur : pour chaque utilisateur, collection privée multi-jeux — ajout rapide (syntaxe actuelle), quantités, annulation, progression par extension, valeur de la collection et son évolution, historique de cote d'une version.
- Catalogue commun : jeux, extensions, cartes, versions, synchronisés automatiquement depuis des sources publiques ; l'utilisateur choisit les jeux et extensions qu'il suit, il n'importe rien lui-même.
- Cotes Cardmarket quotidiennes pour tous les jeux pris en charge.
- Corrections communautaires : un utilisateur propose une correction (nom localisé manquant ou faux) ; un administrateur valide ou refuse.
- Administration : forcer la resynchronisation d'une extension ou d'un jeu, corriger une carte, corriger la correspondance carte ↔ produit Cardmarket, gérer les comptes (rôle, blocage), traiter les propositions.
- Jeux en v1 : **Yu-Gi-Oh** (parité complète avec le site actuel) et **Magic: The Gathering** (preuve que l'ajout d'un jeu est un adaptateur). *Choix de Claude :* Magic parce que Scryfall fournit l'identifiant Cardmarket de chaque version, ce qui montre une stratégie de correspondance exacte à côté de l'heuristique Yu-Gi-Oh.
- Reprise des données de l'auteur depuis la base actuelle (voir §8).

**Non-objectifs (v1)** — mais le découpage du domaine ne doit pas les empêcher :

- Collections publiques ou partagées, profils publics.
- Échanges, listes de recherche (wishlist), decks.
- État des cartes (Near Mint, etc.), prix d'achat.
- Application mobile (l'API doit suffire à en faire une plus tard).
- Choix de l'hébergeur et mise en production réelle : la v1 doit être *déployable* (images Docker de production, configuration par variables d'environnement), pas déployée.
- Autres sources de prix que Cardmarket.

**Anti-objectifs** — ce qui ferait échouer le projet même s'il « marche » :

- Un domaine qui dépend de Symfony, de Doctrine ou d'une API externe. L'architecture hexagonale doit être *vérifiée par l'outillage*, pas seulement promise.
- Des tests écrits après coup ou qui ne détectent rien (couverture gonflée, mutants survivants).
- Ajouter un jeu impose de modifier le domaine ou des `if ($jeu === ...)` dispersés.
- Des tests qui appellent les vraies API externes (YGOPRODeck, Scryfall, Cardmarket) en CI.
- Perte ou altération d'une quantité de la collection de l'auteur (règle héritée : on n'écrase jamais une quantité).
- Abuser des API gratuites (pas de requêtes à la demande d'un utilisateur vers les sources, pas de hotlink des images quand la source l'interdit).

## 3. Contraintes

- **Serveur : Symfony, en TDD, conception DDD, architecture hexagonale** (décidé par l'auteur).
- **Interface : application React séparée** (approche A, décidée par l'auteur ; voir §4).
- PostgreSQL (déjà utilisé).
- Environnement de développement entièrement en Docker (le poste a PHP 8.4, Composer, Node 24, Docker, Symfony CLI, gh — mais rien ne doit dépendre des versions locales).
- Respect des conditions des sources : YGOPRODeck demande de télécharger les images plutôt que de les afficher depuis leur serveur et de limiter le débit ; Scryfall demande 50–100 ms entre requêtes et un User-Agent identifiable ; les fichiers Cardmarket sont publics et quotidiens. User-Agent générique du projet, jamais l'e-mail de l'auteur.
- Le site n'est pas un produit officiel des éditeurs : mention légale à prévoir.
- L'ancien site (`site/`) reste intact et utilisable jusqu'à la bascule.

## 4. Approches envisagées

| | Approche | Pour | Contre |
|---|---|---|---|
| **A (retenue)** | API JSON Symfony (contrôleurs écrits à la main comme adaptateurs) + SPA React/TypeScript séparée | Domaine visiblement indépendant ; interface très interactive (effets holo, aperçu d'ajout rapide, zoom, carte des emplacements) naturelle en React ; API réutilisable pour une app mobile ; montre serveur et interface | Deux projets à tester et déployer ; Node nécessaire au build |
| B | Symfony + Twig + Symfony UX (Turbo, Live Components) | Un seul projet, moins de code | Interactions riches laborieuses ; séparation domaine / affichage moins visible ; API à écrire à part pour une app mobile |
| Écartée | API Platform (+ Next.js) | Beaucoup généré | Couple l'API aux entités Doctrine : contraire à l'hexagonal, le contourner coûte plus que des contrôleurs écrits à la main ; rendu serveur inutile pour une collection privée |

L'auteur a choisi **A**.

## 5. Architecture

### 5.1 Dépôt

Monorepo git `classeur/` (*choix de Claude :* placé dans `C:\Users\maste\yu gi oh\classeur\`, à côté de l'ancien `site/`) :

```
classeur/
  api/        Symfony
  web/        React + TypeScript (Vite)
  docs/       conception, décisions d'architecture (ADR), schémas
  compose.yaml, compose.override.yaml (dev), compose.prod.yaml
  .github/workflows/
  README.md
```

### 5.2 Serveur (api/)

- Dernière version stable de Symfony au démarrage, PHP ≥ 8.4, image **FrankenPHP** (modèle officiel symfony-docker).
- Découpage par **contexte borné**, chacun en couches :

```
src/<Contexte>/
  Domain/          PHP pur : entités, objets-valeurs, événements, ports (interfaces)
  Application/     cas d'usage (commandes / requêtes + handlers), ports secondaires
  Infrastructure/  Doctrine, clients HTTP, Messenger, Mailer, système de fichiers…
  Presentation/    contrôleurs HTTP, commandes console (adaptateurs primaires)
src/Shared/        noyau partagé minimal (identifiants, horloge, bus)
```

- **Règles vérifiées par Deptrac** (le build échoue sinon) : `Domain` ne dépend que de PHP et de `Shared/Domain` ; `Application` dépend de `Domain` ; seules `Infrastructure` et `Presentation` voient Symfony / Doctrine / HTTP ; un contexte n'accède à un autre que par l'API publique de sa couche `Application` (requêtes) ou par ses événements d'intégration, jamais par ses entités ni ses tables.
- Commandes et requêtes via des bus Messenger (CQRS léger : écriture par le modèle de domaine, lecture par des requêtes SQL dédiées quand c'est plus simple — tableaux de bord, valeur de collection).
- Horloge injectée (`ClockInterface`), identifiants UUID v7 générés côté domaine.
- Doctrine : mapping XML (ou PHP) dans `Infrastructure`, aucune annotation/attribut Doctrine dans le domaine.

### 5.3 Contextes bornés

**Identité (Identity)**
- `Utilisateur` : e-mail (unique, insensible à la casse), nom affiché, mot de passe haché (hacheur Symfony), rôles, statut (en attente de confirmation / actif / bloqué), langue préférée des cartes, dates.
- Cas d'usage : s'inscrire, confirmer son e-mail, se connecter / se déconnecter, demander / effectuer une réinitialisation, modifier son profil et son mot de passe (mot de passe actuel requis ; autres sessions invalidées), supprimer son compte, exporter ses données ; admin : changer un rôle, bloquer / débloquer (il doit toujours rester un administrateur).
- Événement d'intégration `UtilisateurSupprimé` → les autres contextes effacent ses données.

**Catalogue (Catalog)**
- *Choix de Claude (Magic) :* la finition fait partie de la version — non-foil, foil et etched sont trois versions distinctes d'une même impression ; on importe les impressions anglaises de Scryfall avec leurs noms localisés, la langue des exemplaires restant portée par la possession.
- `Jeu` (code stable : `yugioh`, `magic`…), `Extension` (code, nom, date de sortie, état de synchronisation), `Carte` (numéro dans l'extension, noms par langue, type/famille propres au jeu, identifiant chez la source), `Version` (= une carte dans une rareté et une finition : c'est l'unité que l'on possède et que l'on cote), `Rareté` (par jeu : code, libellé, ordre, prestige, alias de saisie rapide).
- **Port `SourceCatalogue`** (une implémentation par jeu) : lister les extensions, lire les cartes et versions d'une extension, fournir l'URL des images.
- **Port `RèglesDuJeu`** (une implémentation par jeu) : interprétation du numéro (ex. `MAMO-EN001` → `001`, `L5DD-ENA01` → `A01`), raretés à ignorer (`New`, valeurs numériques), règles propres à une extension (MAMO : 001–020 existent en extended art, 019–020 seulement ainsi), normalisation des noms (`&apos;` décodé), syntaxe et alias de l'ajout rapide.
- **Périmètre de synchronisation (décidé par l'auteur) :** la liste de toutes les extensions de chaque jeu est toujours synchronisée (légère, elle alimente la recherche) ; les cartes, images et cotes d'une extension ne sont synchronisées que si au moins un utilisateur la suit ou si un administrateur l'active. Suivre une extension pas encore chargée la met « en préparation » : la tâche part dans la file Messenger avec les limites de débit, l'utilisateur n'appelle jamais une source directement. Une extension que plus personne ne suit n'est plus mise à jour (ses données restent).
- Synchronisation en tâche de fond (Messenger) ; une resynchronisation ne supprime jamais une version possédée par quelqu'un et ne remplace pas un nom corrigé et validé.
- `Correction` proposée par un utilisateur (carte, champ, langue, valeur proposée) → validée ou refusée par un admin.
- Images stockées derrière un port `StockageImages` (système de fichiers local en dev ; compatible S3 plus tard). Les scans réels par rareté de MAMO de l'ancien site sont repris.
- Ajouter un jeu = un `SourceCatalogue`, un `RèglesDuJeu`, une stratégie de correspondance Cardmarket, des raretés, une configuration (déclaration du jeu), et leurs tests. Aucun changement dans `Domain`.

**Collection**
- `Collection` d'un utilisateur ; `Possession` = (version, langue des exemplaires) → quantité ≥ 0. *Choix de Claude :* la langue est portée par la possession (on possède des MAMO en français ou en anglais), avec la langue préférée de l'utilisateur par défaut ; les cotes Cardmarket ne distinguent pas la langue.
- `Mouvement` : journal de chaque ajout / retrait (qui, quoi, delta, quand, lot d'origine). Il permet l'annulation côté serveur et l'historique. Une quantité ne devient jamais négative ; un ajout se fait toujours par delta (règle « on n'écrase jamais »).
- `ExtensionSuivie` : les extensions que l'utilisateur affiche dans son classeur.
- L'analyse de la saisie rapide (texte → lignes `numéro + rareté + quantité`) est une règle du domaine testée unitairement, alimentée par les règles du jeu ; la grammaire dépend du jeu (fournie par `RèglesDuJeu`). *Choix de Claude :* Yu-Gi-Oh garde la syntaxe actuelle (`034sr`, `012*3`, `+1ur`, `A01`) ; Magic utilise `numéro de collection [finition] [*quantité]` (ex. `123`, `123a f`, `45 etched*2`, finitions `f`/`foil`, `e`/`etched`), l'extension étant choisie dans l'interface comme aujourd'hui ; l'interface l'utilise pour l'aperçu (via un endpoint d'analyse, ou une réimplémentation TS couverte par les mêmes cas de test partagés en fixtures JSON — *laissé au constructeur*).

**Cotes (Pricing)**
- `Cote` journalière par version : moyenne, plus bas, tendance, moyennes 1/7/30 jours.
- **Port `SourcePrix`** : adaptateur Cardmarket (fichiers publics quotidiens, liste des produits rafraîchie au plus une fois par jour).
- `Correspondance` version ↔ produit Cardmarket, avec son origine : `exacte` (identifiant fourni par la source, cas Magic), `heuristique` (cas Yu-Gi-Oh : l'extension Cardmarket qui contient le plus de noms de cartes, au moins la moitié ; produits attribués par ordre d'identifiant croissant selon l'ordre des raretés, seulement si les nombres correspondent), `manuelle` (corrigée par un admin, jamais écrasée par la synchronisation).
- Planification quotidienne via Symfony Scheduler.
- Une cote porte la finition : un produit Cardmarket Magic alimente la version non-foil (champs normaux) et la version foil (champs foil) ; plusieurs versions peuvent donc pointer vers un même produit.
- Rafraîchissement manuel des cotes réservé aux administrateurs (*choix de Claude*, pour respecter la règle « pas d'appel aux sources à la demande d'un utilisateur »).
- La valeur d'une collection est une requête de lecture qui croise Collection et Cotes.

### 5.4 Interface (web/)

- React + TypeScript (Vite), TanStack Query, React Router ; types de l'API générés depuis la description OpenAPI publiée par l'API (le build échoue si l'interface et l'API divergent).
- Écrans v1 : inscription / connexion / mot de passe oublié / confirmation d'e-mail ; classeur d'une extension (grille avec effets de rareté, carte des emplacements, filtres, recherche par numéro au format `CODE-LANGNUM`, `LANGNUM`, `NUM` ou par nom), ajout rapide avec aperçu, zoom d'une carte (versions, quantités +/−, historique de cote), tableau de bord (valeur, progression), choix des jeux et extensions suivis, mon compte (profil, mot de passe, export, suppression), administration (comptes, synchronisations, correspondances Cardmarket, corrections proposées).
- *Choix de Claude :* l'identité visuelle actuelle (classeur, effets holographiques par rareté, thème clair/sombre) est le point de départ ; interface en français en v1, mais tous les textes passent par des clés de traduction pour ajouter l'anglais sans refonte.
- Le zoom d'une carte garde le lien « Ventes eBay » (recherche des ventes terminées), construit par le jeu à partir du nom, du code et d'un mot-clé par rareté (*choix de Claude*).
- Mobile : utilisable au téléphone (pas de défilement horizontal), comme l'actuel.

### 5.5 Sécurité

- Connexion par cookie de session Symfony (HttpOnly, Secure en production, SameSite=Lax), API et interface servies sur le même domaine derrière le reverse proxy ; protection CSRF (jeton ou en-tête exigé sur toute requête qui modifie quelque chose).
- Limitation de débit (symfony/rate-limiter) sur connexion, inscription, réinitialisation, renvoi d'e-mail, propositions de correction.
- Pas d'énumération de comptes (mêmes réponses et délais pour un e-mail connu ou inconnu).
- E-mails via Symfony Mailer (Mailpit en dev).
- Secrets uniquement en variables d'environnement / secrets Symfony ; aucun secret dans le dépôt.

## 6. Qualité et tests

- **TDD** : chaque comportement du domaine et de l'application commence par un test qui échoue. L'historique git doit le montrer (test puis implémentation).
- Pyramide :
  - unitaires (domaine, handlers avec adaptateurs en mémoire) — la majorité ;
  - tests de contrat des ports : la même suite tourne contre l'adaptateur en mémoire et l'adaptateur Doctrine ;
  - adaptateurs HTTP testés sur des réponses enregistrées (fixtures) des vraies sources, jamais d'appel réseau en CI ;
  - fonctionnels API (WebTestCase) sur les parcours principaux ;
  - interface : Vitest + Testing Library ; quelques parcours de bout en bout Playwright (inscription → confirmation → ajout rapide → valeur).
- Outils (bloquants en CI) : PHPStan niveau max, PHP-CS-Fixer, Deptrac, Infection (seuil MSI élevé sur Domain/Application, valeur fixée par le constructeur), ESLint, `tsc --noEmit`.
- Les règles métier découvertes sur l'ancien site deviennent des tests nommés : extended art MAMO, raretés `New` et numériques ignorées, numéros par deck (`L5DD-ENA01` → `A01`), nom d'extension `&apos;`, correspondance Cardmarket par ordre d'identifiant, recherche `FRY35`, alias de rareté prioritaires sur les codes exacts (`034sr` = Rare Secrète).
- GitHub Actions : tests + analyses serveur et interface, build des images.
- Documentation : README (pitch, capture, démarrage en une commande, architecture), ADR pour chaque décision structurante, schéma des contextes.

### Dépôt public (décidé par l'auteur)

Le dépôt GitHub sera public. En conséquence : aucune image de carte n'est versionnée (ni les scans MAMO, copiés hors dépôt par la commande de reprise ; `var/` / stockage ignorés par git) ; les fixtures des sources sont des extraits courts ou des données synthétiques ; rien n'identifie l'auteur (pas d'e-mail, pas de mot de passe, pas de données de sa collection) ; le README et la démo fonctionnent sans ces éléments (jeu de données de démonstration synthétique). Le dépôt est créé en local ; le push sur GitHub n'a lieu que sur demande explicite de l'auteur.

## 7. Environnement et exploitation

- `docker compose up` démarre tout : FrankenPHP (API + fichiers de l'interface en production), PostgreSQL, worker Messenger, Mailpit (dev), serveur Vite (dev).
- Transport Messenger : Doctrine (PostgreSQL) en v1, pas de Redis — une dépendance de moins à héberger. *Choix de Claude.*
- Images de production construites en CI ; configuration par variables d'environnement.

## 8. Reprise des données de l'auteur

- Commande console unique et idempotente qui lit l'ancienne base PostgreSQL (`site/`, port 5442, schéma dans `site/base.py` : `extensions`, `cartes`, `raretes`, `possessions`, `cotes`, `utilisateurs`) et :
  - crée ou complète les extensions Yu-Gi-Oh concernées dans le catalogue (en privilégiant la synchronisation normale, puis en rapprochant par code d'extension + numéro + rareté) ;
  - reprend les noms français saisis à la main comme corrections validées ;
  - recrée la collection de l'auteur (son compte, créé par inscription normale) en langue française, avec un mouvement « reprise » par possession ;
  - reprend l'historique des cotes ;
  - affiche un rapport (lignes reprises, lignes non rapprochées) et n'efface jamais rien dans l'ancienne base.
- État relevé le 2026-12-19 : 1 compte, 296 possessions (703 exemplaires), 4 extensions (MAMO, LC06, LCKC, L5DD), identifiants d'extension Cardmarket déjà fixés pour LC06/LCKC/L5DD (à reprendre comme correspondances manuelles), 1 jour d'historique de cotes.
- Critère de réussite : le total d'exemplaires et la valeur par extension sont identiques entre l'ancien et le nouveau site le jour de la bascule.

## 9. Laissé au constructeur

- Versions exactes des bibliothèques, ordre des tâches, découpage des commits.
- Bibliothèques secondaires (client HTTP, génération OpenAPI, composants UI, gestion des formulaires côté React).
- Analyse de la saisie rapide côté interface : endpoint ou réimplémentation partagée par fixtures (§5.3).
- Seuils exacts d'Infection et de limitation de débit.
- Schéma SQL détaillé.
