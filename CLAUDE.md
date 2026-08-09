# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## プロジェクト概要

公式の `laravel/react-starter-kit` をベースにした Laravel 12 + Inertia + React + TypeScript アプリ。将来のモバイルクライアント向けに Sanctum ベースの JSON API を追加している。Web認証はスターターキットのセッションベース Inertia 認証を使用し、API は Sanctum トークンを使用する。

- **DB**: 環境ごとに3種類のバックエンドを使い分ける — 開発はローカル Postgres コンテナ(Sail)、テストは SQLite インメモリ、本番は Neon(マネージド Postgres、SSL必須)を対象とする。
- **パッケージマネージャ**: npm/yarn ではなく `bun`(`package-lock.json` は無く、`bun.lock` がロックファイル)。
- **開発環境**: 素の PHP/Node ローカルインストールではなく、Laravel Sail ベースの devcontainer(`.devcontainer/`)。

## コマンド

### 環境(devcontainer / Sail)

このプロジェクトは Sail の Docker Compose スタック(`compose.yaml`: `app` アプリサービス + `pgsql` サービス)内で動作する。devcontainer で開くか、手動なら以下:

```bash
docker compose up -d               # app + pgsql を起動
docker compose exec app <command>   # コンテナ内で artisan/composer/bun を実行
```

`make` はホスト/devcontainer のどちらからでも実行でき(`/.dockerenv` の有無で `docker compose exec` を挟むか判定する)、ホストにPHPが無くてもテストを回せる。`make help` で一覧。テストは `make test`(バックエンド)/ `make test-component` / `make test-e2e` / `make test-all`。

`.devcontainer/initialize.sh` は**ホスト側**でビルド前に実行され、`WWWUSER`/`WWWGROUP`(ホストのUID/GID)を `.env` に書き込む — compose ファイルがこれらを要求するが、`sail` シェルスクリプト以外にこれをエクスポートする仕組みが無いため必要。`.devcontainer/post-create.sh` は作成後に**コンテナ内**で実行され、`composer install`・`bun install`・`bun run build`(アセットが無いと `@vite` が manifest を見つけられず全ページ500になる)・条件付き `key:generate` を行った後、Postgres の起動を待って(最大30回でタイムアウト)から `migrate` を実行する。ホストから同じ手順を踏むなら `make setup`(同内容)。

**既知の注意点**: コンテナの再ビルド/リネーム後に `pgsql` コンテナが `app` から DNS 解決できなくなることがある(例: `could not translate host name "pgsql"`)。これは Docker ネットワークのアタッチが古い状態のまま残っているのが原因。以下で完全に作り直せば解決する:
```bash
docker compose down && docker compose up -d
```

devcontainer 内では Claude Code(`claude`)も利用可能(`ghcr.io/anthropics/devcontainer-features/claude-code` feature)。`~/.claude`(認証情報・設定・履歴)は名前付きボリューム(`claude-code-config-${devcontainerId}`)で再構築後も保持される。このボリュームは初回マウント時に root所有・空の状態で作られ、CLIのネイティブバイナリのpostinstallも失敗することがあるため、`.devcontainer/setup-claude.sh`(`onCreateCommand`、`sail`権限で実行)が `sudo` で所有権修正とバイナリの再インストールを行う。`sail` への passwordless sudo は `common-utils` feature で付与している(Sailの標準イメージには元々sudoが無い)。

### バックエンド(PHP/Laravel)

```bash
php artisan migrate                 # 開発DB(Sail経由のPostgres)
php artisan test                    # 全テスト実行、SQLiteインメモリで実行される(phpunit.xmlがDB_CONNECTION/DB_DATABASEを上書き)
php artisan test --filter=test_authenticated_users_can_visit_the_dashboard   # メソッド名で単一テストを実行
php artisan test tests/Feature/DashboardTest.php                              # 単一テストファイルを実行
```
テストランナーは **Pest**(`test('〜であること', fn () => ...)` + `describe()` でグルーピング)。日本語の説明文をそのままテスト名にできるため仕様書として読める。`Tests\TestCase` の継承と `RefreshDatabase` は `tests/Pest.php` で `Feature` 配下に一括適用している。

### フロントエンド(bun)

```bash
bun install
bun run dev          # Vite開発サーバー(HMR)
bun run build        # 本番ビルド
bun run build:ssr    # 本番ビルド + SSRバンドル(resources/js/ssr.jsx)
bun run lint         # biome lint --write .
bun run format       # biome format --write .
bun run format:check # biome format .
bun run check        # biome check --write .(フォーマット + lint + import整理をまとめて実行)
bun run test         # bun testでReactコンポーネントのテストを実行(Vitestは未使用)
```

Lint/フォーマットは ESLint/Prettier ではなく **Biome**(`biome.json`)を使用する。`resources/js/components/ui/**`(shadcn/ui生成コード)はリント対象だがフォーマット対象外(overridesで指定)。`nursery.useSortedClasses` でTailwindクラスの並び替えを行う(対象関数: `clsx`, `cn`)。`public/` はビルド成果物・静的アセット用ディレクトリのため対象外。

**テストは3層構成**: ①バックエンドの振る舞い(HTTP・DB・認証状態・バリデーションメッセージ・Inertiaのprops)は **Pest の Feature テスト**(`tests/Feature/`、`php artisan test`)、②Reactコンポーネントの表示・ロジックは **bun test + happy-dom**(`resources/js/**/*.test.tsx`、`bun run test`)、③実ブラウザでしか観測できないもの(ネイティブの必須入力チェック、送信中のdisabled表示など)だけを **Laravel Dusk によるE2E**(`tests/Browser/`、`php artisan dusk`)で検証する。**まずPest(サーバーサイド)で書けないかを検討し、E2Eは最小限に絞ること**(E2Eは2桁遅い)。Inertiaページであっても `Inertia\Testing\AssertableInertia` でpropsをサーバーサイドから直接検証できる。詳細な使い分けは `resources/js/CLAUDE.md` の「0. テストをどの層に置くか」を参照。

happy-dom側で実際のフォーム送信を行ってはいけない(Inertiaの `router` がプロセス全体で1つのシングルトンとして動作する前提の設計のため、テスト間で画面が汚染される)。送信を伴うものは③のDuskで書く。

E2E(Dusk)の実行前提:
- `bunx playwright install chromium` を一度実行しておくこと(このコンテナにChrome/Chromiumが無いため、Playwrightが取得したバイナリを `tests/DuskTestCase.php` から参照している。ChromeDriver自体は `php artisan dusk:chrome-driver` で `vendor/laravel/dusk/bin/` に導入済み)
- `bun run build` を実行し、`public/build` に本番ビルド済みアセットがあること(`public/hot` が残っていると `bun run dev` 用のVite開発サーバー参照になってしまい失敗するので、残っていれば削除する)
- `docker compose up -d` でアプリ自体が `http://localhost:8080`(`.env` の `APP_URL`)で起動していること

## テストコード生成

テストケース・テストコードを生成する際の詳細な指示(アウトライン→実装の2段階フロー、AAA、テストデータのライフサイクル管理、モック禁止方針など)は、対象がバックエンド(PHP)かフロントエンド(TypeScript)かでディレクトリスコープの CLAUDE.md に分けている:

- サーバーサイド(Pest)向け: `tests/CLAUDE.md`
- フロントエンド(Bun test)向け: `resources/js/CLAUDE.md`

## アーキテクチャ

### レイヤー構成(Eloquent中心のオニオン)

サーバーサイドは**層をまたぐ依存の向き**を制約する。各層は Eloquent(`App\Models`)を自由に使ってよく、Laravelの機能(FormRequest・Policy・イベント・キュー等)も遠慮なく使う。守るのは向きだけ。

```
Http ──▶ Application ──▶ Domain ◀── Infrastructure
                            │
                    Repositories に interface を置き、
                    Infrastructure が実装する(依存性の逆転)
```

| ディレクトリ | 役割 |
|---|---|
| `app/Domain/<文脈>/` | ビジネスロジックの核心。`Entities/` `ValueObjects/` `Repositories/`(interface) `Services/` |
| `app/Application/Usecases/` | ユースケース。トランザクション境界、イベント発行 |
| `app/Infrastructure/Repositories/` | Repository の実装(Eloquent) |
| `app/Http/` | Controller / FormRequest / Middleware |
| `app/Models/` | Eloquentモデル(DBマッピング)。Laravel標準の位置を維持 |

**内側(Domain)は外側を一切知らない。** これは `tests/Unit/ArchTest.php` で機械的に強制しており、破るとテストが落ちる(文章のルールは必ず破られるため)。層を追加・変更したらそちらも更新すること。

**認証まわり(`App\Models\User`・`app/Http/Controllers/Auth/`・`app/Http/Requests/Auth/`)はこの構成の対象外**で、Laravelスターターキットのまま維持する。既に十分にテストされており、層を切り直す利益がない。

### ルーティング → Inertiaページ

`routes/web.php`、`routes/settings.php`、`routes/auth.php` 内のルートは `Inertia::render('page/path')` を呼び出し、これは `resources/js/pages/` 配下のコンポーネントに直接対応する(例: `Inertia::render('dashboard')` → `resources/js/pages/dashboard.tsx`)。`routes/console.php` には Artisan コマンドを定義する。`routes/api.php` は独立しており、Inertia を使わないステートレス(Sanctum)なAPIである。

### Inertiaの共有props

`app/Http/Middleware/HandleInertiaRequests.php` は、すべての Inertia レスポンスで `name`(アプリ名)、`quote`、`auth.user`(現在のユーザー)を共有する。フロントエンドでグローバルに必要なpropはここに追加し、`resources/js/types/index.ts` の共有props型経由で参照する。

### フロントエンド構成(`resources/js/`)

- `app.tsx` — Inertiaのエントリーポイント。`ssr.jsx` — SSRバンドルのエントリーポイント(`vite.config.js` 内で別のViteビルドターゲットとして定義)。
- `pages/` — 各ルートに1つずつ対応するコンポーネント。`Inertia::render()` に渡す文字列と一致させる。
- `layouts/` — 共通のページ構成(`app-layout.tsx`、`auth-layout.tsx`、および `layouts/app/`、`layouts/auth/`、`layouts/settings/` 配下のサブレイアウト)。
- `components/ui/` — shadcn/ui のプリミティブ(Radixベース)。`components.json` が shadcn CLI を設定する(エイリアス: `@/components`、`@/lib`、`@/hooks`、`@/components/ui`)。
- パスエイリアス `@/*` → `resources/js/*`(`tsconfig.json`)。importは相対パスではなく `@/components/...` のように書く。
- Tailwind v4、CSSファーストの設定(`tailwind.config.js` は無し)— テーマトークンは `resources/css/app.css` 冒頭の `@theme` ブロックに定義されている。
- フロントエンドのテストランナーは Vitest ではなく **`bun test`**(Bun組み込み)。DOM環境は `happy-dom`(`@happy-dom/global-registrator`)、コンポーネントテストは `@testing-library/react` + `@testing-library/jest-dom` を使用する。`bunfig.toml` の `[test].preload` で `resources/js/test-utils/happydom.ts`(DOM登録)→ `resources/js/test-utils/testing-library.ts`(matchers拡張・`cleanup`)の順にプリロードする(happy-domの登録が完了してからtesting-library関連のインポートを評価させるため、意図的に2ファイルに分離している)。カスタムmatcherの型は `resources/js/test-utils/matchers.d.ts` で `bun:test` の `Matchers`/`AsymmetricMatchers` を宣言マージして補っている。

### API / モバイル認証(`routes/api.php`)

- `POST /api/tokens/create` — `email`/`password`/`device_name` と引き換えに Sanctum の平文トークンを発行する(Sanctumのモバイル認証パターンに準拠したモバイルログインフロー)。
- `GET /api/user` — `auth:sanctum` で保護された、認証済みユーザーを返すエンドポイント。
- `App\Models\User` は、スターターキットの `HasFactory`/`Notifiable` に加えて `Laravel\Sanctum\HasApiTokens` を使用する。

### データベース設定

- **開発**: `.env` で `DB_CONNECTION=pgsql`、`DB_HOST=pgsql`(Sailのcomposeサービス名)を設定しており、`compose.yaml` の `pgsql` サービスと対応している。
- **テスト**: `phpunit.xml` が `.env` の内容に関わらず `DB_CONNECTION=sqlite` / `DB_DATABASE=:memory:` で上書きする。
- **本番(Neon)**: `config/database.php` の `pgsql` 接続設定は `sslmode` を `env('DB_SSLMODE', 'prefer')` から読み取る — Neonは SSL必須のため、本番環境では `DB_SSLMODE=require` を設定すること。接続先ホスト/認証情報は Neon の接続文字列から取得する。
