# Docker shortcuts for local development. Run "make" to list them.
COMPOSE = docker compose
RUN = $(COMPOSE) exec app

.DEFAULT_GOAL := help
.PHONY: help up down restart build logs ps shell db artisan migrate fresh test pint stan assets destroy

help: ## List the commands
	@grep -hE '^[a-z]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "} {printf "  make %-10s %s\n", $$1, $$2}'

up: ## Build and start the shop (http://localhost:8000)
	$(COMPOSE) up -d --build

down: ## Stop (data is kept)
	$(COMPOSE) down

restart: ## Restart, e.g. after editing .env
	$(COMPOSE) down
	$(COMPOSE) up -d

build: ## Rebuild the PHP image from scratch
	$(COMPOSE) build --no-cache --pull

logs: ## Follow the logs
	$(COMPOSE) logs -f

ps: ## Show running services
	$(COMPOSE) ps -a

shell: ## Open a shell in the app container
	$(RUN) bash

db: ## Open the database console
	$(COMPOSE) exec db mariadb -uhellosquare -psecret hellosquare

artisan: ## Run artisan, e.g. make artisan c="route:list"
	$(RUN) php artisan $(c)

migrate: ## Run new database migrations
	$(RUN) php artisan migrate

fresh: ## ERASE the database and seed it again
	$(RUN) php artisan migrate:fresh --seed

test: ## Run the tests
	$(RUN) php artisan test

pint: ## Format the code
	$(RUN) vendor/bin/pint

stan: ## Run static analysis
	$(RUN) vendor/bin/phpstan analyse --memory-limit=1G

assets: ## Build production CSS/JS
	$(RUN) npm run build

destroy: ## Remove containers and ERASE the database
	$(COMPOSE) down -v
