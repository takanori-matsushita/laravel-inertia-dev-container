<?php

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Collection;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;

abstract class DuskTestCase extends BaseTestCase
{
    /**
     * Prepare for Dusk test execution.
     *
     * 既定の実装は Sail 環境(LARAVEL_SAIL=1)では ChromeDriver を起動せず、別立ての selenium
     * コンテナへ繋ぎにいく。このプロジェクトは selenium サービスを持たず、appコンテナ内で
     * ChromeDriver を直接動かすため、Sail 判定に関係なく常に起動する。
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        static::startChromeDriver(['--port=9515']);
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)
            // このコンテナには Chrome/Chromium が入っていないため、Playwright が
            // node_modules 配下へ取得したバイナリを使う(`bunx playwright install chromium`)。
            ->setBinary(static::chromeBinaryPath())
            ->addArguments(collect([
                $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=1920,1080',
                '--disable-search-engine-choice-screen',
                '--disable-smooth-scrolling',
                // Docker 既定の /dev/shm は 64MB しかなく、Chrome が動作中にクラッシュする。
                // 共有メモリの代わりに /tmp を使わせる。
                '--disable-dev-shm-usage',
                // コンテナ内では user namespace が使えないためサンドボックスを無効化する。
                '--no-sandbox',
            ])->unless($this->hasHeadlessDisabled(), function (Collection $items) {
                return $items->merge([
                    '--disable-gpu',
                    '--headless=new',
                ]);
            })->all());

        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $options
            )
        );
    }

    /**
     * 送信ボタンを押し、リクエストが飛んでいる間に `$probe`(真偽を返すJS式)が一度でも成立したかを返す。
     *
     * 送信中(processing)の状態は一瞬しか現れない。実測ではバリデーションエラーで返ってくる場合
     * わずか60ms程度しか続かず、Duskの `waitUntilDisabled` / `waitFor`(既定100ms間隔のポーリング)
     * では構造的に取りこぼす。そこでクリック前にブラウザ内へ監視を仕込み、5ms間隔で観測することで
     * 「一度でもその状態になったか」を取りこぼしなく判定する。
     *
     * @param  string  $probe  ブラウザ内で評価する真偽値のJS式(例: `btn.disabled`)
     */
    protected function observedWhileSubmitting(
        Browser $browser,
        string $probe,
        string $submitSelector = 'button[type="submit"]',
        int $timeoutMs = 5000,
    ): bool {
        $script = sprintf(
            <<<'JS'
            const submit = document.querySelector(%s);
            submit.click();
            return new Promise((resolve) => {
                const start = performance.now();
                let observed = false;
                const timer = setInterval(() => {
                    try {
                        if (%s) { observed = true; }
                    } catch (e) {
                        // 要素がまだ/もう無い瞬間は無視して観測を続ける
                    }
                    if (observed || performance.now() - start > %d) {
                        clearInterval(timer);
                        resolve(observed);
                    }
                }, 5);
            });
            JS,
            json_encode($submitSelector),
            $probe,
            $timeoutMs,
        );

        return (bool) $browser->script($script)[0];
    }

    /** Playwright が取得した Chromium の実行ファイルパスを解決する。 */
    protected static function chromeBinaryPath(): string
    {
        $matches = glob(base_path('node_modules/playwright-core/.local-browsers/chromium-*/chrome-linux64/chrome'));

        if (empty($matches)) {
            throw new RuntimeException(
                'Chromium が見つかりません。`bunx playwright install chromium` を実行してください。'
            );
        }

        return $matches[0];
    }
}
