.DEFAULT_GOAL := help
PHP := docker compose exec php

.PHONY: help up down sh test db-test logs qa phpstan cs cs-fix deptrac infection openapi e2e

help: ## Liste les commandes
	@grep -E '^[a-z-]+:.*##' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "%-8s %s\n", $$1, $$2}'

up: ## Démarre l'environnement
	docker compose up --build --wait

down: ## Arrête l'environnement
	docker compose down

sh: ## Shell dans le conteneur php
	$(PHP) bash

db-test: ## Crée la base de test et applique les migrations (idempotent)
	$(PHP) bin/console doctrine:database:create --if-not-exists --env=test --no-interaction
	$(PHP) bin/console doctrine:migrations:migrate --env=test --no-interaction --allow-no-migration

test: db-test ## Lance PHPUnit (suites unit, integration, functional)
	$(PHP) bin/phpunit

phpstan: ## Analyse statique (niveau max)
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G

cs: ## Vérifie le style (sans modifier)
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix: ## Corrige le style
	$(PHP) vendor/bin/php-cs-fixer fix

deptrac: ## Vérifie les frontières d'architecture
	$(PHP) php -d error_reporting=24575 vendor/bin/deptrac analyse --config-file=deptrac.yaml --no-progress
	$(PHP) php -d error_reporting=24575 vendor/bin/deptrac analyse --config-file=deptrac.contexts.yaml --no-progress

infection: ## Tests de mutation (Domain et Application)
	docker compose exec -e XDEBUG_MODE=coverage php php -d error_reporting=24575 vendor/bin/infection --threads=4 --no-progress

qa: phpstan cs deptrac test infection ## Tout le contrôle qualité

openapi: ## Régénère web/src/api/openapi.json (dump de l'API) puis web/src/api/schema.d.ts
	docker compose exec -T -e APP_ENV=test php bin/console nelmio:apidoc:dump --format=json > web/src/api/openapi.json
	cd web && npm run api:types

e2e: ## Parcours de bout en bout (Playwright, pile docker compose démarrée)
	cd web && npx playwright test

logs: ## Suit les journaux
	docker compose logs -f
