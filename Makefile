SHELL := /bin/bash

# `make` はホスト側でも devcontainer 内でも実行できる。
# /.dockerenv の有無でコンテナ内かどうかを判定し、コンテナ内なら php/composer/bun を
# 直接実行、ホスト側なら `docker compose exec` 経由で実行するようコマンドを切り替える。
#
# `--user sail` は必須。付けないと exec は root で走り、生成物(public/build や vendor)が
# root所有になってホスト側から書き換えられなくなる(次回の build が EACCES で失敗する)。
# sail のUID/GIDは .devcontainer/initialize.sh がホストに合わせて .env に書き込んでいる。
IN_CONTAINER := $(shell [ -f /.dockerenv ] && echo 1 || echo 0)

ifeq ($(IN_CONTAINER),1)
EXEC :=
else
EXEC := docker compose exec -T --user sail app
endif

.PHONY: help setup env up composer-install bun-install build key wait-db migrate \
        test test-component test-e2e test-all

help:
	@echo "make setup          - 初回ビルド(env作成 → コンテナ起動 → 依存関係install → アセットbuild → APP_KEY生成 → migrate)"
	@echo "                      ホスト/devcontainer どちらから実行しても動作します。"
	@echo "make build          - フロントエンドの本番ビルド(public/build を生成)"
	@echo ""
	@echo "make test           - ① バックエンド(Pest / tests/Feature)"
	@echo "make test-component - ② Reactコンポーネント(bun test)"
	@echo "make test-e2e       - ③ E2E(Dusk / tests/Browser)。要: アプリ起動 + public/build"
	@echo "make test-all       - ①②③ をまとめて実行"

## 初回ビルドで必要な一連の手順をまとめたターゲット
setup: env up composer-install bun-install build key wait-db migrate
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

# フロントエンドの本番ビルド。Blade の @vite が public/build/manifest.json を読むため、
# これが無いと画面が ViteManifestNotFoundException で 500 になる(E2Eは全滅する)。
# `bun run dev` を使う場合は public/hot 経由でVite開発サーバーを参照するため不要。
build:
	$(EXEC) bun run build

## テスト(3層。それぞれ独立して実行できる)
# ① バックエンドの振る舞い(HTTP・DB・認証状態・バリデーション・Inertiaのprops)
test:
	$(EXEC) php artisan test

# ② Reactコンポーネントの表示・ロジック
test-component:
	$(EXEC) bun run test

# ③ 実ブラウザでしか観測できない挙動。アプリが起動済みで、かつ public/build が
#    最新であること(アセットを変更したら `make build` を先に実行する)。
test-e2e:
	$(EXEC) php artisan dusk

test-all: test test-component test-e2e
