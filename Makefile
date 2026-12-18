# The service's tasks. Needs personal-hub running beside it (../personal-hub, or PLATFORM_DIR).
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
PLATFORM_DIR ?= ../personal-hub
COMPOSE := docker compose --env-file .env.docker
RUN := $(COMPOSE) run --rm --no-TTY

.PHONY: setup up down logs test lint check deploy

setup: ## Create .env.docker with the service's database and broker user (in the running platform)
	PLATFORM_DIR=$(PLATFORM_DIR) bin/setup

up: setup ## Build and start the service next to the platform, then compose the gateways' schemas
	$(COMPOSE) up -d --build --wait sync sync-migrate sync-worker sync-discovery sync-tmdb sync-youtube
	$(MAKE) -C $(PLATFORM_DIR) compose-schema

down: ## Stop the service (its data stays in the platform's database)
	$(COMPOSE) down

logs:
	$(COMPOSE) logs -f

test: ## Behat and PHPUnit in a container (the tests that need the database use the service's own)
	$(COMPOSE) build -q sync-dev
	$(RUN) -e TEST_DATABASE_URL='$(shell grep ^DATABASE_URL= .env.docker | cut -d= -f2-)' sync-dev sh -c 'composer install -q --no-progress && vendor/bin/behat --strict && vendor/bin/phpunit'

lint: ## PHPStan and PHPCS
	$(COMPOSE) build -q sync-dev
	$(RUN) sync-dev sh -c 'composer install -q --no-progress && vendor/bin/phpstan analyse --no-progress --memory-limit=512M && vendor/bin/phpcs'

check: test lint

deploy: ## Deploy the latest main commit to the server once its image is on Docker Hub
	PLATFORM_DIR=$(PLATFORM_DIR) bin/deploy
