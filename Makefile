# Convenience shortcuts only: every target is a plain `docker compose` / `npm` command,
# and the README never depends on make (it is not installed on Windows by default).
# Run `make help` for the list.

COMPOSE ?= docker compose

.DEFAULT_GOAL := help
.PHONY: help up down reset logs ps test lint seed shell

help: ## List the targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  make %-8s %s\n", $$1, $$2}'

up: ## Build and start the stack (db, api, web, phpMyAdmin, Mailpit) and wait until healthy
	$(COMPOSE) up --build --detach --wait
	@echo "App http://localhost:8080  phpMyAdmin http://localhost:8081  Mailpit http://localhost:8025"

down: ## Stop the stack, keep the database
	$(COMPOSE) down

reset: ## Stop the stack and DELETE the database volume (re-seeds on the next up)
	$(COMPOSE) down --volumes

logs: ## Follow the logs of every service
	$(COMPOSE) logs --follow --tail=100

ps: ## Show service status and health
	$(COMPOSE) ps

test: ## Backend suite (dev container, test database) then the frontend suite on the host
	$(COMPOSE) run --rm api-dev sh -c "composer install --quiet && composer test"
	cd frontend && npm test

lint: ## Backend (phpcs + phpstan) and frontend (eslint + tsc) static checks
	$(COMPOSE) run --rm api-dev sh -c "composer install --quiet && composer lint && composer analyse"
	cd frontend && npm run lint && npm run typecheck

seed: ## Re-run the idempotent demo seed (add --fresh by hand to rebuild the demo data)
	$(COMPOSE) exec api php bin/console seed

shell: ## Open a shell in the api container
	$(COMPOSE) exec api sh

