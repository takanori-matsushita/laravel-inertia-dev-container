import { describe, expect, it } from 'bun:test';
import { fireEvent, screen } from '@testing-library/react';
import Login from '@/pages/auth/login';
import { renderInertiaPage } from '@/test-utils/inertia';
import { Ziggy } from '@/test-utils/ziggy';

// Pure display/logic assertions for the Login page — no form submission, no real backend, no
// navigation. Anything that submits or expects real navigation/backend behavior belongs in
// tests/Browser/LoginTest.php (Dusk) or tests/Feature/Auth/AuthenticationTest.php (Pest).
// See resources/js/CLAUDE.md for the full breakdown.

describe('Login(表示・ロジック)', () => {
    describe('初期表示', () => {
        it('メールアドレス入力欄・パスワード入力欄・「ログイン状態を保持する」チェックボックス・ログインボタンが表示されること', () => {
            renderInertiaPage(Login, { canResetPassword: true, isLocal: false }, 'auth/login');

            expect(screen.getByLabelText('メールアドレス')).toBeInTheDocument();
            expect(screen.getByLabelText('パスワード')).toBeInTheDocument();
            expect(screen.getByRole('checkbox', { name: 'ログイン状態を保持する' })).toBeInTheDocument();
            expect(screen.getByRole('button', { name: 'ログイン' })).toBeInTheDocument();
        });

        it('canResetPasswordがtrueの時、「パスワードをお忘れですか?」リンクが表示されること', () => {
            renderInertiaPage(Login, { canResetPassword: true, isLocal: false }, 'auth/login');

            expect(screen.getByRole('link', { name: 'パスワードをお忘れですか?' })).toBeInTheDocument();
        });

        it('canResetPasswordがfalseの時、「パスワードをお忘れですか?」リンクが表示されないこと', () => {
            // Not reachable via the real backend (the route is always registered in this app), so
            // only a component-level test can exercise this branch — see login.test.tsx's history.
            renderInertiaPage(Login, { canResetPassword: false, isLocal: false }, 'auth/login');

            expect(screen.queryByRole('link', { name: 'パスワードをお忘れですか?' })).not.toBeInTheDocument();
        });

        it('「新規登録」ページへのリンクが表示されること', () => {
            renderInertiaPage(Login, { canResetPassword: true, isLocal: false }, 'auth/login');

            expect(screen.getByRole('link', { name: '新規登録' })).toBeInTheDocument();
        });

        it('statusプロパティが渡された時、その文言がステータスメッセージとして表示されること', () => {
            renderInertiaPage(Login, { canResetPassword: true, isLocal: false, status: 'パスワードを再設定しました。' }, 'auth/login');

            expect(screen.getByText('パスワードを再設定しました。')).toBeInTheDocument();
        });

        it('statusプロパティが渡されない時、ステータスメッセージ領域が表示されないこと', () => {
            renderInertiaPage(Login, { canResetPassword: true, isLocal: false }, 'auth/login');

            expect(screen.queryByText('パスワードを再設定しました。')).not.toBeInTheDocument();
        });
    });

    describe('ログイン状態を保持する(remember)チェックボックス', () => {
        it('初期状態ではチェックが入っていないこと', () => {
            const { container } = renderInertiaPage(Login, { canResetPassword: true, isLocal: false }, 'auth/login');

            const rememberInput = container.querySelector<HTMLInputElement>('input[name="remember"]');
            expect(rememberInput?.checked).not.toBe(true);
        });

        it('クリックするとチェックが入ること', () => {
            const { container } = renderInertiaPage(Login, { canResetPassword: true, isLocal: false }, 'auth/login');

            fireEvent.click(screen.getByRole('checkbox', { name: 'ログイン状態を保持する' }));

            const rememberInput = container.querySelector<HTMLInputElement>('input[name="remember"]');
            expect(rememberInput?.checked).toBe(true);
        });
    });

    describe('画面遷移リンク', () => {
        it('「パスワードをお忘れですか?」リンクのhrefがパスワード再設定リクエストページのURLになっていること', () => {
            renderInertiaPage(Login, { canResetPassword: true, isLocal: false }, 'auth/login');

            const link = screen.getByRole('link', { name: 'パスワードをお忘れですか?' });
            // `toHaveAttribute` from @testing-library/jest-dom isn't compatible with bun:test's
            // `expect()` (throws internally) — compare the raw attribute instead.
            expect(link.getAttribute('href')).toBe(`${Ziggy.url}/forgot-password`);
        });

        it('「新規登録」リンクのhrefが会員登録ページのURLになっていること', () => {
            renderInertiaPage(Login, { canResetPassword: true, isLocal: false }, 'auth/login');

            const link = screen.getByRole('link', { name: '新規登録' });
            expect(link.getAttribute('href')).toBe(`${Ziggy.url}/register`);
        });
    });
});
