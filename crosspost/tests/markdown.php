<?php
// Run from the repository root: php -n crosspost/tests/markdown.php
// The article HTML -> Markdown converter used for Qiita/Zenn drafts of Tech_ja articles (pure, no DOM/mbstring).
require_once dirname(__DIR__) . '/plugins/crosspost/classes/Markdown.php';
require_once dirname(__DIR__) . '/plugins/crosspost/classes/Drafts.php';
require_once dirname(__DIR__) . '/plugins/crosspost/classes/Articles.php';
use Happa\CrossPost\Markdown;
use Happa\CrossPost\Drafts;
use Happa\CrossPost\Articles;
use Happa\CrossPost\Text;

$count = 0;
function check($condition, $label, $actual = null)
{
    global $count;
    if (!$condition) { fwrite(STDERR, 'FAIL: ' . $label . ($actual !== null ? "\n---\n" . $actual . "\n---" : '') . "\n"); exit(1); }
    $count++; echo "PASS: $label\n";
}
function md($html, $images = null) { return Markdown::convert($html, 'https://www.happa.bz', $images); }

$out = md('<pre><code class="language-csharp">var list = new List&lt;int&gt;();
if (list.Count &gt; 0 &amp;&amp; ok) { }
</code></pre>');
check($out === "```csharp\nvar list = new List<int>();\nif (list.Count > 0 && ok) { }\n```\n", 'Code block keeps the language and decodes entities', $out);
$out = md('<pre class="lang-json">{"a": "```"}</pre><pre>plain  text
  indented</pre>');
check($out === "````json\n{\"a\": \"```\"}\n````\n\n```\nplain  text\n  indented\n```\n", 'Fence longer than backticks in the code; whitespace kept', $out);
$out = md('<p>Use <code>Span&lt;T&gt;</code> and <code>a`b</code>.</p>');
check($out === "Use `Span<T>` and `` a`b ``.\n", 'Inline code', $out);

$out = md('<ol start="3"><li>測る<ul><li>BenchmarkDotNet<li>GC<ul><li>Gen0</li></ul></li></ul></li><li>直す</li></ol>');
check($out === "3. 測る\n   - BenchmarkDotNet\n   - GC\n     - Gen0\n4. 直す\n", 'Nested lists (unclosed li, ol start)', $out);
$out = md('<ul><li>手順<pre><code class="language-sh">dotnet run -c Release
dotnet test</code></pre></li></ul>');
check($out === "- 手順\n\n  ```sh\n  dotnet run -c Release\n  dotnet test\n  ```\n", 'Code block inside a list item is indented', $out);

$out = md('<table><thead><tr><th>処理</th><th>時間</th></tr></thead><tbody><tr><td>前 | 旧</td><td>12&nbsp;ms</td></tr><tr><td><strong>後</strong><td>3 ms<br>(平均)</table>');
check($out === "| 処理 | 時間 |\n| --- | --- |\n| 前 \\| 旧 | 12\u{00A0}ms |\n| **後** | 3 ms<br>(平均) |\n", 'GFM table with escaped pipe and line break', $out);
$out = md('<table><tr><td>a</td><td>b</td></tr><tr><td>c</td></tr></table>');
check($out === "| a | b |\n| --- | --- |\n| c | |\n", 'Table without header cells uses the first row and pads', $out);

$images = function ($n) { return $n === 1 ? 'https://www.happa.bz/images/articles/t_1.png' : null; };
$out = md('<p>図: [image1]</p>[image2_left]<p><img src="/images/x.png" alt="構成[図]"> <img src="//cdn.example/y.png"> <img src="javascript:alert(1)"></p>', $images);
check($out === "図: ![](https://www.happa.bz/images/articles/t_1.png)\n\n![構成\\[図\\]](https://www.happa.bz/images/x.png) ![](https://cdn.example/y.png)\n", 'Images: registered tags resolved or dropped, URLs absolute, unsafe src dropped', $out);

$out = md('<h2>見出し &amp; <em>強調</em></h2><h3>小見出し</h3><h4>細目</h4><p>&quot;引用符&quot; &lt;T&gt; &#x2603; &copy;</p>');
check($out === "## 見出し & _強調_\n\n### 小見出し\n\n#### 細目\n\n\"引用符\" \\<T\\> ☃ ©\n", 'Headings and entities (angle brackets escaped in text)', $out);
$out = md('<p>Link to <a href="/article.php?story=a">the <b>article</b></a>, <a href="https://example.com/">ext</a> and <a href="#top">anchor</a>.<br>Next line.</p>');
check($out === "Link to [the **article**](https://www.happa.bz/article.php?story=a), [ext](https://example.com/) and anchor.  \nNext line.\n", 'Links and br', $out);
$out = md('<blockquote><p>一段目</p><p>二段目 <i>斜体</i></p></blockquote><hr><div>本文<span>続き</span></div><script>alert(1)</script><!-- c --><p></p>');
check($out === "> 一段目\n>\n> 二段目 _斜体_\n\n---\n\n本文続き\n", 'Blockquote, hr, unknown tags, script and comments', $out);
$out = md("<p>One\n   two</p>Loose text<p>Three<p>Four");
check($out === "One two\n\nLoose text\n\nThree\n\nFour\n", 'Whitespace collapsed; unclosed paragraphs', $out);

// Tech_ja drafts: origin note, full body, game line, tags, Zenn type tech, no itch.io/Reddit.
$dir = (getenv('CROSSPOST_TEST_DIR') ?: sys_get_temp_dir() . '/crosspost-tests') . '/markdown-' . bin2hex(random_bytes(4));
mkdir($dir, 0750, true);
file_put_contents($dir . '/tech-gc-alloc_2.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
$tech = Articles::summary(array('sid' => 'tech-gc-alloc', 'title' => 'C# の確保を減らして日次処理を 3 倍速くした', 'blog_topic' => 'Tech_ja',
    'introtext' => '<p>日次処理の GC を減らしました。</p>[image1]', 'bodytext' => '<h2>手順</h2><pre><code class="language-csharp">Span&lt;int&gt; s;</code></pre>[image2]'), $dir, 'https://www.happa.bz');
check($tech['kind'] === 'tech' && $tech['lang'] === 'ja' && strpos($tech['markdown'], "![](https://www.happa.bz/images/articles/tech-gc-alloc_2.png)") !== false
    && strpos($tech['markdown'], '[image1]') === false, 'Tech summary converts intro and body; missing image dropped', $tech['markdown']);
$drafts = Drafts::build(array($tech));
check(array_keys($drafts) === array('bluesky', 'mastodon', 'qiita', 'zenn'), 'No itch.io/Reddit drafts for a technical article');
$qiita = $drafts['qiita']['body'];
check(strpos($qiita, '> この記事は [Happa 技術ブログ](https://www.happa.bz/article.php?story=tech-gc-alloc) に掲載した記事を、手順とコードを中心に再構成したものです。' . "\n\n日次処理の GC を減らしました。") === 0, 'Qiita body starts with the origin note', $qiita);
check(strpos($qiita, "## 手順\n\n```csharp\nSpan<int> s;\n```") !== false && substr_count(rtrim(substr($qiita, strrpos($qiita, "\n---\n") + 5)), "\n") <= 1
    && strpos($qiita, 'Ashwind Chronicle](https://www.happa.bz/)') !== false, 'Full body with code; game note is the last 1-2 lines', $qiita);
check($drafts['qiita']['tags'] === array('C#', '.NET', 'パフォーマンス', 'ゲーム開発'), 'Tech Qiita tags');
check(strpos($drafts['zenn']['body'], "type: \"tech\"\ntopics: [\"csharp\", \"dotnet\", \"performance\"]\npublished: false\n---\n\n> この記事は [Happa 技術ブログ]") !== false, 'Zenn front matter type tech, then the origin note', $drafts['zenn']['body']);
check(strpos($drafts['bluesky']['text'], '#CSharp #dotnet #AshwindChronicle') !== false && strpos($drafts['mastodon']['text'], '#CSharp #dotnet #AshwindChronicle') !== false
    && strpos($drafts['bluesky']['text'], '#gamedev') === false, 'Tech hashtags for Bluesky and Mastodon');
Drafts::validate('qiita', $drafts['qiita'], array($tech['sid'] => $tech));
Drafts::validate('bluesky', $drafts['bluesky'], array($tech['sid'] => $tech));
check(Text::graphemeCount($drafts['bluesky']['text']) <= 300, 'Tech drafts validate');
echo "TOTAL: $count checks passed\n";
