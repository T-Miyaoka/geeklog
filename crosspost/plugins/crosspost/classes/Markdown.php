<?php
namespace Happa\CrossPost;

/**
 * Article HTML to Markdown (Qiita / Zenn) for technical articles. Pure PHP: no DOM, mbstring or
 * Geeklog, so it runs under php -n. A small tokenizer builds a tree that tolerates the loose HTML
 * of Geeklog articles (unclosed p / li / td, void elements), then each element is rendered.
 *
 * Supported: h1-h6, p/div, br, ul/ol (nested, start), pre>code (language-xxx / lang-xxx) as fenced
 * blocks, inline code, a, img, table (GFM), blockquote, hr, strong/b, em/i, figure/figcaption.
 * Other tags are dropped and their text kept; script/style are removed. Geeklog image tags
 * [imageN] / [imageN_left] / [unscaledN] become the URL the resolver returns, or are dropped.
 */
class Markdown
{
    const VOID = array('br', 'img', 'hr', 'input', 'meta', 'link', 'source', 'wbr', 'col', 'area', 'embed', 'param', 'track');
    const BLOCK = array('p', 'div', 'section', 'article', 'header', 'footer', 'main', 'aside', 'nav', 'figure', 'figcaption',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'pre', 'blockquote', 'table', 'hr', 'dl', 'dt', 'dd');

    private $siteUrl;
    private $codes = array();

    /**
     * @param string        $html      intro + body HTML
     * @param string        $siteUrl   e.g. https://www.happa.bz (relative links and images become absolute)
     * @param callable|null $imageUrl  function (int $number): ?string for Geeklog [imageN] tags
     */
    public static function convert($html, $siteUrl, ?callable $imageUrl = null)
    {
        $converter = new self();
        $converter->siteUrl = rtrim((string) $siteUrl, '/');
        $html = preg_replace_callback('/\[(?:image|unscaled)(\d+)(?:_left|_right)?\]/i', function ($m) use ($imageUrl) {
            $url = $imageUrl ? $imageUrl((int) $m[1]) : null;
            return $url ? '<img src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" alt="">' : '';
        }, (string) $html);
        $tree = self::parse($html);
        return $converter->finish($converter->blocks($tree['children']));
    }

    // ---- Parsing ----

    public static function parse($html)
    {
        $html = preg_replace('/<!--.*?-->/s', '', $html);
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $html);
        $root = array('tag' => '#root', 'attrs' => array(), 'children' => array());
        $stack = array(&$root);
        $tokens = preg_split('/(<\/?[A-Za-z][^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        foreach ($tokens as $token) {
            if (!preg_match('#^<(/?)([A-Za-z][A-Za-z0-9]*)([^>]*)>$#', $token, $m)) {
                $top = &$stack[count($stack) - 1];
                $top['children'][] = array('text' => $token);
                unset($top);
                continue;
            }
            $name = strtolower($m[2]);
            if ($m[1] === '/') {
                for ($i = count($stack) - 1; $i > 0; $i--) {
                    if ($stack[$i]['tag'] === $name) { array_splice($stack, $i); break; }
                    // A closing list/table/blockquote never closes past its own container.
                    if (in_array($stack[$i]['tag'], array('ul', 'ol', 'table', 'blockquote'), true) && !in_array($name, array('ul', 'ol', 'table', 'blockquote'), true)) { break; }
                }
                continue;
            }
            self::implicitClose($stack, $name);
            $node = array('tag' => $name, 'attrs' => self::attributes($m[3]), 'children' => array());
            $top = &$stack[count($stack) - 1];
            $top['children'][] = $node;
            $index = count($top['children']) - 1;
            if (!in_array($name, self::VOID, true) && substr(rtrim($m[3]), -1) !== '/') {
                $stack[] = &$top['children'][$index];
            }
            unset($top);
        }
        return $root;
    }

    private static function implicitClose(array &$stack, $name)
    {
        $closes = array('p' => array('p'), 'li' => array('li'), 'td' => array('td', 'th'), 'th' => array('td', 'th'),
            'tr' => array('tr', 'td', 'th'), 'dt' => array('dt', 'dd'), 'dd' => array('dt', 'dd'));
        $barriers = array('li' => array('ul', 'ol'), 'td' => array('tr', 'table'), 'th' => array('tr', 'table'),
            'tr' => array('table', 'thead', 'tbody', 'tfoot'), 'dt' => array('dl'), 'dd' => array('dl'));
        if (in_array($name, self::BLOCK, true) && $stack[count($stack) - 1]['tag'] === 'p') { array_pop($stack); }
        if (!isset($closes[$name])) { return; }
        for ($i = count($stack) - 1; $i > 0; $i--) {
            if (in_array($stack[$i]['tag'], $closes[$name], true)) { array_splice($stack, $i); return; }
            if (isset($barriers[$name]) && in_array($stack[$i]['tag'], $barriers[$name], true)) { return; }
            if ($name === 'p') { return; }
        }
    }

    private static function attributes($text)
    {
        $attrs = array();
        if (preg_match_all('/([A-Za-z_:][A-Za-z0-9_:.-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/', $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $a) {
                $value = isset($a[4]) && $a[4] !== '' ? $a[4] : (isset($a[3]) && $a[3] !== '' ? $a[3] : $a[2]);
                $attrs[strtolower($a[1])] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        return $attrs;
    }

    // ---- Rendering ----

    private static function decode($text) { return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }

    /** Text of a subtree as it is (for code). */
    private static function raw(array $node)
    {
        if (isset($node['text'])) { return self::decode($node['text']); }
        if ($node['tag'] === 'br') { return "\n"; }
        $out = '';
        foreach ($node['children'] as $child) { $out .= self::raw($child); }
        return $out;
    }

    private function url($url)
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/^(?:javascript|data|vbscript):/i', $url)) { return ''; }
        if (preg_match('#^(?:https?:|mailto:|\#)#i', $url)) { return $url; }
        if (strpos($url, '//') === 0) { return 'https:' . $url; }
        return $this->siteUrl . '/' . ltrim($url, '/');
    }

    private static function wrap($inner, $mark)
    {
        if (trim($inner) === '') { return $inner; }
        preg_match('/^(\s*)(.*?)(\s*)$/s', $inner, $m);
        return $m[1] . $mark . $m[2] . $mark . $m[3];
    }

    private function inline(array $nodes)
    {
        $out = '';
        foreach ($nodes as $node) {
            if (isset($node['text'])) {
                $text = preg_replace('/[ \t\r\n]+/', ' ', self::decode($node['text']));
                $out .= str_replace(array('<', '>'), array('\\<', '\\>'), $text);
                continue;
            }
            $tag = $node['tag'];
            if ($tag === 'br') { $out .= "\x01\n"; }
            elseif ($tag === 'img') {
                $src = $this->url(isset($node['attrs']['src']) ? $node['attrs']['src'] : '');
                if ($src !== '') { $out .= '![' . str_replace(array('[', ']'), array('\\[', '\\]'), isset($node['attrs']['alt']) ? $node['attrs']['alt'] : '') . '](' . $src . ')'; }
            } elseif ($tag === 'strong' || $tag === 'b') { $out .= self::wrap($this->inline($node['children']), '**'); }
            elseif ($tag === 'em' || $tag === 'i') { $out .= self::wrap($this->inline($node['children']), '_'); }
            elseif ($tag === 'code' || $tag === 'kbd' || $tag === 'samp') {
                $code = preg_replace('/[\r\n]+/', ' ', self::raw($node));
                if ($code !== '') {
                    $fence = strpos($code, '`') === false ? '`' : '``';
                    $out .= $fence === '`' ? '`' . $code . '`' : '`` ' . $code . ' ``';
                }
            } elseif ($tag === 'a') {
                $inner = $this->inline($node['children']);
                $href = $this->url(isset($node['attrs']['href']) ? $node['attrs']['href'] : '');
                if ($href === '' || $href[0] === '#') { $out .= $inner; }
                elseif (trim($inner) === '') { $out .= '<' . $href . '>'; }
                else { $out .= '[' . trim($inner) . '](' . $href . ')'; }
            } elseif (in_array($tag, self::BLOCK, true)) {
                $out .= "\n\n" . $this->block($node) . "\n\n";
            } else { $out .= $this->inline($node['children']); }
        }
        return $out;
    }

    /** Renders a run of sibling nodes; inline runs become paragraphs. */
    private function blocks(array $nodes)
    {
        $parts = array(); $run = array();
        $flush = function () use (&$run, &$parts) {
            if ($run) { $text = trim($this->inline($run), " \n"); if ($text !== '') { $parts[] = $text; } $run = array(); }
        };
        foreach ($nodes as $node) {
            if (!isset($node['text']) && in_array($node['tag'], self::BLOCK, true)) {
                $flush();
                $block = $this->block($node);
                if (trim($block) !== '') { $parts[] = $block; }
            } else { $run[] = $node; }
        }
        $flush();
        return implode("\n\n", $parts);
    }

    private function block(array $node)
    {
        $tag = $node['tag'];
        if (preg_match('/^h([1-6])$/', $tag, $m)) {
            return str_repeat('#', (int) $m[1]) . ' ' . trim(str_replace(array("\x01\n", "\n"), ' ', $this->inline($node['children'])));
        }
        if ($tag === 'hr') { return '---'; }
        if ($tag === 'pre') { return $this->code($node); }
        if ($tag === 'ul' || $tag === 'ol') { return $this->listing($node); }
        if ($tag === 'blockquote') {
            $inner = trim($this->blocks($node['children']), "\n");
            return implode("\n", array_map(function ($line) { return $line === '' ? '>' : '> ' . $line; }, explode("\n", $inner)));
        }
        if ($tag === 'table') { return $this->table($node); }
        return trim($this->blocks($node['children']), " \n");
    }

    private function code(array $node)
    {
        $language = '';
        $sources = array($node);
        foreach ($node['children'] as $child) { if (isset($child['tag']) && $child['tag'] === 'code') { $sources[] = $child; } }
        foreach ($sources as $source) {
            $class = isset($source['attrs']['class']) ? $source['attrs']['class'] : '';
            if (preg_match('/(?:^|\s)(?:language|lang)-([A-Za-z0-9_+#.-]+)/', $class, $m)) { $language = $m[1]; }
        }
        $text = rtrim(preg_replace('/^\r?\n/', '', str_replace("\r\n", "\n", self::raw($node))));
        $fence = '```';
        while (strpos($text, $fence) !== false) { $fence .= '`'; }
        $this->codes[] = $fence . $language . "\n" . $text . "\n" . $fence;
        return "\x02" . (count($this->codes) - 1) . "\x02";
    }

    private function listing(array $node)
    {
        $ordered = $node['tag'] === 'ol';
        $number = $ordered && isset($node['attrs']['start']) && preg_match('/^\d{1,9}$/D', $node['attrs']['start']) ? (int) $node['attrs']['start'] : 1;
        $items = array();
        foreach ($node['children'] as $child) {
            if (isset($child['text'])) { continue; }
            $children = $child['tag'] === 'li' ? $child['children'] : array($child);
            $marker = $ordered ? ($number++) . '. ' : '- ';
            // A sub-list right after the item text stays tight (no blank line before it).
            $content = preg_replace('/\n\n(?=- |\d+\. )/', "\n", trim($this->blocks($children), " \n"));
            $lines = explode("\n", $content);
            $pad = str_repeat(' ', strlen($marker));
            foreach ($lines as $i => $line) { $lines[$i] = $i === 0 ? $marker . $line : ($line === '' ? '' : $pad . $line); }
            $items[] = implode("\n", $lines);
        }
        return implode("\n", $items);
    }

    private function table(array $node)
    {
        $rows = array(); $headerRows = 0;
        $collect = function (array $parent, $inHead) use (&$collect, &$rows, &$headerRows) {
            foreach ($parent['children'] as $child) {
                if (isset($child['text'])) { continue; }
                if (in_array($child['tag'], array('thead', 'tbody', 'tfoot'), true)) { $collect($child, $child['tag'] === 'thead'); continue; }
                if ($child['tag'] !== 'tr') { continue; }
                $cells = array(); $allTh = true;
                foreach ($child['children'] as $cell) {
                    if (isset($cell['text']) || !in_array($cell['tag'], array('td', 'th'), true)) { continue; }
                    $allTh = $allTh && $cell['tag'] === 'th';
                    $text = trim(preg_replace('/\s*\n\s*/', ' ', str_replace("\x01\n", '<br>', $this->inline($cell['children']))));
                    $cells[] = str_replace('|', '\\|', $text);
                }
                if (!$cells) { continue; }
                if (($inHead || $allTh) && count($rows) === $headerRows) { $headerRows++; }
                $rows[] = $cells;
            }
        };
        $collect($node, false);
        if (!$rows) { return ''; }
        $width = max(array_map('count', $rows));
        $line = function ($cells) use ($width) { return '| ' . implode(' | ', array_pad($cells, $width, '')) . ' |'; };
        $out = array($line($rows[0]), '|' . str_repeat(' --- |', $width));
        foreach (array_slice($rows, 1) as $row) { $out[] = $line($row); }
        return implode("\n", $out);
    }

    private function finish($text)
    {
        $lines = explode("\n", str_replace("\r", '', $text));
        foreach ($lines as $i => $line) {
            $line = rtrim($line, ' ');
            $lines[$i] = preg_replace('/(?<=\S) {2,}(?=\S)/', ' ', $line);
        }
        $text = preg_replace("/\n{3,}/", "\n\n", trim(implode("\n", $lines), "\n"));
        $text = str_replace("\x01", '  ', $text);
        // Code blocks go back last, untouched, indented like the line that held them (lists, quotes).
        $codes = $this->codes;
        $text = preg_replace_callback('/^((?:[ >]|- |\d+\. )*)\x02(\d+)\x02$/m', function ($m) use ($codes) {
            $lines = explode("\n", $codes[(int) $m[2]]);
            // Continuation lines keep quote marks and replace list markers by spaces.
            $continuation = preg_replace_callback('/- |\d+\. /', function ($marker) { return str_repeat(' ', strlen($marker[0])); }, $m[1]);
            foreach ($lines as $i => $line) { if ($i > 0) { $lines[$i] = $line === '' ? rtrim($continuation) : $continuation . $line; } }
            return $m[1] . implode("\n", $lines);
        }, $text);
        return $text . "\n";
    }
}
