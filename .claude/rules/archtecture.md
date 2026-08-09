---
description: アーキテクチャのルール（オニオン）
globs: ["app/Domain/**", "app/Application/**", "app/Infrastructure/**", "database/seeders//**"]
---

# 請求ドメイン

## レイヤー構成

このプロジェクトは **Eloquent中心のオニオン** を採る。各層は Eloquent(`App\Models`)を自由に使ってよい代わりに、**層をまたぐ依存の向き**だけを厳格に守る。

```
Http ──▶ Application ──▶ Domain ◀── Infrastructure
                            │
                    Repositories に interface を置き、
                    Infrastructure が実装する(依存性の逆転)
```

example
```
app/
  Domain/**/
    Entities/       ビジネスオブジェクト
    ValueObjects/   Units, TimeCategory, ServiceMinutes, MonthlyCap, BillableDay
    Repositories/   データアクセスの抽象(interface)
    Services/       BasicRewardCalculator（サービス種別ごとの実装）
                    AdditionRule 実装（加算1つにつき1クラス）
                    RewardCategoryResolver（医ケア判定スコア・重心該当 → 報酬区分）
  Application/Usecases/        ユースケース(トランザクション境界・イベント発行)
  Infrastructure/Repositories/  Repository の実装(Eloquent)
  Models/                       Eloquentモデル(DBマッピング)
```

**内側(Domain)は外側(Http / Application / Infrastructure)を一切知らない。** これは `tests/Unit/ArchTest.php` のアーキテクチャテストで機械的に強制されており、破るとテストが落ちる。層を追加・変更したらそちらも更新すること。

## AdditionRule

新しい加算はクラスを1つ足す。既存を書き換えない。

```php
interface AdditionRule {
    public function code(): string;
    public function isApplicable(BillingContext $ctx): bool;
    public function units(BillingContext $ctx): int;
    public function exclusionGroup(): ?string;
    public function effectivePeriod(): Period;
}
```

`addition_master` が持つのは 単位数・算定単位・適用期間・排他グループ だけ。
**要件の判定ロジックをマスタのJSONやDSLで表現しない。** 自作言語になる。

## テスト

- 単位数を変えるPRには必ず回帰テストを追加する
- 正解データは Lim の実データを手計算したもの(`tests/Fixtures/`)
- DBを必要としない判定・計算(ValueObjects / Services)は `tests/Unit` に置く。Laravelを起動しないため高速で、モックすべき協力者も存在しない
- Repository やユースケースを含む検証は `tests/Feature`(実DB + `RefreshDatabase`)
- 返戻・過誤・月遅れ請求を後回しにしない。正常系だけの請求は現場で使えない

