<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

/*
 * 会員登録のバックエンド側の振る舞い(HTTP・DB・認証状態・Inertiaのprops)を検証する。
 *
 * ブラウザ固有の挙動(ネイティブの必須入力チェック、送信中のdisabled表示など)は
 * resources/js/pages/auth/register.e2e.test.tsx を参照。
 */

/** 有効な登録内容。各テストは検証したい項目だけを上書きする。 */
function validRegistrationInput(array $overrides = []): array
{
    return [
        'name' => '山田 太郎',
        'email' => 'taro@example.com',
        'password' => 'valid-password123',
        'password_confirmation' => 'valid-password123',
        ...$overrides,
    ];
}

describe('会員登録ページの表示', function () {
    test('会員登録ページにアクセスした時、auth/registerコンポーネントが表示されること', function () {
        $response = $this->get('/register');

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('auth/register'));
    });
});

describe('会員登録の成功', function () {
    test('有効な情報で登録した時、ダッシュボードへリダイレクトされること', function () {
        $response = $this->post('/register', validRegistrationInput());

        $response->assertRedirect(route('dashboard', absolute: false));
    });

    test('登録に成功した時、入力した内容のユーザーがデータベースに作成されること', function () {
        $this->post('/register', validRegistrationInput());

        $user = User::sole();
        expect($user->name)->toBe('山田 太郎');
        expect($user->email)->toBe('taro@example.com');
    });

    test('登録に成功した時、パスワードは平文ではなくハッシュ化されて保存されること', function () {
        $this->post('/register', validRegistrationInput());

        $user = User::sole();
        expect($user->password)->not->toBe('valid-password123');
        expect(Hash::check('valid-password123', $user->password))->toBeTrue();
    });

    test('登録に成功した時、そのままログイン済みの状態になること', function () {
        $this->post('/register', validRegistrationInput());

        $this->assertAuthenticatedAs(User::sole());
    });
});

describe('会員登録のバリデーション', function () {
    test('既に登録済みのメールアドレスで登録した時、重複エラーになりユーザーが増えないこと', function () {
        User::factory()->create(['email' => 'taro@example.com']);

        $response = $this->post('/register', validRegistrationInput());

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        expect(User::count())->toBe(1);
    });

    test('パスワードと確認用パスワードが一致しない時、エラーになりユーザーが作成されないこと', function () {
        $response = $this->post('/register', validRegistrationInput([
            'password_confirmation' => 'different-password123',
        ]));

        $response->assertSessionHasErrors('password');
        $this->assertGuest();
        expect(User::count())->toBe(0);
    });

    test('パスワードが8文字未満の時、エラーになりユーザーが作成されないこと', function () {
        $response = $this->post('/register', validRegistrationInput([
            'password' => 'short',
            'password_confirmation' => 'short',
        ]));

        $response->assertSessionHasErrors('password');
        expect(User::count())->toBe(0);
    });

    test('メールアドレスの形式が不正な時、エラーになりユーザーが作成されないこと', function () {
        $response = $this->post('/register', validRegistrationInput(['email' => 'not-an-email']));

        $response->assertSessionHasErrors('email');
        expect(User::count())->toBe(0);
    });

    test('メールアドレスに大文字が含まれる時、エラーになりユーザーが作成されないこと', function () {
        // RegisteredUserController の 'lowercase' ルールによる制約。
        $response = $this->post('/register', validRegistrationInput(['email' => 'Taro@Example.com']));

        $response->assertSessionHasErrors('email');
        expect(User::count())->toBe(0);
    });

    test('必須項目が未入力の時、それぞれの項目にエラーが出てユーザーが作成されないこと', function () {
        $response = $this->post('/register', []);

        $response->assertSessionHasErrors(['name', 'email', 'password']);
        expect(User::count())->toBe(0);
    });

    test('バリデーションエラーのメッセージが日本語で返されること', function () {
        // lang/ja の翻訳ファイルが実際に適用されているかの確認(APP_LOCALE=ja)。
        $response = $this->post('/register', []);

        $response->assertSessionHasErrors([
            'name' => '氏名は必須項目です。',
            'email' => 'メールアドレスは必須項目です。',
            'password' => 'パスワードは必須項目です。',
        ]);
    });
});
