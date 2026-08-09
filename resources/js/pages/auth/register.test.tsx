import { describe, expect, it } from 'bun:test';
import { fireEvent, screen } from '@testing-library/react';
import Register from '@/pages/auth/register';
import { renderInertiaPage } from '@/test-utils/inertia';
import { Ziggy } from '@/test-utils/ziggy';

// 表示・ロジックのみ(happy-dom + testing-library)。実際の送信・遷移を伴うものは
// tests/Browser/RegisterTest.php(Dusk)、バックエンドの振る舞いは
// tests/Feature/Auth/RegistrationTest.php(Pest)を参照。
// 使い分けは resources/js/CLAUDE.md「0. テストをどの層に置くか」。

function renderRegister() {
    return renderInertiaPage(Register, {}, 'auth/register');
}

describe('Register(表示・ロジック)', () => {
    describe('初期表示', () => {
        it('お名前・メールアドレス・パスワード・パスワード(確認)の入力欄と「アカウントを作成」ボタンが表示されること', () => {
            renderRegister();

            expect(screen.getByLabelText('お名前')).toBeInTheDocument();
            expect(screen.getByLabelText('メールアドレス')).toBeInTheDocument();
            expect(screen.getByLabelText('パスワード')).toBeInTheDocument();
            expect(screen.getByLabelText('パスワード(確認)')).toBeInTheDocument();
            expect(screen.getByRole('button', { name: 'アカウントを作成' })).toBeInTheDocument();
        });

        it('「ログイン」ページへのリンクが表示されること', () => {
            renderRegister();

            expect(screen.getByRole('link', { name: 'ログイン' })).toBeInTheDocument();
        });
    });

    describe('入力', () => {
        // `<Form>` 配下の非制御コンポーネントとして、入力した値が実際にフィールドへ反映されるか
        it('お名前欄に入力した値が反映されること', () => {
            renderRegister();

            fireEvent.change(screen.getByLabelText('お名前'), { target: { value: '山田 太郎' } });

            expect((screen.getByLabelText('お名前') as HTMLInputElement).value).toBe('山田 太郎');
        });

        it('メールアドレス欄に入力した値が反映されること', () => {
            renderRegister();

            fireEvent.change(screen.getByLabelText('メールアドレス'), { target: { value: 'taro@example.com' } });

            expect((screen.getByLabelText('メールアドレス') as HTMLInputElement).value).toBe('taro@example.com');
        });

        it('パスワード欄に入力した値が反映されること', () => {
            renderRegister();

            fireEvent.change(screen.getByLabelText('パスワード'), { target: { value: 'secret-password' } });

            expect((screen.getByLabelText('パスワード') as HTMLInputElement).value).toBe('secret-password');
        });

        it('パスワード(確認)欄に入力した値が反映されること', () => {
            renderRegister();

            fireEvent.change(screen.getByLabelText('パスワード(確認)'), { target: { value: 'secret-password' } });

            expect((screen.getByLabelText('パスワード(確認)') as HTMLInputElement).value).toBe('secret-password');
        });
    });

    describe('画面遷移リンク', () => {
        it('「ログイン」リンクのhrefがログインページのURLになっていること', () => {
            renderRegister();

            // `toHaveAttribute` from @testing-library/jest-dom isn't compatible with bun:test's
            // `expect()` (throws internally) — compare the raw attribute instead.
            expect(screen.getByRole('link', { name: 'ログイン' }).getAttribute('href')).toBe(`${Ziggy.url}/login`);
        });
    });
});
