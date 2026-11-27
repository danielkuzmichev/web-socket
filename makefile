# Имя контейнера, можешь заменить под себя
APP_CONTAINER=websocket-server
REDIS_CONTAINER=redis
PROJECT_ROOT := $(abspath $(dir $(lastword $(MAKEFILE_LIST)))/..)
ROOT_COMPOSE := docker compose --project-directory "$(PROJECT_ROOT)" -f "$(PROJECT_ROOT)/docker-compose.yml"

# Путь до скрипта импорта слов
IMPORT_SCRIPT=bin/import-word-in-redis.php
CLEAR_SESSIONS_SCRIPT=bin/clear-sessions.php

# Сборка контейнеров
build:
	docker compose build

composer-install:
	docker compose run --rm websocket-server composer install

up: 
	docker compose up

# Перезапуск контейнера с приложением
app-restart:
	docker compose restart $(APP_CONTAINER)

# Выполнение PHP скрипта импорта слов в Redis
import-words:
	docker compose exec $(APP_CONTAINER) php $(IMPORT_SCRIPT)

# Удаление игр и активных сессий без очистки словаря
clear-sessions:
	docker network inspect backend >/dev/null 2>&1 || docker network create backend
	$(ROOT_COMPOSE) up -d $(REDIS_CONTAINER) $(APP_CONTAINER)
	$(ROOT_COMPOSE) exec $(APP_CONTAINER) php $(CLEAR_SESSIONS_SCRIPT) --force

# Очистка Redis и повторный импорт
reset-redis:
	docker compose exec $(REDIS_CONTAINER) redis-cli FLUSHALL
	docker compose exec $(APP_CONTAINER) php $(IMPORT_SCRIPT)

# Вход в консоль Redis
redis-cli:
	docker compose exec $(REDIS_CONTAINER) redis-cli

# Вход в консоль приложения (PHP-контейнера)
app:
	docker compose exec $(APP_CONTAINER) bash

# Форматирование кода
cs-fix:
	docker compose exec $(APP_CONTAINER) ./vendor/bin/php-cs-fixer fix --allow-risky=yes --verbose

# Проверка стиля без изменений
cs-check:
	docker compose exec $(APP_CONTAINER) ./vendor/bin/php-cs-fixer fix --allow-risky=yes --verbose --dry-run

test:
	docker compose exec $(APP_CONTAINER) ./vendor/bin/phpunit tests

# Статический анализ
psalm:
	docker compose exec $(APP_CONTAINER) ./vendor/bin/psalm
