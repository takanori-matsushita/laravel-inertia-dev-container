SHELL := /bin/bash

# `make` はホスト側でも devcontainer 内でも実行できる。
# /.dockerenv の有無でコンテナ内かどうかを判定し、コンテナ内なら php/composer/bun を
# 直接実行、ホスト側なら `docker compose exec` 経由で実行するようコマンドを切り替える。
IN_CONTAINER := $(shell [ -f /.dockerenv ] && echo 1 || echo 0)

ifeq ($(IN_CONTAINER),1)
EXEC :=
else
EXEC := docker compose exec -T laravel.test
endif

.PHONY: help setup env up composer-install bun-install key wait-db migrate

help:
	@echo "make setup  - 初回ビルド(env作成 → コンテナ起動 → 依存関係install → APP_KEY生成 → migrate)"
	@echo "              ホスト/devcontainer どちらから実行しても動作します。"

## 初回ビルドで必要な一連の手順をまとめたターゲット
setup: env up composer-install bun-install key wait-db migrate
	@echo "Setup complete."

env:
ifeq ($(IN_CONTAINER),0)
	bash .devcontainer/initialize.sh
else
	[ -f .env ] || cp .env.example .env
endif

up:
ifeq ($(IN_CONTAINER),0)
	docker compose up -d
endif

composer-install:
	$(EXEC) composer install

bun-install:
ifeq ($(IN_CONTAINER),1)
	bun install
else
	$(EXEC) bun install
endif

key:
	@if [ -f .env ] && grep -q '^APP_KEY=$$' .env; then $(EXEC) php artisan key:generate --ansi; fi

# pgsql サービスが接続を受け付けるまで待つ(devcontainer/post-create.shと同じロジック)。
wait-db:
	@attempt=0; max_attempts=30; \
	until $(EXEC) php artisan db:show > /dev/null 2>&1; do \
		attempt=$$((attempt + 1)); \
		if [ $$attempt -ge $$max_attempts ]; then \
			echo "Database did not become reachable after $$max_attempts attempts."; \
			echo "'pgsql' への名前解決エラーに見える場合、Dockerネットワークが古い可能性があります: docker compose down && docker compose up -d"; \
			exit 1; \
		fi; \
		echo "Waiting for database... (attempt $$attempt/$$max_attempts)"; \
		sleep 2; \
	done

migrate:
	$(EXEC) php artisan migrate
