# Cross-Post（外部連携、Geeklog 2.2.2）

公開中の開発者ブログ記事（トピック `Blog_ja` / `Blog_en`）と技術ブログ記事（トピック `Tech_ja`、日本語のみ）から、Bluesky・Mastodon・Qiita・Zenn・itch.io devlog・Reddit
向けの下書きを作るプラグインです。どの連携先も **下書き → 管理画面で確認・編集 → 明示的な送信** の順で、自動では投稿しません。

| 連携先 | 送り方 | 送る記事 |
|---|---|---|
| Bluesky | API（AT Protocol）。画像付き1投稿 | 選んだ記事すべて（日英なら1投稿に両方のURL） |
| Mastodon | API。画像付き1投稿 | 選んだ記事すべて |
| Qiita | API。**限定共有**で作成し、後で別に「公開する」 | 日本語の記事（無ければ英語） |
| Zenn | GitHub 連携。連携リポジトリへ `articles/<slug>.md` を **published: false** でコミットし、後で別に「公開する」 | 日本語の記事（無ければ英語） |
| itch.io devlog | 下書きだけ（英語のタイトルと短い本文） | 英語の記事（無ければ日本語）。技術ブログの記事には使わない |
| Reddit | 下書きだけ（r/4Xgaming 向けのタイトルと本文） | 英語の記事（無ければ日本語）。技術ブログの記事には使わない |

X への告知は従来どおり X-Post（`xpost/`）で行います。このプラグインは X-Post のデータ・設定を読み書きしません。

## 配置とインストール

1. `Deploy-Crosspost.ps1 -GeeklogRoot Y:\geeklog\2_2_2` を実行します。変更するのは `plugins/crosspost` と
   `public_html/admin/plugins/crosspost` だけです。既存の同名ファイルは `C:\Share\Claude\work\crosspost\backups\<日時>` へ
   保存し、配置後に SHA-256 を照合します。`data\crosspost`（認証情報・下書き・履歴）はコピーも変更もしません。
2. Geeklog へ Root 管理者でログインし、管理者メニューの「プラグイン」で **Cross-Post / crosspost** をインストールします。
   テーブル・グループ・権限は追加しません（コンフィギュレーションには接続設定の入口だけを登録します）。管理者メニューに「外部連携」（英語表示では
   「Cross-Post」）が現れます。画面の直接 URL は `https://www.happa.bz/admin/plugins/crosspost/index.php` です。
3. コンフィギュレーションの「Cross-Post（外部連携）」で各連携先の認証情報を保存し、「接続確認」を押します（下記）。設定の無い連携先も下書きは
   作れますが、送信ボタンは押せません。

アンインストールしても `data\crosspost` は残します（重複送信の防止記録を失わないため）。

## 保存先と権限

保存先は Geeklog の `path_data` の下の `crosspost` フォルダです（`public_html` の中を指している場合は動作を止めます）。

| ファイル | 内容 |
|---|---|
| `credentials.json` | 接続設定（秘密値を含む） |
| `drafts.json` | 下書き（記事の組ごとに、連携先ごとの本文） |
| `history.json` | 送信・手動記録の履歴（重複送信の防止に使う） |
| `confirm-key.json` | 送信確認情報の署名キー |
| `*.lock` | 同時実行の防止 |

PHP の実行アカウントとサーバー管理者だけが読み書きできるよう、`data\crosspost` の NTFS 権限を設定してください
（PHP の `chmod` では Windows の ACL を保証できません）。

## 接続設定（Root のみ）

接続設定は Geeklog の「コンフィギュレーション → Cross-Post（外部連携）」にあり、Bluesky・Mastodon・Qiita・Zenn（GitHub連携）の
タブごとに独立したフォームがあります（CSRF 確認あり。外部連携の管理画面の「接続設定（コンフィギュレーション）」からも開けます）。
各タブは `admin/plugins/crosspost/settings.php?embedded=1&target=<連携先>` を Shadow DOM に読み込んだもので、
Geeklog の設定フォームには加わらず、Geeklog の設定テーブルには画面の入口（タブ・項目の行）だけを登録します。
入口はプラグインのインストール時、又は Root がコンフィギュレーション画面を開いた時に、無い行だけを追加します。秘密値は画面に出さず、保存済みの欄は
伏字のプレースホルダーだけを表示します。秘密値の欄を空欄のまま保存すると以前の値を保ちます。「接続確認」は保存済みの
設定でアカウント情報を読むだけで、投稿はしません。秘密値はチャットやソースに貼らず、この画面で入力してください。

- **Bluesky**: ハンドル（例 `example.bsky.social`）とアプリパスワード（Bluesky の「設定 → プライバシーとセキュリティ →
  アプリパスワード」で作成。アカウントのパスワードは使わない）。PDS の URL は空欄なら `https://bsky.social`。
  接続確認は `com.atproto.server.createSession` と `app.bsky.actor.getProfile`。
- **Mastodon**: インスタンスの URL（`https://ホスト名`、パスなし）とアクセストークン（インスタンスの「設定 → 開発 →
  新規アプリ」でスコープ `write:statuses` と `write:media` を付けて作成）。接続確認は
  `GET /api/v1/accounts/verify_credentials`（`read:accounts` を含む `read` スコープが要る場合があります）。
- **Zenn（GitHub 連携）**: Zenn の「GitHub からのデプロイ」で連携したリポジトリ（`所有者/名前`）、デプロイするブランチ
  （空欄で `main`）、Zenn のユーザー名（`zenn.dev/` の後ろ）、GitHub の fine-grained personal access token（Repository access は
  そのリポジトリだけ、Permissions は Contents: Read and write。Metadata: Read は自動で付きます）。接続確認は
  `GET /repos/{所有者}/{名前}`（書き込み権限の有無も確かめる）と `GET /repos/{所有者}/{名前}/branches/{ブランチ}` で、何も書きません。
  リポジトリは Zenn の形式（`articles/`・`books/` フォルダ）にしてください。
- **Qiita**: アクセストークン（Qiita の「設定 → アプリケーション → 個人用アクセストークン」でスコープ `write_qiita` と
  `read_qiita` を付けて発行）。接続確認は `GET /api/v2/authenticated_user`、公開の前に記事を読むため `read_qiita` も
  付けてください。

## 使い方

1. 「記事を選ぶ」で記事を選びます（`Blog_ja`・`Blog_en`・`Tech_ja` の新しい順に60件、タイトル・記事IDで検索も可。技術ブログの記事には
   「［技術］」が付きます）。下書き・予約・非公開の記事は出ません。
   1件だけ選んで「対になる日英の記事も含める」にチェックすると、`…_ja` ⇔ `…_en` の公開中の記事も組にします。
   2件選ぶ時は日本語と英語を1件ずつにします。技術ブログの記事は1件だけで選びます（日英の組はなく、チェックは無視します）。
2. 「下書きを作る」で6つの連携先の下書きを作ります。同じ記事を含む下書きが既にある時は作りません（作り直す時は
   その下書きを削除してから）。下書きの元にするのは次の内容です。
   - タイトル（HTML をテキストにしたもの）と正規 URL `https://www.happa.bz/article.php?story=<sid>`
   - 説明: 記事の導入文（intro）からタグを除いたもの。構想記事の注意書き（`これから開発したい内容を紹介する構想の記事です`
     を含む段落、`This is a development plan` で始まる段落）、`<em>…</em>` だけの段落（画像の説明）、`[imageN]` は除きます。
   - 最初の画像 `images/articles/<sid>_1.<拡張子>`（あれば）
3. 下書きを編集して「保存」します。API の連携先は「保存して送信内容を確認」で、その時点の本文・画像・送信先を確認画面に
   出します。確認画面の「送信」で初めて1回だけ送信します。確認情報は利用者・下書きの内容・接続設定に署名で結び付け、
   20分で期限切れになります。確認後に下書きや設定を変えた場合は確認し直しです。送信直前に記事が公開中かを DB から
   読み直します。
4. Zenn は「送信」で `articles/<slug>.md` を新しく作るコミットを1件だけ行います（同じパスのファイルが既にあれば何も書かずに
   止めます）。slug は記事 ID から作り（`_ja`/`_en` を除く）、12〜50文字の英小文字・数字・`-`・`_` で、Zenn の記事 URL
   `https://zenn.dev/<ユーザー名>/articles/<slug>` の末尾になります。本文の front matter は `published: false` のまま送り、
   Zenn のダッシュボードで内容を確かめてから「公開の確認へ」→「Zennで公開する」で、リポジトリのファイルを読み直して
   front matter の `published` だけを `true` にしたコミットを行います（リポジトリ側で直した本文はそのまま残ります）。
5. 下書きだけの連携先（itch.io・Reddit）は「…をコピー」で本文をコピーして手で投稿し、投稿した URL を入れて
   「投稿済みにする」を押します。同じ記事の下書きを二重に投稿しないための記録です。
6. 下書きの全ての連携先が対応済み（送信済み・手動で投稿済み。Qiita・Zenn は公開まで済んだもの）になると、その下書きは
   下書きの一覧に表示しなくなります（`drafts.json` には残り、送信履歴にも出ます）。結果不明・失敗・限定共有や非公開で
   作成しただけの連携先が残る下書きは表示を続けます。

### Bluesky

`com.atproto.server.createSession` でログインし、画像を `com.atproto.repo.uploadBlob` で送ってから、
`com.atproto.repo.createRecord`（collection `app.bsky.feed.post`）で投稿します。本文は300書記素以内（3,000バイト以内）。
本文中の URL にはリンクの facet、`#タグ` にはタグの facet を UTF-8 のバイト位置で付けます（本文を編集しても送信時に
付け直します）。`langs` は記事の言語（日英なら `["ja","en"]`）、画像は `app.bsky.embed.images` に代替テキストと
縦横比を付けます。画像が1,000,000バイトを超える時は画像なしで投稿し、確認画面と結果にその旨を出します。
投稿の URI と `https://bsky.app/profile/<ハンドル>/post/<rkey>` を履歴に記録します。ログイン用のトークンは保存しません。

### Mastodon

画像を `POST /api/v2/media`（multipart、`description` = 代替テキスト）で送り、処理中（202）なら `GET /api/v1/media/:id`
が 200 になるまで1秒ごとに最大10回待ちます。次に `POST /api/v1/statuses`（`status` は500文字以内・URL は23文字換算、
`language`、`visibility: public`）で投稿します。`Idempotency-Key` には下書きごとに決めた値を使うため、同じ下書きの
再試行で投稿が二重にならないようにしています（Mastodon 側の保持は1時間程度）。投稿の URL を記録します。

### Qiita

`POST https://qiita.com/api/v2/items` に `private: true`（限定共有）・タイトル・Markdown 本文・タグ（1〜5個、既定
`GameDev` `CSharp`）で作成し、記事の URL を記録します。本文の下書きは、説明・画像（サイトの画像 URL への Markdown
画像リンク）・元記事へのリンクです。Qiita のガイドラインに合わせ、外部記事への誘導だけにならないよう本文を書き足してから
送ってください。限定共有の記事を Qiita で確かめた後、「公開の確認へ」→「Qiitaで公開する」で
`PATCH /api/v2/items/:id`（`private: false`）を送ります。PATCH の前に `GET /api/v2/items/:id` で記事を読み、Qiita 側で
編集したタイトル・本文・タグをそのまま送ります（既に公開済みなら記録だけ更新）。公開後は限定共有に戻せません。

### 技術ブログ（Tech_ja）の記事

技術ブログ（トピック `Tech_ja`、表示名「技術ブログ」、日本語のみ）は C#/.NET の性能改善などの技術記事を Happa に先に掲載し、
その後 Qiita へ転載するためのものです（2026-12-04 の決定）。Qiita 版はそのままの転載ではなく、手順とコードを中心に
再構成したものにします。

- **Qiita・Zenn**: 記事の導入文と本文の HTML 全体を Markdown に変換した下書きを作ります（`classes/Markdown.php`、
  Geeklog・DOM・mbstring を使わない純粋な関数 `Markdown::convert()`）。
  - 見出し h2〜h4 → `##`〜`####`、段落、`<br>` → 改行、ul/ol（入れ子・`start`）、
    `<pre><code class="language-xxx">`（`lang-xxx` も可）→ 言語付きのフェンスコードブロック、インラインコード、リンク、
    画像（サイトの絶対 URL にする）、表 → GFM の表、引用、`<hr>`、strong/b → `**`、em/i → `_`。その他のタグは外して
    文字だけ残し、`script`・`style`・コメントは捨て、文字参照は戻します。地の文の `<` `>` は `\<` `\>` にします。
  - 記事の画像タグ `[imageN]`（`_left` / `_right`、`[unscaledN]` も）は、`images/articles/<sid>_<N>.<拡張子>` が
    あればその URL の画像、無ければ削除します。
  - 本文の先頭に掲載元の注記を入れます（Qiita には正規 URL の設定がないため）:
    `> この記事は [Happa 技術ブログ](<記事のURL>) に掲載した記事を、手順とコードを中心に再構成したものです。`
    末尾は区切り線とゲームについての1行だけです。管理者は送信前に手順とコードを中心に再構成してください（画面にも表示）。
  - Qiita のタグの既定は `C#` `.NET` `パフォーマンス` `ゲーム開発`（編集可）。Zenn は front matter の `type: "tech"`、
    `topics: ["csharp", "dotnet", "performance"]` の後に同じ本文を置きます。
- **Bluesky・Mastodon**: 開発者ブログと同じ短い投稿で、ハッシュタグは `#CSharp #dotnet #AshwindChronicle`。
- **itch.io・Reddit**: 日本語だけの技術記事のため下書きを作らず、画面にも出しません。

### Zenn・itch.io・Reddit（下書きだけ）

- Zenn: `title`・`emoji: "🎮"`・`type: "idea"`・`topics`・`published: false` の front matter 付き Markdown。
- itch.io devlog: 英語のタイトルと短い本文（説明と記事へのリンク）。
- Reddit: r/4Xgaming 向けのタイトルと本文。投稿前にサブレディットのルール（自己宣伝の頻度、フレア、開発者であることの
  表記など）を確認するよう画面に表示します。

## 履歴と二重送信防止

- 履歴は連携先と記事の組ごとの記録です。状態は `sending`（送信中）・`sent`（送信済み・手動記録）・`unknown`（結果不明）・
  `failed`（未送信・再試行可能）。ある連携先について、記事が1件でも重なる `sending` / `sent` / `unknown` の記録があれば、
  組み合わせや本文を変えても送信しません。
- 送信前に `sending.lock` を取り、`history.json` に `sending` を書いてから要求します。
- ログイン・画像の送信・認証エラーなど、投稿の前に止まったものと、4xx の明確な拒否は `failed` です。下書きを直して
  確認し直せば再送できます。
- 投稿の要求がタイムアウトした・5xx・応答に投稿 ID が無いなど、投稿されたか分からないものは `unknown` で、自動再送しません。
  画面の「送信結果の確認が必要です」で、連携先で確かめた公開済み URL を記録するか、本当に投稿されていない時だけ
  チェックを入れて「再試行を許可」します（人による確認で、API による照合ではありません）。
- エラー表示は固定の説明と HTTP 状態・応答の形式・エラーコード（英数字の識別子の時だけ）です。API の応答本文や
  トークンは表示・保存しません。
- 下書きを削除しても履歴は残ります。

## HTTPS 接続

`plugins/crosspost/certs/cacert.pem`（X-Post と同じ、curl 公式の Mozilla CA 抽出）を cURL の CA ファイルに指定し、
証明書とホスト名を検証します。https 以外・リダイレクトは使いません。更新方法は X-Post の README の「HTTPS接続の
CA証明書」と同じです。PHP の cURL・json 拡張が必要です（mbstring は使いません）。

## 記事取り込みからの呼び出し（未接続）

`functions.inc` の `crosspost_create_drafts_for_articles(array $sids)` は、公開中のブログ記事の下書きを作る関数です
（`…_ja` / `…_en` は1組にまとめ、既に下書きがある記事は飛ばし、送信はしません）。戻り値は
`array('created' => [...], 'skipped' => [...], 'errors' => [sid => 理由])`。記事取り込み（`happa-article-inbox`）からは
全記事の保存確認後、公開した記事をまとめて渡します。取り込みタスクの実行アカウントに `data\crosspost` の読み書き権限が必要です。

## テスト

リポジトリのルートから実行します（Geeklog・DB・ネットワーク不要。各サービスへの要求は差し替えた通信で検証します）。

```powershell
$env:CROSSPOST_TEST_DIR='C:\Share\Claude\work\crosspost\test'
php -n crosspost/tests/run.php
php -n crosspost/tests/controller.php
php -n crosspost/tests/markdown.php
```

`CROSSPOST_TEST_DIR` を省くと OS の一時フォルダの `crosspost-tests` を使います。

- `run.php`: 説明の抽出、書記素・URL の数え方、各連携先の下書き、Bluesky の facet のバイト位置・画像・1,000,000バイト超の
  画像の省略、Mastodon の multipart・処理待ち・Idempotency-Key、Qiita の限定共有作成と公開（Qiita 側の編集を保つ）、
  成功・明確な拒否・結果不明・同時実行・重複送信の拒否、手動記録、確認情報の改変・期限・設定変更、秘密値の非表示。
- `markdown.php`: HTML → Markdown 変換（言語付きのコードブロック、入れ子のリスト、表、画像、文字参照、引用など）と、
  技術ブログの記事の下書き（掲載元の注記、本文、タグ、Zenn の `type: "tech"`、itch.io・Reddit を作らないこと）。
- `controller.php`: 管理画面（`index.php`）を隔離したブートストラップで動かし、Root 以外の拒否、CSRF、設定の保存と
  秘密値の非表示、下書きの作成、確認画面、改変・確認後の変更の拒否、手動記録、技術ブログの記事（日英の組なし・対象外の表示）、
  取り込み用の関数を確かめます。
  テスト用のブートストラップは本番サイトへ配置しないでください。

## 未確認事項

各 API は公開仕様に沿って実装しましたが、実際のアカウントへの送信はまだ試していません。最初の送信は、Bluesky・Mastodon
はテスト用アカウント、Qiita は限定共有の作成までで確かめてください。
