# MyShop：Ashwind Chronicle のアクティベーション

MyShop プラグイン（`https://www.happa.bz/myshop/`、PayPal での支援と支援トークンの発行）のうち、
ゲームのアクティベーション（2026-11-16 追加）の部分だけをこのディレクトリで管理する。
MyShop の本体（`functions.inc`、`index.php` など）はまだ取り込んでいない。

| ファイル | サーバー上の配置先 |
|---|---|
| `plugins/myshop/activation.inc` | `plugins/myshop/activation.inc` |
| `public_html/myshop/activate.php` | `public_html/myshop/activate.php` |
| `tools/new-activation-key.cs` | 配置しない（署名鍵を作る時だけ使う） |
| `tests/activation.php` | 配置しない |

## 仕組み

- ゲームは 364 日目より後の 0 時へ進む前に、PC が有効化されているかを確かめる（`T-Miyaoka/AshwindChronicle` の
  `Services/SupportActivationService.cs`）。有効化されていなければ、支援トークンの入力を求める。
- `POST /myshop/activate.php`、本文 `{"token": "<支援トークン>", "installation_id": "<64桁の16進>"}`。
  トークンの SHA-256 が `myshop_support_token` にあり `revoked=0` なら、`200 {"status":"activated","certificate":{...}}`。
  - 証明は `version`・`token_ref`（トークンのハッシュから作る別の参照）・`installation_id`・`issued_at` と、
    `MyShop_activation_payload` の文字列への ECDSA P-256（SHA-256、DER）の署名。ゲームは埋め込んだ公開鍵で検証する。
  - 失敗：`400 invalid_request`、`403 invalid_token`、`413`、`429 rate_limited`（同じアドレスから 1 時間に 20 回まで）、`503 unavailable`。
- 1 つのトークンで有効化できる台数に制限は無い（利用者の決定 2026-11-16）。トークンそのものは保存も記録もしない。
- 秘密鍵：`<site>\data\myshop\activation-signing-key.pem`（public_html の外。リポジトリに入れない）。
  2026-11-16 に `tools/new-activation-key.cs` で作成（`dotnet run new-activation-key.cs -- <site>\data <公開鍵の出力先>`、既存の鍵は上書きしない）。
  鍵を作り直したらゲームの `SupportActivationService.ProductionPublicKey` も替える（それまでに発行した証明は無効になる）。
- 回数制限の記録：`<site>\data\myshop\activation-rate\`（アドレスのハッシュと回数だけ）。

## テスト

`php -n -d extension=openssl myshop/tests/activation.php`（リポジトリのルートから）。`--fixture` を付けると、
ゲームの試験（`SupportActivationServiceTests`）に使う公開鍵と証明を出力する。
