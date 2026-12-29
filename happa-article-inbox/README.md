# Happa Geeklog article inbox importer

This package is installed outside `public_html` and is run by Windows Task Scheduler. It does not register a task, publish anything during installation, or modify Geeklog's own source/configuration files.

## Server paths

- Install directory: `C:\inetpub\wwwroot\geeklog\2_2_2\happa-article-inbox` (share path: `Y:\geeklog\2_2_2\happa-article-inbox`)
- PHP CLI: `C:\php-8.5.12\php.exe`
- Task definition: `Happa-Article-Inbox-Import.xml`
- Packages: `inbox\ready\<package-name>\article.json` plus any image files
- Terminal queues: `inbox\done` and `inbox\failed`
- Logs: `logs`

The task polls every five minutes and once at boot. To avoid importing a partially copied package, prepare it outside `inbox\ready` and move the finished directory into `inbox\ready` as the final step.

## One-time setup

1. Copy the importer files to the install directory above. Do not put the importer or credentials under `public_html`.
2. Create the private `credentials` directory beside `run-import.php`, copy `credentials.example.ini` to `credentials/credentials.ini`, and enter the dedicated Geeklog account's username/password. The importer reads only this new path, authenticates with Geeklog, and checks `story.edit` and topic edit access before saving. It uses Geeklog's existing `db-config.php`; do not copy database passwords into this package.
3. Restrict the `credentials` directory and `credentials/credentials.ini` with NTFS permissions so only the chosen Task Scheduler identity and server administrators can read them. The Task Scheduler identity needs read/execute on PHP, Geeklog, and the importer; modify on `inbox`, `logs`, and Geeklog's article-image directories; and local DB connectivity as already configured for the server's PHP/Geeklog installation. Keep the task at Least Privilege.
4. Import `Happa-Article-Inbox-Import.xml` in Task Scheduler. At import, select the dedicated server account that has the folder permissions above. For unattended runs, choose the appropriate “Run whether user is logged on or not” option and enter its password in Task Scheduler's UI; no Windows password is embedded in the XML.
5. Confirm the selected account can run `C:\php-8.5.12\php.exe C:\inetpub\wwwroot\geeklog\2_2_2\happa-article-inbox\run-import.php --check-credentials` from a command prompt on the server. This checks that the credentials file is readable, verifies Geeklog login, `story.edit`, and edit access to `Blog_ja`/`Blog_en`, and creates no article. Normal scheduled runs omit the argument and process packages from `inbox\ready`.

The task file deliberately contains no `UserId` or stored password. Select the execution identity in the import dialog. The XML is a definition only; it does not create or register the task.

## Package format

Each package is a directory containing `article.json` and optional image files. One package can contain one article or a Japanese/English pair. Topics are limited to `Blog_ja` and `Blog_en`; each article's language must be `ja` or `en`. SIDs must be unique.

For a narrowly scoped edit to an existing article that already has registered images, a package may set `update_existing: true` and `preserve_existing_content: true` with an exact `remove_bodytext_html` string and an empty `images` array. The importer verifies that the exact HTML occurs once, reads the current intro/body from Geeklog, removes only that body fragment, and saves through Geeklog's normal article path without uploading or renumbering attachments. It verifies that the fragment is gone and the registered image count is unchanged. This mode does not accept package images. Instead of, or together with, `remove_bodytext_html`, it accepts `replace_text`: 1 to 20 `{"find": "...", "replace": "..."}` pairs. Every occurrence of each `find` in the current intro and body is replaced; each `find` must occur at least once, or the package fails before any save. After the save the importer checks that no `find` text remains (unless its `replace` contains it) and that the image count is unchanged. A content-only update keeps the article's publish date and meta description/keywords unless the package states them; the kept meta text gets the same `replace_text` replacements. Because Geeklog filters the saved text with the importer account's HTML permissions, a content-only update is refused before the save when that filter would change the article (for example an article written in the Geeklog editor with `h2`, `figure` or `img`); edit such an article in the Geeklog editor.

Every update (`update_existing`) keeps the article's view, comment, trackback and e-mail counts and its featured, comment, trackback, status, structured-data and cache settings, which Geeklog would otherwise reset to 0. An update may set `add_hits` (1 to 1000000) to add views back after they were lost; with `preserve_existing_content: true`, `add_hits` alone is a valid update that leaves the text unchanged. The importer checks after the save that the view count did not drop.

`title` (and `page_title`, when given) must fit in 128 bytes after HTML escaping. Geeklog stores titles through `htmlspecialchars()` (`&` becomes `&amp;`, quotes become `&quot;`/`&#039;`) in `varchar(128)` columns, and the server's database silently cuts a longer value at 128 bytes, which can split a multibyte character (a Japanese character is 3 bytes; devblog-068 was published with a broken last character this way). The importer refuses such a package during validation, before any article is saved, and `import-error.txt` names the article and its escaped byte length. The prefix `DEVELOPMENT SNAPSHOT #NN — ` is 29 bytes, which leaves 99 bytes: at most 33 full-width characters for a Japanese title. The X-Post default announcement text is built from these titles, so a cut title also breaks the announcement.

`publish` defaults to `false` (saved as an unpublished Geeklog draft). Set it to `true` only when that language version is intended for immediate public release. `frontpage` is ignored for new articles: every newly imported blog article is shown on the site front page (a package value of `false` is logged as `FRONTPAGE_FORCED` and overridden). Updates to an existing article keep its current front-page setting, so corrections made in Geeklog are preserved. Write `"frontpage": true` in new packages. A timestamp, when supplied, is local server time in `YYYY-MM-DD HH:MM:SS` format. Article text is HTML and passes through Geeklog's normal article filters. Image tokens `[image1]`, `[image2]`, etc. are replaced with attached Geeklog article images; a token can appear in introtext or bodytext. Unused images are appended to bodytext.

Existing SIDs are always rejected as duplicates unless that article explicitly sets `"update_existing": true`. The image-repair mode requires the existing article to have no registered images. The content-only mode described above instead requires an existing image-bearing article and cannot upload, replace, renumber, or remove its attachments. Both modes require the same SID and topic and refuse missing or cross-topic stories. Use either only for an intentional correction to a known article SID.

Example `article.json`:

```json
{
  "schema_version": 1,
  "articles": [
    {
      "sid": "devblog-example_ja",
      "topic": "Blog_ja",
      "language": "ja",
      "title": "DEVELOPMENT SNAPSHOT #NN — 記事タイトル",
      "publish": false,
      "frontpage": true,
      "publish_at": "2026-10-17 12:00:00",
      "introtext": "<p>記事の導入です。[image1]</p>",
      "bodytext": "<p>本文です。</p>",
      "images": ["images/01.png"]
    },
    {
      "sid": "devblog-example_en",
      "topic": "Blog_en",
      "language": "en",
      "title": "DEVELOPMENT SNAPSHOT #NN — Article title",
      "publish": false,
      "frontpage": true,
      "publish_at": "2026-10-17 12:00:00",
      "introtext": "<p>English introduction. [image1]</p>",
      "bodytext": "<p>Article body.</p>",
      "images": ["images/01.png"]
    }
  ]
}
```

The manifest and images are prevalidated; image types are limited to JPEG, PNG, and GIF (10 MiB each, at most 10 per article). The article SIDs are checked for duplicates before any article in the package is saved. Each successful save uses Geeklog's existing `service_submit_story`/`Article` path so topic assignments, HTML filtering, plugin hooks, and feeds are maintained. If a later language version fails, earlier successful saves are not rolled back; the package is moved to `failed` and `import-error.txt` records the completed SIDs. Do not put credentials in a package.

After every article in a package has been verified, the importer passes published story IDs together to the enabled Cross-Post plugin. It creates drafts only, leaving existing drafts intact. This step is independent of `announce_on_x`. In `import-result.json`, check `crosspost_drafts.state` for `completed`, `partial`, `failed`, `unavailable` (plugin not loaded), or `no_published_articles`. Check `failed_sids` for stories requiring manual draft creation. Draft failures do not retry publication or fail the article import.

Each article is saved in its own PHP process (`run-import.php --publish-article <package> <index>`, started by the importer without a shell). Geeklog's image-capable article save path (`gl_svc=false`) ends the PHP process on success: `PLG_afterSaveSwitch()` calls `COM_redirect()`, which ends with `die(1)`. Before this change the whole importer ended right after the first article, so the second article was never saved, the package stayed in `processing`, nothing was logged after `GEEKLOG_PERMISSION_CHECK_SUCCEEDED`, and the staged image copies (`happa-import-work-*` in Geeklog's data directory) were left behind. Now the importer waits for each save process (at most 600 seconds), then verifies the article in the database (it exists, its default topic, its draft flag, and the number of registered images; for a content-only update, that the fragment is gone and the image count is unchanged). It logs `ARTICLE_SAVE_STARTED` and `ARTICLE_SAVED` per article and moves the package to `done` with `Imported package ...`. The save process removes the staged image copies when it ends, including when Geeklog ends it.

Tests (from the repository root): `php -n happa-article-inbox/tests/article-child.php`, `php -n happa-article-inbox/tests/import-package.php` and `php -n happa-article-inbox/tests/x-announce.php`. The second test imports packages end to end against a stand-in Geeklog whose save ends with `die(1)`; it sets `HAPPA_IMPORT_SITE_ROOT`, which only the tests use.

## Announcing on X (`announce_on_x`)

A package may ask the importer to announce its published articles on X once the import is complete. Add the optional top-level fields to `article.json`:

```json
{
  "schema_version": 1,
  "announce_on_x": true,
  "x_text": "optional announcement text that contains every published article URL",
  "articles": [ ... ]
}
```

- `announce_on_x` must be `true` or `false`; without it, or with `false`, nothing is posted, exactly as before, and `import-result.json` has no `x_announcement`.
- `x_text` (optional, non-empty string) replaces the announcement text. Without it the text is X-Post's default (`Text::draft`: the article titles, their URLs and `#AshwindChronicle #GameDev`). Any text must include the URL of every announced article (`https://www.happa.bz/article.php?story=<sid>`) and fit X-Post's 280-character weighting; otherwise the announcement fails before any request. Line breaks are normalized to LF.
- Two switches must both be on: the package flag, and X-Post's posting setting **記事取り込みからの告知を許可する** (`inbox_announce_enabled`, configuration → X-Post → 投稿設定, default いいえ/off). With the setting off the result is `skipped`.
- The announcement runs once in the parent importer process, after every article has been saved and verified (including `draft_flag=0` for `publish: true`). Only `publish: true` articles (at most two) are announced. Their public state is read again from the database immediately before sending; an article that is not yet public (for example a future `publish_at`) is `skipped`.
- It calls X-Post's own `Store`, `Client` and `Publisher::publish`, so the text check, the minimum announcement interval, duplicate protection, the durable "sending" record, no resend after an unknown outcome and the monthly API budget apply exactly as on the X-Post screen. The history `uid` is the importer's Geeklog account.
- The outcome never fails the import. `import-result.json` gets `"x_announcement": {"state": "posted" | "skipped" | "failed" | "uncertain", "url": "...", "reason": "..."}` and the log gets `X_ANNOUNCEMENT_STARTED` and `X_ANNOUNCEMENT_<STATE>` (no credentials). `skipped` means nothing was sent (setting off, no published article, interval, already announced, not public). `failed` means nothing was posted (permission, text, budget, a clear X refusal; a refused post can be retried from the X-Post screen). `uncertain` means the request may have reached X; confirm on X and reconcile it on the X-Post screen. There is no automatic retry or scheduling.
- The Task Scheduler identity needs, in `C:\inetpub\wwwroot\geeklog\2_2_2\data\xpost`: read on `credentials.json`; read/write on `history.json`, `api-budget.json`, `posting.lock` and `budget.lock`; and create files / delete in the folder (X-Post saves through a temporary file that replaces the JSON). Without them the result is `failed` with the missing permission named. Grant them with NTFS permissions; the importer never changes permissions.

### Image announcement (`x_image_post`, 2026-11-30)

Posts with an external link are shown to far fewer people on X and cost more ($0.200 against $0.015). A package can therefore announce with an image and put the article URLs in a reply:

```json
"x_image_post": {
  "text": "first post: a short text without links (280-character weighting)",
  "images": ["images/ja-01-....jpg"],
  "reply_text": "reply to the first post: must contain every announced article URL"
}
```

- `images` lists 1 to 4 files inside the package (JPEG or PNG, at most 5 MB each); they are checked when the manifest is validated, so a bad value fails the import before anything is published.
- The flow is: account check, `POST /2/media/upload` (JSON, base64, `tweet_image`) for each image, `POST /2/tweets` with `media.media_ids`, then `POST /2/tweets` with `reply.in_reply_to_tweet_id` and `reply_text`. One history entry holds both (`format: image`, `reply_state`, `reply_url`); the interval, duplicate, "sending" and budget rules are the same as for a text announcement.
- If an image cannot be uploaded, nothing has been posted yet, so the importer falls back to the ordinary single post with `x_text` (or the default text); the result is `posted` with `format: text` and the upload error in `reason`. Keep a valid `x_text` with the URLs in the package for this.
- If the reply fails, the first post stays posted. `x_announcement` then has `reply_state: failed` or `uncertain` and `reason` gives the reply text to post by hand; nothing is resent automatically.
- `reply_text` may be omitted (2026-11-30): the announcement is then the image post alone, with no link anywhere (account check $0.010 + upload $0.015 + post $0.015 = $0.040, against $0.210 for a text post with URLs). If the upload fails, the same text is posted alone, still without a link. `x_text` is not used in this mode. Readers reach the articles through the profile and a pinned post; use a reply with URLs only where a link is worth the cost (for example the weekly roundup).
- X-Post's reply-comment sync already ignores the account's own posts, so the link reply is not treated as a reader comment.

Test: `php -n happa-article-inbox/tests/x-announce.php` covers the flag, the setting, interval, duplicate, success, X refusal, unknown outcome, budget and missing permissions with a stand-in X API (no network). `import-package.php` checks that skipped and failed announcements still complete the import.

The run log distinguishes an empty queue (credentials are not read in normal polling mode) from missing/unreadable/malformed credentials, Geeklog initialization failures, an unknown or inactive username, a rejected password, and global/topic permission failures. Initialization exceptions include only the exception class and source basename/line; the exception message is suppressed because it can contain sensitive configuration. The runner never logs the configured username or password. A queue-empty run is not an authentication test; use `--check-credentials` for that check without creating an article.

## Import XML and credentials

The XML is configured for the server's confirmed PHP and Geeklog paths. It intentionally leaves the Windows account and logon mode unspecified for selection during import. A dedicated Geeklog editor account's credentials go in `credentials/credentials.ini`, which must be protected by server ACLs and must never be copied back into the repository or shared outside the server. For migration, move the old sibling `credentials.ini` into this directory and deploy the matching runner together. The task starts a new PHP process every five minutes; no task restart or XML reimport is required. An already-running process is not hot-reloaded.

`Happa-Article-Inbox-Import.xml` is saved as UTF-16 little-endian with a BOM, matching the encoding declared in the XML. Keep that encoding when copying or re-saving the task definition; an encoding mismatch can make Task Scheduler reject the file before it reads the task settings.

## Backlog work history

Deploy `run-backlog.php` beside `run-import.php`. Normal five-minute polling also processes up to 100 JSON requests from the private `backlog/ready` directory, allowing bounded batches of historical records. Credential-check mode does not consume this queue. Requests use the existing credentials and require both the importer's existing login checks and `backlog.admin`; they do not grant permissions or create accounts.

Prepare a UTF-8 JSON request outside `backlog/ready`, then move it there as the final step:

```json
{
  "schema_version": 1,
  "source_id": "01a1613d-dc4e-71a1-a0a8-aed4265250cf",
  "title": "Codex使用フォルダの整理",
  "status": 1,
  "category": "other",
  "text": "【概要】\n短い進捗・結果の概要。\n\n【詳細】\n【対象】…\n【実施内容】…\n【確認結果】…\n【残作業】…",
  "event_id": "cleanup-phase1-20261022",
  "comment": "2026-10-22 Asia/Tokyo: 中間保存の整理結果…"
}
```

A status-only request changes the status of any existing ticket, including tickets created on the administration screen, and records the reason as a comment. Title, description, classification, dates and holder are not touched, and no other field is accepted:

```json
{ "schema_version": 1, "kind": "status", "ticket_id": "3604c890-963e-f740-e14f-a08936af", "status": 4,
  "event_id": "status-refresh-20261024", "comment": "2026-10-24: 完了を確認した（理由）。" }
```

### Backlog API

`public_html/admin/plugins/backlog/api.php` (deployed from `backlog/`) is a JSON API authenticated with `Authorization: Bearer <token>` over HTTPS. The server keeps only the SHA-256 of each issued token in `<site>\happa-article-inbox\api\token.sha256` (outside `public_html`, readable by the web server identity), one hash per line with an optional `# <label>` naming the machine (blank lines and `#` lines are ignored; any malformed line denies every token). Each token itself stays with its client: `F:\Claude\backlog-api-token` on the development PC and `C:\Share\Claude\backlog-api-token` on the console PC (2026-11-08). Removing a line revokes only that token; issue a new token per machine instead of copying one.

- `GET api.php?action=list` with optional `category` (`improvement`/`other`/`all`), `status` (comma list of 0-6; 6 means awaiting measurement), `q` (title substring or ticket ID), `include_text=1`, `limit` (1-2000, default 500) and `offset`. Returns `total` and tickets with ID, title, status and label, category, registration time, limit date, holder, registrar, comment count, last comment time, `source_id` (inbox-created tickets), overview and URL.
- `GET api.php?action=get&id=<ticket ID>` returns one ticket with its description and comments.
- `POST api.php?action=submit` with a request body in the format above (`kind` `ticket`, the default, or `status`). The API validates it with the importer's own validator and moves it into `backlog/ready`; it never writes the database. The scheduled importer applies it with its Geeklog login and `backlog.admin` check. The response gives the queued name and the ticket ID/URL.
- `GET api.php?action=result&name=<queued name>` returns the queue state (`ready`, `processing`, `done`, `failed`) and, when finished, the importer's result.

`backlog/client/backlog_api.py` is a command-line client (`list`, `get`, `submit`, `status`, `attach`, `result`, with `--wait` to poll for the importer result). It reads the token from `--token-path` or `BACKLOG_API_TOKEN_PATH`.

`attach TICKET_ID FILE --wait` adds one file through the same private queue and can be called repeatedly for multiple files. The JSON request uses `schema_version: 1`, `kind: "attachment"`, `ticket_id`, `filename`, `content_base64` and the lowercase `sha256` of the decoded file. Files must be nonempty, at most 10 MiB and within the site's configured upload limit; UTF-8 filenames retain the existing 50-byte API limit. Extension/MIME checks are shared with browser uploads. PNG, JPEG, GIF, WebP, PDF, text, CSV and Office document formats follow the browser allowlist. Image headers are checked as well. The attachment request body is capped at 14 MiB; ticket/status requests retain their 64 KiB limit. Deploy `plugins/backlog/attachments.inc`, `functions.inc`, the API and admin controllers, both attachment templates, `public_html/backlog/create_file.php` and `run-backlog.php` together.

Attachment imports require the importer's existing Backlog administration and ticket modification rights. The first additional upload creates `<backlog_ticket table>_attachments`, leaving the original ticket attachment columns intact. Each new file is identified by the canonical ticket ID, filename and content SHA-256. An identical name/content is a retry; a changed file with the same name is an additional version. The unique key prevents duplicate records on concurrent retries. Inserts select from the parent ticket, so an already-deleted ticket cannot gain an attachment. Ticket deletion removes the additional metadata as well.

The result includes file ID, filename, decoded byte count, SHA-256, download URL and `already_attached`, after metadata and file read-back verification. `get` returns an `attachments` array with the old attachment first, followed by the additions; `attachment` remains the first entry for older clients. Every new file has a URL `create_file.php?id=TICKET_ID&attachment=FILE_ID`, and the administrator-only download endpoint checks its parent. Ticket-only URLs serve the old file or the first addition when no old file exists. The comment page lists all files, and the edit page lists additions alongside the original attachment controls. Removing the old attachment keeps the additional files. Uploading does not change the ticket status, description or existing attachments.

API file bytes are committed atomically to `<site>/data/backlog-attachments/<sha256>` outside `public_html`; attachment records contain short versioned checksum/size references. Previous single-file API references and legacy database files remain supported. This avoids the legacy comma-separated byte expansion exceeding MySQL's packet limit. The administrator-only download endpoint verifies size/checksum before serving a private file. Include this private directory and the attachment table with database backups. An interrupted registration may leave an unreferenced content-addressed file; retries reuse matching content. Referenced files are retained. API `get` exposes checksum and size for the private-file format.

`source_id` deterministically addresses one ticket using Backlog's existing 32-character GUID format. Repeated updates to that source update the same ticket. A stable `event_id` and identical comment text prevent duplicate history entries on retries. Status values follow the site's Backlog labels: 0 new, 1 in progress, 2 awaiting approval, 3 feedback, 4 completed, 5 pending. New tickets use the authenticated account as holder and registrar; their date fields start with the server's current date and are preserved on updates.

`category` is `improvement` (改善項目) or `other` (その他). Omission preserves the existing classification, or uses Other for a new ticket. The administration screen separates lists and holder summaries by category and offers a combined view. Deploy `plugins/backlog/categories.inc`, the matching controller/templates, and the installer together. The authenticated administrator's first request verifies and, when needed, adds `work_category` to the existing table; existing records default to Other. Native ticket saves and private imports verify the same schema. No accounts or permissions are added. Historical execution dates remain in the work record; importing a record does not backdate its database creation timestamp.

The administration screen remembers category, all/assigned scope, and the completed-record checkbox in an account-scoped cookie for one year. Explicit selections override saved values; unchecking the checkbox clears its saved value. The cookie is restricted to `/admin/plugins/backlog/`, uses Secure/HttpOnly/SameSite=Lax, and contains only allowlisted filters. Ticket classification edits use separate state and do not replace the last selected list filters.

The Backlog list displays the short `【概要】` section and places `【詳細】` inside a native disclosure that starts collapsed. Keep the overview within 100 characters. Existing multiline tickets use their first line as the overview and retain their full text inside the disclosure. Ticket text is rendered literally, so HTML in work records does not change the page. No database migration or JavaScript is required.

The read-only ticket page uses the same overview/disclosure. Titles, descriptions and comments are accepted as literal scalar POST text; SQL escaping and HTML escaping remain at their respective boundaries. Browser form line endings normalize to LF, matching the importer. This prevents classification-only edits from truncating records at quotes, backslashes or Markdown/HTML notation.

`backlog/import-work-history.py` prepares one stable ticket per existing completion item and dated work record. It combines generic verification headings with their parent item, includes linked work-history text, preserves source hashes and historical dates, and splits oversized details into bounded comments. Reuse the generated manifest when preparing an updated batch so ticket identities remain stable. The tool rejects already-migrated link stubs. Before replacing source records with ticket links, verify every queued result and compare the title, full text hash, classification and status through a fresh read-only administration view. Candidate acceptance must not become final completion during migration.

Results and requests move to `backlog/done` or `backlog/failed`. A successful result includes the ticket URL, a SHA-256 of the stored description, the comment ID, and the read-back verification time. Existing tickets from a different source are never overwritten. Preserve a failed request for inspection; after a successful result and ticket verification, remove the acknowledged request/result intermediates. Keep credentials outside packages and keep all queue directories outside `public_html`.

Deploy the matching Backlog timestamp fix as well: ticket creation and comments must store `time()` rather than a converted UTC date string or the legacy hard-coded comment date. Existing historical rows are left intact. Run `backlog/tests/work-history.php` and `legacy-id.php` before deployment, then verify a real ticket and comment through the private inbox.

## Sitemap refresh

When `happa-sitemap\build-sitemap.php` is installed beside this folder, the importer starts it in a separate PHP process
after each imported package, on an empty-queue run once 24 hours have passed since the last attempt, and whenever
`happa-sitemap\rebuild-requested` exists. The result is logged as `SITEMAP_REFRESHED` or `SITEMAP_FAILED` and never fails
an import. See `happa-sitemap/README.md`.

## IndexNow（2026-11-30）

取り込みで公開した記事の URL を、取り込みの直後に IndexNow（`https://api.indexnow.org/indexnow`）へ送り、Bing などの検索エンジンへ知らせる。
鍵は取り込みのフォルダーの `indexnow-key.txt`（32 桁の 16 進数）で、同じ鍵を `public_html/<鍵>.txt` として公開する（検索エンジンはこのファイルで鍵を確かめる）。
どちらかが無いか一致しなければ何も送らない。送信の失敗はログ（`INDEXNOW_FAILED`）に残すだけで、取り込みは失敗にしない。
一度にまとめて送る時は、取り込みのフォルダーに `indexnow-requested`（1 行 1 URL）を置くと、次の空の実行で送って消す。

## 技術ブログ（Tech_ja、2026-12-04）

トピックは `Blog_ja`（ja）・`Blog_en`（en）に加えて `Tech_ja`（技術ブログ、ja のみ）を受け付ける。技術記事は日本語だけの 1 記事のパッケージで、
トップページにも載り（新しい記事は常にトップ掲載）、`announce_on_x` / `x_image_post` で X に告知できる。告知文のハッシュタグはパッケージの文面で決める
（技術記事は `#CSharp #dotnet #AshwindChronicle` など）。Geeklog に `Tech_ja` トピックが無いか、取り込み用アカウントが編集できない場合は、そのパッケージは保存前に失敗する。
Qiita への連携は外部連携プラグイン（`crosspost`）で行う。

## コードの改行（2026-12-04）

Geeklog は HTML の記事を表示する時に本文の改行をすべて取り除くため、`<pre>` のコードが 1 行につながっていた（tech-001）。
取り込みは `<pre>`〜`</pre>` の中の改行を文字参照 `&#10;` に置き換えて保存する（表示で消えず、ブラウザーでは改行になる）。`<pre>` の外は変えない。
