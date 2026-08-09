<?php

/*
 * Unit配下は、Laravelのアプリケーション起動やDBを必要としない純粋なテストを置く場所。
 * (アプリケーションのコンテナが必要なテストは tests/Feature/ 側に置くこと)
 */

test('サンプル: Unitテストが実行できること', function () {
    expect(true)->toBeTrue();
});
