<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;

/*
 * メールアドレス確認のバックエンド側の振る舞いを検証する。
 *
 * 注意: App\Models\User はまだ MustVerifyEmail を実装していない(コメントアウトされている)ため、
 * 実運用ではこのフローに到達しない。ルート自体は routes/auth.php に定義されており動作するので、
 * 将来 MustVerifyEmail を有効化した時に備えて検証だけは維持している。
 */

describe('メールアドレス確認ページの表示', function () {
    test('未確認のユーザーがアクセスした時、auth/verify-emailコンポーネントが表示されること', function () {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('auth/verify-email'));
    });

    test('未認証のままアクセスした時、ログインページへリダイレクトされること', function () {
        $response = $this->get('/verify-email');

        $response->assertRedirect('/login');
    });
});

describe('メールアドレスの確認', function () {
    test('正しい署名付きURLにアクセスした時、確認済みになりダッシュボードへリダイレクトされること', function () {
        $user = User::factory()->unverified()->create();
        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );
        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    });

    test('ハッシュが誤っている時、確認済みにならないこと', function () {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );
        $this->actingAs($user)->get($verificationUrl);

        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    });

    test('署名のないURLにアクセスした時、確認済みにならないこと', function () {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/verify-email/'.$user->id.'/'.sha1($user->email));

        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    });
});

describe('確認メールの再送', function () {
    test('未確認のユーザーが再送を要求した時、直前のページへリダイレクトされること', function () {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->post('/email/verification-notification');

        $response->assertRedirect();
    });

    test('未認証のまま再送を要求した時、ログインページへリダイレクトされること', function () {
        $response = $this->post('/email/verification-notification');

        $response->assertRedirect('/login');
    });
});
