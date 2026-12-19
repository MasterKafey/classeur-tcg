.DEFAULT_GOAL := help
PHP := docker compose exec php

.PHONY: help up down sh test logs

help: ## Liste les commandes
	@grep -E '^[a-z]+:.*##' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "%-8s %s\n", $$1, $$2}'

up: ## Démarre l'environnement
	docker compose up --build --wait

down: ## Arrête l'environnement
	docker compose down

sh: ## Shell dans le conteneur php
	$(PHP) bash

test: ## Lance PHPUnit
	$(PHP) bin/phpunit

logs: ## Suit les journaux
	docker compose logs -f
