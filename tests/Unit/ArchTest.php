<?php

/*
 * レイヤー間の依存の向きを機械的に強制する。
 *
 * このプロジェクトは「Eloquent中心のオニオン」を採る。各層は Eloquent(App\Models)を
 * 自由に使ってよい代わりに、**層をまたぐ依存の向き**だけは厳格に守る:
 *
 *     Http ──▶ Application ──▶ Domain ◀── Infrastructure
 *                                  │
 *                              (Repositories はここに interface を置き、
 *                               Infrastructure が実装する = 依存性の逆転)
 *
 * 内側(Domain)は外側(Http / Application / Infrastructure)を一切知らない。
 * ここを文章のルールだけに頼ると必ず破られるため、テストとして強制する。
 *
 * 注意: 空の名前空間でもこれらのアサーションは成立する(まだ実装が無い段階でも落ちない)。
 */

arch('Domain層は外側のどの層にも依存しないこと')
    ->expect('App\Domain')
    ->not->toUse(['App\Http', 'App\Application', 'App\Infrastructure', 'App\Providers']);

arch('Application層はHttpとInfrastructureに依存しないこと')
    // ユースケースは Domain\...\Repositories の interface に依存し、
    // 実装(Infrastructure)はサービスコンテナ経由で注入される。
    ->expect('App\Application')
    ->not->toUse(['App\Http', 'App\Infrastructure']);

arch('Infrastructure層はHttpとApplicationに依存しないこと')
    ->expect('App\Infrastructure')
    ->not->toUse(['App\Http', 'App\Application']);

arch('Eloquentモデルは上位の層に依存しないこと')
    ->expect('App\Models')
    ->not->toUse(['App\Http', 'App\Application', 'App\Infrastructure']);

arch('デバッグ用の出力をコミットしないこと')
    // `expect([...])->not->toBeUsed()` でも同じ検査ができるが、そちらはPest内部が
    // PHP 8.5で非推奨の ReflectionProperty::setAccessible() を踏んで警告を出すため、
    // 警告の出ない `toUse` 形式で書いている。
    ->expect('App')
    ->not->toUse(['dd', 'dump', 'ray', 'var_dump', 'print_r']);
