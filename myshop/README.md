# MyShop：Ashwind Chronicle のアクティベーション

MyShop プラグイン（`https://www.happa.bz/myshop/`、PayPal での支援と支援トークンの発行）のうち、
ゲームのアクティベーション（2026-11-16 追加）の部分だけをこのディレクトリで管理する。
MyShop の本体のうち `plugins/myshop/functions.inc` は 2026-11-16 に取り込んだ（テスト用トークンの応援コメントのため）。
`index.php`、`config.php`、言語・テンプレートなどはまだ取り込んでいない。

| ファイル | サーバー上の配置先 |
|---|---|
| `plugins/myshop/activation.inc` | `plugins/myshop/activation.inc` |
| `public_html/myshop/activate.php` | `public_html/myshop/activate.php` |
| `plugins/myshop/functions.inc` | `plugins/myshop/functions.inc` |
| `plugins/myshop/activation-test-tokens.inc` | `plugins/myshop/activation-test-tokens.inc` |
| `public_html/admin/plugins/myshop/activation-test-tokens.php` | `public_html/admin/plugins/myshop/activation-test-tokens.php` |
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
- テスト用トークン（2026-11-16 追加）：管理画面 `https://www.happa.bz/admin/plugins/myshop/activation-test-tokens.php`（MyShop の管理権限 `myshop.admin`）で、
  用途と有効日数（1〜365 日、既定 30 日）を入れて払い出す。形は支援トークンと同じで、ゲームでそのまま使える。
  払い出したトークンは一度だけ表示し、保存するのは SHA-256 だけ。表は `<prefix>myshop_activation_test_token`
  （画面を初めて開いた時に作る。列が足りなければ追加する）。
  「応援コメントの投稿も許可する」を選ぶと、表示の装飾のプラン（ライト〜スポンサー）を付けて、支援トークンの表
  （`myshop_support_token`）にも注文番号 `TEST-…`・商品 `test` で登録し、ホームページの応援コメント欄から投稿できる。
  テスト用の注文のコメントは MyShop の管理者（`myshop.admin`）にだけ「テスト・管理者にだけ表示」と付けて表示し、一般の訪問者には出さない
  （`functions.inc` の `MyShop_supporter_messages_html`）。投稿できるのはテスト用トークンが有効な間だけ（`MyShop_support_comment_save`）。
  失効させると注文も失効し、コメントは表示されなくなる。有効化の照合では `TEST-` の注文を支援トークンとして扱わず、テスト用トークンの表（期限つき）で判定する。
  一覧で失効でき、期限切れ・失効したトークンは以後の有効化に使えない（有効化済みの PC は有効のまま）。
  `activate.php` は支援トークンの表、次にテスト用トークンの表の順に照合する。
- 秘密鍵：`<site>\data\myshop\activation-signing-key.pem`（public_html の外。リポジトリに入れない）。
  2026-11-16 に `tools/new-activation-key.cs` で作成（`dotnet run new-activation-key.cs -- <site>\data <公開鍵の出力先>`、既存の鍵は上書きしない）。
  鍵を作り直したらゲームの `SupportActivationService.ProductionPublicKey` も替える（それまでに発行した証明は無効になる）。
- 回数制限の記録：`<site>\data\myshop\activation-rate\`（アドレスのハッシュと回数だけ）。

## テスト

`php -n -d extension=openssl myshop/tests/activation.php`、
`php -n -d extension=pdo_sqlite -d extension=mbstring -d extension=openssl myshop/tests/activation-test-tokens.php`（リポジトリのルートから）。`--fixture` を付けると、
ゲームの試験（`SupportActivationServiceTests`）に使う公開鍵と証明を出力する。
