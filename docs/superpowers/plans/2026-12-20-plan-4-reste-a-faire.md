# Plan 4 — points reportés

Relevés pendant les relectures du plan 4 et volontairement reportés.

## Avant le plan 6
- ~~`FixtureCardmarketSource` lit `api/tests/Fixtures/cardmarket`, exclu de l'image par `.dockerignore` : déplacer vers `api/fixtures/cardmarket`, comme les fixtures du catalogue.~~ — fait au plan 7.
- Le lien d'extension heuristique (`SetMarketLink`) reste en base quand aucune extension Cardmarket n'est plus trouvée : à retirer si les écrans d'administration l'affichent. — fait au plan 5 (Task 5)
- ~~Une mise à jour de 6 h qui échoue après ses 3 tentatives (environ 21 s) laisse les cotes de la veille jusqu'au prochain déclencheur : envisager une stratégie de relance plus longue ou un rattrapage en milieu de journée.~~ — fait au plan 7.

## Robustesse
- ~~Téléchargement Cardmarket : nom de fichier temporaire fixe (`<fichier>.tmp`), deux téléchargements simultanés se gêneraient ; un fichier en cache abîmé sur disque reste 20 h.~~ — fait au plan 7.
- ~~Le nombre d'entrées ignorées n'est journalisé que si le fichier est lu jusqu'au bout.~~ — fait au plan 7.
- ~~La liste des produits est lue même quand aucune extension n'est visée.~~ — fait par la correction finale du plan 6 (de6012f), barré au plan 7.
- `valueHistory` coûte jours × versions possédées (une sonde d'index par couple) : à surveiller pour les grandes collections. — gardé pour mémoire : rien à coder tant qu'une collection réelle ne le montre pas.
- La mémoire pendant le téléchargement HTTP lui-même n'est pas testée (la réponse simulée garde tout en mémoire). — gardé : le client HTTP simulé garde toute la réponse en mémoire, ce qui interdit de la mesurer en test.

## Qualité
- ~~`SetMarketLink` lève une `\InvalidArgumentException` brute au lieu d'une exception du domaine.~~ — fait au plan 7.
- ~~Repli « premier nom disponible » de `GetPrintingLinksHandler` inatteignable (le nom anglais est obligatoire).~~ — fait au plan 7.
- ~~Doublure en mémoire `saveManual` : ne force pas l'origine `manual` comme la version DBAL.~~ — fait au plan 7.
- ~~`schema_filter` masque tout préfixe `pricing_` : lister les 5 tables.~~ — fait au plan 7.
- Tests manquants : dédoublonnage et identifiants malformés dans les contrats, ~~mise en file réelle du rafraîchissement admin~~ (fait : `AdminPricingControllerTest`), clé de requête de la valeur sous `PROGRESS_KEY`, mouvement réduit et graduations du graphique. (~~identifiants en casse mixte pour `GetLatestPrices`, valeur par défaut de 90 jours épinglée~~ — fait au plan 7.)
- ~~`RefreshPricesCommandTest` passe par `RedispatchMessageHandler`, déprécié en Symfony 8.2.~~ — fait au plan 7.
- ~~`BinderPage.test` attend 50 ms faute de signe visible du chargement des cotes.~~ — fait au plan 7
- ~~Interface : une erreur de l'historique s'affiche comme « pas encore de cote » (zoom) ou est ignorée (tableau de bord) ; la souris qui quitte le graphique remet la position clavier au début.~~ — fait au plan 7
- ~~`setId[]=x` renvoie 400 au lieu de 404.~~ — fait au plan 7.

## Processus
- (pour mémoire, rien à coder) TDD : l'étape « test qui échoue » manque pour le test de la commande console (tâche 5), pour les tests de contrat Doctrine et fonctionnels de la tâche 7, et pour les tests ajoutés afin de tuer des mutants. Le code correspondant avait des tests unitaires vus en échec.
- ~~Deptrac ne sait pas analyser `YuGiOhRules.php` (syntaxe `new X()->`) : fichier non vérifié, limitation antérieure.~~ — fait au plan 7 (`(new X())->` dans `YuGiOhRules.php` et `MagicRules.php`, qui sont maintenant analysés)
