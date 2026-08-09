<?php

use App\Models\User;
use Laravel\Dusk\Browser;

/*
 * 会員登録画面の**実ブラウザでしか観測できない挙動だけ**を検証する:
 * ネイティブのフォームバリデーション、送信中(processing)の見た目、送信後のフォームの状態。
 *
 * バックエンドの振る舞い(DBへの保存、認証状態、リダイレクト先、バリデーションメッセージ、
 * Inertiaのprops)は tests/Feature/Auth/RegistrationTest.php で検証している。
 * 純粋な表示・ロジックは resources/js/pages/auth/register.test.tsx。
 */

const REGISTER_VALID_PASSWORD = 'valid-password123';
const REGISTER_DUPLICATE_EMAIL_MESSAGE = 'すでに使用されています';

/**
 * Duskは別プロセスで動いているアプリをHTTP越しに叩くため、RefreshDatabase によるロールバックが
 * 効かない(トランザクションを共有できない)。実アプリの開発用DBをそのまま使うので、テストで
 * 作られたユーザー(登録に成功したものを含む)はテストの成否にかかわらず必ず後片付けする。
 */
beforeEach(function () {
    $this->createdEmails = [];
});

afterEach(function () {
    User::whereIn('email', $this->createdEmails)->delete();
});

/** 毎回新しいメールアドレスを払い出し、メールアドレスの一意制約で他テストと衝突しないようにする。 */
function uniqueRegisterEmail(string $label): string
{
    return Str::lower(sprintf('%s-%s-%s@example.com', $label, now()->timestamp, Str::random(8)));
}

/** 会員登録画面を開き、Reactのハイドレーションが終わって入力欄が現れるまで待つ。 */
function visitRegisterPage(Browser $browser): Browser
{
    return $browser->visit('/register')->waitFor('#name');
}

/** 全項目を有効な値で埋める。各テストは検証したい項目だけを上書きする。 */
function fillValidRegisterForm(Browser $browser, string $email): Browser
{
    return $browser->type('#name', '山田 太郎')
        ->type('#email', $email)
        ->type('#password', REGISTER_VALID_PASSWORD)
        ->type('#password_confirmation', REGISTER_VALID_PASSWORD);
}

describe('クライアント側の入力チェック(実ブラウザのフォームバリデーション)', function () {
    test('お名前を未入力のまま送信しようとすると、ブラウザの必須入力チェックによって送信がブロックされること', function () {
        $this->browse(function (Browser $browser) {
            fillValidRegisterForm(visitRegisterPage($browser), uniqueRegisterEmail('no-name'))
                ->clear('#name')
                ->click('button[type="submit"]');

            expect($browser->script('return document.querySelector("#name").validity.valueMissing')[0])->toBeTrue();
            // クライアント側で止まっている = サーバーへの往復が起きていない。
            $browser->assertPathIs('/register');
        });
    });

    test('メールアドレスを未入力のまま送信しようとすると、ブラウザの必須入力チェックによって送信がブロックされること', function () {
        $this->browse(function (Browser $browser) {
            fillValidRegisterForm(visitRegisterPage($browser), uniqueRegisterEmail('no-email'))
                ->clear('#email')
                ->click('button[type="submit"]');

            expect($browser->script('return document.querySelector("#email").validity.valueMissing')[0])->toBeTrue();
        });
    });

    test('パスワードを未入力のまま送信しようとすると、ブラウザの必須入力チェックによって送信がブロックされること', function () {
        $this->browse(function (Browser $browser) {
            fillValidRegisterForm(visitRegisterPage($browser), uniqueRegisterEmail('no-password'))
                ->clear('#password')
                ->click('button[type="submit"]');

            expect($browser->script('return document.querySelector("#password").validity.valueMissing')[0])->toBeTrue();
        });
    });

    test('パスワード(確認)を未入力のまま送信しようとすると、ブラウザの必須入力チェックによって送信がブロックされること', function () {
        $this->browse(function (Browser $browser) {
            fillValidRegisterForm(visitRegisterPage($browser), uniqueRegisterEmail('no-confirmation'))
                ->clear('#password_confirmation')
                ->click('button[type="submit"]');

            expect($browser->script('return document.querySelector("#password_confirmation").validity.valueMissing')[0])->toBeTrue();
        });
    });
});

describe('送信中・送信後のフォームの状態', function () {
    // 「重複メールで必ず失敗する」送信を使うことで、ユーザーを新規作成せず、かつログイン状態にも
    // ならずに、送信中の見た目と送信後のフォームの状態だけを観測する。
    beforeEach(function () {
        $this->duplicateEmail = uniqueRegisterEmail('processing-duplicate');
        $this->createdEmails = [$this->duplicateEmail];
        User::factory()->create([
            'email' => $this->duplicateEmail,
            'password' => Hash::make(REGISTER_VALID_PASSWORD),
        ]);
    });

    test('フォーム送信中は「アカウントを作成」ボタンがdisabledになること', function () {
        $this->browse(function (Browser $browser) {
            fillValidRegisterForm(visitRegisterPage($browser), $this->duplicateEmail);

            $observed = $this->observedWhileSubmitting($browser, 'submit.disabled');

            expect($observed)->toBeTrue();
            $browser->waitForText(REGISTER_DUPLICATE_EMAIL_MESSAGE);
        });
    });

    test('フォーム送信中は各入力欄がdisabledになること', function () {
        $this->browse(function (Browser $browser) {
            fillValidRegisterForm(visitRegisterPage($browser), $this->duplicateEmail);

            $observed = $this->observedWhileSubmitting(
                $browser,
                '["#name", "#email", "#password", "#password_confirmation"].every((s) => document.querySelector(s).disabled)',
            );

            expect($observed)->toBeTrue();
            $browser->waitForText(REGISTER_DUPLICATE_EMAIL_MESSAGE);
        });
    });

    test('フォーム送信中はボタン内にローディングスピナーが表示されること', function () {
        $this->browse(function (Browser $browser) {
            fillValidRegisterForm(visitRegisterPage($browser), $this->duplicateEmail);

            $observed = $this->observedWhileSubmitting($browser, '!!submit.querySelector(".animate-spin")');

            expect($observed)->toBeTrue();
            $browser->waitForText(REGISTER_DUPLICATE_EMAIL_MESSAGE);
        });
    });

    test('送信が完了すると、ボタンと入力欄のdisabledが解除されること', function () {
        $this->browse(function (Browser $browser) {
            fillValidRegisterForm(visitRegisterPage($browser), $this->duplicateEmail)
                ->click('button[type="submit"]')
                ->waitForText(REGISTER_DUPLICATE_EMAIL_MESSAGE)
                ->assertEnabled('button[type="submit"]')
                ->assertEnabled('#name')
                ->assertEnabled('#email')
                ->assertEnabled('#password')
                ->assertEnabled('#password_confirmation');
        });
    });

    test('送信に失敗した場合、パスワード欄とパスワード(確認)欄がクリアされること', function () {
        $this->browse(function (Browser $browser) {
            // useForm の onFinish で reset('password', 'password_confirmation') している挙動。
            fillValidRegisterForm(visitRegisterPage($browser), $this->duplicateEmail)
                ->click('button[type="submit"]')
                ->waitForText(REGISTER_DUPLICATE_EMAIL_MESSAGE)
                ->assertInputValue('#password', '')
                ->assertInputValue('#password_confirmation', '');
        });
    });

    test('送信に失敗した場合、お名前欄とメールアドレス欄の入力内容は保持されたままであること', function () {
        $this->browse(function (Browser $browser) {
            fillValidRegisterForm(visitRegisterPage($browser), $this->duplicateEmail)
                ->click('button[type="submit"]')
                ->waitForText(REGISTER_DUPLICATE_EMAIL_MESSAGE)
                ->assertInputValue('#name', '山田 太郎')
                ->assertInputValue('#email', $this->duplicateEmail);
        });
    });
});

describe('登録の完了(画面遷移まで通しで確認)', function () {
    // 実DBへの作成・認証状態の検証は RegistrationTest.php 側。ここでは「ブラウザで実際に操作して
    // ダッシュボードまで到達できる」という、通しで動くことの最小限の確認に留める。
    test('有効な情報を入力して送信すると、ダッシュボードへ遷移すること', function () {
        $email = uniqueRegisterEmail('register-success-redirect');
        $this->createdEmails = [$email];

        $this->browse(function (Browser $browser) use ($email) {
            fillValidRegisterForm(visitRegisterPage($browser), $email)
                ->click('button[type="submit"]')
                ->waitForText('Welcome back,')
                ->assertPathIs('/dashboard')
                // 登録に成功するとログイン状態になる。/register は guest 限定なので、
                // 次のテストが登録画面を開けるようログアウトしておく。
                ->logout();
        });
    });
});
