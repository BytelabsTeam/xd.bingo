SHELL := /bin/bash

COMPOSE_BASE := docker compose -f docker-compose.yml
COMPOSE_LOCAL := $(COMPOSE_BASE) -f docker-compose.local.yml
COMPOSE_PROD := $(COMPOSE_BASE) -f docker-compose.prod.yml
ENV_FILE := .env.docker
PROD_ENV_FILE := .env
PHP_SERVICE := php
QUEUE_SERVICE := queue
GIT_SHA ?= $(shell git rev-parse --short HEAD 2>/dev/null || echo prod)
COMPOSER_MIRROR ?=
NPM_REGISTRY ?=
RELEASE_TAG ?=
KEEP_IMAGES ?= 3
BUILDER_KEEP_STORAGE ?= 2GB

.PHONY: help up up-build down stop restart build rebuild logs ps \
        shell queue-shell artisan composer npm-install npm-install-clean npm-build npm-dev \
        frontend-setup frontend-dev miniapp-setup miniapp-urls \
        env-sync setup key-generate migrate migrate-fresh seed test \
        cache-clear infra-up infra-down \
        prod-build prod-up prod-up-build prod-down prod-restart prod-logs prod-ps \
        prod-migrate prod-optimize prod-setup prod-prune prod-deploy \
        prod-composer-install prod-npm-install prod-npm-build

ifeq ($(OS),Windows_NT)

define with_env
  powershell -NoProfile -Command "Get-Content '$(ENV_FILE)' | ForEach-Object { if ($$_ -match '^(.*?)=(.*)$$') { Set-Item -Path Env:$$($$matches[1]) -Value $$matches[2] } }; $(1)"
endef

else

define with_env
  set -a && . $(ENV_FILE) && set +a && $(1)
endef

endif

define with_prod_env
	set -a && source $(PROD_ENV_FILE) && set +a && export GIT_SHA=$(GIT_SHA) && $(1)
endef

define prod_build_args
	--build-arg ENVIRONMENT=prod --build-arg GIT_SHA=$(GIT_SHA) \
	--build-arg COMPOSER_MIRROR=$(COMPOSER_MIRROR) --build-arg NPM_REGISTRY=$(NPM_REGISTRY) \
	--build-arg VITE_NAHSENAS_CORE_BASE_URL=$${VITE_NAHSENAS_CORE_BASE_URL} \
	--build-arg VITE_NAHSENAS_REALTIME_HOST=$${VITE_NAHSENAS_REALTIME_HOST} \
	--build-arg VITE_NAHSENAS_REALTIME_PORT=$${VITE_NAHSENAS_REALTIME_PORT} \
	--build-arg VITE_NAHSENAS_REALTIME_SCHEME=$${VITE_NAHSENAS_REALTIME_SCHEME} \
	--build-arg VITE_NAHSENAS_REALTIME_AUTH_ENDPOINT=$${VITE_NAHSENAS_REALTIME_AUTH_ENDPOINT} \
	--build-arg VITE_TELEGRAM_MOCK=$${VITE_TELEGRAM_MOCK} \
	--build-arg VITE_APP_NAME=$${VITE_APP_NAME}
endef

define npm_ensure_deps
if [ ! -x node_modules/.bin/vite ]; then \
	echo Installing frontend dependencies, node_modules missing...; \
	pnpm install --frozen-lockfile; \
fi
endef

help: ## Show available targets
	@echo "Local development:"
	@grep -E '^[a-zA-Z0-9_.-]+:.*##' $(MAKEFILE_LIST) | grep -v '^prod-' | sort | awk 'BEGIN {FS = ":.*## "}; {printf "  \033[36m%-22s\033[0m %s\n", $$1, $$2}'
	@echo ""
	@echo "Production (server / deploy):"
	@grep -E '^prod-[a-zA-Z0-9_.-]+:.*##' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*## "}; {printf "  \033[36m%-22s\033[0m %s\n", $$1, $$2}'

env-sync: ## Copy .env.docker to .env for Laravel on the mounted volume
	cp $(ENV_FILE) .env

infra-up: up ## Alias for up

infra-down: down ## Alias for down

up: ## Start all local services in the background
	@$(call with_env,$(COMPOSE_LOCAL) up -d)

up-build: ## Build images and start all local services
	@$(call with_env,$(COMPOSE_LOCAL) up -d --build)

build: ## Build local Docker images (php-base; code is bind-mounted)
	@$(call with_env,$(COMPOSE_LOCAL) build php)

rebuild: ## Rebuild local images without cache
	@$(call with_env,$(COMPOSE_LOCAL) build --no-cache php)

down: ## Stop and remove local containers
	@$(call with_env,$(COMPOSE_LOCAL) down)

stop: ## Stop local containers without removing them
	@$(call with_env,$(COMPOSE_LOCAL) stop)

restart: ## Restart all local services
	@$(call with_env,$(COMPOSE_LOCAL) restart)

logs: ## Follow logs from all local services
	@$(call with_env,$(COMPOSE_LOCAL) logs -f)

ps: ## List running local services
	@$(call with_env,$(COMPOSE_LOCAL) ps)

shell: ## Open a shell in the PHP container
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) sh)

queue-shell: ## Open a shell in the queue worker container
	@$(call with_env,$(COMPOSE_LOCAL) exec $(QUEUE_SERVICE) sh)

artisan: ## Run an artisan command (usage: make artisan cmd="migrate")
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) php artisan $(cmd))

composer: ## Run a composer command (usage: make composer cmd="install")
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) composer $(cmd))

npm-install: ## Install frontend dependencies inside PHP container (pnpm)
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) pnpm install --frozen-lockfile)

npm-install-clean: ## Reinstall frontend deps from scratch (pnpm)
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) sh -c 'rm -rf node_modules && pnpm install --frozen-lockfile')

npm-build: ## Build frontend assets inside PHP container
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) sh -c '$(npm_ensure_deps) && pnpm run build && rm -f public/hot')

npm-dev: ## Run Vite dev server in PHP container (foreground; Ctrl+C to stop)
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) sh -c '$(npm_ensure_deps) && pnpm run dev -- --host 0.0.0.0')

frontend-setup: npm-install npm-build ## Install deps and build frontend assets

frontend-dev: up ## Start stack and Vite dev (detached in container)
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) sh -c '$(npm_ensure_deps)')
	@$(call with_env,$(COMPOSE_LOCAL) exec -d $(PHP_SERVICE) pnpm run dev -- --host 0.0.0.0)
	@echo "Vite dev server started in background (container: $(PHP_SERVICE))."
	@echo "HMR: http://localhost:5173"

miniapp-setup: env-sync up-build frontend-setup ## First-time miniapp dev setup

miniapp-urls: ## Print miniapp and dev chat simulator URLs
	@echo "Miniapp:          http://localhost:18762/miniapp/stranger-chat"
	@echo "Dev chat sim:     http://localhost:18762/dev/chat-simulator"
	@echo "Vite HMR:         http://localhost:5173"

key-generate: env-sync ## Generate APP_KEY and write it to .env
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) php artisan key:generate --force)

migrate: ## Run database migrations
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) php artisan migrate --force)

migrate-fresh: ## Drop all tables and re-run migrations
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) php artisan migrate:fresh --force)

seed: ## Seed the database
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) php artisan db:seed --force)

setup: ## First-time local setup: storage dirs, migrate, optimize
	@$(call with_env,$(COMPOSE_LOCAL) exec -T $(PHP_SERVICE) mkdir -p storage/app storage/framework/views storage/framework/sessions storage/framework/cache storage/logs bootstrap/cache)
	@$(call with_env,$(COMPOSE_LOCAL) exec -T $(PHP_SERVICE) chmod -R 777 storage bootstrap/cache)
	@$(call with_env,$(COMPOSE_LOCAL) exec -T $(PHP_SERVICE) php artisan migrate --force)
	@$(call with_env,$(COMPOSE_LOCAL) exec -T $(PHP_SERVICE) php artisan optimize)

test: ## Run PHPUnit inside the PHP container (clears config cache first)
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) sh -c 'mkdir -p storage/framework/views storage/logs && php artisan optimize:clear && php artisan test')

cache-clear: ## Clear Laravel caches
	@$(call with_env,$(COMPOSE_LOCAL) exec $(PHP_SERVICE) php artisan optimize:clear)

prod-build: ## Build immutable production images tagged with GIT_SHA
	@$(call with_prod_env,$(COMPOSE_PROD) build $(call prod_build_args) $(PHP_SERVICE))
	@$(call with_prod_env,$(COMPOSE_PROD) build $(call prod_build_args) nginx)

prod-up: ## Start production stack
	@$(call with_prod_env,$(COMPOSE_PROD) up -d)

prod-up-build: prod-build prod-up prod-prune ## Build, start, then safe disk prune

prod-down: ## Stop and remove production containers (volumes preserved)
	@$(call with_prod_env,$(COMPOSE_PROD) down)

prod-restart: ## Restart production stack
	@$(call with_prod_env,$(COMPOSE_PROD) restart)

prod-logs: ## Follow production service logs
	@$(call with_prod_env,$(COMPOSE_PROD) logs -f)

prod-ps: ## List production containers
	@$(call with_prod_env,$(COMPOSE_PROD) ps)

prod-migrate: ## Run migrations in production PHP container
	@$(call with_prod_env,$(COMPOSE_PROD) exec -T $(PHP_SERVICE) php artisan migrate --force)

prod-optimize: ## Optimize Laravel caches in production
	@$(call with_prod_env,$(COMPOSE_PROD) exec -T $(PHP_SERVICE) php artisan optimize)

prod-setup: ## Production setup: storage dirs, migrate, optimize
	@$(call with_prod_env,$(COMPOSE_PROD) exec -T $(PHP_SERVICE) mkdir -p storage/app storage/framework/views storage/framework/sessions storage/framework/cache storage/logs bootstrap/cache)
	@$(call with_prod_env,$(COMPOSE_PROD) exec -T $(PHP_SERVICE) chmod -R 775 storage bootstrap/cache)
	@$(MAKE) prod-migrate
	@$(MAKE) prod-optimize

prod-prune: ## Safe disk prune: dangling + old SHA tags + build cache (never volumes)
	@KEEP_IMAGES=$(KEEP_IMAGES) BUILDER_KEEP_STORAGE=$(BUILDER_KEEP_STORAGE) scripts/deploy/prune-docker.sh

prod-composer-install: ## Rebuild composer stage only (optional COMPOSER_MIRROR=)
	@$(call with_prod_env,docker build -f Dockerfile $(call prod_build_args) --target composer -t anon-telegram-platform-php:$(GIT_SHA) .)

prod-npm-install: ## Rebuild npm-install stage only (optional NPM_REGISTRY=)
	@$(call with_prod_env,docker build -f Dockerfile $(call prod_build_args) --target npm-install -t anon-telegram-platform-php:$(GIT_SHA) .)

prod-npm-build: ## Rebuild npm-build stage only (optional NPM_REGISTRY=)
	@$(call with_prod_env,docker build -f Dockerfile $(call prod_build_args) --target npm-build -t anon-telegram-platform-php:$(GIT_SHA) .)

prod-deploy: ## Full production deploy (env must exist; use scripts/deploy/production.sh from CI)
	@scripts/deploy/production.sh
