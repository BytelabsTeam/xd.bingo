SHELL := /bin/bash

.PHONY: help setup serve migrate migrate-fresh test frontend-dev frontend-build key-generate cache-clear miniapp-urls webhook schema-dump

help: ## Show available targets
	@grep -E '^[a-zA-Z0-9_.-]+:.*##' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*## "}; {printf "  \033[36m%-22s\033[0m %s\n", $$1, $$2}'

PNPM := npx --yes pnpm@9.15.9

setup: ## First-time local: env, composer, key, migrate, pnpm build
	@test -f .env || cp .env.example .env
	composer install
	php artisan key:generate --force
	mkdir -p storage/app storage/framework/views storage/framework/sessions storage/framework/cache storage/logs bootstrap/cache
	php scripts/ensure-mysql-database.php
	php artisan migrate --force
	$(PNPM) install --frozen-lockfile
	$(PNPM) run build
	@echo "Local Mini App: http://localhost:18764/miniapp/stranger-chat"

serve: ## php artisan serve on 18764
	php artisan serve --host=127.0.0.1 --port=18764

migrate: ## Run database migrations
	php artisan migrate --force

migrate-fresh: ## Drop all tables and re-run migrations
	php artisan migrate:fresh --force

key-generate: ## Generate APP_KEY
	php artisan key:generate --force

test: ## Run PHPUnit
	php artisan optimize:clear
	php artisan test

frontend-dev: ## Vite HMR
	$(PNPM) run dev

frontend-build: ## Production Vite build (bake VITE_* from .env)
	$(PNPM) run build

cache-clear: ## Clear Laravel caches
	php artisan optimize:clear

miniapp-urls: ## Print local Mini App URLs
	@echo "Miniapp:          http://localhost:18764/miniapp/stranger-chat"
	@echo "Dev chat sim:     http://localhost:18764/dev/chat-simulator"
	@echo "Vite HMR:         http://localhost:5173"

webhook: ## Register Bale webhook (run from a machine that can reach tapi.bale.ai)
	php artisan bale:set-webhook

schema-dump: ## Dump SQL for phpMyAdmin import on cPanel
	php artisan schema:dump --database=mysql
