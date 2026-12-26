<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

function forum_module_read(string $relative): string
{
    if (!preg_match('~\A(?:data/forums\.txt|data/[0-9]{1,10}/(?:topics\.txt|closed\.txt|stiky\.txt|topic[0-9]{1,10}\.txt))\z~', $relative)) return '';
    $root = SITE_ROOT . '/data/.legacy-forum/';
    $file = $root . $relative . '.data';
    if (is_link($root) || is_link($file) || !is_file($file) || filesize($file) > 16777216) return '';
    $real = realpath($file);
    $realRoot = realpath($root);
    if ($real === false || $realRoot === false || strpos($real, $realRoot . DIRECTORY_SEPARATOR) !== 0) return '';
    $data = file_get_contents($real);
    return is_string($data) && preg_match('//u', $data) === 1 ? $data : '';
}

function forum_module_text(string $text): string
{
    $text = preg_replace('~<br\s*/?>~i', "\n", $text);
    return nl2br(site_escape(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')), false);
}

function forum_module_legacy_url(string $url): string
{
    static $enabled = null;
    if ($enabled === null) $enabled = !empty(site_settings()['legacyEwcCompatibility']);
    if (!$enabled || !is_file(SITE_ROOT . '/app/compat-ewc-old-go.php')) return $url;
    $parts = parse_url($url);
    if (!is_array($parts) || !isset($parts['query']) || !preg_match('~(?:\A|/)go\.php\z~i', $parts['path'] ?? '')) return $url;
    $host = strtolower($parts['host'] ?? '');
    $own = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    if ($host !== '' && preg_replace('/^www\./', '', $host) !== preg_replace('/^www\./', '', $own)) return $url;
    require_once SITE_ROOT . '/app/compat-ewc-old-go.php';
    return site_legacy_go_target($parts['query']) ?? $url;
}

/** Correct legacy links to this installation while retaining their path and query. */
function forum_module_own_url(string $url, string $base = ''): string
{
    $parts = parse_url($url); $own = function_exists('site_host') ? site_host() : '';
    if (!is_array($parts) || $own === '' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || !in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true)
        || preg_replace('/^www\./', '', strtolower(rtrim($parts['host'], '.'))) !== preg_replace('/^www\./', '', strtolower(rtrim($own, '.')))) return $url;
    $currentPort = preg_match('/:([0-9]{1,5})\z/', (string)($_SERVER['HTTP_HOST'] ?? ''), $m) ? (int)$m[1] : 0;
    if (isset($parts['port']) && !in_array((int)$parts['port'], [80,443,$currentPort], true)) return $url;
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $secure ? 'https' : strtolower($parts['scheme']);
    $port = $currentPort && $currentPort !== ($scheme === 'https' ? 443 : 80) ? ':' . $currentPort : '';
    $path = $parts['path'] ?? '/';
    $prefix = rtrim($base, '/');
    if ($prefix !== '' && $path === '/index.php' && isset($parts['query'])) {
        parse_str($parts['query'], $query);
        if (isset($query['page']) || (is_string($query['action'] ?? null) && strtolower($query['action']) === 'forum')) $path = $prefix . $path;
    }
    return $scheme . '://' . $own . $port . $path . (isset($parts['query']) ? '?' . $parts['query'] : '') . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
}

function forum_module_link_href(string $url, string $base = ''): string
{
    $url = forum_module_own_url($url, $base);
    $parts = parse_url($url);
    if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) return $url;
    $host = strtolower((string)$parts['host']);
    $own = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($own !== '' && preg_replace('/^www\./', '', $host) === preg_replace('/^www\./', '', $own)) return $url;
    $version = is_file(SITE_ROOT . '/app/version.php') ? (string) require SITE_ROOT . '/app/version.php' : '';
    if (!is_file(SITE_ROOT . '/go.php') && empty(site_settings()['legacyEwcCompatibility']) && ($version === '' || version_compare($version, '1.6.139', '<'))) return $url;
    return site_url($base, 'go.php') . '?' . rawurlencode(strrev($url));
}

function forum_module_bbcode_link(string $raw, string $label, string $base = ''): string
{
    $original = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\r\n\"'");
    $url = forum_module_own_url(forum_module_legacy_url($original), $base);
    if ($url !== $original && html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8') === $original) $label = site_escape($url);
    if (preg_match('~\A(?:https?://[^\s<>"\']+|/(?!/)[^\s<>"\']*|[A-Za-z0-9_][A-Za-z0-9_./?=&%#-]*)\z~i', $url)) {
        return '<a href="' . str_replace(['[', ']'], ['&#91;', '&#93;'], site_escape(forum_module_link_href($url, $base))) . '" rel="ugc nofollow noopener noreferrer">' . $label . '</a>';
    }
    return $label;
}

function forum_module_external_image_link(string $url): string
{
    $ru = site_region_settings()['public'] === 'ru';
    $label = $ru ? '⚠ Внимание: переход на внешний сайт' : '⚠ External link — opens another site';
    $title = $ru ? 'Внешняя ссылка. Переход откроет сайт, на котором размещено изображение.' : 'External link. This opens the site hosting the image.';
    return '<a href="' . site_escape($url) . '" rel="ugc nofollow noopener noreferrer" title="' . site_escape($title) . '">' . site_escape($label) . '</a>';
}

function forum_module_autolink(string $html, string $base = ''): string
{
    $parts = preg_split('~(<[^>]*>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts)) return $html;
    $inside = 0;
    foreach ($parts as &$part) {
        if (isset($part[0]) && $part[0] === '<') {
            if (preg_match('~^<(?:a|pre|code)\b~i', $part)) $inside++;
            elseif (preg_match('~^</(?:a|pre|code)\s*>~i', $part)) $inside = max(0, $inside - 1);
            continue;
        }
        if ($inside) continue;
        $part = preg_replace_callback('~https?://[^\s<>"\[\]]+~iu', static function (array $match) use ($base): string {
            $value = rtrim($match[0], '.,;!'); $suffix = substr($match[0], strlen($value));
            $url = forum_module_own_url(forum_module_legacy_url(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')), $base);
            if (!preg_match('~\Ahttps?://[^\s<>"\']+\z~i', $url)) return $match[0];
            $text = $url === html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8') ? $value : site_escape($url);
            return '<a href="' . site_escape(forum_module_link_href($url, $base)) . '" rel="ugc nofollow noopener noreferrer">' . $text . '</a>' . $suffix;
        }, $part) ?? $part;
    }
    return implode('', $parts);
}

/** Render only the historical BBCode that can be represented safely. */
function forum_module_bbcode(string $html, string $base = ''): string
{
    $parts = preg_split('~(\[code\].*?\[/code\])~isu', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts)) return $html;
    foreach ($parts as $index => $part) {
        if (preg_match('~\A\[code\](.*?)\[/code\]\z~isu', $part, $code)) {
            $codeText = preg_replace('~<br\s*/?>\r?\n?~i', "\n", $code[1]) ?? $code[1];
            $parts[$index] = '<pre><code>' . site_escape(html_entity_decode($codeText, ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</code></pre>';
            continue;
        }
        $part = preg_replace_callback('~\[img\]\s*([^\[\]<>\s]+)\s*\[/img\]~iu', static function (array $m) use ($base): string {
            $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/[\x00-\x20\x7f<>"\']/', $url)) return site_escape($m[0]);
            $parsed = parse_url($url);
            if ($parsed === false || isset($parsed['user']) || isset($parsed['pass'])) return site_escape($m[0]);
            $scheme = strtolower($parsed['scheme'] ?? '');
            $host = strtolower($parsed['host'] ?? '');
            $siteHost = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
            $sameHost = $host !== '' && preg_replace('/^www\./', '', $host) === preg_replace('/^www\./', '', $siteHost);
            if ($sameHost && in_array($scheme, ['http', 'https'], true)) $url = ($parsed['path'] ?? '/') . (isset($parsed['query']) ? '?' . $parsed['query'] : '');
            elseif ($host !== '' && $scheme === 'http') $url = 'https://' . substr($url, 7);
            elseif ($host !== '' && $scheme !== 'https') return site_escape($m[0]);
            elseif ($host === '' && ($scheme !== '' || substr($url, 0, 2) === '//')) return site_escape($m[0]);
            if ($host === '' && substr($url, 0, 1) !== '/') $url = '/' . $url;
            if (strpos(rawurldecode($url), '..') !== false) return site_escape($m[0]);
            if ($host !== '' && !$sameHost) return forum_module_external_image_link($url);
            if (!preg_match('~\.(?:png|jpe?g|gif|webp)(?:\?[^#]*)?(?:\#.*)?$~i', $url)) {
                $label = site_region_settings()['public'] === 'ru' ? 'Открыть изображение' : 'Open image';
                return '<a href="' . site_escape(forum_module_link_href($url, $base)) . '" rel="ugc nofollow noopener noreferrer">' . $label . '</a>';
            }
            return '<img src="' . site_escape($url) . '" alt="" loading="lazy" style="max-width:100%;height:auto">';
        }, $part) ?? $part;
        foreach (['b' => 'strong', 'i' => 'em', 'u' => 'u', 'sup' => 'sup', 'q' => 'blockquote'] as $old => $tag) {
            $part = preg_replace('~\[' . $old . '\](.*?)\[/' . $old . '\]~isu', '<' . $tag . '>$1</' . $tag . '>', $part) ?? $part;
        }
        $part = preg_replace_callback('~\[e\]([a-f0-9]{1,6}(?:-[a-f0-9]{1,6}){0,7})\[/e\]~i', static function (array $match): string {
            $emoji = '';
            foreach (explode('-', $match[1]) as $hex) {
                $code = hexdec($hex);
                if ($code < 0x20 || ($code >= 0x7f && $code <= 0x9f) || ($code >= 0xd800 && $code <= 0xdfff) || $code > 0x10ffff) return $match[0];
                $emoji .= '&#x' . dechex($code) . ';';
            }
            return $emoji;
        }, $part) ?? $part;
        $part = preg_replace_callback('~\[a\s+href=([^\]]+)\](.*?)\[/a\]~isu', static function (array $m) use ($base): string {
            return forum_module_bbcode_link($m[1], $m[2], $base);
        }, $part) ?? $part;
        $part = preg_replace_callback('~\[url=([^\]]+)\](.*?)\[/url\]~isu', static function (array $m) use ($base): string {
            return forum_module_bbcode_link($m[1], $m[2], $base);
        }, $part) ?? $part;
        $part = preg_replace_callback('~\[url\]([^\[\]<>]+)\[/url\]~iu', static function (array $m) use ($base): string {
            return forum_module_bbcode_link($m[1], $m[1], $base);
        }, $part) ?? $part;
        if (is_file(SITE_ROOT . '/app/forum-smileys.php')) {
            require_once SITE_ROOT . '/app/forum-smileys.php';
            $smileys = forum_smiley_map();
            $fragments = preg_split('~(<[^>]*>)~', $part, -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach ($fragments ?: [] as $fragmentIndex => $fragment) {
                if (isset($fragment[0]) && $fragment[0] === '<') continue;
                $fragments[$fragmentIndex] = preg_replace_callback('~#([A-Za-z0-9_]{1,48})#~', static function (array $m) use ($smileys, $base): string {
                $name = strtolower($m[1]);
                if (!isset($smileys[$name])) return $m[0];
                return '<img src="' . site_escape(site_url($base, 'app/forum-route.php') . '?smiley=' . rawurlencode($name)) . '" alt="' . site_escape($m[0]) . '" title="' . site_escape($m[0]) . '" style="display:inline-block;width:1.6em;height:1.6em;vertical-align:middle">';
                }, $fragment) ?? $fragment;
            }
            if (is_array($fragments)) $part = implode('', $fragments);
        }
        $parts[$index] = preg_replace_callback('~\[quote(?:(?:=|\s+user=)([^\]\r\n]{0,160}))?\](.*?)\[/quote\]~isu', static function (array $match): string {
            $author = trim($match[1] ?? '');
            return '<blockquote>' . ($author !== '' ? '<strong>' . $author . '</strong><br>' : '') . $match[2] . '</blockquote>';
        }, $part) ?? $part;
    }
    $result = str_replace('<blockquote>', '<blockquote style="margin:1rem 0;padding:.8rem 1rem;border:1px solid var(--line);border-inline-start:4px solid var(--accent);border-radius:.35rem;background:var(--surface);color:var(--ink);overflow-wrap:anywhere">', implode('', $parts));
    $codeLabel = site_region_settings()['public'] === 'ru' ? 'Код' : 'Code';
    $syntaxLabel = site_region_settings()['public'] === 'ru' ? 'Язык подсветки' : 'Syntax language';
    $autoLabel = site_region_settings()['public'] === 'ru' ? 'Авто' : 'Auto';
    $result = str_replace('<pre>', '<div style="margin:1rem 0;min-width:0;max-width:100%"><div style="display:flex;align-items:center;gap:.5rem;padding:.4rem .8rem;border:1px solid var(--line);border-bottom:0;border-radius:.6rem .6rem 0 0;background:var(--surface);color:var(--ink);font-size:.8rem;font-weight:700"><span style="white-space:nowrap;margin-inline-end:auto">&lt;/&gt; ' . $codeLabel . '</span><select data-forum-code-mode aria-label="' . $syntaxLabel . '" hidden style="box-sizing:border-box;width:8.5rem;max-width:45%;height:2.25rem;min-height:0;margin:0;padding:.25rem 1.8rem .25rem .6rem"><option value="auto">' . $autoLabel . '</option><option value="html">HTML</option><option value="css">CSS</option><option value="javascript">JavaScript</option><option value="php">PHP</option><option value="apache">Apache</option><option value="raw">RAW</option></select></div><pre data-forum-code style="margin:0;padding:1rem;border:1px solid var(--line);border-radius:0 0 .6rem .6rem;background:var(--surface);white-space:pre;overflow:auto;max-width:100%;box-sizing:border-box">', $result);
    $result = str_replace('</pre>', '</pre></div>', $result);
    $result = str_replace('<option value="html">HTML</option>', '<option value="c">C / C++</option><option value="html">HTML</option>', $result);
    $copyLabel = site_region_settings()['public'] === 'ru' ? 'Копировать код' : 'Copy code';
    $copiedLabel = site_region_settings()['public'] === 'ru' ? 'Скопировано' : 'Copied';
    $result = str_replace('</select></div><pre data-forum-code', '</select><button type="button" data-forum-code-copy data-copied-label="' . $copiedLabel . '" title="' . $copyLabel . '" aria-label="' . $copyLabel . '" hidden style="box-sizing:border-box;width:2.25rem;height:2.25rem;min-height:0;margin:0;padding:0;line-height:1;flex:none"><svg aria-hidden="true" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg></button></div><pre data-forum-code', $result);
    return forum_module_autolink($result, $base);
}

function forum_module_message(string $text, string $base = ''): string
{
    if (!class_exists('DOMDocument')) return forum_module_bbcode(forum_module_text($text), $base);
    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    try {
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="forum-message">' . $text . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $container = $dom->getElementById('forum-message');
        if (!$container) return forum_module_text($text);
        $render = static function ($node) use (&$render, $base): string {
            if ($node instanceof DOMText) return site_escape($node->nodeValue);
            if (!$node instanceof DOMElement) return '';
            $tag = strtolower($node->tagName);
            if (in_array($tag, ['script','style','iframe','object','embed','form','input','button'], true)) return '';
            $content = '';
            foreach ($node->childNodes as $child) $content .= $render($child);
            if ($tag === 'br') return '<br>';
            if ($tag === 'a') {
                $original = trim($node->getAttribute('href'));
                $href = forum_module_own_url(forum_module_legacy_url($original), $base);
                if ($href !== $original && $node->childNodes->length === 1 && $node->firstChild instanceof DOMText && trim($node->textContent) === $original) $content = site_escape($href);
                if (preg_match('~\A(?:https?://[^\s<>"\']+|/(?!/)[^\s<>"\']*)\z~i', $href))
                    return '<a href="' . str_replace(['[', ']'], ['&#91;', '&#93;'], site_escape(forum_module_link_href($href, $base))) . '" rel="ugc nofollow noopener noreferrer">' . $content . '</a>';
                return $content;
            }
            if ($tag === 'img') {
                $src = trim($node->getAttribute('src'));
                if (preg_match('~\A/(?:i/forum|uploads|gallery|images)/[A-Za-z0-9_./%\-]+\.(?:png|jpe?g|gif|webp)\z~i', $src) && strpos($src, '..') === false)
                    return '<img src="' . site_escape($src) . '" alt="' . site_escape($node->getAttribute('alt')) . '" loading="lazy">';
                $external = parse_url($src);
                if (is_array($external) && in_array(strtolower($external['scheme'] ?? ''), ['http', 'https'], true) && !empty($external['host'])
                    && !isset($external['user']) && !isset($external['pass'])
                    && !preg_match('/[\x00-\x20\x7f<>"\']/', $src)) {
                    return forum_module_external_image_link($src);
                }
                return '';
            }
            if (in_array($tag, ['p','strong','b','em','i','u','s','blockquote','ul','ol','li','pre','code'], true)) return '<' . $tag . '>' . $content . '</' . $tag . '>';
            return $content;
        };
        $result = '';
        foreach ($container->childNodes as $child) $result .= $render($child);
        return forum_module_bbcode($result, $base);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
}

function forum_module_sections(bool $admin = false): array
{
    $sections = [];
    $settings = site_read_record(SITE_ROOT . '/data/.forum-section-settings.php', 262144);
    foreach (preg_split('/\r\n|\r|\n/', forum_module_read('data/forums.txt')) as $line) {
        $fields = explode('|', $line);
        if (count($fields) < 11 || !ctype_digit($fields[1]) || !in_array(trim($fields[10]), ['0','1'], true)) continue;
        if (!empty($settings['_removed'][$fields[1]])) continue;
        $meta = is_array($settings['_section_meta'][$fields[1]] ?? null) ? $settings['_section_meta'][$fields[1]] : [];
        $private = array_key_exists('private', $meta) ? !empty($meta['private']) : trim($fields[10]) === '1';
        if ($private && !$admin) continue;
        $allowTopics = trim($fields[8]) === '1';
        if (isset($settings[$fields[1]]) && is_bool($settings[$fields[1]])) $allowTopics = $settings[$fields[1]];
        $moderators = array_values(array_filter(array_map('trim', explode(',', $fields[4])), 'strlen'));
        if (is_array($settings['_moderators'][$fields[1]] ?? null)) $moderators = $settings['_moderators'][$fields[1]];
        $ratingMap = is_array($settings['_ratings'] ?? null) ? $settings['_ratings'] : [];
        $ratings = array_key_exists($fields[1], $ratingMap) ? $ratingMap[$fields[1]] === true : $fields[1] === (string)forum_module_settings()['reviews_section'];
        $guestMap = is_array($settings['_guest_replies'] ?? null) ? $settings['_guest_replies'] : [];
        $guestReplies = !$private && !empty($guestMap[$fields[1]]);
        $sections[$fields[1]] = ['title' => (string)($meta['title'] ?? $fields[2]), 'description' => (string)($meta['description'] ?? $fields[3]), 'create' => $allowTopics, 'private'=>$private,
            'icon' => (string)($meta['icon'] ?? trim($fields[9])), 'rules_label'=>(string)($meta['rules_label'] ?? $fields[5]), 'rules_url'=>(string)($meta['rules_url'] ?? $fields[6]), 'moderators'=>$moderators, 'ratings'=>$ratings, 'guest_replies'=>$guestReplies];
    }
    foreach (is_array($settings['_created'] ?? null) ? $settings['_created'] : [] as $id => $meta) {
        $id = (string)$id;
        if (!ctype_digit($id) || !is_array($meta) || isset($sections[$id]) || !empty($settings['_removed'][$id])) continue;
        $override = is_array($settings['_section_meta'][$id] ?? null) ? $settings['_section_meta'][$id] : [];
        $meta = array_merge($meta, $override);
        $private = !empty($meta['private']);
        if ($private && !$admin) continue;
        $sections[$id] = ['title'=>(string)($meta['title'] ?? ''), 'description'=>(string)($meta['description'] ?? ''),
            'icon'=>(string)($meta['icon'] ?? ''), 'private'=>$private, 'create'=>isset($settings[$id]) ? $settings[$id] === true : true,
            'rules_label'=>(string)($meta['rules_label'] ?? ''), 'rules_url'=>(string)($meta['rules_url'] ?? ''),
            'moderators'=>is_array($settings['_moderators'][$id] ?? null) ? $settings['_moderators'][$id] : [],
            'ratings'=>!empty($settings['_ratings'][$id]), 'guest_replies'=>!$private && !empty($settings['_guest_replies'][$id])];
    }
    if (!$sections && empty($settings['_created']) && empty($settings['_removed']) && !is_file(SITE_ROOT . '/data/.legacy-forum/data/forums.txt.data')) {
        $sections['1'] = ['title' => 'Forum', 'description' => '', 'create' => true];
    }
    return $sections;
}

function forum_module_section_metadata(string $title, string $description, string $icon, bool $private, string $rulesLabel = '', string $rulesUrl = ''): array
{
    $title = trim($title); $description = trim($description); $icon = trim($icon); $rulesLabel = trim($rulesLabel); $rulesUrl = trim($rulesUrl);
    if ($title === '' || strlen($title) > 600 || strlen($description) > 4000 || preg_match('//u', $title . $description) !== 1
        || preg_match('/[\x00-\x1f\x7f]/', $title) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $description)
        || strlen($rulesLabel) > 600 || strlen($rulesUrl) > 2048 || preg_match('//u', $rulesLabel) !== 1
        || preg_match('/[\x00-\x1f\x7f]/', $rulesLabel) || ($rulesUrl !== '' && !preg_match('~\A(?:https?://[^\s<>"\']+|/(?!/)[^\s<>"\']*)\z~i', $rulesUrl))
        || ($icon !== '' && !preg_match('/\Afa\s+fa-[a-z0-9-]{1,48}\z/i', $icon))) throw new RuntimeException('Invalid forum settings.');
    return ['title'=>$title, 'description'=>$description, 'icon'=>$icon, 'private'=>$private, 'rules_label'=>$rulesLabel, 'rules_url'=>$rulesUrl];
}

/** Remove a section from the forum without deleting its topics or messages. */
function forum_module_manage_section(string $action, string $id = '', array $meta = []): string
{
    if (!in_array($action, ['create','remove','restore'], true)) throw new RuntimeException('Invalid forum action.');
    $lock = admin_lock();
    try {
        $file = SITE_ROOT . '/data/.forum-section-settings.php';
        $saved = site_read_record($file, 262144);
        $sections = forum_module_sections(true);
        if ($action === 'create') {
            if (count($sections) >= 1000) throw new RuntimeException('Too many forums.');
            $meta = forum_module_section_metadata((string)($meta['title'] ?? ''), (string)($meta['description'] ?? ''), (string)($meta['icon'] ?? ''), !empty($meta['private']), (string)($meta['rules_label'] ?? ''), (string)($meta['rules_url'] ?? ''));
            $max = 0;
            foreach (preg_split('/\r\n|\r|\n/', forum_module_read('data/forums.txt')) ?: [] as $line) {
                $fields = explode('|', $line); if (isset($fields[1]) && ctype_digit($fields[1])) $max = max($max, (int)$fields[1]);
            }
            foreach (array_keys(is_array($saved['_created'] ?? null) ? $saved['_created'] : []) as $existing) if (ctype_digit((string)$existing)) $max = max($max, (int)$existing);
            if ($max >= 9999999999) throw new RuntimeException('No forum identifiers available.');
            $id = (string)($max + 1);
            $saved['_created'][$id] = $meta;
            $saved[$id] = true;
        } elseif ($action === 'remove') {
            if (!ctype_digit($id) || !isset($sections[$id])) throw new RuntimeException('Forum not found.');
            $saved['_removed'][$id] = ['title'=>$sections[$id]['title']];
        } else {
            if (!ctype_digit($id) || empty($saved['_removed'][$id])) throw new RuntimeException('Forum not found.');
            unset($saved['_removed'][$id]);
        }
        admin_write_record($file, $saved, 262144);
        return $id;
    } finally { fclose($lock); }
}

function forum_module_new_data(string $section): array
{
    if (!preg_match('/\A[0-9]{1,10}\z/', $section)) return [];
    return site_read_record(SITE_ROOT . '/data/.forum-section-' . $section . '.php', 8388608);
}

/** Trust only the authenticated account and server-side section configuration. */
function forum_module_is_admin(array $user): bool
{
    if (empty($user['enabled'])) return false;
    if (!empty($user['forum_admin'])) return true;
    $roles = explode(',', (string)($user['roles'] ?? ''));
    return in_array('forum-admin', $roles, true) || in_array('system-admin', $roles, true)
        || strtoupper((string)($user['legacy_status'] ?? '')) === 'ADMIN';
}

function forum_module_can_moderate(array $user, array $section): bool
{
    if (forum_module_is_admin($user)) return true;
    if (empty($user['enabled'])) return false;
    $login = trim((string)($user['legacy_login'] ?? ''));
    if ($login === '') return false;
    foreach (($section['moderators'] ?? []) as $moderator) {
        if (is_string($moderator) && strcasecmp(trim($moderator), $login) === 0) return true;
    }
    return false;
}

function forum_module_can_moderate_section(array $user, string $id, array $section): bool
{
    if (forum_module_can_moderate($user, $section)) return true;
    return !empty($user['enabled']) && in_array('forum-moderator', explode(',', (string)($user['roles'] ?? '')), true)
        && in_array($id, is_array($user['forum_sections'] ?? null) ? $user['forum_sections'] : [], true);
}

function forum_module_moderation(array $data, string $topic): array
{
    $value = $data['moderation'][$topic] ?? [];
    return is_array($value) ? $value : [];
}

function forum_module_topic_title(string $section, string $topic, array $data): string
{
    $state = forum_module_moderation($data, $topic);
    if (is_string($state['title'] ?? null)) return $state['title'];
    if (isset($data['topics'][$topic]['title'])) return (string)$data['topics'][$topic]['title'];
    $record = forum_module_read('data/' . $section . '/topic' . $topic . '.txt');
    $first = preg_split('/\r\n|\r|\n/', $record, 2)[0] ?? '';
    return html_entity_decode(strip_tags($first), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function forum_module_code_assets(string $base): string
{
    $url = json_encode(function_exists('site_code_editor_on') && site_code_editor_on() ? site_code_editor_url($base) : '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $script = <<<'JS'
(function(script, source) {
  var root = script.parentElement;
  var palette = document.createElement('style');
  palette.textContent = '[data-theme="light"] .ewc-forum [data-forum-code] .cm-keyword,[data-theme="light"] .ewc-forum [data-forum-code] .cm-meta{color:#a23392}[data-theme="light"] .ewc-forum [data-forum-code] .cm-string{color:#16834b}[data-theme="light"] .ewc-forum [data-forum-code] .cm-number{color:#295fb7}[data-theme="light"] .ewc-forum [data-forum-code] .cm-def,[data-theme="light"] .ewc-forum [data-forum-code] .cm-builtin{color:#ad5222}[data-theme="dark"] .ewc-forum [data-forum-code] .cm-keyword,[data-theme="dark"] .ewc-forum [data-forum-code] .cm-meta{color:#f09bdc}[data-theme="dark"] .ewc-forum [data-forum-code] .cm-string{color:#9ee4a7}[data-theme="dark"] .ewc-forum [data-forum-code] .cm-number{color:#91bcff}[data-theme="dark"] .ewc-forum [data-forum-code] .cm-def,[data-theme="dark"] .ewc-forum [data-forum-code] .cm-builtin{color:#f3b67f}';
  document.head.appendChild(palette);
  root.querySelectorAll('pre[data-forum-code]').forEach(function(pre) {
    var code = pre.querySelector('code'), button = pre.parentElement.querySelector('[data-forum-code-copy]');
    if (code && !pre.querySelector('.forum-code-gutter')) {
      var gutter = document.createElement('span');
      gutter.className = 'forum-code-gutter';
      gutter.setAttribute('aria-hidden', 'true');
      gutter.textContent = code.textContent.split('\n').map(function(_, i) { return String(i + 1); }).join('\n');
      pre.insertBefore(gutter, code);
    }
    if (!code || !button || !navigator.clipboard || !navigator.clipboard.writeText) return;
    var original = code.textContent, label = button.getAttribute('aria-label');
    button.hidden = false;
    button.addEventListener('click', function() {
      navigator.clipboard.writeText(original).then(function() {
        button.title = button.dataset.copiedLabel; button.setAttribute('aria-label', button.dataset.copiedLabel);
        setTimeout(function() { button.title = label; button.setAttribute('aria-label', label); }, 2000);
      }).catch(function() {});
    });
  });
  function init() {
    if (!window.CodeMirror || !CodeMirror.runMode) return;
    if (!CodeMirror.modes['ewc-apache']) {
      CodeMirror.defineMode('ewc-apache', function() { return {token: function(stream) {
        if (stream.eatSpace()) return null;
        if (stream.match(/^#.*/)) return 'comment';
        if (stream.sol() && stream.match(/^\s*<\/?[\w-]+/)) return 'tag';
        if (stream.sol() && stream.match(/^\s*[\w-]+/)) return 'keyword';
        if (stream.match(/^"[^"]*"|^'[^']*'/)) return 'string';
        if (stream.match(/^\d+/)) return 'number';
        stream.next(); return null;
      }}; });
      CodeMirror.defineMIME('text/x-ewc-apache', 'ewc-apache');
    }
    root.querySelectorAll('pre[data-forum-code]').forEach(function(pre) {
      var code = pre.querySelector('code'), select = pre.parentElement.querySelector('[data-forum-code-mode]');
      if (!code || !select) return;
      var original = code.textContent;
      var modes = {c:'text/x-c++src', html:'text/html', css:'text/css', javascript:'text/javascript', php:'application/x-httpd-php', apache:'text/x-ewc-apache'};
      function refresh() {
        var mode = select.value;
        if (mode === 'auto') mode = /<\?php|<\?=|\b(?:phpinfo|mysqli_query|var_dump|print_r)\s*\(|\b(?:echo|foreach|require_once|include_once)\b/i.test(original) ? 'php' : /<\/?[a-z][^>]*>/i.test(original) ? 'html' : /(?:^|\n)\s*(?:AddType|AddDefaultCharset|DirectoryIndex|RewriteRule|RewriteCond|Options|php_value)\b/i.test(original) ? 'apache' : /[.#][\w-]+\s*\{/.test(original) ? 'css' : /\b(?:function|const|let|var|document|window|jQuery)\b|\$\s*\(|=>|\.addEventListener\s*\(/.test(original) ? 'javascript' : /\$[a-z_][\w]*\s*(?:=|->)/i.test(original) ? 'php' : 'raw';
        if (modes[mode]) CodeMirror.runMode(original, mode === 'php' && !/<\?/.test(original) ? {name:'php', startOpen:true} : modes[mode], code);
        else code.textContent = original;
      }
      select.hidden = false; select.addEventListener('change', refresh); refresh();
    });
  }
  if (window.CodeMirror && CodeMirror.runMode) init();
  else if (source) { var dependency = document.createElement('script'); dependency.src = source; dependency.onload = init; document.head.appendChild(dependency); }
})(document.currentScript, CODEMIRROR_URL);
JS;
    return '<style>.ewc-forum [data-forum-code]{line-height:1.6;tab-size:4}.ewc-forum [data-forum-code]>code{display:inline-block;vertical-align:top;min-width:max-content}.ewc-forum .forum-code-gutter{display:inline-block;vertical-align:top;position:sticky;left:0;min-width:2em;margin-inline-end:1em;padding-inline-end:.7em;border-inline-end:1px solid var(--line);background:var(--surface);color:var(--muted);text-align:right;user-select:none}.ewc-forum [data-forum-code] .cm-keyword,.ewc-forum [data-forum-code] .cm-tag{color:#e9a97e;font-weight:700}.ewc-forum [data-forum-code] .cm-string,.ewc-forum [data-forum-code] .cm-string-2{color:#9ed9b0}.ewc-forum [data-forum-code] .cm-comment{color:#a1b6a9;font-style:italic}.ewc-forum [data-forum-code] .cm-number,.ewc-forum [data-forum-code] .cm-atom{color:#a9bfff}.ewc-forum [data-forum-code] .cm-property,.ewc-forum [data-forum-code] .cm-attribute,.ewc-forum [data-forum-code] .cm-def,.ewc-forum [data-forum-code] .cm-builtin{color:#81cfc1}.ewc-forum [data-forum-code] .cm-variable-2,.ewc-forum [data-forum-code] .cm-variable-3{color:#cfb4f2}[data-theme="light"] .ewc-forum [data-forum-code] .cm-keyword,[data-theme="light"] .ewc-forum [data-forum-code] .cm-tag{color:#963d20}[data-theme="light"] .ewc-forum [data-forum-code] .cm-string,[data-theme="light"] .ewc-forum [data-forum-code] .cm-string-2{color:#176b3a}[data-theme="light"] .ewc-forum [data-forum-code] .cm-comment{color:#536d5d}[data-theme="light"] .ewc-forum [data-forum-code] .cm-number,[data-theme="light"] .ewc-forum [data-forum-code] .cm-atom{color:#4549a0}[data-theme="light"] .ewc-forum [data-forum-code] .cm-property,[data-theme="light"] .ewc-forum [data-forum-code] .cm-attribute,[data-theme="light"] .ewc-forum [data-forum-code] .cm-def,[data-theme="light"] .ewc-forum [data-forum-code] .cm-builtin{color:#006b68}[data-theme="light"] .ewc-forum [data-forum-code] .cm-variable-2,[data-theme="light"] .ewc-forum [data-forum-code] .cm-variable-3{color:#72429a}</style><script>' . str_replace('CODEMIRROR_URL', $url, $script) . '</script>';
}

function forum_module_legacy_plain(string $message): string
{
    $message = preg_replace('~<br\s*/?>~i', "\n", $message) ?? $message;
    return html_entity_decode($message, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** Restore legacy line breaks before decoding escaped literal HTML. */
function forum_module_editable_message(array $post): string
{
    $message = (string)($post['message'] ?? '');
    if (empty($post['legacy'])) return $message;
    return forum_module_legacy_plain($message);
}

function forum_module_posts(string $section, string $topic, array $data): array
{
    $record = forum_module_read('data/' . $section . '/topic' . $topic . '.txt');
    $lines = $record === '' ? [] : preg_split('/\r\n|\r|\n/', rtrim($record, "\r\n"));
    if ($lines) array_shift($lines);
    $posts = [];
    $ratingsEnabled = !empty(forum_module_sections(true)[$section]['ratings']);
    for ($i = 0; $i + 2 < count($lines); $i += 3) {
        $author = explode('|', $lines[$i + 1]);
        $posts['l' . intdiv($i, 3)] = ['author'=>($author[2] ?? '') !== '' ? $author[2] : ($author[0] ?? ''), 'login'=>trim((string)(($author[2] ?? '') !== '' ? $author[2] : ($author[0] ?? ''))),
            'rating'=>$ratingsEnabled ? max(0, min(5, (int)($author[5] ?? 0))) : 0,
            'time'=>ctype_digit(trim($lines[$i])) ? (int)$lines[$i] : 0, 'message'=>$lines[$i + 2], 'legacy'=>true, 'legacy_author'=>true];
    }
    $newTopic = isset($data['topics'][$topic]) && is_array($data['topics'][$topic]);
    $added = $newTopic ? ($data['topics'][$topic]['posts'] ?? []) : ($data['replies'][$topic] ?? []);
    foreach (is_array($added) ? $added : [] as $key => $post) if (is_array($post) && ctype_digit((string)$key)) $posts[($newTopic ? 'n' : 'r') . $key] = $post;
    $changes = forum_module_moderation($data, $topic)['posts'] ?? [];
    foreach ($posts as $key => &$post) {
        $edit = is_array($changes[$key] ?? null) ? $changes[$key] : [];
        if (!empty($edit['deleted'])) { unset($posts[$key]); continue; }
        if (is_string($edit['message'] ?? null)) {
            $post['message'] = !empty($post['legacy']) && empty($edit['plain']) ? forum_module_legacy_plain($edit['message']) : $edit['message'];
            $post['legacy'] = false;
        }
        $post['key'] = $key;
    }
    unset($post);
    return $posts;
}

function forum_module_owns_post(array $user, array $post): bool
{
    if (empty($user['enabled']) || empty($user['id'])) return false;
    $postUser = (string)($post['user_id'] ?? '');
    if ($postUser !== '') return hash_equals($postUser, (string)$user['id']);
    if (empty($post['legacy_author'])) return false;
    $legacyLogin = trim((string)($user['legacy_login'] ?? ''));
    $postLogin = trim((string)($post['login'] ?? ''));
    return $legacyLogin !== '' && $postLogin !== '' && strcasecmp($legacyLogin, $postLogin) === 0;
}

function forum_module_moderate(string $section, string $topic, string $action, string $postKey, string $message, string $revision, array $user, ?string $icon = null): void
{
    if (!preg_match('/\A[0-9]{1,10}\z/', $section) || !preg_match('/\A[0-9]{1,10}\z/', $topic)) throw new RuntimeException('Invalid topic.');
    $sections = forum_module_sections(true);
    if (!isset($sections[$section])) throw new RuntimeException('Forbidden.');
    $canModerate = forum_module_can_moderate_section($user, $section, $sections[$section]);
    if (!empty($sections[$section]['private']) && !$canModerate) throw new RuntimeException('Forbidden.');
    if (!$canModerate && $action !== 'edit-post') throw new RuntimeException('Forbidden.');
    $lock = admin_lock();
    try {
        $data = forum_module_new_data($section);
        $state = forum_module_moderation($data, $topic);
        $record = forum_module_read('data/' . $section . '/topic' . $topic . '.txt');
        if (($record === '' && !isset($data['topics'][$topic])) || !empty($state['deleted'])) throw new RuntimeException('Topic not found.');
        if ($action === 'close' || $action === 'reopen') $state['closed'] = $action === 'close';
        elseif ($action === 'pin' || $action === 'unpin') $state['pinned'] = $action === 'pin';
        elseif ($action === 'delete-topic') $state['deleted'] = true;
        elseif ($action === 'edit-topic') {
            $current = forum_module_topic_title($section, $topic, $data);
            if (!hash_equals(hash('sha256', $current), $revision)) throw new RuntimeException('Topic was changed.');
            if (trim($message) === '' || strlen($message) > 600 || preg_match('//u', $message) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $message)) throw new RuntimeException('Invalid title.');
            $icon = $icon === null ? forum_module_title_parts($current)[0] : forum_module_valid_topic_icon($icon);
            $state['title'] = ($icon !== '' ? '[icon=' . $icon . ']' : '') . trim($message);
        }
        elseif ($action === 'edit-post' || $action === 'delete-post') {
            if (!preg_match('/\A[lnr][0-9]{1,10}\z/', $postKey)) throw new RuntimeException('Invalid post.');
            $posts = forum_module_posts($section, $topic, $data);
            if (!isset($posts[$postKey]) || !hash_equals(hash('sha256', (string)$posts[$postKey]['message']), $revision)) throw new RuntimeException('Post was changed.');
            if (!$canModerate && !forum_module_owns_post($user, $posts[$postKey])) throw new RuntimeException('Forbidden.');
            if ($action === 'edit-post') {
                if (trim($message) === '' || strlen($message) > 30000 || preg_match('//u', $message) !== 1 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $message)) throw new RuntimeException('Invalid message.');
                $state['posts'][$postKey]['message'] = trim($message);
                $state['posts'][$postKey]['plain'] = true;
            } else $state['posts'][$postKey]['deleted'] = true;
        } else throw new RuntimeException('Invalid action.');
        $data['moderation'][$topic] = $state;
        admin_write_record(SITE_ROOT . '/data/.forum-section-' . $section . '.php', $data, 8388608);
        forum_module_search_refresh($section, $topic, $data);
    } finally { fclose($lock); }
}

function forum_module_settings(): array
{
    $legacyLimit = 20;
    $legacy = SITE_ROOT . '/data/.legacy-forum/index.php.data';
    if (!is_link($legacy) && is_file($legacy) && filesize($legacy) <= 2097152) {
        $source = file_get_contents($legacy);
        if (is_string($source) && preg_match('/\$forum_perpage\s*=\s*([0-9]{1,3})\s*;/', $source, $match)) $legacyLimit = max(1, min(100, (int)$match[1]));
    }
    $saved = site_read_record(SITE_ROOT . '/data/.forum-settings.php', 32768);
    return ['topics_per_page'=>max(1, min(100, (int)($saved['topics_per_page'] ?? $legacyLimit))),
        'posts_per_page'=>max(1, min(100, (int)($saved['posts_per_page'] ?? $legacyLimit))),
        'reviews_section'=>max(0, min(999999999, (int)($saved['reviews_section'] ?? 3)))];
}

function forum_module_is_closed(string $section, string $topic, ?array $data = null): bool
{
    $state = forum_module_moderation($data ?? forum_module_new_data($section), $topic);
    if (isset($state['closed']) && is_bool($state['closed'])) return $state['closed'];
    static $cache = [];
    if (!isset($cache[$section])) $cache[$section] = preg_split('/\s+/', trim(forum_module_read('data/' . $section . '/closed.txt')));
    $closed = $cache[$section];
    return in_array($topic, $closed, true) || in_array('topic' . $topic, $closed, true)
        || in_array($section . '/topic' . $topic, $closed, true);
}

function forum_module_is_pinned(string $section, string $topic, ?array $data = null): bool
{
    $state = forum_module_moderation($data ?? forum_module_new_data($section), $topic);
    if (isset($state['pinned']) && is_bool($state['pinned'])) return $state['pinned'];
    static $cache = [];
    if (!isset($cache[$section])) $cache[$section] = preg_split('/\s+/', trim(forum_module_read('data/' . $section . '/stiky.txt')));
    $pinned = $cache[$section];
    return in_array($topic, $pinned, true) || in_array('topic' . $topic, $pinned, true) || in_array($section . '/topic' . $topic, $pinned, true);
}

function forum_module_topic_icon(string $kind, bool $ru): string
{
    $label = $kind === 'pin' ? ($ru ? 'Закреплённая тема' : 'Pinned topic') : ($ru ? 'Тема закрыта' : 'Closed topic');
    $path = $kind === 'pin' ? '<path d="m14 3 7 7-3 1-3 5-2-2-5 5-1-1 5-5-2-2 5-3z"/>' : '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3"/>';
    return '<span title="' . site_escape($label) . '" aria-label="' . site_escape($label) . '" style="display:inline-flex;vertical-align:middle;color:var(--accent);margin-inline-end:.35rem"><svg aria-hidden="true" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg></span>';
}

function forum_module_last_page(string $section, string $topic): int
{
    $data = forum_module_new_data($section);
    return max(1, (int)ceil(count(forum_module_posts($section, $topic, $data)) / forum_module_settings()['posts_per_page']));
}

function forum_module_post(string $section, string $topic, string $title, string $message, array $user, int $rating = 0, string $icon = ''): string
{
    if (!preg_match('/\A[0-9]{1,10}\z/', $section) || ($topic !== '' && !preg_match('/\A[0-9]{1,10}\z/', $topic))
        || !is_string($user['id'] ?? null) || empty($user['enabled']) || preg_match('//u', $message) !== 1
        || trim($message) === '' || strlen($message) > 30000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $message)
        || preg_match('//u', $title) !== 1 || strlen($title) > 600 || preg_match('/[\x00-\x1f\x7f]/', $title)) {
        throw new RuntimeException('Invalid forum message.');
    }
    $lock = admin_lock();
    try {
        $sections = forum_module_sections(true);
        if (!isset($sections[$section]) || (!empty($sections[$section]['private']) && !forum_module_can_moderate_section($user, $section, $sections[$section]))) throw new RuntimeException('Forum section not found.');
        if (!empty($user['guest']) && ($topic === '' || empty($sections[$section]['guest_replies']) || !empty($sections[$section]['private']))) throw new RuntimeException('Guest posting is not allowed.');
        $data = forum_module_new_data($section);
        $data['topics'] = is_array($data['topics'] ?? null) ? $data['topics'] : [];
        $data['replies'] = is_array($data['replies'] ?? null) ? $data['replies'] : [];
        if ($topic !== '' && !empty(forum_module_moderation($data, $topic)['deleted'])) throw new RuntimeException('Forum topic not found.');
        $legacyLines = preg_split('/\r\n|\r|\n/', rtrim(forum_module_read('data/' . $section . '/topics.txt'), "\r\n"));
        $legacy = [];
        for ($i = 3; $i < count($legacyLines); $i += 5) if (ctype_digit(trim($legacyLines[$i]))) $legacy[trim($legacyLines[$i])] = true;
        $post = ['author' => (string)($user['name'] ?? ''), 'user_id'=>(string)$user['id'], 'login'=>(string)($user['legacy_login'] ?? ''),
            'time' => time(), 'message' => trim($message), 'admin'=>!empty($user['forum_admin'])];
        if ($rating < 0 || $rating > 5 || ($rating && empty($sections[$section]['ratings']))) throw new RuntimeException('Invalid rating.');
        if ($rating) $post['rating'] = $rating;
        if ($topic === '') {
            if ((!$sections[$section]['create'] && !forum_module_is_admin($user)) || trim($title) === '' || count($data['topics']) >= 2000) throw new RuntimeException('Cannot create a topic.');
            $icon = forum_module_valid_topic_icon($icon);
            if ($icon !== '') $title = '[icon=' . $icon . ']' . trim($title);
            do { $topic = (string)random_int(1000000000, 1999999999); }
            while (isset($legacy[$topic]) || isset($data['topics'][$topic]));
            $data['topics'][$topic] = ['title' => trim($title), 'posts' => [$post]];
        } else {
            if (forum_module_is_closed($section, $topic)) throw new RuntimeException('This topic is closed.');
            if (isset($data['topics'][$topic]) && is_array($data['topics'][$topic])) {
                $data['topics'][$topic]['posts'][] = $post;
            } elseif (isset($legacy[$topic])) {
                $data['replies'][$topic][] = $post;
            } else throw new RuntimeException('Forum topic not found.');
        }
        admin_write_record(SITE_ROOT . '/data/.forum-section-' . $section . '.php', $data, 8388608);
        forum_module_search_refresh($section, $topic, $data);
        return $topic;
    } finally { fclose($lock); }
}

function forum_module_start_public_session(string $base): bool
{
    if (session_status() === PHP_SESSION_ACTIVE) return false;
    $name = site_public_session_name();
    $cookie = $_COOKIE[$name] ?? '';
    session_name($name);
    session_id(is_string($cookie) && preg_match('/\A[A-Za-z0-9,-]{16,128}\z/', $cookie) ? $cookie : '');
    return site_public_session($base);
}

function forum_module_public_user(string $base): array
{
    if (session_status() === PHP_SESSION_ACTIVE) return [];
    $admin = site_editor_session($base);
    if (!forum_module_start_public_session($base)) return [];
    require_once SITE_ROOT . '/app/users.php';
    $user = site_account_current();
    if ($admin) {
        if (!is_string($_SESSION['forumAdminCsrf'] ?? null)) $_SESSION['forumAdminCsrf'] = bin2hex(random_bytes(32));
        $user = ['id'=>'site-admin', 'name'=>site_region_settings()['public'] === 'ru' ? 'Администратор' : 'Administrator', 'enabled'=>true, 'forum_admin'=>true];
        $token = $_SESSION['forumAdminCsrf'];
    } else {
        $token = $user ? site_account_token() : '';
    }
    session_write_close();
    return $user ? ['user' => $user, 'token' => $token] : [];
}

function forum_module_guest_token(string $base): string
{
    if (!forum_module_start_public_session($base)) return '';
    if (!is_string($_SESSION['forumGuestCsrf'] ?? null)) $_SESSION['forumGuestCsrf'] = bin2hex(random_bytes(32));
    $token = $_SESSION['forumGuestCsrf'];
    session_write_close();
    return $token;
}

function forum_module_form(string $section, string $topic, string $base, string $token, bool $ru, bool $guest = false): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($path) || !preg_match('~\A/[A-Za-z0-9_/-]*\z~', $path) || strpos($path, '//') !== false) $path = '/';
    $captcha = site_global_captcha();
    $captchaModeValue = strtolower(trim((string)($captcha['mode'] ?? $captcha['type'] ?? $captcha['size'] ?? 'invisible')));
    if (!empty($captcha['invisible'])) $captchaModeValue = 'invisible';
    $captchaMode = in_array($captchaModeValue, ['checkbox', 'visible', 'v2-checkbox'], true) ? 'checkbox' : 'invisible';
    $captchaStatusOk = $ru ? 'Проверка пройдена.' : 'Verification completed.';
    $captchaStatusExpired = $ru ? 'Подтвердите проверку ещё раз.' : 'Please verify again.';
    $captchaStatusError = $ru ? 'CAPTCHA недоступна. Обновите страницу.' : 'CAPTCHA is unavailable. Reload the page.';
    $captchaStatusLoadError = $ru ? 'Не удалось загрузить CAPTCHA. Обновите страницу и попробуйте снова.' : 'Could not load CAPTCHA. Reload the page and try again.';
    $picker = '';
    $picker .= '<details><summary>' . ($ru ? 'Эмодзи' : 'Emoji') . '</summary><div style="display:flex;flex-wrap:wrap;gap:.3rem;padding:.6rem 0">';
    foreach (['1f600','1f601','1f602','1f603','1f604','1f605','1f606','1f607','1f609','1f60a','1f60d','1f60e','1f614','1f622','1f62d','1f44d','1f44e','1f44f','1f64f','1f389','1f44c','2764','1f525','1f314'] as $code) {
        $picker .= '<button type="button" data-forum-open="[e]' . $code . '[/e]" title="' . ($ru ? 'Вставить эмодзи' : 'Insert emoji') . '" aria-label="' . ($ru ? 'Вставить эмодзи ' : 'Insert emoji ') . $code . '" style="padding:.3rem;line-height:1;font-size:1.4rem">&#x' . $code . ';</button>';
    }
    $picker .= '</div></details>';
    $bbButtons = [
        ['B', $ru ? 'Жирный' : 'Bold', '[b]', '[/b]'], ['I', $ru ? 'Курсив' : 'Italic', '[i]', '[/i]'],
        ['U', $ru ? 'Подчёркнутый' : 'Underline', '[u]', '[/u]'], ['URL', $ru ? 'Ссылка' : 'Link', '[url]', '[/url]'],
        ['IMG', $ru ? 'Изображение' : 'Image', '[img]', '[/img]'], ['❝', $ru ? 'Цитата' : 'Quote', '[q]', '[/q]'],
        ['</>', $ru ? 'Код' : 'Code', '[code]', '[/code]'], [$ru ? 'Опрос' : 'Poll', $ru ? 'Опрос' : 'Poll', "[poll]\n", "\n[/poll]"],
    ];
    $toolbar = '<div role="toolbar" aria-label="BBCode" style="display:flex;flex-wrap:wrap;gap:.3rem">';
    foreach ($bbButtons as $button) $toolbar .= '<button type="button" data-forum-open="' . site_escape($button[2]) . '" data-forum-close="' . site_escape($button[3]) . '" title="' . site_escape($button[1]) . '" aria-label="' . site_escape($button[1]) . '">' . site_escape($button[0]) . '</button>';
    $toolbar .= '</div><script>(function(s){var f=s.closest("form");f.addEventListener("click",function(e){var b=e.target.closest("[data-forum-smiley],[data-forum-open]");if(!b)return;var t=f.querySelector("textarea[name=message]");if(!t)return;var start=t.selectionStart,end=t.selectionEnd,open=b.dataset.forumSmiley?"#"+b.dataset.forumSmiley+"#":b.dataset.forumOpen,close=b.dataset.forumClose||"",selected=t.value.slice(start,end);t.setRangeText(open+selected+close,start,end,"end");if(!b.dataset.forumSmiley)t.setSelectionRange(start+open.length,start+open.length+selected.length);t.dispatchEvent(new Event("input",{bubbles:true}));t.focus();});})(document.currentScript);</script>';
    return '<form' . ($topic === '' ? ' id="forum-new-topic"' : '') . (!empty($captcha['enabled']) ? ' data-forum-captcha-mode="' . site_escape($captchaMode) . '" data-forum-captcha-ok="' . site_escape($captchaStatusOk) . '" data-forum-captcha-expired="' . site_escape($captchaStatusExpired) . '" data-forum-captcha-error="' . site_escape($captchaStatusError) . '" data-forum-captcha-load-error="' . site_escape($captchaStatusLoadError) . '"' : '') . ' method="post" action="' . site_escape(site_url($base, 'app/forum-route.php')) . '" class="form-stack forum-compose" style="margin-top:1.5rem;padding:clamp(1rem,2.5vw,1.5rem);border:1px solid var(--line);border-radius:.85rem;background:var(--surface);min-width:0">'
        . '<h2 style="font-size:1.25rem;line-height:1.3;margin:0 0 .4rem">' . ($topic === '' ? ($ru ? 'Новая тема' : 'New topic') : ($ru ? 'Ответить в теме' : 'Reply to topic')) . '</h2>'
        . '<input type="hidden" name="csrf" value="' . site_escape($token) . '">'
        . '<input type="hidden" name="section" value="' . site_escape($section) . '">'
        . '<input type="hidden" name="topic" value="' . site_escape($topic) . '">'
        . '<input type="hidden" name="return" value="' . site_escape($path) . '">'
        . ($guest ? '<label style="position:absolute;left:-10000px" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>' : '')
        . ($topic === '' ? '<label>' . ($ru ? 'Тема' : 'Topic') . '<input name="title" maxlength="200" required></label>' : '')
        . ($topic === '' ? forum_module_topic_icon_select('', $ru) : '')
        . (!empty(forum_module_sections(true)[$section]['ratings']) ? forum_module_rating_picker($ru, $topic === '') : '')
        . $toolbar . $picker . '<label>' . ($ru ? 'Сообщение' : 'Message') . '<textarea name="message" maxlength="10000" required rows="5"></textarea></label>'
        . (!empty($captcha['enabled']) ? '<div data-forum-captcha-widget data-sitekey="' . site_escape($captcha['sitekey']) . '"></div><p class="hint" data-forum-captcha-status role="status">' . ($captchaMode === 'invisible' ? ($ru ? 'Защищено reCaptcha' : 'Protected by reCAPTCHA') : ($ru ? 'Подтвердите, что вы не робот.' : 'Please verify that you are not a robot.')) . '</p>' : '')
        . '<div><button type="submit" class="button-primary"' . (!empty($captcha['enabled']) ? ' disabled' : '') . '>' . ($ru ? 'Отправить' : 'Post') . '</button></div></form>' . (!empty($captcha['enabled']) ? '<script>(function(s){var f=s.previousElementSibling,w=f&&f.querySelector("[data-forum-captcha-widget]"),b=f&&f.querySelector("button[type=submit]"),status=f&&f.querySelector("[data-forum-captcha-status]"),invisible=f&&f.dataset.forumCaptchaMode==="invisible",verified=false,running=false,ready=false,id=null;if(!f||!w)return;function load(){return new Promise(function(resolve,reject){var start=Date.now(),timer=window.setInterval(function(){if(window.grecaptcha&&typeof window.grecaptcha.render==="function"){window.clearInterval(timer);resolve(window.grecaptcha)}else if(Date.now()-start>20000){window.clearInterval(timer);reject(new Error("timeout"))}},100);var hasScript=Array.prototype.some.call(document.scripts,function(item){return item.src.indexOf("recaptcha/api.js")!==-1});if(!hasScript){var script=document.createElement("script");script.async=true;script.src="https://www.google.com/recaptcha/api.js?render=explicit&hl=ru";document.head.appendChild(script)}})}load().then(function(api){api.ready(function(){id=api.render(w,{sitekey:w.dataset.sitekey,size:invisible?"invisible":"compact",callback:function(){verified=true;running=false;if(status)status.textContent=f.dataset.forumCaptchaOk;if(invisible){if(f.requestSubmit)f.requestSubmit();else HTMLFormElement.prototype.submit.call(f)}},"expired-callback":function(){verified=false;running=false;if(status)status.textContent=f.dataset.forumCaptchaExpired},"error-callback":function(){running=false;if(status)status.textContent=f.dataset.forumCaptchaError}});ready=true;if(b)b.disabled=false;if(invisible)f.addEventListener("submit",function(e){if(verified)return;e.preventDefault();if(!ready||running)return;running=true;api.execute(id)})})}).catch(function(){if(status)status.textContent=f.dataset.forumCaptchaLoadError})})(document.currentScript);</script>' : '');
}

function forum_module_rating_picker(bool $ru, bool $newTopic): string
{
    $id = 'forum-rating-' . bin2hex(random_bytes(5));
    $html = '<style>.forum-rating-stars{display:inline-flex;direction:rtl;gap:.15rem}.forum-rating-stars input{position:absolute;width:1px;height:1px;clip-path:inset(50%);overflow:hidden}.forum-rating-stars label{cursor:pointer;color:var(--muted);font-size:1.8rem;line-height:1}.forum-rating-stars input:checked~label,.forum-rating-stars label:hover,.forum-rating-stars label:hover~label{color:#e4a338}.forum-rating-stars input:focus-visible+label{outline:2px solid var(--accent);outline-offset:2px}</style>'
        . '<fieldset style="margin:0;padding:.65rem .85rem;border:1px solid var(--line);border-radius:.65rem"><legend>' . ($ru ? 'Оценка' : 'Rating') . '</legend><div style="display:flex;align-items:center;gap:.6rem 1rem;flex-wrap:wrap"><span class="forum-rating-stars">';
    for ($i = 5; $i >= 1; $i--) {
        $html .= '<input type="radio" name="rating" id="' . $id . '-' . $i . '" value="' . $i . '" aria-label="' . $i . '/5"' . ($newTopic && $i === 5 ? ' checked' : '') . '><label for="' . $id . '-' . $i . '" title="' . $i . '/5" aria-hidden="true">★</label>';
    }
    return $html . '</span><label style="display:inline-flex;align-items:center;gap:.35rem;white-space:nowrap"><input type="radio" name="rating" value=""' . (!$newTopic ? ' checked' : '') . '> ' . ($ru ? 'Без оценки' : 'No rating') . '</label></div></fieldset>';
}

/** Parse polls without interpreting text inside code blocks. */
function forum_module_poll_blocks(string $message): array
{
    $parts = preg_split('~(\[code\].*?(?:\[/code\]|\z))~isu', $message, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts)) return [];
    $polls = [];
    foreach ($parts as $index => $part) {
        if ($index % 2) continue;
        preg_match_all('~\[poll(?:\s+type\s*=\s*([123]))?\](.*?)\[/poll\]~isu', $part, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $body = preg_replace('~<br\s*/?>|</div\s*>~i', "\n", $match[2]) ?? $match[2];
            $lines = preg_split('/\r\n|\r|\n/', $body) ?: [];
            $values = [];
            foreach ($lines as $line) {
                $line = trim(html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($line !== '') $values[] = $line;
            }
            if (count($values) < 3 || count($values) > 101) continue;
            $question = array_shift($values);
            if (strlen($question) > 1000) continue;
            foreach ($values as $value) if (strlen($value) > 1000) continue 2;
            $polls[] = ['raw'=>$match[0], 'type'=>(int)($match[1] ?: 1), 'question'=>$question, 'options'=>$values];
        }
    }
    return $polls;
}

function forum_module_poll_identity(array $poll, string $section, string $topic, string $post): string
{
    return hash('sha256', json_encode([$section, $topic, $post, $poll['question'], $poll['options']], JSON_UNESCAPED_UNICODE));
}

function forum_module_poll_legacy(array $poll): array
{
    $all = site_read_record(SITE_ROOT . '/data/.forum-section-0.php', 8388608);
    $records = is_array($all['_legacy_polls'] ?? null) ? $all['_legacy_polls'] : [];
    $question = $poll['question'];
    $candidates = [$question, htmlspecialchars($question, ENT_QUOTES | ENT_HTML5, 'UTF-8')];
    if (function_exists('iconv')) {
        foreach ($candidates as $candidate) {
            $old = @iconv('UTF-8', 'WINDOWS-1251', $candidate);
            if (is_string($old)) $candidates[] = $old;
        }
    }
    foreach ($candidates as $candidate) {
        $hash = md5($candidate);
        if (is_array($records[$hash] ?? null)) return $records[$hash];
    }
    return ['counts'=>[], 'closed'=>false];
}

function forum_module_poll_vote(string $section, string $topic, string $postKey, string $pollId, int $choice, array $user): void
{
    if (!preg_match('/\A[0-9]{1,10}\z/', $section) || !preg_match('/\A[0-9]{1,10}\z/', $topic)
        || !preg_match('/\A[lnr][0-9]{1,10}\z/', $postKey) || !preg_match('/\A[a-f0-9]{64}\z/', $pollId)
        || empty($user['enabled']) || empty($user['id']) || !empty($user['guest'])) throw new RuntimeException('Forbidden.');
    $lock = admin_lock();
    try {
        $sections = forum_module_sections(true);
        if (!isset($sections[$section]) || (!empty($sections[$section]['private']) && !forum_module_can_moderate_section($user, $section, $sections[$section]))
            || forum_module_is_closed($section, $topic)) throw new RuntimeException('Forbidden.');
        $data = forum_module_new_data($section);
        $posts = forum_module_posts($section, $topic, $data);
        if (!isset($posts[$postKey])) throw new RuntimeException('Poll not found.');
        $found = null;
        foreach (forum_module_poll_blocks((string)$posts[$postKey]['message']) as $poll) {
            if (hash_equals(forum_module_poll_identity($poll, $section, $topic, $postKey), $pollId)) { $found = $poll; break; }
        }
        if ($found === null || $choice < 0 || $choice >= count($found['options']) || !empty(forum_module_poll_legacy($found)['closed'])) throw new RuntimeException('Poll not found.');
        $voter = hash('sha256', (string)$user['id']);
        if (!isset($data['_poll_votes'][$pollId]) || !is_array($data['_poll_votes'][$pollId])) $data['_poll_votes'][$pollId] = [];
        if (isset($data['_poll_votes'][$pollId][$voter]) || count($data['_poll_votes'][$pollId]) >= 100000) throw new RuntimeException('Already voted.');
        $data['_poll_votes'][$pollId][$voter] = $choice;
        admin_write_record(SITE_ROOT . '/data/.forum-section-' . $section . '.php', $data, 8388608);
    } finally { fclose($lock); }
}

function forum_module_poll_markup(array $poll, string $section, string $topic, string $postKey, array $data, ?array $session, string $base, string $path, bool $ru): string
{
    $id = forum_module_poll_identity($poll, $section, $topic, $postKey);
    $old = forum_module_poll_legacy($poll);
    $votes = is_array($data['_poll_votes'][$id] ?? null) ? $data['_poll_votes'][$id] : [];
    $voter = $session ? hash('sha256', (string)($session['user']['id'] ?? '')) : '';
    $voted = $voter !== '' && isset($votes[$voter]);
    $closed = !empty($old['closed']) || forum_module_is_closed($section, $topic);
    $showResults = $poll['type'] === 1 || $voted || $closed;
    $counts = [];
    foreach ($poll['options'] as $i => $_) $counts[$i] = max(0, (int)($old['counts'][$i] ?? 0));
    foreach ($votes as $vote) if (is_int($vote) && isset($counts[$vote])) $counts[$vote]++;
    $total = array_sum($counts);
    $form = '<form method="post" action="' . site_escape(site_url($base, 'app/forum-route.php')) . '" class="forum-poll-form">';
    foreach (['csrf'=>(string)($session['token'] ?? ''), 'section'=>$section, 'topic'=>$topic, 'post'=>$postKey, 'poll_vote'=>$id, 'return'=>$path, 'forum_page'=>(string)max(1, (int)($_GET['forum_page'] ?? 1))] as $key=>$value) $form .= '<input type="hidden" name="' . $key . '" value="' . site_escape($value) . '">';
    $canVote = $session && !$voted && !$closed;
    $html = '<section class="forum-poll"><h3>' . site_escape($poll['question']) . '</h3>' . ($canVote ? $form : '') . '<div class="forum-poll-options">';
    foreach ($poll['options'] as $i => $option) {
        $percent = $total ? round($counts[$i] * 100 / $total, 1) : 0;
        $html .= '<div class="forum-poll-option"><div class="forum-poll-row">';
        if ($canVote && $poll['type'] === 2) $html .= '<label><input type="radio" name="poll_choice" value="' . $i . '" required> ' . site_escape($option) . '</label>';
        elseif ($canVote) $html .= '<button type="submit" name="poll_choice" value="' . $i . '">' . site_escape($option) . '</button>';
        else $html .= '<span>' . site_escape($option) . '</span>';
        if ($showResults) $html .= '<span>' . $counts[$i] . ' · ' . $percent . '%</span>';
        $html .= '</div>' . ($showResults ? '<div class="forum-poll-track" aria-hidden="true"><div style="width:' . $percent . '%"></div></div>' : '') . '</div>';
    }
    $html .= '</div>' . ($canVote && $poll['type'] === 2 ? '<button type="submit" class="button-primary">' . ($ru ? 'Голосовать' : 'Vote') . '</button>' : '') . ($canVote ? '</form>' : '');
    if ($showResults) $html .= '<p>' . ($ru ? 'Всего голосов: ' : 'Total votes: ') . $total . '</p>';
    if ($voted) $html .= '<p>' . ($ru ? 'Вы уже голосовали.' : 'You have already voted.') . '</p>';
    elseif ($closed) $html .= '<p>' . ($ru ? 'Голосование закрыто.' : 'Voting is closed.') . '</p>';
    elseif (!$session) $html .= '<p>' . ($ru ? 'Войдите, чтобы проголосовать.' : 'Sign in to vote.') . '</p>';
    return $html . '</section>';
}

function forum_module_post_message(array $post, string $section, string $topic, array $data, ?array $session, string $base, string $path, bool $ru): string
{
    $message = (string)($post['message'] ?? ''); $replacements = [];
    foreach (forum_module_poll_blocks($message) as $poll) {
        $at = strpos($message, $poll['raw']);
        if ($at === false) continue;
        $marker = 'EWC_POLL_' . bin2hex(random_bytes(16)) . '_END';
        $message = substr_replace($message, $marker, $at, strlen($poll['raw']));
        $replacements[$marker] = forum_module_poll_markup($poll, $section, $topic, (string)$post['key'], $data, $session, $base, $path, $ru);
    }
    $html = !empty($post['legacy']) ? forum_module_message($message, $base) : forum_module_bbcode(nl2br(site_escape($message), false), $base);
    return strtr($html, $replacements);
}

function forum_module_topic_emojis(): array
{
    return ['e-1f4ac'=>'💬', 'e-2753'=>'❓', 'e-1f4a1'=>'💡', 'e-1f527'=>'🔧', 'e-1f41e'=>'🐞', 'e-1f4e3'=>'📣', 'e-1f4bb'=>'💻', 'e-2b50'=>'⭐', 'e-2764'=>'❤️'];
}

function forum_module_valid_topic_icon(string $icon): string
{
    $icons = ['comments', 'circle-question', 'lightbulb', 'wrench', 'bug', 'bullhorn', 'code', 'star', 'heart'];
    if ($icon !== '' && !in_array($icon, $icons, true) && !isset(forum_module_topic_emojis()[$icon])) throw new RuntimeException('Invalid topic icon.');
    return $icon;
}

function forum_module_title_parts(string $title): array
{
    if (preg_match('/\A\[icon=(comments|circle-question|lightbulb|wrench|bug|bullhorn|code|star|heart|e-[a-f0-9]{1,6})\]/', $title, $m) && (substr($m[1], 0, 2) !== 'e-' || isset(forum_module_topic_emojis()[$m[1]])))
        return [$m[1], substr($title, strlen($m[0]))];
    return ['', $title];
}

function forum_module_search_text(string $text): string
{
    $text = preg_replace('~<br\s*/?>~i', ' ', $text) ?? $text;
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/\[\/?[a-z]+(?:=[^\]]*)?\]/iu', ' ', $text) ?? $text) ?? $text);
}

function forum_module_search_topic(string $section, string $topic, array $data): array
{
    if (!empty(forum_module_moderation($data, $topic)['deleted'])) return [];
    list(, $title) = forum_module_title_parts(forum_module_topic_title($section, $topic, $data));
    $rows = []; $position = 0;
    foreach (forum_module_posts($section, $topic, $data) as $post) {
        $position++;
        $rows[] = ['title'=>forum_module_search_text($title), 'text'=>forum_module_search_text((string)($post['message'] ?? '')),
            'author'=>(string)($post['author'] ?? ''), 'time'=>(int)($post['time'] ?? 0), 'position'=>$position];
    }
    return $rows;
}

/** Called while holding the forum write lock, so searches follow edits and deletions. */
function forum_module_search_refresh(string $section, string $topic, array $data): void
{
    $file = SITE_ROOT . '/data/.forum-search-' . $section . '.php';
    if (!is_file($file)) return;
    try {
        $index = site_read_record($file, 33554432);
        $rows = forum_module_search_topic($section, $topic, $data);
        if ($rows) $index[$topic] = $rows; else unset($index[$topic]);
        admin_write_record($file, $index, 33554432);
    } catch (Throwable $error) { @unlink($file); }
}

function forum_module_search_rebuild(): int
{
    $lock = admin_lock(); $total = 0;
    try {
        foreach (forum_module_sections(true) as $section => $definition) {
            $section = (string)$section; $data = forum_module_new_data($section); $ids = [];
            $lines = preg_split('/\r\n|\r|\n/', rtrim(forum_module_read('data/' . $section . '/topics.txt'), "\r\n"));
            for ($i = 3; $i < count($lines); $i += 5) if (ctype_digit(trim($lines[$i]))) $ids[trim($lines[$i])] = true;
            foreach (array_keys(is_array($data['topics'] ?? null) ? $data['topics'] : []) as $id) if (ctype_digit((string)$id)) $ids[(string)$id] = true;
            $index = [];
            foreach (array_keys($ids) as $id) {
                $rows = forum_module_search_topic($section, (string)$id, $data);
                if ($rows) { $index[(string)$id] = $rows; $total += count($rows); }
            }
            admin_write_record(SITE_ROOT . '/data/.forum-search-' . $section . '.php', $index, 33554432);
        }
    } finally { fclose($lock); }
    return $total;
}

function forum_module_search_lower(string $text): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower(strtr($text, array_combine(
        preg_split('//u', 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ', -1, PREG_SPLIT_NO_EMPTY),
        preg_split('//u', 'абвгдеёжзийклмнопрстуфхцчшщъыьэюя', -1, PREG_SPLIT_NO_EMPTY))));
}

function forum_module_search_results(string $query, array $sections, bool $ru, string $searchHtml = ''): string
{
    if (strlen($query) > 160 || preg_match('//u', $query) !== 1 || preg_match_all('/./u', $query) < 2)
        return '<p>' . ($ru ? 'Введите минимум два символа.' : 'Enter at least two characters.') . '</p>' . forum_module_search_footer('', $searchHtml);
    $needle = forum_module_search_lower($query); $results = []; $indexed = false;
    foreach ($sections as $section => $definition) {
        $file = SITE_ROOT . '/data/.forum-search-' . $section . '.php';
        if (!is_file($file)) continue;
        $indexed = true;
        try { $index = site_read_record($file, 33554432); } catch (Throwable $error) { continue; }
        foreach ($index as $topic => $rows) {
            if (!ctype_digit((string)$topic) || !is_array($rows)) continue;
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $haystack = forum_module_search_lower((string)($row['title'] ?? '') . ' ' . (string)($row['text'] ?? '') . ' ' . (string)($row['author'] ?? ''));
                if (strpos($haystack, $needle) === false) continue;
                $results[] = ['section'=>(string)$section, 'section_title'=>(string)$definition['title'], 'topic'=>(string)$topic] + $row;
                if (count($results) >= 1000) break 3;
            }
        }
    }
    if (!$indexed) return '<p>' . ($ru ? 'Индекс форума ещё не создан. Администратор может создать его в настройках форума.' : 'The forum search index has not been created yet.') . '</p>' . forum_module_search_footer('', $searchHtml);
    if (!$results) return '<p>' . ($ru ? 'Ничего не найдено.' : 'No results found.') . '</p>' . forum_module_search_footer('', $searchHtml);
    $perPage = 20; $page = min(max(1, (int)($_GET['forum_page'] ?? 1)), (int)ceil(count($results) / $perPage));
    $out = '<p>' . ($ru ? 'Найдено: ' : 'Results: ') . count($results) . '</p>';
    foreach (array_slice($results, ($page - 1) * $perPage, $perPage) as $row) {
        $topicPage = max(1, (int)ceil((int)$row['position'] / forum_module_settings()['posts_per_page']));
        $excerpt = preg_replace('/\A(.{0,220}).*\z/us', '$1', (string)$row['text']) ?? '';
        $out .= '<article style="padding:1rem;border:1px solid var(--line);border-radius:.7rem;background:var(--surface)"><a href="?forum_section='
            . rawurlencode($row['section']) . '&amp;forum_topic=' . rawurlencode($row['topic']) . '&amp;forum_page=' . $topicPage . '"><strong>'
            . site_escape((string)$row['title']) . '</strong></a><div style="color:var(--muted);font-size:.85em">' . site_escape($row['section_title'])
            . ' · ' . site_escape((string)$row['author']) . '</div><p style="margin:.5rem 0 0">' . site_escape($excerpt) . '</p></article>';
    }
    return $out . forum_module_search_footer(forum_module_pagination(count($results), $page, 'forum_search=' . rawurlencode($query), $perPage), $searchHtml);
}

function forum_module_search_footer(string $pagination, string $search): string
{
    return '<div style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap;min-width:0">' . $pagination . '<div class="forum-search-holder" style="margin-inline-start:auto;min-width:0">' . $search . '</div></div>';
}

function forum_module_topic_icon_select(string $selected, bool $ru): string
{
    $choices = [''=>'—'] + forum_module_topic_emojis();
    $legacy = ['comments'=>'💬', 'circle-question'=>'❓', 'lightbulb'=>'💡', 'wrench'=>'🔧', 'bug'=>'🐞', 'bullhorn'=>'📣', 'code'=>'💻', 'star'=>'⭐', 'heart'=>'❤️'];
    if (isset($legacy[$selected])) $choices = [$selected=>$legacy[$selected]] + $choices;
    $id = 'forum-topic-icon-' . bin2hex(random_bytes(5));
    $html = '<style>.forum-icon-picker{display:flex;gap:.4rem;flex-wrap:wrap}.forum-icon-picker input{position:absolute;width:1px;height:1px;clip-path:inset(50%);overflow:hidden}.forum-icon-picker label{display:grid;place-items:center;width:2.5rem;height:2.5rem;border:1px solid var(--line);border-radius:.55rem;background:var(--surface);cursor:pointer;font-size:1.2rem;line-height:1}.forum-icon-picker input:checked+label{border-color:var(--accent);box-shadow:0 0 0 2px var(--accent)}.forum-icon-picker input:focus-visible+label{outline:2px solid var(--accent);outline-offset:3px}</style>'
        . '<fieldset style="border:0;padding:.35rem 0 .5rem;margin:0;min-width:0;flex:1 0 100%"><legend style="margin-bottom:.55rem">' . ($ru ? 'Значок темы' : 'Topic icon') . '</legend><div class="forum-icon-picker">';
    $i = 0;
    foreach ($choices as $value => $label) {
        $key = $id . '-' . $i++;
        $html .= '<input type="radio" name="topic_icon" id="' . $key . '" value="' . site_escape($value) . '" aria-label="' . ($value === '' ? ($ru ? 'Без значка' : 'No icon') : site_escape($label)) . '"' . ($value === $selected ? ' checked' : '') . '><label for="' . $key . '" title="' . ($value === '' ? ($ru ? 'Без значка' : 'No icon') : site_escape($label)) . '" aria-hidden="true">' . site_escape($label) . '</label>';
    }
    return $html . '</div></fieldset>';
}

function forum_module_login_prompt(string $base, bool $ru): string
{
    return '<p><a href="' . site_escape(site_url($base, 'app/users-route.php')) . '">'
        . ($ru ? 'Войдите, чтобы написать на форуме' : 'Sign in to post on the forum') . '</a></p>';
}

function forum_module_moderation_form(string $section, string $topic, string $base, string $token, string $action, string $label, array $post = []): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($path) || !preg_match('~\A/[A-Za-z0-9_/-]*\z~', $path) || strpos($path, '//') !== false) $path = '/';
    $ru = site_region_settings()['public'] === 'ru';
    $dialog = in_array($action, ['edit-post', 'edit-topic'], true) || strpos($action, 'delete-') === 0;
    $dialogId = $dialog ? 'forum-dialog-' . bin2hex(random_bytes(8)) : '';
    $title = $action === 'edit-post' ? ($ru ? 'Изменить сообщение' : 'Edit message') : ($action === 'edit-topic' ? ($ru ? 'Изменить тему' : 'Edit topic') : $label);
    $icon = in_array($action, ['edit-post', 'edit-topic'], true)
        ? '<svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg>'
        : '<svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>';
    $html = $dialog ? '<button type="button" data-forum-dialog-open="' . $dialogId . '" aria-label="' . site_escape($title) . '" title="' . site_escape($title) . '"' . ($post ? ' style="display:inline-grid;place-items:center;min-width:2.5rem;min-height:2.5rem;padding:.45rem"' : '') . '>' . ($post ? $icon : $icon . ' ' . site_escape($title)) . '</button>'
        . '<dialog id="' . $dialogId . '" class="editor-dialog" aria-label="' . site_escape($title) . '" style="position:fixed;inset:0;margin:auto;width:min(48rem,calc(100% - 2rem));max-height:90vh;overflow:auto"><h2 style="font-size:1.25rem;margin:0 0 1rem">' . site_escape($title) . '</h2>' : '';
    $html .= '<form method="post" action="' . site_escape(site_url($base, 'app/forum-route.php')) . '" style="display:' . ($dialog ? 'flex;width:100%;' : 'inline-flex;') . 'gap:.6rem;flex-wrap:wrap;align-items:center">';
    foreach (['csrf'=>$token, 'section'=>$section, 'topic'=>$topic, 'moderation'=>$action, 'return'=>$path] as $key=>$value) $html .= '<input type="hidden" name="' . $key . '" value="' . site_escape($value) . '">';
    $currentPage = max(1, (int)($_GET['forum_page'] ?? 1));
    $html .= '<input type="hidden" name="forum_page" value="' . $currentPage . '">';
    if ($action === 'edit-topic') {
        $oldTitle = (string)($post['message'] ?? '');
        list($topicIcon, $displayTitle) = forum_module_title_parts($oldTitle);
        $html .= '<input type="hidden" name="revision" value="' . hash('sha256', $oldTitle) . '"><label style="flex-basis:100%">' . ($ru ? 'Название темы' : 'Topic title') . '<input name="message" required maxlength="200" style="width:100%;box-sizing:border-box" value="' . site_escape($displayTitle) . '"></label>' . forum_module_topic_icon_select($topicIcon, $ru);
    } elseif ($post) {
        $html .= '<input type="hidden" name="post" value="' . site_escape((string)$post['key']) . '"><input type="hidden" name="revision" value="' . hash('sha256', (string)$post['message']) . '">';
        if ($action === 'edit-post') {
            $editable = forum_module_editable_message($post);
            $html .= '<textarea name="message" required maxlength="30000" rows="6" style="width:100%;box-sizing:border-box;resize:vertical">' . site_escape($editable) . '</textarea>';
            if (stripos($editable, '[code]') !== false && preg_match('~<br\s*/?>~i', $editable)) {
                $html .= '<button type="button" data-forum-code-breaks title="' . ($ru ? 'Заменить теги &lt;br&gt; на переносы внутри блоков кода' : 'Replace &lt;br&gt; tags with line breaks inside code blocks') . '">' . ($ru ? 'Исправить переносы в коде' : 'Fix line breaks in code') . '</button>';
            }
        }
    }
    if (strpos($action, 'delete-') === 0) $html .= '<p style="flex-basis:100%">' . ($ru ? 'Подтвердите удаление.' : 'Confirm deletion.') . '</p><input type="hidden" name="confirm" value="1">';
    if ($dialog) $html .= '<button type="button" data-forum-dialog-close>' . ($ru ? 'Отмена' : 'Cancel') . '</button>';
    $actionIcon = '';
    if (in_array($action, ['close', 'reopen'], true)) {
        $actionIcon = '<svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="' . ($action === 'close' ? 'M8 10V7a4 4 0 1 1 8 0v3' : 'M8 10V7a4 4 0 0 1 8 0') . '"/></svg> ';
    } elseif (in_array($action, ['pin', 'unpin'], true)) {
        $actionIcon = '<svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m14 3 7 7-3 1-3 5-2-2-5 5-1-1 5-5-2-2 5-3z"/></svg> ';
    }
    return $html . '<button type="submit">' . $actionIcon . site_escape($label) . '</button></form>' . ($dialog ? '</dialog>' : '');
}

function forum_module_stars(int $rating): string
{
    $rating = max(0, min(5, $rating));
    if (!$rating) return '';
    return '<span style="color:#e4a338;white-space:nowrap;margin-inline-start:.5rem" aria-label="' . $rating . '/5">' . str_repeat('★', $rating) . str_repeat('☆', 5 - $rating) . '</span>';
}

function forum_module_last_post(string $section, string $topic, array $added): array
{
    $data = forum_module_new_data($section);
    if (!empty(forum_module_moderation($data, $topic)['posts'])) {
        $posts = forum_module_posts($section, $topic, $data);
        $last = $posts ? end($posts) : [];
        return is_array($last) ? ['author'=>(string)($last['author'] ?? ''), 'login'=>(string)($last['login'] ?? ''), 'user_id'=>(string)($last['user_id'] ?? ''), 'time'=>(int)($last['time'] ?? 0)] : [];
    }
    if ($added) {
        $last = end($added);
        if (is_array($last)) return ['author'=>(string)($last['author'] ?? ''), 'login'=>(string)($last['login'] ?? ''), 'user_id'=>(string)($last['user_id'] ?? ''), 'time'=>(int)($last['time'] ?? 0)];
    }
    $record = forum_module_read('data/' . $section . '/topic' . $topic . '.txt');
    if ($record === '') return [];
    $lines = preg_split('/\r\n|\r|\n/', rtrim($record, "\r\n"));
    if (!is_array($lines) || count($lines) < 4) return [];
    $fields = explode('|', $lines[count($lines) - 2]);
    $time = trim($lines[count($lines) - 3]);
    return ['author'=>($fields[2] ?? '') !== '' ? $fields[2] : ($fields[0] ?? ''), 'login'=>trim((string)(($fields[2] ?? '') !== '' ? $fields[2] : ($fields[0] ?? ''))), 'time'=>ctype_digit($time) ? (int)$time : 0];
}

function forum_module_section_summary(string $section): array
{
    $lines = preg_split('/\r\n|\r|\n/', rtrim(forum_module_read('data/' . $section . '/topics.txt'), "\r\n"));
    $data = forum_module_new_data($section); $topics = 0; $posts = 0; $lastTime = 0; $last = []; $lastId = ''; $lastAdded = [];
    for ($i = 0; $i + 4 < count($lines); $i += 5) {
        $id = trim($lines[$i + 3]); if (!ctype_digit($id)) continue;
        $moderation = forum_module_moderation($data, $id);
        if (!empty($moderation['deleted'])) continue;
        $added = $data['replies'][$id] ?? []; $added = is_array($added) ? $added : [];
        $topics++; $posts += !empty($moderation['posts']) ? count(forum_module_posts($section, $id, $data)) : max(0, (int)$lines[$i + 4]) + 1 + count($added);
        $time = ctype_digit(trim($lines[$i])) ? (int)$lines[$i] : 0;
        if ($added) { $candidate = end($added); if (is_array($candidate)) $time = max($time, (int)($candidate['time'] ?? 0)); }
        if ($time >= $lastTime) { $lastTime = $time; $lastId = $id; $lastAdded = $added; }
    }
    if ($lastId !== '') $last = forum_module_last_post($section, $lastId, $lastAdded);
    foreach ((is_array($data['topics'] ?? null) ? $data['topics'] : []) as $id => $topic) {
        if (!ctype_digit((string)$id) || !is_array($topic) || !empty(forum_module_moderation($data, (string)$id)['deleted'])) continue;
        $added = is_array($topic['posts'] ?? null) ? $topic['posts'] : [];
        $visible = forum_module_posts($section, (string)$id, $data);
        $topics++; $posts += count($visible); $candidate = $visible ? end($visible) : [];
        if (is_array($candidate) && (int)($candidate['time'] ?? 0) >= $lastTime) { $last = $candidate; $lastTime = (int)($candidate['time'] ?? 0); }
    }
    return ['topics'=>$topics, 'posts'=>$posts, 'last'=>$last];
}

function forum_module_author_status(string $login, array $section): string
{
    if ($login === '') return '';
    static $statuses = null;
    if ($statuses === null) {
        $statuses = [];
        try {
            require_once SITE_ROOT . '/app/users.php';
            foreach (site_accounts() as $account) {
                $name = strtolower((string)($account['legacy_login'] ?? ''));
                $status = strtoupper((string)($account['legacy_status'] ?? ''));
                if (empty($account['enabled'])) continue;
                if (in_array('forum-admin', explode(',', (string)($account['roles'] ?? '')), true)) $status = 'ADMIN';
                if ($name !== '' && in_array($status, ['ADMIN', 'MODER'], true)) $statuses[$name] = $status;
            }
            require_once SITE_ROOT . '/admin/access.php';
            $auth = admin_auth_state();
            if (is_string($auth['user'] ?? null)) $statuses[strtolower($auth['user'])] = 'ADMIN';
        } catch (Throwable $error) { /* Forum remains readable if accounts are unavailable. */ }
    }
    $status = $statuses[strtolower($login)] ?? '';
    if ($status === '') foreach (($section['moderators'] ?? []) as $moderator) if (strcasecmp($login, (string)$moderator) === 0) { $status = 'MODER'; break; }
    if ($status === '') return '';
    $ru = site_region_settings()['public'] === 'ru';
    return $status === 'ADMIN' ? ($ru ? 'Администратор' : 'Administrator') : ($ru ? 'Модератор' : 'Moderator');
}

function forum_module_author_account(string $login, string $userId = ''): ?array
{
    try {
        require_once SITE_ROOT . '/app/users.php';
        static $accounts = null;
        if ($accounts === null) $accounts = site_accounts();
        if ($userId !== '' && isset($accounts[$userId]) && is_array($accounts[$userId])) return $accounts[$userId];
        if ($login !== '') {
            $matches = array_values(array_filter($accounts, static function ($item) use ($login): bool {
                return is_array($item) && strcasecmp((string)($item['legacy_login'] ?? ''), $login) === 0;
            }));
            if (count($matches) === 1) return $matches[0];
        }
    } catch (Throwable $error) {}
    return null;
}

function forum_module_signature(string $login, string $base, string $userId = ''): string
{
    $signature = null;
    try {
        $account = forum_module_author_account($login, $userId);
        if (is_array($account) && function_exists('site_account_forum_signature')) $signature = site_account_forum_signature($account);
    } catch (Throwable $error) { /* Keep historical signatures if the accounts store is unavailable. */ }
    if ($signature !== null) return $signature === '' ? '' : '<footer style="margin-top:1rem;padding-top:.7rem;border-top:1px solid var(--line);color:var(--muted);font-size:.9em">' . forum_module_message($signature, $base) . '</footer>';
    if (!preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/', $login)) return '';
    $hash = md5($login); $root = realpath(SITE_ROOT . '/data/.legacy-forum');
    $file = SITE_ROOT . '/data/.legacy-forum/forumstat/users/' . substr($hash, 0, 3) . '/a_' . $hash . '.txt.data';
    if ($root === false || is_link($file) || !is_file($file) || filesize($file) > 262144) return '';
    $real = realpath($file); if ($real === false || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0) return '';
    $lines = preg_split('/\r\n|\r|\n/', (string)file_get_contents($real));
    $signature = trim((string)($lines[3] ?? ''));
    return $signature === '' ? '' : '<footer style="margin-top:1rem;padding-top:.7rem;border-top:1px solid var(--line);color:var(--muted);font-size:.9em">' . forum_module_message($signature, $base) . '</footer>';
}

function forum_module_pagination(int $total, int $page, string $query, int $perPage = 20, bool $topicList = false): string
{
    $pages = max(1, (int)ceil($total / max(1, $perPage)));
    if ($pages === 1) return '';
    $out = '<nav aria-label="Pages" style="display:flex;gap:' . ($topicList ? '.32rem' : '.4rem') . ';align-items:center;flex-wrap:wrap;font-size:' . ($topicList ? '.9em' : '1rem') . '">';
    $linkStyle = $topicList ? '' : ' style="display:inline-flex;align-items:center;justify-content:center;min-width:2.75rem;min-height:2.75rem;padding:.35rem .65rem;border:1px solid var(--line);border-radius:.55rem;color:var(--ink);background:var(--surface);font-size:1rem;line-height:1;text-decoration:none"';
    $currentStyle = ' style="display:inline-flex;align-items:center;justify-content:center;min-width:2.75rem;min-height:2.75rem;padding:.35rem .65rem;border:1px solid var(--accent);border-radius:.55rem;background:var(--accent);color:var(--surface);font-size:1rem;line-height:1"';
    if (!$topicList && $page > 1) $out .= '<a' . $linkStyle . ' aria-label="' . (site_region_settings()['public'] === 'ru' ? 'Предыдущая страница' : 'Previous page') . '" href="?' . $query . '&amp;forum_page=' . ($page - 1) . '">←</a>';
    $visible = [];
    for ($i = 1; $i <= min(9, $pages); $i++) $visible[$i] = true;
    for ($i = max(1, $page - 1); $i <= min($pages, $page + 1); $i++) $visible[$i] = true;
    for ($i = max(1, $pages - 2); $i <= $pages; $i++) $visible[$i] = true;
    ksort($visible); $previous = 0;
    foreach ($visible as $number => $_) {
        if ($previous && $number > $previous + 1) $out .= '<span aria-hidden="true"' . ($topicList ? '' : ' style="padding:0 .25rem;color:var(--muted)"') . '>…</span>';
        $out .= !$topicList && $number === $page ? '<strong aria-current="page"' . $currentStyle . '>' . $number . '</strong>' : '<a' . $linkStyle . ' href="?' . $query . '&amp;forum_page=' . $number . '">' . $number . '</a>';
        $previous = $number;
    }
    if (!$topicList && $page < $pages) $out .= '<a' . $linkStyle . ' aria-label="' . (site_region_settings()['public'] === 'ru' ? 'Следующая страница' : 'Next page') . '" href="?' . $query . '&amp;forum_page=' . ($page + 1) . '">→</a>';
    return $out . '</nav>';
}

function forum_module_render(string $argument, array $context): string
{
    if (is_file(SITE_ROOT . '/app/forum-avatars.php')) require_once SITE_ROOT . '/app/forum-avatars.php';
    $ru = site_region_settings()['public'] === 'ru';
    $labels = $ru ? ['Форум', 'Разделы', 'Темы', 'Сообщения', 'Форум пока пуст.', 'Раздел не найден.', 'Тема не найдена.']
                  : ['Forum', 'Sections', 'Topics', 'Posts', 'The forum is empty.', 'Section not found.', 'Topic not found.'];
    $session = forum_module_public_user($context['base'] ?? '');
    $sections = forum_module_sections(true);
    foreach ($sections as $sectionId => $sectionData) {
        if (!empty($sectionData['private']) && (!$session || !forum_module_can_moderate_section($session['user'], (string)$sectionId, $sectionData))) unset($sections[$sectionId]);
    }
    $section = isset($_GET['forum_section']) && is_string($_GET['forum_section']) && ctype_digit($_GET['forum_section']) ? $_GET['forum_section'] : '';
    $topic = isset($_GET['forum_topic']) && is_string($_GET['forum_topic']) && ctype_digit($_GET['forum_topic']) ? $_GET['forum_topic'] : '';
    $out = (function_exists('site_forum_avatar_markup') ? '<link rel="stylesheet" href="' . site_escape(site_url($context['base'] ?? '', 'app/forum-avatar-css.php')) . '">' : '')
        . '<div class="ewc-forum" style="display:grid;grid-template-columns:minmax(0,1fr);gap:1rem;min-width:0;max-width:100%;overflow-wrap:anywhere;word-break:break-word">'
        . '<style>.ewc-forum .forum-new-badge{display:inline-flex;align-items:center;padding:.12rem .5rem;border:1px solid var(--accent);border-radius:999px;background:var(--accent-wash);color:var(--accent);font-size:.72rem;font-weight:700;line-height:1.35;white-space:nowrap}.ewc-forum .forum-new-badge[hidden]{display:none!important}.ewc-forum .forum-topic-count.is-active{color:#ffe3dd;border-color:rgba(255,151,139,.28)}[data-theme="light"] .ewc-forum .forum-topic-count.is-active{color:#701b26;border-color:rgba(145,39,47,.24)}.forum-poll{margin:1rem 0;padding:1.2rem;border:1px solid var(--line);border-radius:.85rem;background:var(--surface)}.forum-poll h3{font-size:1.1rem;margin:0 0 1rem}.forum-poll-options{display:grid;gap:.8rem}.forum-poll-row{display:flex;align-items:center;justify-content:space-between;gap:1rem}.forum-poll-row button{padding:.45rem .7rem;text-align:left}.forum-poll-row span:last-child{white-space:nowrap}.forum-poll-track{height:.5rem;margin-top:.4rem;background:var(--accent-wash);border-radius:1rem;overflow:hidden}.forum-poll-track>div{height:100%;background:var(--accent);border-radius:inherit}.forum-poll p{margin:.8rem 0 0;color:var(--muted);font-size:.9em}.forum-poll-form>button{margin-top:1rem}</style>'
        . '<script>(function(s){var root=s.parentElement;root.addEventListener("click",function(e){var open=e.target.closest("[data-forum-dialog-open]"),close=e.target.closest("[data-forum-dialog-close]"),quote=e.target.closest("[data-forum-quote]");if(open){var d=document.getElementById(open.dataset.forumDialogOpen);if(d)d.showModal();}if(close){var d=close.closest("dialog");if(d)d.close();}var fix=e.target.closest("[data-forum-code-breaks]");if(fix){var t=fix.form.querySelector("textarea[name=message]");if(t){t.value=t.value.replace(/\[code\][\s\S]*?(?:\[\/code\]|$)/gi,function(code){return code.replace(/<br\s*\/?>/gi,"\n");});t.dispatchEvent(new Event("input",{bubbles:true}));t.focus();}}if(quote){var post=quote.closest("article"),source=post&&post.querySelector("[data-forum-quote-text]"),target=root.querySelector("form.forum-compose textarea[name=message]");if(source&&target){var value=target.value,block="[quote user="+quote.dataset.forumQuote.replace(/[\[\]\r\n]/g, "")+"]\n"+source.value+"[/quote]\n";target.value=value+(value&& !value.endsWith("\n")?"\n":"")+block;target.dispatchEvent(new Event("input",{bubbles:true}));target.focus();target.scrollIntoView({block:"center",behavior:"smooth"});}}});})(document.currentScript);</script>';
    $out .= '<script>(function(s){var root=s.parentElement,key="ewcForumSeenV1:"+location.pathname,seen={};try{var saved=localStorage.getItem(key),parsed=saved?JSON.parse(saved):null;if(parsed&&typeof parsed==="object")seen=parsed}catch(e){}function badge(card,visible){var mark=card.querySelector("[data-forum-new-badge]");if(mark)mark.hidden=!visible}root.querySelectorAll("[data-forum-section-id][data-forum-section-last]").forEach(function(card){var id=card.dataset.forumSectionId,last=Number(card.dataset.forumSectionLast)||0;if(!Object.prototype.hasOwnProperty.call(seen,id)){seen[id]=last;return}badge(card,last>Number(seen[id]||0))});var view=root.querySelector("[data-forum-section-view]");if(view){var id=view.dataset.forumSectionView,previous=Number(seen[id]||0),latest=Number(view.dataset.forumSectionLast)||0;root.querySelectorAll("[data-forum-topic-last]").forEach(function(card){var last=Number(card.dataset.forumTopicLast)||0;badge(card,previous>0&&last>previous)});if(latest>previous)seen[id]=latest}try{localStorage.setItem(key,JSON.stringify(seen))}catch(e){}})(document.currentScript);</script>';
    $search = is_string($_GET['forum_search'] ?? null) ? trim($_GET['forum_search']) : '';
    $searchLabel = $ru ? 'Поиск по форуму' : 'Search the forum';
    $searchIcon = '<svg aria-hidden="true" viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M14 18H8l-4 3v-4a7 7 0 0 1 4-13h4a7 7 0 0 1 7 7"/><circle cx="16" cy="15" r="3"/><path d="m18.3 17.3 2.7 2.7"/></svg>';
    $searchHtml = '<style>.ewc-forum .forum-search-holder{width:min(100%,21rem)}.ewc-forum .forum-search-desktop{position:relative;display:block}.ewc-forum .forum-search-desktop input{box-sizing:border-box;width:100%;min-width:0;padding-inline-end:3rem}.ewc-forum .forum-search-desktop button{position:absolute;inset-inline-end:.25rem;top:50%;transform:translateY(-50%);display:grid;place-items:center;width:2.25rem;height:2.25rem;min-height:0;padding:0;border:0;background:transparent;color:var(--accent);box-shadow:none}.ewc-forum .forum-search-compact{display:none;position:relative}.ewc-forum .forum-search-compact>summary::-webkit-details-marker{display:none}.ewc-forum .forum-search-field{position:absolute;z-index:10;right:calc(100% + .45rem);top:0;width:min(25rem,calc(100vw - 5.1rem));height:2.75rem;transform-origin:right}.ewc-forum .forum-search-field input{box-sizing:border-box;width:100%;height:100%;min-width:0;background:var(--surface)}.ewc-forum .forum-search-compact[open] .forum-search-field{animation:forum-search-expand .18s ease-out}@keyframes forum-search-expand{from{transform:scaleX(.1);opacity:0}to{transform:scaleX(1);opacity:1}}@media(max-width:40rem){.ewc-forum .forum-search-holder{width:auto}.ewc-forum .forum-search-desktop{display:none}.ewc-forum .forum-search-compact{display:block}}@media(prefers-reduced-motion:reduce){.ewc-forum .forum-search-compact[open] .forum-search-field{animation:none}}</style>'
        . '<form class="forum-search-desktop" method="get" role="search"><input type="search" name="forum_search" value="' . site_escape($search) . '" maxlength="160" required placeholder="' . $searchLabel . '" aria-label="' . $searchLabel . '"><button type="submit" title="' . $searchLabel . '" aria-label="' . $searchLabel . '">' . $searchIcon . '</button></form>'
        . '<details class="forum-search-compact"' . ($search !== '' ? ' open' : '') . '><summary title="' . $searchLabel . '" aria-label="' . $searchLabel . '" onclick="var s=this;setTimeout(function(){if(s.parentElement.open)s.parentElement.querySelector(\'input\').focus()},0)" style="display:grid;place-items:center;width:2.75rem;height:2.75rem;border:1px solid var(--line);border-radius:.55rem;color:var(--accent);background:var(--surface);cursor:pointer;list-style:none">' . $searchIcon . '</summary>'
        . '<form class="forum-search-field" method="get" role="search"><input type="search" name="forum_search" value="' . site_escape($search) . '" maxlength="160" required placeholder="' . $searchLabel . '" aria-label="' . $searchLabel . '"></form></details><script>(function(s){var d=s.previousElementSibling;document.addEventListener("click",function(e){if(d.open&&!d.contains(e.target))d.open=false});document.addEventListener("keydown",function(e){if(e.key==="Escape"&&d.open){d.open=false;d.querySelector("summary").focus()}})})(document.currentScript);</script>';
    if ($search !== '') return $out . forum_module_search_results($search, $sections, $ru, $searchHtml) . '</div>';
    if ($section === '') {
        if (!$sections) return $out . '<p>' . site_escape($labels[4]) . '</p>' . forum_module_search_footer('', $searchHtml) . '</div>';
        $assignedModerators = [];
        try {
            require_once SITE_ROOT . '/app/users.php';
            foreach (site_accounts() as $account) {
                if (empty($account['enabled']) || !in_array('forum-moderator', explode(',', (string)($account['roles'] ?? '')), true)) continue;
                $nickname = trim((string)($account['legacy_login'] ?? '')) ?: trim((string)($account['name'] ?? ''));
                if ($nickname === '') continue;
                foreach (($account['forum_sections'] ?? []) as $id) $assignedModerators[(string)$id][] = $nickname;
            }
        } catch (Throwable $error) { /* Forum sections remain visible if accounts cannot be read. */ }
        foreach ($sections as $id => $item) {
            $summary = forum_module_section_summary((string)$id);
            $icon = preg_match('/\Afa\s+fa-([a-z0-9-]+)\z/i', $item['icon'] ?? '', $iconMatch) ? $iconMatch[1] : 'comments';
            $moderators = array_values(array_unique(array_merge($item['moderators'] ?? [], $assignedModerators[(string)$id] ?? [])));
            $out .= '<article data-forum-section-id="' . site_escape((string)$id) . '" data-forum-section-last="' . (int)($summary['last']['time'] ?? 0) . '" style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap;padding:1.1rem;border:1px solid var(--line);border-radius:.8rem;background:var(--surface)">'
                . '<span aria-hidden="true" style="display:grid;place-items:center;width:2.8rem;height:2.8rem;border:1px solid var(--accent);border-radius:.75rem;background:transparent;color:var(--accent);flex:none"><i class="fa fa-' . site_escape($icon) . '"></i></span>'
                . '<div style="flex:1;min-width:12rem"><h2 style="margin:0 0 .2rem;font-size:1.12rem;line-height:1.3"><a style="text-decoration:none" href="?forum_section=' . rawurlencode((string)$id) . '">'
                . site_escape($item['title']) . '</a> <span class="forum-new-badge" data-forum-new-badge hidden>' . ($ru ? 'Новые' : 'New') . '</span></h2><div style="color:var(--muted);font-size:.9rem">' . forum_module_text($item['description']) . '</div>'
                . ($moderators ? '<div style="color:var(--muted);font-size:.82rem;margin-top:.35rem">' . ($ru ? 'Модераторы: ' : 'Moderators: ') . site_escape(implode(', ', $moderators)) . '</div>' : '') . '</div>'
                . '<div style="color:var(--muted);font-size:.85rem">' . site_escape($labels[2]) . ': ' . $summary['topics'] . ' · ' . site_escape($labels[3]) . ': ' . $summary['posts'];
            if (!empty($summary['last']['time'])) $out .= '<br>' . site_escape((string)($summary['last']['author'] ?? '')) . ' · ' . site_escape(date('d.m.Y H:i', (int)$summary['last']['time']));
            $out .= '</div></article>';
        }
        return $out . forum_module_search_footer('', $searchHtml) . '</div>';
    }
    if (!isset($sections[$section])) return $out . '<p>' . site_escape($labels[5]) . '</p></div>';
    $newData = forum_module_new_data($section);
    $settings = forum_module_settings();
    $sectionLastTime = $topic === '' ? (int)(forum_module_section_summary($section)['last']['time'] ?? 0) : 0;
    $canModerate = $session && forum_module_can_moderate_section($session['user'], $section, $sections[$section]);
    $out .= '<nav' . ($topic === '' ? ' data-forum-section-view="' . site_escape($section) . '" data-forum-section-last="' . $sectionLastTime . '"' : '') . ' aria-label="' . site_escape($labels[0]) . '" style="font-size:1rem;line-height:1.5"><a href="?" style="font:inherit">' . site_escape($labels[1]) . '</a> / '
        . ($topic !== '' ? '<a href="?forum_section=' . rawurlencode($section) . '" style="font:inherit">' . site_escape($sections[$section]['title']) . '</a>' : site_escape($sections[$section]['title'])) . '</nav>';
    $rulesUrl = (string)($sections[$section]['rules_url'] ?? '');
    if ($rulesUrl !== '' && preg_match('~\A(?:https?://[^\s<>"\']+|/(?!/)[^\s<>"\']*)\z~i', $rulesUrl)) {
        $rulesLabel = trim((string)($sections[$section]['rules_label'] ?? '')) ?: ($ru ? 'Правила форума' : 'Forum rules');
        $out .= '<p><a href="' . site_escape(forum_module_link_href($rulesUrl, $context['base'] ?? '')) . '">' . site_escape($rulesLabel) . '</a></p>';
    }
    $lines = preg_split('/\r\n|\r|\n/', rtrim(forum_module_read('data/' . $section . '/topics.txt'), "\r\n"));
    if ($topic === '') {
        $canCreate = $sections[$section]['create'] || ($session && forum_module_is_admin($session['user']));
        $topics = [];
        $newTopics = is_array($newData['topics'] ?? null) ? array_reverse($newData['topics'], true) : [];
        foreach ($newTopics as $id => $item) {
            if (!ctype_digit((string)$id) || !is_array($item) || !empty(forum_module_moderation($newData, (string)$id)['deleted'])) continue;
            $topics[] = ['id'=>(string)$id, 'title'=>(string)(forum_module_moderation($newData, (string)$id)['title'] ?? $item['title'] ?? ''), 'count'=>count(forum_module_posts($section, (string)$id, $newData)),
                'rating'=>max(0, min(5, (int)($item['posts'][0]['rating'] ?? 0)))];
        }
        for ($i = count($lines) - 5; $i >= 0; $i -= 5) {
            if (!isset($lines[$i + 3]) || !ctype_digit(trim($lines[$i + 3]))) continue;
            $id = trim($lines[$i + 3]);
            if (!empty(forum_module_moderation($newData, $id)['deleted'])) continue;
            $added = $newData['replies'][$id] ?? [];
            $meta = explode('^', $lines[$i + 1] ?? '');
            $count = !empty(forum_module_moderation($newData, $id)['posts']) ? count(forum_module_posts($section, $id, $newData)) : max(0, (int)($lines[$i + 4] ?? 0)) + 1 + (is_array($added) ? count($added) : 0);
            $topics[] = ['id'=>$id, 'title'=>(string)(forum_module_moderation($newData, $id)['title'] ?? html_entity_decode(strip_tags($lines[$i + 2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 'count'=>$count,
                'rating'=>!empty($sections[$section]['ratings']) ? max(0, min(5, (int)($meta[2] ?? 0))) : 0];
        }
        foreach ($topics as $order => &$item) {
            $item['pinned'] = forum_module_is_pinned($section, $item['id'], $newData);
            $item['closed'] = forum_module_is_closed($section, $item['id'], $newData);
            $item['order'] = $order;
        }
        unset($item);
        usort($topics, static function (array $a, array $b): int { return ($b['pinned'] <=> $a['pinned']) ?: ($a['order'] <=> $b['order']); });
        $total = count($topics);
        $perPage = $settings['topics_per_page'];
        $page = min(max(1, (int)($_GET['forum_page'] ?? 1)), max(1, (int)ceil($total / $perPage)));
        foreach (array_slice($topics, ($page - 1) * $perPage, $perPage) as $item) {
            $topicPosts = $newData['topics'][$item['id']]['posts'] ?? $newData['replies'][$item['id']] ?? [];
            $last = forum_module_last_post($section, $item['id'], is_array($topicPosts) ? $topicPosts : []);
            list($topicIcon, $displayTitle) = forum_module_title_parts($item['title']);
            $topicIcon = $topicIcon ?: 'comments';
            $topicPageCount = max(1, (int)ceil((int)$item['count'] / max(1, (int)$settings['posts_per_page'])));
            $badgeOpacity = min(.5, max(0, $topicPageCount - 1) * .06);
            $out .= '<article class="forum-topic-card" data-forum-topic-last="' . (int)($last['time'] ?? 0) . '" style="display:flex;align-items:center;gap:.9rem;flex-wrap:wrap;padding:1.1rem;border:1px solid var(--line);border-radius:.8rem;background:var(--surface);min-width:0">'
                . '<div style="display:flex;align-items:flex-start;gap:.75rem;flex:1 1 22rem;min-width:min(100%,16rem)">'
                . '<span style="display:inline-flex;align-items:center;justify-content:center;gap:.2rem;min-width:1.5rem;min-height:1.6rem;flex:none">' . (!empty($item['pinned']) ? forum_module_topic_icon('pin', $ru) : '') . (!empty($item['closed']) ? forum_module_topic_icon('lock', $ru) : '') . '</span>'
                . '<span aria-hidden="true" style="display:grid;place-items:center;width:1.6rem;min-height:1.6rem;color:var(--accent);font-size:1.2rem;flex:none">' . ($topicIcon === 'comments' ? '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 11.5c0 4-3.6 7-8 7-1.1 0-2.1-.2-3.1-.5L4 20l1.3-4A6.4 6.4 0 0 1 4 11.5c0-4 3.6-7 8-7s8 3 8 7z"/></svg>' : (isset(forum_module_topic_emojis()[$topicIcon]) ? site_escape(forum_module_topic_emojis()[$topicIcon]) : '<i class="fa fa-' . site_escape($topicIcon) . '"></i>')) . '</span>'
                . '<div style="min-width:0"><a style="text-decoration:none;font-size:1.04rem;line-height:1.35" href="?forum_section='
                . rawurlencode($section) . '&amp;forum_topic=' . rawurlencode($item['id']) . '"><strong>' . site_escape($displayTitle) . '</strong></a> <span class="forum-new-badge" data-forum-new-badge hidden>' . ($ru ? 'Новые' : 'New') . '</span>'
                . forum_module_pagination((int)$item['count'], 1, 'forum_section=' . rawurlencode($section) . '&amp;forum_topic=' . rawurlencode($item['id']), $settings['posts_per_page'], true) . '</div></div>'
                . '<div style="display:flex;align-items:center;gap:.85rem;flex-wrap:wrap;margin-inline-start:auto">'
                . '<span class="forum-topic-count' . ($topicPageCount > 1 ? ' is-active' : '') . '" title="' . site_escape($labels[3] . ': ' . $item['count']) . '" aria-label="' . site_escape($labels[3] . ': ' . $item['count']) . '" style="display:inline-flex;gap:.4rem;align-items:center;padding:.25rem .65rem;border:1px solid var(--line);border-radius:999px;' . ($topicPageCount > 1 ? '' : 'color:var(--accent);') . 'background:rgba(204,66,68,' . number_format($badgeOpacity, 2, '.', '') . ');font-size:.88rem;font-weight:700">'
                . '<svg aria-hidden="true" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 11.5c0 4-3.6 7-8 7-1.1 0-2.1-.2-3.1-.5L4 20l1.3-4A6.4 6.4 0 0 1 4 11.5c0-4 3.6-7 8-7s8 3 8 7z"/></svg>' . $item['count'] . '</span>';
            if (($item['rating'] ?? 0) > 0) $out .= forum_module_stars($item['rating']);
            if (!empty($last['time'])) {
                $author = (string)($last['author'] ?? '');
                $login = (string)($last['login'] ?? '');
                $account = forum_module_author_account($login, (string)($last['user_id'] ?? ''));
                $avatar = is_array($account) && function_exists('site_forum_avatar_markup') ? site_forum_avatar_markup((string)($account['forum_avatar'] ?? ''), $context['base'] ?? '', $author) : '';
                preg_match('/\A./us', trim($author), $initial);
                $hue = hexdec(substr(md5($login !== '' ? $login : $author), 0, 4)) % 360;
                if ($avatar === '') $avatar = '<span aria-hidden="true" style="display:grid;place-items:center;width:2.75rem;height:2.75rem;border-radius:50%;background:hsl(' . $hue . ',55%,26%);color:#fff;font-weight:700;line-height:1;text-transform:uppercase;flex:none">' . site_escape($initial[0] ?? '?') . '</span>';
                $out .= '<span style="display:flex;align-items:center;gap:.6rem;padding-inline-start:.85rem;border-inline-start:1px solid var(--line);min-width:0">' . $avatar
                    . '<span style="display:grid;line-height:1.35;min-width:0"><strong style="font-size:.9rem">' . site_escape($author) . '</strong><time style="color:var(--muted);font-size:.8rem">' . site_escape(date('d.m.Y H:i', (int)$last['time'])) . '</time></span></span>';
            }
            $out .= '</div></article>';
        }
        $out .= forum_module_search_footer(forum_module_pagination($total, $page, 'forum_section=' . rawurlencode($section), $perPage), $searchHtml);
        if ($canCreate) $out .= $session ? forum_module_form($section, '', $context['base'] ?? '', $session['token'], $ru) : forum_module_login_prompt($context['base'] ?? '', $ru);
        return $out . '</div>';
    }
    $listed = false;
    for ($i = 3; $i < count($lines); $i += 5) {
        if (trim($lines[$i]) === $topic) { $listed = true; break; }
    }
    $newTopic = $newData['topics'][$topic] ?? null;
    if ((!$listed && !is_array($newTopic)) || !empty(forum_module_moderation($newData, $topic)['deleted'])) return $out . '<p>' . site_escape($labels[6]) . '</p></div>';
    $record = forum_module_read('data/' . $section . '/topic' . $topic . '.txt');
    if ($record === '' && !$newTopic) return $out . '<p>' . site_escape($labels[6]) . '</p></div>';
    $lines = $record === '' ? [] : preg_split('/\r\n|\r|\n/', rtrim($record, "\r\n"));
    $topicTitle = forum_module_topic_title($section, $topic, $newData);
    list($topicIcon, $displayTitle) = forum_module_title_parts($topicTitle);
    $out .= '<h2 style="margin:.25rem 0">' . ($topicIcon !== '' ? (isset(forum_module_topic_emojis()[$topicIcon]) ? site_escape(forum_module_topic_emojis()[$topicIcon]) : '<i class="fa fa-' . site_escape($topicIcon) . '" aria-hidden="true"></i>') . ' ' : '') . site_escape($displayTitle) . '</h2>';
    if ($canModerate) {
        $closed = forum_module_is_closed($section, $topic);
        $out .= '<div style="display:flex;gap:.6rem;flex-wrap:wrap">' . forum_module_moderation_form($section, $topic, $context['base'] ?? '', $session['token'], 'edit-topic', $ru ? 'Сохранить' : 'Save', ['message'=>$topicTitle])
            . forum_module_moderation_form($section, $topic, $context['base'] ?? '', $session['token'], $closed ? 'reopen' : 'close', $closed ? ($ru ? 'Открыть тему' : 'Reopen topic') : ($ru ? 'Закрыть тему' : 'Close topic'))
            . forum_module_moderation_form($section, $topic, $context['base'] ?? '', $session['token'], forum_module_is_pinned($section, $topic) ? 'unpin' : 'pin', forum_module_is_pinned($section, $topic) ? ($ru ? 'Открепить тему' : 'Unpin topic') : ($ru ? 'Закрепить тему' : 'Pin topic'))
            . forum_module_moderation_form($section, $topic, $context['base'] ?? '', $session['token'], 'delete-topic', $ru ? 'Удалить тему' : 'Delete topic') . '</div>';
    }
    $posts = array_values(forum_module_posts($section, $topic, $newData));
    $total = count($posts);
    $perPage = $settings['posts_per_page'];
    $page = min(max(1, (int)($_GET['forum_page'] ?? 1)), max(1, (int)ceil($total / $perPage)));
    foreach (array_slice($posts, ($page - 1) * $perPage, $perPage) as $post) {
        $name = (string)($post['author'] ?? ''); $login = (string)($post['login'] ?? '');
        $account = forum_module_author_account($login, (string)($post['user_id'] ?? ''));
        $avatar = is_array($account) && function_exists('site_forum_avatar_markup') ? site_forum_avatar_markup((string)($account['forum_avatar'] ?? ''), $context['base'] ?? '', $name) : '';
        $avatarHue = hexdec(substr(md5($login !== '' ? $login : $name), 0, 4)) % 360;
        $status = !empty($post['admin']) && empty($post['legacy']) ? ($ru ? 'Администратор' : 'Administrator') : forum_module_author_status($login, $sections[$section]);
        preg_match('/\A./us', trim($name), $initial);
        $out .= '<article id="forum-post-' . site_escape((string)$post['key']) . '" style="scroll-margin-top:6rem;min-width:0;max-width:100%;box-sizing:border-box;padding:1rem;border:1px solid var(--line);border-radius:.7rem;background:var(--surface);overflow-wrap:anywhere"><header style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap;margin:0 0 .7rem"><p style="margin:0"><strong>'
            . ($avatar !== '' ? '<span style="display:inline-block;margin-inline-end:.5rem">' . $avatar . '</span>' : '<span aria-hidden="true" style="display:inline-grid;place-items:center;width:2rem;height:2rem;margin-inline-end:.5rem;border-radius:50%;background:hsl(' . $avatarHue . ',55%,26%);color:#fff;line-height:1;text-transform:uppercase">' . site_escape($initial[0] ?? '?') . '</span>')
            . site_escape($name) . '</strong>' . ($status !== '' ? ' <span style="color:var(--accent);font-size:.85em">' . site_escape($status) . '</span>' : '') . ' <time style="color:var(--muted)">'
            . site_escape(date('d.m.Y H:i', (int)($post['time'] ?? 0))) . '</time></p>';
        $canEdit = $session && ($canModerate || forum_module_owns_post($session['user'], $post));
        $canQuote = $session && !forum_module_is_closed($section, $topic);
        if ($canEdit || $canModerate || $canQuote) $out .= '<div style="display:flex;gap:.35rem;margin-inline-start:auto">'
            . ($canQuote ? '<button type="button" data-forum-quote="' . site_escape($name) . '" title="' . ($ru ? 'Цитировать' : 'Quote') . '" aria-label="' . ($ru ? 'Цитировать' : 'Quote') . '" style="display:inline-grid;place-items:center;min-width:2.5rem;min-height:2.5rem;padding:.45rem"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M10 7H6a2 2 0 0 0-2 2v4h4l-2 4h3l2-5V8a1 1 0 0 0-1-1Zm10 0h-4a2 2 0 0 0-2 2v4h4l-2 4h3l2-5V8a1 1 0 0 0-1-1Z"/></svg></button>' : '')
            . ($canEdit ? forum_module_moderation_form($section, $topic, $context['base'] ?? '', $session['token'], 'edit-post', $ru ? 'Сохранить' : 'Save', $post) : '')
            . ($canModerate ? forum_module_moderation_form($section, $topic, $context['base'] ?? '', $session['token'], 'delete-post', $ru ? 'Удалить сообщение' : 'Delete post', $post) : '') . '</div>';
        $pollPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if (!is_string($pollPath) || !preg_match('~\A/[A-Za-z0-9_/-]*\z~', $pollPath) || strpos($pollPath, '//') !== false) $pollPath = '/';
        $out .= '</header>' . (!empty($post['rating']) ? forum_module_stars((int)$post['rating']) : '') . '<div>'
            . forum_module_post_message($post, $section, $topic, $newData, $session, $context['base'] ?? '', $pollPath, $ru) . '</div>'
            . forum_module_signature($login, $context['base'] ?? '', (string)($post['user_id'] ?? ''))
            . ($canQuote ? '<textarea hidden readonly data-forum-quote-text>' . site_escape(!empty($post['legacy']) ? forum_module_legacy_plain((string)$post['message']) : (string)$post['message']) . '</textarea>' : '');
        $out .= '</article>';
    }
    $out .= forum_module_search_footer(forum_module_pagination($total, $page, 'forum_section=' . rawurlencode($section) . '&amp;forum_topic=' . rawurlencode($topic), $perPage), $searchHtml);
    if (!forum_module_is_closed($section, $topic)) {
        if ($session) $out .= forum_module_form($section, $topic, $context['base'] ?? '', $session['token'], $ru);
        elseif (!empty($sections[$section]['guest_replies']) && ($guestToken = forum_module_guest_token($context['base'] ?? '')) !== '') $out .= forum_module_form($section, $topic, $context['base'] ?? '', $guestToken, $ru, true);
        else $out .= forum_module_login_prompt($context['base'] ?? '', $ru);
    }
    if (strpos($out, 'data-forum-code') !== false) $out .= forum_module_code_assets($context['base'] ?? '');
    return $out . '</div>';
}
