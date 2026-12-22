# sync's tasks. They need only Docker.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
TEST := docker compose -f compose.test.yaml

.PHONY: test lint check

test: ## Behat and PHPUnit, with a PostgreSQL of their own
	$(TEST) build -q sync-test
	$(TEST) run --rm --no-TTY sync-test sh -c 'composer install -q --no-progress && vendor/bin/behat --strict --no-interaction && vendor/bin/phpunit'; \
	status=$$?; $(TEST) down -v >/dev/null 2>&1; exit $$status

lint: ## PHPStan and PHPCS
	$(TEST) build -q sync-test
	$(TEST) run --rm --no-TTY sync-lint sh -c 'composer install -q --no-progress && vendor/bin/phpstan analyse --no-progress --memory-limit=1G && vendor/bin/phpcs'

check: test lint
