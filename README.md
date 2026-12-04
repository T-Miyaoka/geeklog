# Happa Geeklog（www.happa.bz）のカスタマイズ

Happa サイト（Geeklog 2.2.2）で使っている独自プラグインと、Geeklog 本体・既存プラグインへの変更を
プラグインごとのディレクトリで管理します。各ディレクトリの中はサイトのフォルダ構成と同じ並びです。

| ディレクトリ | 内容 | サーバー上の配置先 |
|---|---|---|
| `artifactmanager/` | Ashwind Chronicle 配信管理（配信ファイル、ビルド依頼・公開、署名鍵設定） | `plugins/artifactmanager/`、`public_html/admin/plugins/artifactmanager/` |
| `backlog/` | Backlog（作業履歴チケット）と JSON API（`api.php`）。`client/` はクライアント（サーバーへは配置しない） | `plugins/backlog/`、`public_html/admin/plugins/backlog/` |
| `downloads/` | Downloads プラグインの変更（公開ページ・登録画面） | `plugins/downloads/`、`public_html/downloads/`、`public_html/admin/plugins/downloads/` |
| `xpost/` | X 自動投稿 | `plugins/xpost/`、`public_html/admin/plugins/xpost/` |
| `crosspost/` | Cross-Post（外部連携）。開発者ブログ・技術ブログ（Tech_ja）の記事から Bluesky・Mastodon・Qiita・Zenn・itch.io・Reddit 向けの下書きを作り、確認して送信 | `plugins/crosspost/`、`public_html/admin/plugins/crosspost/` |
| `happa-article-inbox/` | 記事・Backlog 取り込み（CLI、タスクスケジューラーで実行） | `<site>\happa-article-inbox\`（public_html の外） |
| `happa-ga4-report/` | GA4 の記事別閲覧数・滞在時間の日次取得（CLI、タスクスケジューラーで毎日 06:00） | `<site>\happa-ga4-report\`（public_html の外） |
| `happa-sitemap/` | `sitemap.xml` を公開中の記事から作り直す（CLI、記事取り込みが取り込み後と 1 日 1 回起動） | `<site>\happa-sitemap\`（public_html の外） |
| `happa-xpost-sync/` | X の告知への返信の定期取り込み（CLI、タスクスケジューラーで毎時起動、約 8 時間ごとに取り込み） | `<site>\happa-xpost-sync\`（public_html の外） |
| `myshop/` | MyShop のうち Ashwind Chronicle のアクティベーション（支援トークンの照合と署名した証明の発行） | `plugins/myshop/activation.inc`、`public_html/myshop/activate.php` |
| `core/` | Geeklog 2.2.2 本体のファイルへの変更（`public_html/index.php` など） | サイトの同じ場所 |

- サイトのルートは `C:\inetpub\wwwroot\geeklog\2_2_2`（開発 PC からは共有 `Y:\geeklog\2_2_2`）。
- `main` はサーバーで動いているものと一致させる。サーバーへ配置したら、同じ内容を `main` へ入れる。
- 認証情報・データ・ログ（`credentials/`、`data/`、`logs/` など）はリポジトリへ入れない。
- 各ディレクトリの `tests/` はそのディレクトリをカレントにせず、リポジトリのルートから
  `php -n <ディレクトリ>/tests/<ファイル>.php` のように実行する。

Ashwind Chronicle のビルドキュー（Web サーバー上でビルドするタスク）は、ゲーム本体のビルド手順と一体のため
`T-Miyaoka/AshwindChronicle` の `tools/ashwind-build-server` に置いている。

## 取り込み元

2026-10-23 に `T-Miyaoka/AshwindChronicle` の `tools/` から移した。どれもサーバーの現行ファイルと一致することを確認済み。

| ディレクトリ | 取り込み元 |
|---|---|
| `artifactmanager/` | `tools/geeklog-artifactmanager` @ `claude/am-mobile-commit-cell` (0493d05f) |
| `backlog/` | `tools/geeklog-backlog` @ `main` (ddec3f76) |
| `downloads/` | `tools/geeklog-downloads` @ `main` (ddec3f76) |
| `xpost/` | `tools/geeklog-xpost` @ `claude/xpost-announcement-interval` (9651adb2) |
| `happa-article-inbox/` | `tools/happa-article-inbox-importer` @ `claude/article-frontpage` (a0cc2fc9) |
