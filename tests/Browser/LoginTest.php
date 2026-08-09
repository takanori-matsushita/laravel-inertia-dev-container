<?php

use App\Models\User;
use Laravel\Dusk\Browser;

/*
 * ログイン画面の**実ブラウザでしか観測できない挙動だけ**を検証する:
 * ネイティブのフォームバリデーション、送信中(processing)の見た目、送信後のフォームの状態。
 *
 * バックエンドの振る舞い(認証状態、リダイレクト先、バリデーションメッセージ、remember_tokenの
 * 発行、レートリミット、Inertiaのprops)は tests/Feature/Auth/AuthenticationTest.php で検証している。
 * 純粋な表示・ロジックは resources/js/pages/auth/login.test.tsx。
 */

const LOGIN_AUTH_FAILED_MESSAGE = 'メールアドレスまたはパスワードが正しくありません。';

/**
 * Duskは別プロセスで動いているアプリをHTTP越しに叩くため、RefreshDatabase によるロールバックが
 * 効かない(トランザクションを共有できない)。実アプリの開発用DBをそのまま使うので、テストで
 * 作ったユーザーはテストの成否にかかわらず必ず後片付けする。
 */
beforeEach(function () {
    $this->createdEmails = [];
});

afterEach(function () {
    User::whereIn('email', $this->createdEmails)->delete();
});

/** 毎回新しいメールアドレスを払い出し、ログイン失敗のレートリミットを他テストと共有しないようにする。 */
function uniqueLoginEmail(string $label): string
{
    return Str::lower(sprintf('%s-%s-%s@example.com', $label, now()->timestamp, Str::random(8)));
}

/** ログイン画面を開き、Reactのハイドレーションが終わって入力欄が現れるまで待つ。 */
function visitLoginPage(Browser $browser): Browser
{
    return $browser->visit('/login')->waitFor('#email');
}

describe('クライアント側の入力チェック(実ブラウザのフォームバリデーション)', function () {
    test('メールアドレスを未入力のまま送信しようとすると、ブラウザの必須入力チェックによって送信がブロックされること', function () {
        $this->browse(function (Browser $browser) {
            // 開発環境では両方の欄に初期値が入る(login.tsx の isLocal)ため、
            // 「空である前提」にせず対象の欄を明示的にクリアする。
            visitLoginPage($browser)
                ->clear('#email')
                ->type('#password', 'some-password')
                ->click('button[type="submit"]');

            expect($browser->script('return document.querySelector("#email").validity.valueMissing')[0])->toBeTrue();
            // クライアント側で止まっている = サーバーへの往復が起きていない。
            $browser->assertPathIs('/login');
        });
    });

    test('パスワードを未入力のまま送信しようとすると、ブラウザの必須入力チェックによって送信がブロックされること', function () {
        $this->browse(function (Browser $browser) {
            visitLoginPage($browser)
                ->type('#email', 'someone@example.com')
                ->clear('#password')
                ->click('button[type="submit"]');

            expect($browser->script('return document.querySelector("#password").validity.valueMissing')[0])->toBeTrue();
        });
    });
});

describe('送信中・送信後のフォームの状態', function () {
    test('フォーム送信中はログインボタンがdisabledになること', function () {
        $this->browse(function (Browser $browser) {
            visitLoginPage($browser)
                ->type('#email', uniqueLoginEmail('processing-disabled'))
                ->type('#password', 'wrong-password');

            $observed = $this->observedWhileSubmitting($browser, 'submit.disabled');

            expect($observed)->toBeTrue();
            $browser->waitForText(LOGIN_AUTH_FAILED_MESSAGE);
        });
    });

    test('フォーム送信中はログインボタン内にローディングスピナーが表示されること', function () {
        $this->browse(function (Browser $browser) {
            visitLoginPage($browser)
                ->type('#email', uniqueLoginEmail('processing-spinner'))
                ->type('#password', 'wrong-password');

            $observed = $this->observedWhileSubmitting($browser, '!!submit.querySelector(".animate-spin")');

            expect($observed)->toBeTrue();
            $browser->waitForText(LOGIN_AUTH_FAILED_MESSAGE);
        });
    });

    test('送信が完了するとログインボタンのdisabledが解除されること', function () {
        $this->browse(function (Browser $browser) {
            visitLoginPage($browser)
                ->type('#email', uniqueLoginEmail('processing-reenabled'))
                ->type('#password', 'wrong-password')
                ->click('button[type="submit"]')
                ->waitForText(LOGIN_AUTH_FAILED_MESSAGE)
                ->assertEnabled('button[type="submit"]');
        });
    });

    test('認証に失敗した場合、パスワード欄の入力内容がクリアされること', function () {
        $this->browse(function (Browser $browser) {
            // <Form resetOnError={['password']} />(login.tsx)による挙動。
            visitLoginPage($browser)
                ->type('#email', uniqueLoginEmail('clears-password'))
                ->type('#password', 'wrong-password')
                ->click('button[type="submit"]')
                ->waitForText(LOGIN_AUTH_FAILED_MESSAGE);

            // resetOnError は defaultValue に戻すため必ずしも空文字にはならない(開発環境では
            // isLocal の初期値に戻る)。ここで重要なのは入力したパスワードが消えていること。
            expect($browser->value('#password'))->not->toBe('wrong-password');
        });
    });

    test('認証に失敗した場合、メールアドレス欄の入力内容は保持されたままであること', function () {
        $email = uniqueLoginEmail('keeps-email');

        $this->browse(function (Browser $browser) use ($email) {
            visitLoginPage($browser)
                ->type('#email', $email)
                ->type('#password', 'wrong-password')
                ->click('button[type="submit"]')
                ->waitForText(LOGIN_AUTH_FAILED_MESSAGE)
                ->assertInputValue('#email', $email);
        });
    });

    test('認証に失敗した場合、ページ遷移は起こらずログイン画面に留まること', function () {
        $this->browse(function (Browser $browser) {
            visitLoginPage($browser)
                ->type('#email', uniqueLoginEmail('stays-on-page'))
                ->type('#password', 'wrong-password')
                ->click('button[type="submit"]')
                ->waitForText(LOGIN_AUTH_FAILED_MESSAGE)
                ->assertPathIs('/login');
        });
    });
});

describe('ログインの完了(画面遷移まで通しで確認)', function () {
    // 認証状態・remember_tokenの発行・リダイレクト先の検証は AuthenticationTest.php 側。
    // ここでは「ブラウザで実際に操作してダッシュボードまで到達できる」ことだけを確認する。
    test('正しいメールアドレスとパスワードを入力して送信すると、ダッシュボードへ遷移すること', function () {
        $email = uniqueLoginEmail('login-success-redirect');
        $this->createdEmails = [$email];
        User::factory()->create(['email' => $email, 'password' => Hash::make('correct-password')]);

        $this->browse(function (Browser $browser) use ($email) {
            visitLoginPage($browser)
                ->type('#email', $email)
                ->type('#password', 'correct-password')
                ->click('button[type="submit"]')
                ->waitForText('Welcome back,')
                ->assertPathIs('/dashboard')
                // /login は guest 限定。次のテストがログイン画面を開けるようログアウトしておく。
                ->logout();
        });
    });
});
