# CLAUDE.md (tests/)

`tests/` 配下(サーバーサイド / PHP)でテストコードを生成・更新する際は、以下の2段階のフローに従うこと。

## 0. この層が受け持つ範囲

**Inertiaページを含め、バックエンドの振る舞いはすべてここで検証する。** フロントエンド側(`resources/js/`)の3層構成と役割分担しており、その全体像は `resources/js/CLAUDE.md`「0. テストをどの層に置くか」を参照。ここが担当するのは:

- HTTPの応答・ステータス・**リダイレクト先**
- **DBの状態**(作成/更新/削除されたか、異常系で変化していないか)
- **認証状態**(`assertAuthenticatedAs` / `assertGuest`)
- **バリデーションメッセージ**(`lang/ja` の翻訳が効いているかを含む)
- **Inertiaに渡すprops** — `Inertia\Testing\AssertableInertia` で「どのページコンポーネントに何が渡ったか」を直接検証できる:

```php
$response->assertInertia(fn (AssertableInertia $page) => $page
    ->component('auth/login')
    ->where('canResetPassword', true));
```

ページコンポーネントの実在チェックの探索先は `config/inertia.php` の `testing.page_paths` で `resources/js/pages`(小文字)に設定済み。

ブラウザ実機でしか観測できないもの(ネイティブの必須入力チェック、送信中のdisabled表示など)**だけ**が `tests/Browser/`(Dusk)の担当であり、それ以外をE2Eに書いてはいけない。E2Eはこの層より2桁遅い。

さらにサーバーサイドの中でも、**Laravelを起動せずに検証できるもの**(値オブジェクト、DBに触れないドメインサービス、レイヤー間の依存の向き)は `tests/Unit` に置く(後述)。判断の順序は「Unit → Feature → Browser」で、**外側に行くほど遅くなるので、内側で書けないかを先に検討する**。

サーバーサイドのレイヤー構成(Eloquent中心のオニオン)は `CLAUDE.md`「レイヤー構成」を参照。

## テストランナーは Pest

**PHPUnitのクラス形式ではなく Pest で書くこと。** 日本語の説明文をそのままテスト名にできるため、「メソッド名(英語)+ `#[TestDox]`(日本語)」の二重管理が不要になり、可読性が高い。

- **`test('〜であること', function () { ... })` を使う。`it(...)` は使わないこと** — `it()` は出力に英語の "it " が前置され、日本語の説明文と噛み合わない。
- 関連するテストは `describe('コンテキスト名', function () { ... })` でグルーピングする。実行結果が `describe名 → テスト名` と表示され、そのまま仕様書として読める。
- `Tests\TestCase` の継承と `RefreshDatabase` は `tests/Pest.php` で `Feature` 配下に一括適用済み。個々のファイルで書く必要はない。
- `$this->get(...)` `$this->actingAs(...)` `$this->assertGuest()` など、TestCaseのメソッドはクロージャ内でそのまま使える(`tests/TestCase.php` の `getJsonAsToken` などの独自ヘルパーも同様)。
- アサーションは Pest の `expect()` と Laravel の `$response->assert*()` を併用してよい。DBやモデルの状態は `expect($user->fresh()->name)->toBe(...)` のように書くと読みやすい。
- テスト固有のヘルパー関数はファイル冒頭に素の関数として定義してよい(例: `tests/Feature/Auth/RegistrationTest.php` の `validRegistrationInput()`)。

```php
describe('会員登録の成功', function () {
    test('登録に成功した時、そのままログイン済みの状態になること', function () {
        $this->post('/register', validRegistrationInput());

        $this->assertAuthenticatedAs(User::sole());
    });
});
```

## ユニットテスト(tests/Unit)

**Laravelを起動せずに動く層**。`tests/Pest.php` で `Feature` / `Browser` にしか TestCase をバインドしていないため、`tests/Unit` 配下は素の `PHPUnit\Framework\TestCase` を継承する。`config()`・DBファサード・Eloquent はいずれも**使えない**(`app()` は呼べてしまうが、返るのは空の `Illuminate\Container\Container` で、Laravelは起動していない)。

ここに置くもの:

- **値オブジェクト**(`app/Domain/<文脈>/ValueObjects/`) — 生成時の不変条件、等価性、演算
- **ドメインサービス**(`app/Domain/<文脈>/Services/`) — DBに触れずに完結する判定・計算ロジック
- **アーキテクチャテスト**(`tests/Unit/ArchTest.php`、後述)

DBやHTTPが要るものは `tests/Feature` に置くこと。**「Unitに置きたいがLaravelが要る」と感じたら、それは設計が漏れているシグナル**で、ロジックを純粋な部分へ切り出せないか先に検討する。

### モックが要らない層である

`tests/CLAUDE.md` 全体で「モック禁止」を掲げているが、この層では**そもそもモックすべき協力者が存在しない**(依存は値オブジェクトと素のPHPだけ)。他の層では厳しい制約が、ここでは自然に守れる。

### アーキテクチャテスト

`tests/Unit/ArchTest.php` で**層をまたぐ依存の向き**を機械的に強制している。ルールを文章で書くだけでは必ず破られるため、テストにしている。層を追加・変更したらここも更新すること。

```php
arch('Domain層は外側のどの層にも依存しないこと')
    ->expect('App\Domain')
    ->not->toUse(['App\Http', 'App\Application', 'App\Infrastructure', 'App\Providers']);
```

空の名前空間でも成立するので、実装が無い段階でも落ちない。

## E2E(Laravel Dusk)

`tests/Browser/` 配下に置き、`php artisan dusk`(単一ファイルなら `php artisan dusk tests/Browser/XxxTest.php`)で実行する。Feature配下と同じくPestで書くが、**注意点が3つある**。

### 1. RefreshDatabase が使えない

Duskは別プロセスで動いているアプリをHTTP越しに叩くため、テストプロセスとトランザクションを共有できない。**実アプリの開発用DB(Postgres)をそのまま使う**ので、作ったデータは必ず自分で後片付けすること。既存テストは次の形にしている:

```php
beforeEach(fn () => $this->createdEmails = []);
afterEach(fn () => User::whereIn('email', $this->createdEmails)->delete());
```

`DatabaseTruncation` は開発用DBを丸ごと消してしまう(手元の動作確認用データも失われる)ため使っていない。

### 2. 送信中(processing)の状態は `waitFor*` では取りこぼす

送信中の disabled やスピナーは**一瞬しか現れない**。実測ではバリデーションエラーで返る場合60ms程度で、Duskの `waitUntilDisabled` / `waitFor`(既定100ms間隔のポーリング)では構造的に見逃す。`DuskTestCase::observedWhileSubmitting()` を使うこと — クリック前にブラウザ内へ5ms間隔の監視を仕込み、「一度でもその状態になったか」を取りこぼしなく判定する。

```php
$observed = $this->observedWhileSubmitting($browser, 'submit.disabled');
expect($observed)->toBeTrue();
```

`$probe` にはブラウザ内で評価する真偽値のJS式を渡す(`submit` は送信ボタン要素にバインド済み)。

### 3. Reactのハイドレーション待ちが要る

`visit()` はHTMLの読み込みまでしか待たない。Inertia/Reactが要素を描画するのはその後なので、必ず `waitFor('#最初の入力欄')` を挟むこと。各テストファイルに `visitXxxPage()` ヘルパーを用意している。

### その他

- テストごとにユニークなメールアドレスを払い出すこと。**`Str::lower()` を通すのを忘れないこと** — 会員登録には `lowercase` バリデーションがあり、`Str::random()` の大文字がそのまま入ると意図しないエラーになる。
- ログイン状態で終わるテストは `->logout()` すること。`/login` や `/register` は `guest` 限定なので、後続テストがリダイレクトされてしまう。

## 1. テストケース生成(アウトラインのみ)

以下の実現したいことに基づいて、この機能を実現するメソッドの正しさを検証するための網羅的なテストケースをPestで生成し、テストファイルを作成・更新してください。テストコードや実装コードはまだ書かず、テストケースのみを出力してください。エッジケースや制約条件がしっかりテストされているか確認できるように、各テストには意図がわかるコメントを添えてください。もし、仕様やデータフローが不明瞭であれば都度ユーザに聞いて下さい。

【出力要件】
- 実際のテストロジック(arrangeやデータ準備の実装など)は絶対に書かないでください。
- `describe('コンテキスト名', ...)` で階層構造を表現し、各テストは `test('〜の時、〜であること')->todo();` として本文を書かずに定義してください。
- テスト名は、それ自体が「生きたドキュメント(仕様書)」となるよう、振る舞いが明確にわかる日本語で記述してください。
- モック利用を前提としたテストケースは作らないこと。

## 2. テストコード生成(実装)

テストコードの書き方は以下に従ってください。

【出力要件】
- 提供されたアウトラインの `describe` 構造とテスト名(ドキュメントとしての意図)をそのまま維持してください。
- すべての `->todo()` を実行可能なテストに変更し、テストコードを実装してください。
- テストコードを実装し終えたら `php artisan test tests/Feature/XxxTest.php`(または `--filter='テスト名の一部'`)でテストを実行し、テストが失敗したら以下の観点で判断してください
    - テストコードが間違っている: テストコードを修正してください
    - 実装やテスト内容が間違っている: 該当テストはスキップ(`->skip('理由')`)してユーザに確認をしてください

【テスト実装における絶対のルール】

1. テストデータのライフサイクル管理(必須事項)
    - テストデータの作成(Factory経由のInsertなど)は各テストの冒頭、または前提条件(コンテキスト)を共有する `describe` 内の `beforeEach()` で行ってください。`beforeEach` で作ったものは `$this->プロパティ名` で各テストから참照できます。
    - `RefreshDatabase` は `tests/Pest.php` で `Feature` 配下に適用済みです。各テスト実行後にDBトランザクションが自動ロールバックされ、テストの成否に関わらず確実に状態がリセットされる完全な独立性(Test Isolation)が保証されます。
    - DB以外の副作用(ファイル生成・キャッシュ・レートリミッタなど)が発生する場合のみ、データ作成の直後に `$this->beforeApplicationDestroyed(function () { /* 後片付け */ });` を登録し、高い凝集度を保ったまま確実な後片付けを行ってください(例: `tests/Feature/Auth/AuthenticationTest.php` のレートリミット解除)。

2. AAA(Arrange-Act-Assert)パターンの徹底
   テスト内は空行などで視覚的に3つのフェーズに分け、それぞれの役割を混同させないでください。
    - Arrange(準備): Factoryによるデータ準備や、各テスト固有の追加の前提条件をテストの冒頭で構築します。
    - Act(実行): テスト対象の振る舞いを1つだけ実行します。
    - Assert(検証): 「事後条件」と「不変条件」を検証します。

3. モックの排除とインフラの扱い
    - 対象コードの内部モジュール(RepositoryやAPI Clientなど)に対して `Mockery::mock()` / `$this->mock()` / `Http::fake()` などを使用することは「絶対に」禁止します。
    - データベース(状態ベーステスト): 実際のデータベース(SQLiteインメモリ、`phpunit.xml`の設定に準拠)を使用します。Eloquent ORMを用いて検証してください。
    - 外部HTTP通信: 内部のHTTPクライアントをモックするのではなく、Dockerで起動しているPrismサーバを利用してください。

4. 契約による設計(Design by Contract)の具現化
    - 事後条件の検証: Actフェーズで得られた「戻り値(出力値)」と、データベースの「更新後の状態(改めてSELECT/`refresh()`して確認)」の両方をアサートしてください。
    - 不変条件の検証: 異常系(例外発生時)のテストにおいては、例外がスローされることの検証(`expectException`など)に加えて、「データベースの状態がAct実行前と変わっていないこと(中途半端に更新・削除されていないこと)」を必ずアサートに含めてください。

5. 可読性と保守性
    - `beforeEach()` にデータ準備をまとめる場合でも、各テストを読んだだけで「何がテストされているか」「なぜそのアサートになるのか」が推測できるように、テストの意図を明確に保ってください。

6. テストユーティリティを活用する
    - Factory(`database/factories/`)やテストヘルパーを活用してください。
    - 必要なユーティリティ(共通アサーションや`tests/TestCase.php`への追加メソッドなど)があれば追加・改修してください。
    - テストコードが増えるに連れ、よりよいユーティリティが整備可能ならゼロベースで再構築してください。
