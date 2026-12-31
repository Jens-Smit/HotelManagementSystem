.PHONY: help build up down restart logs shell composer console test db-migrate db-fixtures jwt-generate clean

# Default target
help: ## Show this help message
	@echo "HotelManagementSystem Docker Commands"
	@echo "======================="
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-20s\033[0m %s\n", $$1, $$2}'

# Docker commands
build: ## Build Docker images
	docker compose build

up: ## Start all containers
	docker compose up -d
	@echo ""
	@echo "✅ HotelManagementSystem is running!"
	@echo ""
	@echo "🌐 Application:  http://localhost:8080"
	@echo "📧 Mailpit UI:   http://localhost:8025"
	@echo "🗄️  Adminer:     http://localhost:8081"
	@echo ""

down: ## Stop all containers
	docker compose down

restart: ## Restart all containers
	docker compose restart

logs: ## Show logs (usage: make logs SERVICE=php)
	docker compose logs -f $(SERVICE)

shell: ## Open shell in PHP container
	docker compose exec php sh

# Symfony commands
composer: ## Run composer (usage: make composer CMD="install")
	docker compose exec php composer $(CMD)

console: ## Run Symfony console (usage: make console CMD="cache:clear")
	docker compose exec php php bin/console $(CMD)

test: ## Run tests
	docker compose exec php php bin/phpunit

# Database commands
db-migrate: ## Run database migrations
	docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction

db-fixtures: ## Load fixtures
	docker compose exec php php bin/console doctrine:fixtures:load --no-interaction

db-diff: ## Create migration from entity changes
	docker compose exec php php bin/console doctrine:migrations:diff

# JWT commands
jwt-generate: ## Generate JWT keypair
	docker compose exec php php bin/console lexik:jwt:generate-keypair --overwrite --no-interaction

# Utility commands
clean: ## Stop containers and remove volumes
	docker compose down -v

cc: ## Clear Symfony cache
	docker compose exec php php bin/console cache:clear

assets: ## Install assets
	docker compose exec php php bin/console assets:install

phpstan: ## Run PHPStan
	docker compose exec php vendor/bin/phpstan analyse
