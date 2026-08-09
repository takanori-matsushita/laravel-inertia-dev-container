<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\DuskTestCase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case (Feature)
|--------------------------------------------------------------------------
|
| Feature配下のテストは Laravel のアプリケーションを起動する必要があるため、
| Tests\TestCase(ここに getJsonAsToken などの共通ヘルパーがある)を継承させる。
| あわせて RefreshDatabase を有効にし、各テストの後にDBを自動でロールバックさせる
| ことで、テスト間の完全な独立性(Test Isolation)を保証する。
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Test Case (Browser / Dusk)
|--------------------------------------------------------------------------
|
| Browser配下は実ブラウザを操作するE2Eテスト。別プロセスで動いているアプリへ
| HTTP経由でアクセスするため RefreshDatabase は使えない(トランザクションを共有
| できない)。テストデータは各テストで作成し、後片付けまで責任を持つこと。
|
*/

pest()->extend(DuskTestCase::class)
    ->in('Browser');

/*
|--------------------------------------------------------------------------
| Test Case (Unit)
|--------------------------------------------------------------------------
|
| Unit配下はアプリケーションの起動やDBを必要としない純粋なテストを置く場所。
| Laravelのコンテナが要るテストは Feature 側に置くこと。
|
*/
