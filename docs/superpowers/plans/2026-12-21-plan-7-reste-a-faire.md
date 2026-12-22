# Plan 7 — points reportés

Relevés pendant les relectures du plan 7 et volontairement reportés. Les lignes propres à la production sont sous « Mise en ligne » : elles alimentent le plan 8.

## Relevé au plan 7

### Événements et comptes
- L'événement `UserDeleted` peut être perdu entre le commit et la mise en file : une panne à cet instant laisse les données des autres contextes. Une outbox est à envisager.
- La purge et la réinitialisation du mot de passe peuvent se croiser : pas de verrou de ligne sur le compte.
- La purge traite tous les comptes d'un coup, sans traitement par lots.
- Un rollback avalé (journalisé) peut laisser la connexion « en transaction ».
- Quand plusieurs gestionnaires d'un événement échouent, un seul est relancé.
- Les caractères invisibles U+2060 et U+180E ne sont pas retirés des noms.
- L'enregistrement lit le contenu d'extension en cache pendant 60 s (une saisie peut s'appuyer sur un contenu un peu ancien).

### Collection et cotes
- Les re-suivis d'une extension ne sont pas plafonnés.
- Le rattrapage de 14 h est sauté si une cote partielle du jour existe déjà.

### Outillage
- `CODES_NOT_IN_OPENAPI` est tenu à la main.
- Les anciens codes de rareté `X-` tronqués ne sont pas migrés.

## Mise en ligne
- Rien de nouveau propre à la production : les points ci-dessus relèvent du code applicatif. Les entrées du plan 8 sont les sections « Mise en ligne » des autres fichiers `*-reste-a-faire.md`.
