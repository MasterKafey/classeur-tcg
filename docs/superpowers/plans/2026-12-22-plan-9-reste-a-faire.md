# Plan 9 (images par version) : reste à faire

Points mineurs repérés par les revues et laissés de côté.

- `DownloadPrintingImagesHandler` : la branche `null === $englishName` est morte.
- `FakeImageFetcher::fetchAny` : `#[\Override]` manquant.
- Chemin « `storage->exists` » (image déjà stockée, téléchargement ignoré) : non testé.
- Test manquant : `printingsWithoutImage` pour une version déjà essayée (tentative récente / ancienne).
- Docblock d'`ImageKey` : mentionne encore 10 caractères.
- `ThrottledHttpClient` : `@var` placé dans le constructeur.
- `max_redirects` redondant dans la configuration du client HTTP.
- Test de la tuile « par carte » : n'assert pas `data-label`.
- Le saut `storage->exists()` n'améliore jamais un fichier déjà stocké (une meilleure image apparue sur Yugipedia est ignorée).
- `'yugioh'` codé en dur dans le SQL de `DbalPrintingImageRepository`.
- Collision théorique entre clé de carte et clé de version (par exemple `001-EA` : une carte « 001-EA » et la version EA de la carte 001).

## Constats de la vérification sur la pile de dev (MAMO)

- Défaut corrigé pendant cette tâche : Yugipedia refuse `iiurlwidth` hors de ses pages (HTTP 403, `thumbsize-blocked`). La requête `imageinfo` demande désormais l'URL du fichier d'origine (`url`, sur `img.yugipedia.com`) ; gd le réduit à 420 px. Les tests unitaires fixtures ne pouvaient pas le voir : prévoir, un jour, un contrôle de bout en bout contre la vraie source.
- Le worker de dev garde l'ancien code tant qu'il n'est pas redémarré (`docker compose restart worker`) : sans cela, `DownloadPrintingImages` n'était pas mis en file.
- Résultat de la synchronisation forcée de MAMO (versions avec image / total) : EA 20/20, GMR 11/18, SCR 26/26, STR 0/46, UR 118/118.
  - STR : Yugipedia n'a aucun fichier Starlight pour MAMO (vérifié sur « Kuriboh - Multiply ! » : seulement GMR, UR et UR-EA). Les 46 versions retombent sur l'image de la carte.
  - GMR : 7 échecs de téléchargement, dus au plafond de 5 Mo (originaux de 5,6 à 8,5 Mo) : corrigé (plafond de 15 Mo, pré-filtre taille / pixels) ; la raison de l'échec figure maintenant dans le message du journal du worker.
- Les messages `lookup failed` du journal (126) datent de la première passe, avant la correction du 403.
