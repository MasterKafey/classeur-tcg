# Plan 1 — Socle et comptes : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Monorepo opérationnel (Docker, qualité, CI) et contexte Identité complet — inscription par e-mail, confirmation, connexion, mot de passe oublié, profil, export, suppression, administration des comptes — avec les écrans React correspondants.

**Architecture:** API Symfony hexagonale découpée par contexte borné (`src/<Contexte>/{Domain,Application,Infrastructure,Presentation}`), couches vérifiées par Deptrac ; SPA React + TypeScript qui consomme l'API sur la même origine, avec types générés depuis l'OpenAPI de l'API.

**Tech Stack:** PHP ≥ 8.4, dernière version stable de Symfony, FrankenPHP (modèle `dunglas/symfony-docker`), PostgreSQL 17, Doctrine ORM (mapping XML), Messenger, Mailer, RateLimiter, NelmioApiDocBundle ; PHPUnit, PHPStan (max), PHP-CS-Fixer, Deptrac, Infection ; React, TypeScript, Vite, React Router, TanStack Query, react-i18next, openapi-typescript, Vitest, Testing Library, Playwright ; GitHub Actions.

**Spec:** `docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md`

## Feuille de route (un plan par étape, chacun livre un logiciel qui marche)

1. **Socle et comptes** — ce plan.
2. **Catalogue Yu-Gi-Oh** — jeux, extensions, cartes, versions, raretés ; ports `CatalogSource` / `GameRules` ; adaptateur YGOPRODeck ; synchronisation Messenger (liste des extensions toujours, contenu seulement si suivie ou activée) ; images ; suivi d'extensions ; écran de choix.
3. **Collection** — possessions (version + langue), mouvements, annulation, saisie rapide (grammaire par jeu), classeur, zoom, recherche, tableau de bord.
4. **Cotes** — adaptateur Cardmarket, correspondances (exacte / heuristique / manuelle), Scheduler quotidien, valeur et historique, lien « Ventes eBay ».
5. **Magic** — adaptateur Scryfall, règles et finitions, correspondance exacte, grammaire de saisie Magic. *(fait : plan 6)*
6. **Administration, corrections, reprise, production** — propositions de correction, écrans admin catalogue/cotes, commande de reprise de l'ancienne base, images Docker de production, README final et démo synthétique.

## Global Constraints

- Identifiants de code en anglais ; un glossaire `docs/glossaire.md` relie chaque terme français du document de conception à son nom dans le code (Utilisateur → `User`, Extension → `Set`, Version → `Printing`, Possession → `Holding`, Mouvement → `Movement`, Cote → `Price`, Jeton → `VerificationToken`).
- `Domain` ne dépend que de PHP et de `src/Shared/Domain` : aucun `use Symfony\…`, `Doctrine\…`, aucun attribut de framework. Vérifié par Deptrac en CI.
- Un contexte n'accède à un autre que par sa couche `Application` (requêtes) ou ses événements d'intégration.
- Mapping Doctrine en XML dans `src/<Contexte>/Infrastructure/Persistence/Doctrine/mapping/`.
- Identifiants UUID v7 générés dans le domaine ; horloge injectée (`Psr\Clock\ClockInterface` interdit dans le domaine → port `Shared\Domain\Clock`).
- TDD : chaque comportement commence par un test qui échoue ; un commit « test » puis un commit « feat » quand c'est lisible.
- Aucun appel réseau vers une source externe dans les tests.
- Aucun secret, e-mail personnel, image de carte ou donnée de la collection de l'auteur dans le dépôt (dépôt destiné à être public). Pas de `git push` sans demande explicite de l'auteur.
- Textes de l'interface en français via clés de traduction (`web/src/i18n/fr.json`) ; e-mails en français.
- Ports locaux (libres sur le poste de l'auteur, l'ancien site occupe 5442 et 8765) : HTTP `8090`, HTTPS `8453`, Vite `5173`, Mailpit (interface) `8035`, PostgreSQL `127.0.0.1:5452`. Tous surchargeables par variables d'environnement.
- Messages de commit terminés par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Décisions de ce plan (valeurs fixées)

- Erreurs API au format `application/problem+json` : `{type, title, status, code, violations?: [{field, code}]}` ; `code` est une chaîne stable traduite par l'interface.
- Protection CSRF : cookie de session `SameSite=Lax` **et** toute requête `/api` non-GET/HEAD/OPTIONS sans `Content-Type: application/json` est rejetée en 415 (`code: "json_required"`). Une ADR le documente.
- Sessions Symfony stockées dans PostgreSQL (`PdoSessionHandler`), cookie `classeur_session`, durée 30 jours.
- Changement de mot de passe → les autres sessions tombent : l'utilisateur de sécurité implémente `EquatableInterface` en comparant id, hash du mot de passe et statut ; la session courante est reconnectée avec `Security::login()`.
- Jetons : 32 octets aléatoires encodés base64url (43 caractères), seul le SHA-256 hex est stocké ; confirmation valable 48 h, réinitialisation 1 h ; usage unique.
- Mot de passe : 10 à 4096 caractères. Nom affiché : 2 à 40 caractères après trim. E-mail : trim + minuscules, `FILTER_VALIDATE_EMAIL`, ≤ 180 caractères. Langues de cartes : `fr`, `en`, `de`, `it`, `es`, `pt` (défaut `fr`).
- Anti-énumération : inscription avec un e-mail existant → même réponse 202, e-mail « vous avez déjà un compte » ; demande de réinitialisation ou renvoi de confirmation pour un e-mail inconnu → 202, rien n'est envoyé.
- Limites : connexion 5 tentatives / 15 min (par e-mail + IP, `login_throttling`) ; inscription 5 / heure / IP ; réinitialisation et renvoi de confirmation 3 / heure / e-mail et 10 / heure / IP. Dépassement → 429 `code: "too_many_requests"`.
- Une réinitialisation de mot de passe réussie confirme aussi un compte en attente (elle prouve la possession de l'e-mail) et supprime les autres jetons de réinitialisation.
- Connexion : compte en attente → 403 `email_not_confirmed` ; bloqué → 403 `account_blocked` ; mauvais identifiants → 401 `invalid_credentials`.
- Règle d'administration : il doit toujours rester au moins un administrateur actif ; un administrateur ne peut pas se bloquer lui-même.
- Premier administrateur : commande `app:user:grant-admin <email>` (pas de « premier compte admin » automatique en ligne).
- Liens des e-mails : `${APP_WEB_URL}/confirmer-email?token=…` et `${APP_WEB_URL}/reinitialiser-mot-de-passe?token=…`.

## Review Focus

- E-mail saisi avec majuscules ou espaces (`  Jean@Exemple.FR `) → c'est le même compte à l'inscription, à la connexion et à la réinitialisation. → test dans Task 5 (`Email`) et Task 8 (connexion).
- Lien de confirmation ou de réinitialisation cliqué deux fois, ou après expiration → `invalid_token`, aucun changement. → tests Task 6 et Task 9.
- Mot de passe changé sur un appareil → les autres sessions sont déconnectées, la session courante reste ouverte. → test fonctionnel Task 10.
- Le dernier administrateur tente de retirer son rôle ou de supprimer son compte → refus `last_admin`. → tests Task 5 et Task 10.
- Deux inscriptions simultanées avec le même e-mail → une seule ligne, la seconde traitée comme « déjà inscrit », jamais d'erreur 500. → test d'intégration Task 7.

---

### Task 1: Monorepo et environnement Docker

**Files:**
- Create: `.gitignore`, `README.md` (squelette : pitch, démarrage, liens docs), `compose.yaml`, `compose.override.yaml`, `.env.example`, `Makefile`
- Create: `api/` à partir du modèle `dunglas/symfony-docker` (Dockerfile FrankenPHP, Caddyfile, `api/` = projet Symfony « skeleton »)
- Create: `api/src/Shared/Presentation/Http/HealthController.php`
- Test: `api/tests/Functional/HealthTest.php`
- Create: `docs/glossaire.md`, `docs/adr/0001-architecture-hexagonale.md`

**Interfaces:**
- Produces: `docker compose up --wait` démarre `php` (FrankenPHP), `database` (postgres:17-alpine), `mailer` (axllent/mailpit) ; `make test`, `make qa`, `make sh` ; `GET /api/health` → `200 {"status":"ok"}`.

- [ ] **Step 1:** `git init` dans le dossier `classeur/` (à côté de l'ancien `site/`), branche `main`. `.gitignore` couvre `api/var/`, `api/vendor/`, `web/node_modules/`, `web/dist/`, `.env.local`, `**/storage/`, `*.jpg`, `*.png` hors `docs/`.
- [ ] **Step 2:** Récupérer le modèle symfony-docker dans `api/`, créer le projet Symfony (`webapp` non, `skeleton` + `orm-pack`, `messenger`, `mailer`, `security`, `rate-limiter`, `uid`, `twig`). Compose : ports de la section Global Constraints, `DATABASE_URL` vers `database`, `MAILER_DSN=smtp://mailer:1025`, Mailpit UI sur `8035`.
- [ ] **Step 3: Write the failing test** `HealthTest::test_health_endpoint_answers_ok` : `GET /api/health` → statut 200, JSON `{"status":"ok"}`.
- [ ] **Step 4:** `make test` → FAIL (route absente).
- [ ] **Step 5:** Implémenter `HealthController` (route `GET /api/health`).
- [ ] **Step 6:** `make test` → PASS ; `curl -k https://localhost:8453/api/health` → `{"status":"ok"}`.
- [ ] **Step 7:** Rédiger `docs/glossaire.md` (table de Global Constraints) et l'ADR 0001 (contextes, couches, règles de dépendance).
- [ ] **Step 8: Commit** `chore: monorepo, environnement Docker et endpoint de santé`

### Task 2: Noyau partagé et outillage qualité du serveur

**Files:**
- Create: `api/src/Shared/Domain/{AggregateRoot.php,DomainEvent.php,Clock.php,Uuid.php,DomainException.php}`
- Create: `api/src/Shared/Application/{CommandBus.php,QueryBus.php,EventPublisher.php}`
- Create: `api/src/Shared/Infrastructure/{SystemClock.php,Messenger/MessengerCommandBus.php,Messenger/MessengerQueryBus.php,Messenger/MessengerEventPublisher.php}`
- Create: `api/tests/Shared/FrozenClock.php`
- Create: `api/phpstan.dist.neon` (niveau max), `api/.php-cs-fixer.dist.php`, `api/deptrac.yaml`, `api/infection.json5`, `api/phpunit.dist.xml` (suites `unit`, `integration`, `functional`)
- Test: `api/tests/Unit/Shared/Domain/AggregateRootTest.php`, `api/tests/Unit/Shared/Domain/UuidTest.php`

**Interfaces:**
- Produces:
  - `abstract class AggregateRoot { protected function record(DomainEvent $e): void; public function pullEvents(): list<DomainEvent> }` (vide la liste)
  - `interface DomainEvent { public function occurredAt(): \DateTimeImmutable; }`
  - `interface Clock { public function now(): \DateTimeImmutable; }` ; `FrozenClock(string $at)` avec `advance(string $modifier)`
  - `abstract class Uuid { final public static function generate(): static; final public static function fromString(string $v): static; public function toString(): string; public function equals(self $o): bool }` (UUID v7 en PHP pur, validation de format → `\InvalidArgumentException`)
  - `CommandBus::dispatch(object $command): mixed`, `QueryBus::ask(object $query): mixed`, `EventPublisher::publish(DomainEvent ...$events): void`
  - Deptrac : couches `Domain`, `Application`, `Infrastructure`, `Presentation`, `Vendor` ; Domain → Domain(Shared) seulement ; Application → Domain ; Infrastructure/Presentation → tout.

- [ ] **Step 1: Write the failing tests**
  - `AggregateRootTest::test_pull_events_returns_recorded_events_once` : deux événements enregistrés → `pullEvents()` les rend dans l'ordre, un second appel rend `[]`.
  - `UuidTest::test_generated_ids_are_version_7_and_sortable` : `generate()` matche `/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/`, deux ids générés à la suite sont croissants en chaîne.
  - `UuidTest::test_from_string_rejects_garbage` : `fromString('nope')` → `InvalidArgumentException`.
- [ ] **Step 2:** `make test` → FAIL.
- [ ] **Step 3:** Implémenter le noyau ; bus Messenger : `command.bus`, `query.bus` (synchrones, `HandleTrait`), `event.bus` (allow_no_handlers).
- [ ] **Step 4:** `make test` → PASS.
- [ ] **Step 5:** Ajouter un test Deptrac négatif : fichier temporaire `src/Identity/Domain/_Violation.php` utilisant `Symfony\Component\HttpFoundation\Request` → `make deptrac` échoue ; supprimer le fichier → réussit. (Vérification manuelle, pas de fichier commité.)
- [ ] **Step 6:** `make qa` (PHPStan max, CS-Fixer en mode dry-run, Deptrac, PHPUnit, Infection sur `src/*/Domain` et `src/*/Application`, `minMsi: 85`, `minCoveredMsi: 90`) → tout vert.
- [ ] **Step 7: Commit** `chore: noyau partagé et outillage qualité`

### Task 3: Application web React

**Files:**
- Create: `web/` (Vite React TS), `web/src/main.tsx`, `web/src/app/router.tsx`, `web/src/app/AppShell.tsx`, `web/src/i18n/{index.ts,fr.json}`, `web/src/api/client.ts`, `web/src/styles/tokens.css`
- Modify: `compose.override.yaml` (service `web` : node 24, `npm run dev -- --host`, port `5173`, proxy `/api` → `https://php`)
- Test: `web/src/app/AppShell.test.tsx`

**Interfaces:**
- Produces:
  - `apiFetch<T>(path: string, init?: { method?: string; body?: unknown }): Promise<T>` — envoie `credentials: 'include'`, `Content-Type: application/json` pour tout corps, lève `ApiError { status: number; code: string; violations: {field: string; code: string}[] }` sur réponse non-2xx (lit le problem+json).
  - `t(key)` via react-i18next, langue `fr`.
  - Variables CSS reprises de l'ancien `site/static/style.css` (couleurs, polices, thème clair/sombre) dans `tokens.css`.

- [ ] **Step 1: Write the failing test** `AppShell.test.tsx` : rendu de la route `/connexion` affiche le titre traduit `t('auth.login.title')` (« Connexion ») ; `apiFetch` sur une réponse 422 problem+json lève `ApiError` avec `code` et `violations`.
- [ ] **Step 2:** `npm test` → FAIL.
- [ ] **Step 3:** Implémenter le shell, le routeur (routes vides pour `/`, `/connexion`, `/inscription`), `apiFetch`, i18n.
- [ ] **Step 4:** `npm test` → PASS ; `npm run lint` et `npx tsc --noEmit` → OK ; `http://localhost:5173/connexion` s'affiche et `http://localhost:5173/api/health` répond via le proxy.
- [ ] **Step 5: Commit** `chore: application web React`

### Task 4: Intégration continue

**Files:**
- Create: `.github/workflows/ci.yml`

**Interfaces:**
- Produces: jobs `api` (PHP 8.4, service postgres:17, `composer install`, PHPStan, CS-Fixer, Deptrac, PHPUnit toutes suites, Infection), `web` (Node 24, `npm ci`, lint, `tsc --noEmit`, Vitest, vérification que `web/src/api/schema.d.ts` est à jour — activée en Task 11), `e2e` (compose, Playwright — activé en Task 11).

- [ ] **Step 1:** Écrire le workflow (déclenché sur push et pull_request).
- [ ] **Step 2:** Vérifier localement avec `act` si disponible, sinon relire : chaque commande du workflow existe dans le `Makefile` ou `package.json` et passe en local.
- [ ] **Step 3: Commit** `ci: tests et analyses serveur et interface`

### Task 5: Domaine Identité

**Files:**
- Create: `api/src/Identity/Domain/{User.php,UserId.php,Email.php,DisplayName.php,HashedPassword.php,PlainPassword.php,Role.php,UserStatus.php,CardLanguage.php,VerificationToken.php,VerificationTokenId.php,TokenPurpose.php,AdminGuard.php}`
- Create: `api/src/Identity/Domain/Event/{UserRegistered.php,EmailConfirmed.php,PasswordChanged.php,UserDeleted.php}`
- Create: `api/src/Identity/Domain/Exception/{InvalidEmail.php,InvalidDisplayName.php,InvalidPassword.php,InvalidCardLanguage.php,InvalidToken.php,UserNotFound.php,EmailAlreadyUsed.php,LastAdmin.php,CannotBlockSelf.php,AccountBlocked.php}`
- Create: `api/src/Identity/Domain/Port/{UserRepository.php,VerificationTokenRepository.php,PasswordHasher.php,TokenGenerator.php,IdentityMailer.php}`
- Test: `api/tests/Unit/Identity/Domain/{EmailTest.php,DisplayNameTest.php,PlainPasswordTest.php,UserTest.php,VerificationTokenTest.php,AdminGuardTest.php}`

**Interfaces:**
- Produces:
  - `Email::fromString(string): Email` (trim + minuscules), `->toString()`, `->equals()`
  - `User::register(UserId, Email, DisplayName, HashedPassword, CardLanguage, \DateTimeImmutable $now): User` (statut `Pending`, rôle `[Role::User]`, enregistre `UserRegistered`)
  - `User` : `confirmEmail(now)`, `changePassword(HashedPassword, now)`, `rename(DisplayName)`, `changeCardLanguage(CardLanguage)`, `grantAdmin()`, `revokeAdmin()`, `block()`, `unblock()`, `recordLogin(now)`, `markDeleted(now)` ; accesseurs `id()`, `email()`, `displayName()`, `passwordHash()`, `roles()`, `status()`, `cardLanguage()`, `isAdmin()`, `isActiveAdmin()`, `createdAt()`, `confirmedAt()`, `lastLoginAt()`
  - `enum Role: string { case User = 'ROLE_USER'; case Admin = 'ROLE_ADMIN'; }`, `enum UserStatus: string { Pending='pending'; Active='active'; Blocked='blocked' }`, `enum CardLanguage: string { fr, en, de, it, es, pt }`, `enum TokenPurpose: string { EmailConfirmation='email_confirmation'; PasswordReset='password_reset' }`
  - `VerificationToken::issue(VerificationTokenId, UserId, TokenPurpose, string $hash, \DateTimeImmutable $now): self` (expiration 48 h ou 1 h selon le but), `isUsableAt(now): bool`, `consume(now): void` (lève `InvalidToken` si inutilisable)
  - `CardLanguage::fromString(string): CardLanguage` lève `InvalidCardLanguage` ; `UserRepository::save` lève `EmailAlreadyUsed` si l'e-mail est déjà pris (violation d'unicité)
  - `AdminGuard::__construct(UserRepository)` ; `assertCanLoseAdmin(User $target): void` et `assertCanBlock(User $actor, User $target): void`
  - Ports : `UserRepository { save(User): void; get(UserId): User; findByEmail(Email): ?User; remove(User): void; countActiveAdmins(): int; search(string $q, int $page, int $perPage): array{items: list<User>, total: int} }` ; `VerificationTokenRepository { save(VerificationToken): void; findByHash(string): ?VerificationToken; removeForUser(UserId, ?TokenPurpose = null): void }` ; `PasswordHasher { hash(PlainPassword): HashedPassword; verify(HashedPassword, string $plain): bool }` ; `TokenGenerator { generate(): string }` ; `IdentityMailer { sendEmailConfirmation(User, string $token): void; sendAlreadyRegistered(User): void; sendPasswordReset(User, string $token): void }`

- [ ] **Step 1: Write the failing tests** (une méthode par règle) :
  - `EmailTest` : `'  Jean@Exemple.FR '` → `'jean@exemple.fr'` ; `'pas-un-mail'`, chaîne de 181 caractères → `InvalidEmail`.
  - `DisplayNameTest` : `' Al '` → `'Al'` ; `'A'` et 41 caractères → `InvalidDisplayName`.
  - `PlainPasswordTest` : 9 caractères → `InvalidPassword` ; 10 → accepté ; 4097 → `InvalidPassword`.
  - `UserTest::test_registered_user_is_pending_with_user_role_and_records_event`
  - `UserTest::test_confirm_email_activates_and_is_idempotent` (deuxième appel : pas de second `EmailConfirmed`)
  - `UserTest::test_blocked_user_cannot_confirm_email` → `AccountBlocked`
  - `UserTest::test_change_password_records_password_changed`
  - `UserTest::test_mark_deleted_records_user_deleted_with_user_id`
  - `VerificationTokenTest` : confirmation expire à `now + 48 hours` ; réinitialisation à `now + 1 hour` ; `consume` deux fois → `InvalidToken` ; `consume` après expiration (`FrozenClock::advance('+49 hours')`) → `InvalidToken`.
  - `AdminGuardTest` : un seul admin actif → `assertCanLoseAdmin` lève `LastAdmin` ; deux admins → OK ; `assertCanBlock($a, $a)` → `CannotBlockSelf` ; bloquer le dernier admin → `LastAdmin`. (Dépôt en mémoire de Task 6 ou double de test local.)
- [ ] **Step 2:** `make test` → FAIL.
- [ ] **Step 3:** Implémenter le domaine.
- [ ] **Step 4:** `make test` → PASS ; `make deptrac` → OK.
- [ ] **Step 5: Commit** `feat(identity): domaine utilisateur, jetons et règle du dernier administrateur`

### Task 6: Cas d'usage Identité (inscription, confirmation, renvoi)

**Files:**
- Create: `api/src/Identity/Application/Command/{RegisterUser.php,RegisterUserHandler.php,ConfirmEmail.php,ConfirmEmailHandler.php,ResendConfirmation.php,ResendConfirmationHandler.php}`
- Create: `api/tests/Identity/InMemory/{InMemoryUserRepository.php,InMemoryVerificationTokenRepository.php,FakePasswordHasher.php,SequentialTokenGenerator.php,SpyIdentityMailer.php}`, `api/tests/Shared/SpyEventPublisher.php`
- Test: `api/tests/Unit/Identity/Application/{RegisterUserHandlerTest.php,ConfirmEmailHandlerTest.php,ResendConfirmationHandlerTest.php}`

**Interfaces:**
- Consumes: Task 5 (domaine, ports), Task 2 (`Clock`, `EventPublisher`).
- Produces:
  - `RegisterUser(string $email, string $displayName, string $password, string $cardLanguage = 'fr')` → handler `void`
  - `ConfirmEmail(string $token)` → `void`, lève `InvalidToken`
  - `ResendConfirmation(string $email)` → `void`, silencieux pour un e-mail inconnu ou déjà confirmé
  - Les jetons sont générés par `TokenGenerator`, stockés hachés (`hash('sha256', $token)`), envoyés en clair par `IdentityMailer`.

- [ ] **Step 1: Write the failing tests**
  - `test_register_creates_pending_user_and_sends_confirmation` : un utilisateur `pending`, un jeton `EmailConfirmation` dont le hash vaut `hash('sha256', <jeton envoyé>)`, `SpyIdentityMailer::$confirmations` contient l'utilisateur.
  - `test_register_with_existing_email_sends_already_registered_and_creates_nothing` (e-mail saisi `' JEAN@exemple.fr'` alors que `jean@exemple.fr` existe).
  - `test_register_rejects_invalid_input` : propage `InvalidEmail` / `InvalidPassword` / `InvalidDisplayName`.
  - `test_confirm_email_activates_user_and_consumes_token` ; `test_confirm_email_twice_fails_with_invalid_token` ; `test_confirm_email_with_expired_token_fails` (horloge +49 h) ; `test_confirm_unknown_token_fails`.
  - `test_resend_confirmation_replaces_previous_tokens` (ancien jeton inutilisable) ; `test_resend_for_unknown_or_active_email_sends_nothing`.
  - Les événements enregistrés sont publiés (`SpyEventPublisher`).
- [ ] **Step 2:** `make test` → FAIL.
- [ ] **Step 3:** Implémenter handlers et doubles en mémoire.
- [ ] **Step 4:** `make test` → PASS.
- [ ] **Step 5: Commit** `feat(identity): inscription et confirmation d'e-mail`

### Task 7: Persistance et adaptateurs Identité

**Files:**
- Create: `api/src/Identity/Infrastructure/Persistence/Doctrine/{DoctrineUserRepository.php,DoctrineVerificationTokenRepository.php}`, `.../mapping/{User.orm.xml,VerificationToken.orm.xml}`, types Doctrine pour `UserId`, `Email`, etc. dans `.../Type/`
- Create: `api/migrations/Version<horodatage>_identity.php` (tables `identity_user` avec index unique sur `email`, `identity_verification_token` avec index unique sur `hash`, table des sessions de `PdoSessionHandler`)
- Create: `api/src/Identity/Infrastructure/Security/{SymfonyPasswordHasher.php,RandomTokenGenerator.php}`, `api/src/Identity/Infrastructure/Mailer/{SymfonyIdentityMailer.php}`, `api/templates/identity/email/{confirmation,already_registered,password_reset}.html.twig`
- Test: `api/tests/Contract/Identity/UserRepositoryContract.php` (trait), `api/tests/Unit/Identity/InMemoryUserRepositoryTest.php`, `api/tests/Integration/Identity/{DoctrineUserRepositoryTest.php,DoctrineVerificationTokenRepositoryTest.php,SymfonyIdentityMailerTest.php,ConcurrentRegistrationTest.php}`

**Interfaces:**
- Consumes: ports de Task 5.
- Produces: services câblés dans le conteneur (alias port → adaptateur) ; `APP_WEB_URL` (défaut `https://localhost:5173`), `MAILER_FROM` (défaut `Classeur <no-reply@classeur.local>`).

- [ ] **Step 1: Write the failing tests**
  - Contrat `UserRepositoryContract` exécuté contre l'implémentation en mémoire et Doctrine : save/get aller-retour (tous les champs), `get` inconnu → `UserNotFound`, `findByEmail` insensible à la casse via `Email`, `countActiveAdmins` ignore les admins bloqués, `search('jea', 1, 20)` filtre sur e-mail et nom.
  - Même principe pour les jetons (`findByHash`, `removeForUser` avec et sans but).
  - `SymfonyIdentityMailerTest` : l'e-mail de confirmation part vers l'adresse de l'utilisateur, sujet « Confirme ton adresse e-mail », contient `https://localhost:5173/confirmer-email?token=<jeton>` (assertions `MailerAssertionsTrait`).
  - `ConcurrentRegistrationTest::test_unique_violation_is_treated_as_already_registered` : deux `RegisterUser` avec le même e-mail dont le second voit `findByEmail` vide (insertion directe en base entre les deux) → une seule ligne en base, pas d'exception, e-mail « déjà inscrit ».
- [ ] **Step 2:** `make test` → FAIL.
- [ ] **Step 3:** Implémenter mappings, migration, adaptateurs ; dans `RegisterUserHandler`, attraper l'exception de port `EmailAlreadyUsed` (levée par le dépôt Doctrine sur violation d'unicité) et basculer vers `sendAlreadyRegistered`.
- [ ] **Step 4:** `make test` → PASS ; `bin/console doctrine:schema:validate` → OK.
- [ ] **Step 5: Commit** `feat(identity): persistance Doctrine, hachage et e-mails`

### Task 8: API d'authentification et sécurité HTTP

**Files:**
- Create: `api/src/Identity/Application/Command/{RecordLogin.php,RecordLoginHandler.php}` (`RecordLogin(string $userId)`)
- Create: `api/src/Identity/Presentation/Http/{RegisterController.php,ConfirmEmailController.php,ResendConfirmationController.php,MeController.php}`, `api/src/Identity/Infrastructure/Security/{SecurityUser.php,SecurityUserProvider.php,UserChecker.php,LoginSuccessHandler.php,LoginFailureHandler.php}`
- Create: `api/src/Shared/Presentation/Http/{JsonRequestListener.php,ProblemJsonExceptionListener.php,RequestBody.php}`
- Modify: `api/config/packages/{security.yaml,framework.yaml,rate_limiter.yaml,nelmio_api_doc.yaml}`
- Create: `docs/adr/0002-session-cookie-et-csrf.md`
- Test: `api/tests/Functional/Identity/{RegistrationTest.php,LoginTest.php,CsrfAndErrorsTest.php,RateLimitTest.php}`

**Interfaces:**
- Consumes: Tasks 6–7.
- Produces (routes) :
  - `POST /api/auth/register {email, displayName, password, cardLanguage?}` → 202 (toujours, sauf 422 validation)
  - `POST /api/auth/confirm-email {token}` → 204 / 400 `invalid_token`
  - `POST /api/auth/resend-confirmation {email}` → 202
  - `POST /api/auth/login {email, password}` → 200 `MeResponse` / 401 `invalid_credentials` / 403 `email_not_confirmed` | `account_blocked` / 429
  - `POST /api/auth/logout` → 204
  - `GET /api/me` → 200 `MeResponse {id, email, displayName, cardLanguage, roles: string[], createdAt}` / 401 `unauthenticated`
  - `GET /api/doc.json` → OpenAPI
  - Mapping exceptions → problem+json : `Invalid*` → 422 avec `violations[{field, code}]` (codes `invalid_email`, `invalid_display_name`, `invalid_password`, `invalid_card_language`), `InvalidToken` → 400, `InvalidCredentials` → 401 `invalid_credentials`, `UserNotFound` → 404, `LastAdmin`/`CannotBlockSelf` → 409, `AccessDenied` → 403 `forbidden`.

- [ ] **Step 1: Write the failing tests**
  - `RegistrationTest` : inscription valide → 202 et un e-mail en file (`assertEmailCount(1)`) ; e-mail existant → 202, e-mail « déjà inscrit » ; mot de passe de 9 caractères → 422 `violations[0] == {field: 'password', code: 'invalid_password'}` ; parcours inscription → lien → `confirm-email` → 204 → `login` → 200.
  - `LoginTest` : avant confirmation → 403 `email_not_confirmed` ; mauvais mot de passe → 401 `invalid_credentials` ; e-mail saisi `' JEAN@Exemple.fr '` → 200 ; `GET /api/me` sans session → 401 ; après `logout` → 401 ; cookie `classeur_session` `HttpOnly` et `SameSite=lax`.
  - `CsrfAndErrorsTest` : `POST /api/auth/register` en `application/x-www-form-urlencoded` → 415 `json_required` ; JSON invalide → 400 `invalid_json` ; toute erreur a `Content-Type: application/problem+json`.
  - `RateLimitTest` : 6ᵉ tentative de connexion ratée en 15 min → 429 `too_many_requests` ; 6ᵉ inscription depuis la même IP en une heure → 429.
- [ ] **Step 2:** `make test` → FAIL.
- [ ] **Step 3:** Implémenter : `json_login` (`check_path: /api/auth/login`, `username_path: email`), handlers succès/échec JSON (le succès dispatche `RecordLogin` → `User::recordLogin`), `UserChecker`, `login_throttling` (`max_attempts: 5`, `interval: '15 minutes'`), limiteurs nommés `registration`, `password_reset_email`, `password_reset_ip`, sessions PostgreSQL.
- [ ] **Step 4:** `make test` → PASS ; `make qa` → vert.
- [ ] **Step 5:** ADR 0002 (cookie de session vs JWT, règle JSON obligatoire contre le CSRF).
- [ ] **Step 6: Commit** `feat(identity): API d'inscription, de connexion et protections HTTP`

### Task 9: Mot de passe oublié

**Files:**
- Create: `api/src/Identity/Application/Command/{RequestPasswordReset.php,RequestPasswordResetHandler.php,ResetPassword.php,ResetPasswordHandler.php}`
- Create: `api/src/Identity/Presentation/Http/PasswordResetController.php`
- Test: `api/tests/Unit/Identity/Application/{RequestPasswordResetHandlerTest.php,ResetPasswordHandlerTest.php}`, `api/tests/Functional/Identity/PasswordResetTest.php`

**Interfaces:**
- Produces: `RequestPasswordReset(string $email)` ; `ResetPassword(string $token, string $newPassword)` ; routes `POST /api/auth/password-reset/request {email}` → 202 et `POST /api/auth/password-reset/confirm {token, password}` → 204 / 400 `invalid_token` / 422.

- [ ] **Step 1: Write the failing tests**
  - E-mail inconnu → aucun e-mail, aucune erreur ; compte bloqué → aucun e-mail.
  - Réinitialisation réussie : nouveau mot de passe vérifiable, `PasswordChanged` publié, autres jetons de réinitialisation supprimés, compte `pending` devenu `active`.
  - Même jeton réutilisé → `InvalidToken` ; jeton de 61 minutes → `InvalidToken` ; jeton de confirmation utilisé comme jeton de réinitialisation → `InvalidToken`.
  - Fonctionnel : 4ᵉ demande pour le même e-mail en une heure → 429 ; après réinitialisation, connexion avec l'ancien mot de passe → 401, avec le nouveau → 200.
- [ ] **Step 2:** `make test` → FAIL.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** `make test` → PASS.
- [ ] **Step 5: Commit** `feat(identity): réinitialisation du mot de passe`

### Task 10: Mon compte, export, suppression, administration

**Files:**
- Create: `api/src/Identity/Application/Command/{UpdateProfile,ChangePassword,DeleteAccount,SetAdminRole,SetBlocked}{.php,Handler.php}`, `api/src/Identity/Application/Exception/InvalidCredentials.php`
- Create: `api/src/Identity/Application/Query/{ListUsers.php,ListUsersHandler.php,UserView.php}`
- Create: `api/src/Shared/Application/PersonalData/{PersonalDataContributor.php,ExportPersonalData.php,ExportPersonalDataHandler.php}`, `api/src/Identity/Application/IdentityPersonalData.php`
- Create: `api/src/Identity/Presentation/Http/{AccountController.php,AdminUsersController.php}`, `api/src/Identity/Presentation/Console/GrantAdminCommand.php`
- Test: `api/tests/Unit/Identity/Application/*HandlerTest.php` (un par commande), `api/tests/Functional/Identity/{AccountTest.php,AdminUsersTest.php,OtherSessionsLoggedOutTest.php}`, `api/tests/Integration/Identity/GrantAdminCommandTest.php`

**Interfaces:**
- Produces:
  - `interface PersonalDataContributor { public function key(): string; public function export(string $userId): array; }` (services tagués `app.personal_data`) ; `ExportPersonalData(string $userId)` → `array<string, array>` indexé par `key()` — les plans suivants ajoutent `collection`, etc.
  - `UserDeleted` est publié sur `event.bus` : les contextes futurs s'y abonnent pour effacer leurs données.
  - Routes : `PATCH /api/me {displayName?, cardLanguage?}` → 200 `MeResponse` ; `POST /api/me/password {currentPassword, newPassword}` → 204 / 401 `invalid_credentials` ; `GET /api/me/export` → 200, `Content-Disposition: attachment; filename="classeur-export.json"` ; `POST /api/me/delete {currentPassword}` → 204 (session détruite) / 409 `last_admin` ; `GET /api/admin/users?q=&page=` → 200 `{items: UserView[], total, page, perPage: 20}` ; `POST /api/admin/users/{id}/admin {admin: bool}` → 204 ; `POST /api/admin/users/{id}/blocked {blocked: bool}` → 204 ; routes admin → 403 `forbidden` pour un non-admin.
  - `bin/console app:user:grant-admin <email>` : promeut un compte actif, échoue proprement si inconnu ou non confirmé.

- [ ] **Step 1: Write the failing tests**
  - `ChangePassword` avec mauvais mot de passe actuel → `InvalidCredentials` (exception d'application) ; succès → `PasswordChanged`.
  - `OtherSessionsLoggedOutTest` : deux clients connectés au même compte ; le client A change le mot de passe → `GET /api/me` pour A → 200, pour B → 401.
  - `DeleteAccount` : supprime l'utilisateur et ses jetons, publie `UserDeleted` ; dernier admin → `LastAdmin` (409) ; mauvais mot de passe → 401.
  - `SetAdminRole` : retirer son propre rôle quand on est le dernier admin → 409 `last_admin` ; `SetBlocked` sur soi → 409 `cannot_block_self` ; un compte bloqué voit ses sessions tomber (`GET /api/me` → 401) et ne peut plus se connecter (403 `account_blocked`).
  - Export : contient `identity: {email, displayName, cardLanguage, createdAt, confirmedAt, lastLoginAt}` et jamais le hash du mot de passe.
  - `ListUsers` : recherche par fragment d'e-mail, pagination 20.
  - `GrantAdminCommandTest` : promeut, code retour 0 ; e-mail inconnu → code 1 et message.
- [ ] **Step 2:** `make test` → FAIL.
- [ ] **Step 3:** Implémenter.
- [ ] **Step 4:** `make test` → PASS ; `make qa` → vert.
- [ ] **Step 5: Commit** `feat(identity): compte, export RGPD, suppression et administration`

### Task 11: Écrans React des comptes et parcours de bout en bout

**Files:**
- Create: `web/src/api/schema.d.ts` (généré), script `npm run api:types` (openapi-typescript sur `https://localhost:8453/api/doc.json` ou fichier exporté par `bin/console nelmio:apidoc:dump`), `make openapi`
- Create: `web/src/features/auth/{RegisterPage,LoginPage,ConfirmEmailPage,ForgotPasswordPage,ResetPasswordPage}.tsx`, `web/src/features/auth/useSession.ts`, `web/src/features/account/AccountPage.tsx`, `web/src/features/admin/AdminUsersPage.tsx`, `web/src/app/RequireAuth.tsx`, `web/src/app/RequireAdmin.tsx`
- Modify: `web/src/i18n/fr.json` (tous les textes et un libellé par `code` d'erreur API)
- Test: `web/src/features/**/*.test.tsx`, `web/e2e/{auth.spec.ts,mailpit.ts}`, `web/playwright.config.ts`
- Modify: `.github/workflows/ci.yml` (activer la vérification de `schema.d.ts` et le job `e2e`)

**Interfaces:**
- Consumes: routes des Tasks 8–10, `apiFetch` (Task 3).
- Produces: routes web `/inscription`, `/connexion`, `/confirmer-email`, `/mot-de-passe-oublie`, `/reinitialiser-mot-de-passe`, `/compte`, `/admin/comptes`, `/` (accueil protégé, placeholder « Ton classeur arrive bientôt » remplacé au plan 3) ; `useSession(): { me: Me | null; isLoading: boolean; login(email, password): Promise<void>; logout(): Promise<void> }` (TanStack Query, clé `['me']`) ; `RequireAuth` redirige vers `/connexion?retour=<chemin>`.

- [ ] **Step 1: Write the failing tests** (Vitest + Testing Library, `fetch` simulé) :
  - Inscription : après envoi, message « Vérifie ta boîte mail » quel que soit le compte (pas d'indice d'existence) ; violation `invalid_password` affichée sous le champ mot de passe.
  - Connexion : `email_not_confirmed` affiche un bouton « Renvoyer l'e-mail » qui appelle `resend-confirmation` ; succès redirige vers `retour`.
  - Confirmation : jeton lu dans l'URL, succès → lien vers la connexion ; `invalid_token` → message et lien de renvoi.
  - Compte : suppression demande le mot de passe et un deuxième clic de confirmation (pas de `window.confirm`).
  - Admin : page inaccessible (redirection) pour un non-admin ; `last_admin` affiché en clair.
- [ ] **Step 2:** `npm test` → FAIL.
- [ ] **Step 3:** Implémenter les écrans (style repris de l'ancienne page de connexion : `site/static/connexion.html` et le bloc « page de connexion » de `site/static/style.css`), en utilisant les types de `schema.d.ts`.
- [ ] **Step 4:** `npm test`, lint, `tsc --noEmit` → OK.
- [ ] **Step 5: Write the e2e test** `auth.spec.ts` : inscription → lecture du lien dans Mailpit (`GET http://localhost:8035/api/v1/messages`, puis le message) → confirmation → connexion → `/compte` affiche le nom → mot de passe oublié → lien Mailpit → nouveau mot de passe → connexion → suppression du compte → connexion refusée.
- [ ] **Step 6:** `npx playwright test` → PASS.
- [ ] **Step 7:** `make openapi` puis `git diff --exit-code web/src/api/schema.d.ts` → aucune différence ; activer ces vérifications en CI.
- [ ] **Step 8:** README : démarrage (`cp .env.example .env && docker compose up --wait`, URLs, Mailpit, créer un admin), commandes `make`, lien vers la conception et les ADR.
- [ ] **Step 9: Commit** `feat(web): écrans des comptes et parcours de bout en bout`
