# Geeklog 本体への変更

Geeklog 2.2.2 本体のファイルのうち、Happa サイトで変更しているものを置きます。中の並びはサイトのフォルダ構成と同じです。
置いてあるファイルは、サーバーで動いているファイルそのもの（Happa の変更を含む全体）です。

| ファイル | サーバー上の配置先 | Happa の変更 |
|---|---|---|
| `public_html/index.php` | `public_html/index.php` | 旧 `Blog` トピックから言語別トピック（`Blog_ja`/`Blog_en`）への転送、トップページの SEO ヘッダー（`happa_buildSeoHeader`）と `<title>`（日本語版はサブタイトル「灰と風の年代記」とジャンル、2026-11-07）、記事が 1 本もないトピック一覧への `noindex` |
| `public_html/article.php` | `public_html/article.php` | 記事ページの Open Graph・Twitter カード（`happa_buildOpenGraphHeader`）。カード画像は記事の 1 枚目の画像（`images/articles/<sid>_1.<拡張子>`、300×157 以上）、無ければ共通の `ashwind-developer-blog-og.jpg`（2026-11-22） |
| `public_html/layout/denim_three/functions.php` | `public_html/layout/denim_three/functions.php` | `happa_buildSeoHeader`・`happa_buildOpenGraphHeader`（画像の幅・高さを渡せる）・`happa_articleShareImage`（記事のカード画像を選ぶ） |
| `public_html/robots.txt` | `public_html/robots.txt` | 末尾に `Disallow: /profiles.php`（「記事をメールで送る」等、ほぼボットだけが来る）と `Disallow: /comment.php` を追加（2026-11-02） |
| `public_html/layout/denim_three/index.thtml` | `public_html/layout/denim_three/index.thtml` | `<head>` 先頭で GA4 のタグ `happa-analytics.js` を読む |
| `public_html/web.config` | `public_html/web.config` | IIS の書き換え規則と応答ヘッダー（CSP など）。2026-11-02 に CSP の `connect-src` へ GA4 の送信先を追加（下記） |
| `public_html/javascript/happa-analytics.js` | `public_html/javascript/happa-analytics.js` | Happa 独自のファイル。GA4 のタグ（下記） |
| `public_html/javascript/admin.configuration-20260816-v5.js` | `public_html/javascript/admin.configuration-20260816-v5.js` | 管理画面「コンフィギュレーション」の JS（2026-08-16 に Happa で手を入れた版。`admin/configuration.php` が読む）。2026-11-30 にタブのあふれ処理を修正（下記） |

## 空のトピック一覧の noindex（2026-10-26）

記事もセンターブロックも無いトピック一覧（`Products`、`Calculator` など）はトピック名だけの空のページになり、
Google Search Console で「ソフト 404」と判定された（`index.php?topic=Products`、初検出 2026-10-20）。
1 ページ目に記事が無く、上部・下部のセンターブロックとメッセージも空のときだけ `<meta name="robots" content="noindex">` を出す。
ページはそのまま表示し、記事が入れば noindex は自動で外れる。存在しないトピックは従来どおり 404、記事のあるトピック、
トップページ、記事ページには影響しない。変更前のファイルはサーバーの `backups/index-soft404-noindex-20261026/index.php`。

元の Geeklog 2.2.2 との差分は `https://github.com/Geeklog-Core/geeklog` のタグ `v2.2.2` の `public_html/index.php` と比べて確認する。
サーバーのファイルは改行コードが CRLF と LF の混在なので、配置するときは変換しない。

## GA4 のタグ（happa-analytics.js、2026-11-02）

全ページの `<head>` 先頭の `<script defer src=".../javascript/happa-analytics.js?v=20261112-1">`（`layout/denim_three/index.thtml`）で読む。ファイルを変えたら `v` を上げる。`www.happa.bz` の公開ページだけを GA4 プロパティ「Happa」のストリーム「Happa」（`G-DR9RX5FWYK`）へ送る。

- 2026-09-10 から 2026-11-02 までは、同じプロパティのショップ用ストリーム（`G-DD72MESY9C`）へ送っていた。
- 管理画面・ログイン・ユーザー設定と `profiles.php`（「記事をメールで送る」は閲覧がほぼボット）は送らない。
- 自動操作のブラウザー（`navigator.webdriver`）と、UA にボット・クローラー・ヘッドレスブラウザーの印（`bot`、`crawl`、`spider`、
  `HeadlessChrome`、`Lighthouse`、`facebookexternalhit`、`puppeteer`、`playwright` など）があるものは送らない（2026-11-12）。
  サイトマップで全記事を巡回するクローラーやリンクプレビューが「1 人 1 回・滞在 0 秒」の閲覧として全記事に付いていたため。
  通常のブラウザーは影響を受けない。人を装うボットは防げないので、読者の関心は GA4 レポートの `engaged_sessions` で見る。
- お問い合わせを送った後のページ（`.happa-contact__notice--success` がある `contact.php`）でイベント `contact_submit` を送る。GA4 でキーイベントに指定する。
- `web.config` の CSP（`connect-src`）は、GA4 の送信先 `https://*.google-analytics.com`、`https://*.analytics.google.com`、
  `https://analytics.google.com`、`https://www.google.com`、`https://*.googletagmanager.com` を許す。2026-11-02 まで
  `www.google-analytics.com` と `region1.google-analytics.com` しか許しておらず、`gtag.js` が `analytics.google.com/g/collect`
  （失敗時は `www.google.com/g/collect`）へ送るようになってから、ブラウザが送信を止めて計測がほぼ途絶えていた。
  送信先は Google 側で変わることがあるので、計測が急に減ったら最初にブラウザの CSP 違反を確かめる。

## 記事のカード画像（2026-11-22）

X などで記事の URL を共有した時のカード画像（`og:image`・`twitter:image`）を、記事ごとの 1 枚目の画像にした。
それまでは全記事が共通の `ashwind-developer-blog-og.jpg` で、毎日の告知が同じ見た目になっていた。
記事取り込み（`happa-article-inbox`）が置く `images/articles/<sid>_1.<拡張子>` を使い、`og:image:width`・`og:image:height` は実際の画像の大きさにする。
画像が無い・300×157 未満の記事は従来の共通画像のまま。テストはリポジトリのルートから `php -n core/tests/share-image.php`。
変更前のファイルはサーバーの `backups/share-image-20261122/`。


## 設定画面のタブが消える不具合（admin.configuration-20260816-v5.js、2026-11-30）

設定画面を開いたあとにウィンドウの幅が変わると、タブが「More..」へ移らずに消えた（「その他」の「HTMLフィルター」以降、「More..」自体も）。タブの数を `find('li')` で数えていて「More..」の一覧の項目まで数えていたこと、「More..」を外すときに常に 2 番目のタブを外していたこと、途中へ戻すタブを `newItem.before(...)`（外れた要素への挿入で何も起きない）で入れていたことが原因。タブ見出し（`#tabs > ul > li`）だけで数え、外す位置・戻す位置を直し、戻すタブは元の並び（パネルの順）で末尾へ足す。戻すときにパネルの中身を保存時の HTML で上書きしない（未保存の入力が消えないように）。変更前のファイルはこのファイルの最初のコミットと同じ。
`admin/configuration.php` がこのファイルを 2 回（`?v=` 付きと無し）読むため、タブの処理が 2 組動いて「More..」の一覧が空になり、幅の変化でタブを二重に外していた。最初に読まれた 1 組だけが画面を準備するようにした（`window.happaConfigurationTabsReady`）。

## 記事の検索用の題名・説明文・構造化データ（2026-11-30）

`article.php` と `layout/denim_three/functions.php`。記事の `<title>` と `og:title` は、題名が「DEVELOPMENT PLAN #n — 主題」「DEVELOPMENT SNAPSHOT #n — 主題」の時に
「主題｜Ashwind Chronicle 開発構想 #n」（英語は「主題 | Ashwind Chronicle Dev Plan #n」、SNAPSHOT は開発記録・Devlog）にする（`happa_articleSearchTitle`）。
Geeklog で題名と別のページタイトルを付けた記事はそのまま。ページ上の見出しは変えない。説明文（`description`・`og:description`）は、Geeklog の説明文が空の時、
導入文から構想記事の断り書き・画像の説明文（`<em>` だけの段落）・画像タグを除いた冒頭（日本語 110 字、英語 155 字）にする（`happa_articleSearchDescription`）。
記事に `BlogPosting`、トップに `VideoGame`（無料配布）の JSON-LD を出す。

## トップと記事一覧の canonical（2026-12-31）

Search Console の「重複しています。ユーザーにより、正規ページとして選択されていません」への対策。テストは `php -n core/tests/canonical.php`。

- トップ（`/`、`/index.php`）に canonical が 2 つ（Geeklog 本体の `/` と、`happa_buildSeoHeader` の `/?lang=ja`）出ていて、食い違うため指定なしと同じ扱いになり得た。本体の分を取り除く（`happa_removeCoreHomeCanonical`）。
- トピックの一覧（`index.php?topic=Blog_ja&page=N` など）に canonical が無かった。各ページが自分自身を指す canonical を出す（`happa_listCanonical`。1 ページ目は `page` なし）。空のトピックは従来どおり `noindex` だけ。
- トップの 2 ページ目以降（`index.php?page=N`）は `Blog_ja` の一覧とほぼ同じ記事が並び、閲覧者の言語で中身も変わるため `noindex,follow` にする。記事は `Blog_ja`／`Blog_en` の一覧とサイトマップからたどれる。
