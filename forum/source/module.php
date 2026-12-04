<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

function forum_module_read(string $relative): string
{
    if (!preg_match('~\A(?:data/forums\.txt|data/[0-9]{1,10}/(?:topics\.txt|closed\.txt|topic[0-9]{1,10}\.txt))\z~', $relative)) return '';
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

function forum_module_bbcode_link(string $raw, string $label): string
{
    $url = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\r\n\"'");
    if (preg_match('~\A(?:https?://[^\s<>"\']+|/(?!/)[^\s<>"\']*|[A-Za-z0-9_][A-Za-z0-9_./?=&%#-]*)\z~i', $url)) {
        return '<a href="' . site_escape($url) . '" rel="nofollow noopener noreferrer">' . $label . '</a>';
    }
    return $label;
}

/** Render only the historical BBCode that can be represented safely. */
function forum_module_bbcode(string $html): string
{
    $parts = preg_split('~(\[code\].*?\[/code\])~isu', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts)) return $html;
    foreach ($parts as $index => $part) {
        if (preg_match('~\A\[code\](.*?)\[/code\]\z~isu', $part, $code)) {
            $parts[$index] = '<pre><code>' . site_escape(html_entity_decode($code[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</code></pre>';
            continue;
        }
        $part = preg_replace_callback('~\[img\]\s*([^\[\]<>\s]+)\s*\[/img\]~iu', static function (array $m): string {
            $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/[\x00-\x20\x7f<>"\']/', $url)) return site_escape($m[0]);
            $parsed = parse_url($url);
            if ($parsed === false || isset($parsed['user']) || isset($parsed['pass'])) return site_escape($m[0]);
            $scheme = strtolower($parsed['scheme'] ?? '');
            $host = strtolower($parsed['host'] ?? '');
            $siteHost = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
            $sameHost = $host !== '' && preg_replace('/^www\./', '', $host) === preg_replace('/^www\./', '', $siteHost);
            if ($sameHost && in_array($scheme, ['http', 'https'], true)) $url = ($parsed['path'] ?? '/') . (isset($parsed['query']) ? '?' . $parsed['query'] : '');
            elseif ($host !== '' && $scheme !== 'https') return site_escape($m[0]);
            elseif ($host === '' && ($scheme !== '' || substr($url, 0, 2) === '//')) return site_escape($m[0]);
            if ($host === '' && substr($url, 0, 1) !== '/') $url = '/' . $url;
            if (strpos(rawurldecode($url), '..') !== false || !preg_match('~\.(?:png|jpe?g|gif|webp)(?:\?[^#]*)?(?:\#.*)?$~i', $url)) return site_escape($m[0]);
            return '<img src="' . site_escape($url) . '" alt="" loading="lazy" style="max-width:100%;height:auto">';
        }, $part) ?? $part;
        foreach (['b' => 'strong', 'i' => 'em', 'u' => 'u'] as $old => $tag) {
            $part = preg_replace('~\[' . $old . '\](.*?)\[/' . $old . '\]~isu', '<' . $tag . '>$1</' . $tag . '>', $part) ?? $part;
        }
        $part = preg_replace_callback('~\[a\s+href=([^\]]+)\](.*?)\[/a\]~isu', static function (array $m): string {
            return forum_module_bbcode_link($m[1], $m[2]);
        }, $part) ?? $part;
        $part = preg_replace_callback('~\[url=([^\]]+)\](.*?)\[/url\]~isu', static function (array $m): string {
            return forum_module_bbcode_link($m[1], $m[2]);
        }, $part) ?? $part;
        $part = preg_replace_callback('~\[url\]([^\[\]<>]+)\[/url\]~iu', static function (array $m): string {
            return forum_module_bbcode_link($m[1], $m[1]);
        }, $part) ?? $part;
        $parts[$index] = preg_replace_callback('~\[quote(?:=([^\]\r\n]{0,160}))?\](.*?)\[/quote\]~isu', static function (array $match): string {
            $author = trim($match[1] ?? '');
            return '<blockquote>' . ($author !== '' ? '<strong>' . $author . '</strong><br>' : '') . $match[2] . '</blockquote>';
        }, $part) ?? $part;
    }
    return implode('', $parts);
}

function forum_module_message(string $text): string
{
    if (!class_exists('DOMDocument')) return forum_module_bbcode(forum_module_text($text));
    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    try {
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="forum-message">' . $text . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $container = $dom->getElementById('forum-message');
        if (!$container) return forum_module_text($text);
        $render = static function ($node) use (&$render): string {
            if ($node instanceof DOMText) return site_escape($node->nodeValue);
            if (!$node instanceof DOMElement) return '';
            $tag = strtolower($node->tagName);
            if (in_array($tag, ['script','style','iframe','object','embed','form','input','button'], true)) return '';
            $content = '';
            foreach ($node->childNodes as $child) $content .= $render($child);
            if ($tag === 'br') return '<br>';
            if ($tag === 'a') {
                $href = trim($node->getAttribute('href'));
                if (preg_match('~\A(?:https?://[^\s<>"\']+|/(?!/)[^\s<>"\']*)\z~i', $href))
                    return '<a href="' . site_escape($href) . '" rel="nofollow noopener noreferrer">' . $content . '</a>';
                return $content;
            }
            if ($tag === 'img') {
                $src = trim($node->getAttribute('src'));
                if (preg_match('~\A/(?:i/forum|uploads|gallery|images)/[A-Za-z0-9_./%\-]+\.(?:png|jpe?g|gif|webp)\z~i', $src) && strpos($src, '..') === false)
                    return '<img src="' . site_escape($src) . '" alt="' . site_escape($node->getAttribute('alt')) . '" loading="lazy">';
                return '';
            }
            if (in_array($tag, ['p','strong','b','em','i','u','s','blockquote','ul','ol','li','pre','code'], true)) return '<' . $tag . '>' . $content . '</' . $tag . '>';
            return $content;
        };
        $result = '';
        foreach ($container->childNodes as $child) $result .= $render($child);
        return forum_module_bbcode($result);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
}

function forum_module_sections(bool $admin = false): array
{
    $sections = [];
    foreach (preg_split('/\r\n|\r|\n/', forum_module_read('data/forums.txt')) as $line) {
        $fields = explode('|', $line);
        if (count($fields) < 11 || !ctype_digit($fields[1]) || !in_array(trim($fields[10]), ['0','1'], true)) continue;
        $private = trim($fields[10]) === '1';
        if ($private && !$admin) continue;
        $sections[$fields[1]] = ['title' => $fields[2], 'description' => $fields[3], 'create' => !$private && trim($fields[8]) === '1', 'private'=>$private];
    }
    if (!$sections && !is_file(SITE_ROOT . '/data/.legacy-forum/data/forums.txt.data')) {
        $sections['1'] = ['title' => 'Forum', 'description' => '', 'create' => true];
    }
    return $sections;
}

function forum_module_new_data(string $section): array
{
    if (!preg_match('/\A[0-9]{1,10}\z/', $section)) return [];
    return site_read_record(SITE_ROOT . '/data/.forum-section-' . $section . '.php', 8388608);
}

function forum_module_is_closed(string $section, string $topic): bool
{
    $closed = preg_split('/\s+/', trim(forum_module_read('data/' . $section . '/closed.txt')));
    return in_array($topic, $closed, true) || in_array('topic' . $topic, $closed, true)
        || in_array($section . '/topic' . $topic, $closed, true);
}

function forum_module_last_page(string $section, string $topic): int
{
    $record = forum_module_read('data/' . $section . '/topic' . $topic . '.txt');
    $lines = $record === '' ? [] : preg_split('/\r\n|\r|\n/', rtrim($record, "\r\n"));
    $legacy = $record === '' ? 0 : intdiv(max(0, count($lines) - 1), 3);
    $data = forum_module_new_data($section);
    $added = $data['topics'][$topic]['posts'] ?? $data['replies'][$topic] ?? [];
    return max(1, (int)ceil(($legacy + (is_array($added) ? count($added) : 0)) / 25));
}

function forum_module_post(string $section, string $topic, string $title, string $message, array $user): string
{
    if (!preg_match('/\A[0-9]{1,10}\z/', $section) || ($topic !== '' && !preg_match('/\A[0-9]{1,10}\z/', $topic))
        || !is_string($user['id'] ?? null) || empty($user['enabled']) || preg_match('//u', $message) !== 1
        || trim($message) === '' || strlen($message) > 30000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $message)
        || preg_match('//u', $title) !== 1 || strlen($title) > 600 || preg_match('/[\x00-\x1f\x7f]/', $title)) {
        throw new RuntimeException('Invalid forum message.');
    }
    $lock = admin_lock();
    try {
        $sections = forum_module_sections();
        if (!isset($sections[$section])) throw new RuntimeException('Forum section not found.');
        $data = forum_module_new_data($section);
        $data['topics'] = is_array($data['topics'] ?? null) ? $data['topics'] : [];
        $data['replies'] = is_array($data['replies'] ?? null) ? $data['replies'] : [];
        $legacyLines = preg_split('/\r\n|\r|\n/', rtrim(forum_module_read('data/' . $section . '/topics.txt'), "\r\n"));
        $legacy = [];
        for ($i = 3; $i < count($legacyLines); $i += 5) if (ctype_digit(trim($legacyLines[$i]))) $legacy[trim($legacyLines[$i])] = true;
        $post = ['author' => (string)($user['name'] ?? ''), 'time' => time(), 'message' => trim($message)];
        if ($topic === '') {
            if (!$sections[$section]['create'] || trim($title) === '' || count($data['topics']) >= 2000) throw new RuntimeException('Cannot create a topic.');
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
        return $topic;
    } finally { fclose($lock); }
}

function forum_module_public_user(string $base): array
{
    if (session_status() === PHP_SESSION_ACTIVE || !site_public_session($base)) return [];
    require_once SITE_ROOT . '/app/users.php';
    $user = site_account_current();
    $token = $user ? site_account_token() : '';
    session_write_close();
    return $user ? ['user' => $user, 'token' => $token] : [];
}

function forum_module_form(string $section, string $topic, string $base, string $token, bool $ru): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($path) || !preg_match('~\A/[A-Za-z0-9_/-]*\z~', $path) || strpos($path, '//') !== false) $path = '/';
    return '<form method="post" action="' . site_escape(site_url($base, 'app/forum-route.php')) . '" class="form-stack">'
        . '<input type="hidden" name="csrf" value="' . site_escape($token) . '">'
        . '<input type="hidden" name="section" value="' . site_escape($section) . '">'
        . '<input type="hidden" name="topic" value="' . site_escape($topic) . '">'
        . '<input type="hidden" name="return" value="' . site_escape($path) . '">'
        . ($topic === '' ? '<label>' . ($ru ? 'Тема' : 'Topic') . '<input name="title" maxlength="200" required></label>' : '')
        . '<label>' . ($ru ? 'Сообщение' : 'Message') . '<textarea name="message" maxlength="10000" required rows="5"></textarea></label>'
        . '<div><button type="submit">' . ($ru ? 'Отправить' : 'Post') . '</button></div></form>';
}

function forum_module_login_prompt(string $base, bool $ru): string
{
    return '<p><a href="' . site_escape(site_url($base, 'app/users-route.php')) . '">'
        . ($ru ? 'Войдите, чтобы написать на форуме' : 'Sign in to post on the forum') . '</a></p>';
}

function forum_module_pagination(int $total, int $page, string $query): string
{
    $pages = max(1, (int)ceil($total / 25));
    if ($pages === 1) return '';
    $out = '<nav aria-label="Pages" style="display:flex;gap:.5rem;flex-wrap:wrap">';
    if ($page > 1) $out .= '<a href="?' . $query . '&amp;forum_page=' . ($page - 1) . '">←</a>';
    $out .= '<span>' . $page . ' / ' . $pages . '</span>';
    if ($page < $pages) $out .= '<a href="?' . $query . '&amp;forum_page=' . ($page + 1) . '">→</a>';
    return $out . '</nav>';
}

function forum_module_render(string $argument, array $context): string
{
    $ru = site_region_settings()['public'] === 'ru';
    $labels = $ru ? ['Форум', 'Разделы', 'Темы', 'Сообщения', 'Форум пока пуст.', 'Раздел не найден.', 'Тема не найдена.']
                  : ['Forum', 'Sections', 'Topics', 'Posts', 'The forum is empty.', 'Section not found.', 'Topic not found.'];
    $sections = forum_module_sections((bool)site_editor_session($context['base'] ?? ''));
    $section = isset($_GET['forum_section']) && is_string($_GET['forum_section']) && ctype_digit($_GET['forum_section']) ? $_GET['forum_section'] : '';
    $topic = isset($_GET['forum_topic']) && is_string($_GET['forum_topic']) && ctype_digit($_GET['forum_topic']) ? $_GET['forum_topic'] : '';
    $out = '<div class="ewc-forum" style="display:grid;gap:1rem">';
    if ($section === '') {
        if (!$sections) return $out . '<p>' . site_escape($labels[4]) . '</p></div>';
        foreach ($sections as $id => $item) {
            $out .= '<article style="padding:1rem;border:1px solid var(--line);border-radius:.7rem">'
                . '<h2 style="margin:0 0 .35rem"><a href="?forum_section=' . rawurlencode((string)$id) . '">'
                . site_escape($item['title']) . '</a></h2><div>' . forum_module_text($item['description']) . '</div></article>';
        }
        return $out . '</div>';
    }
    if (!isset($sections[$section])) return $out . '<p>' . site_escape($labels[5]) . '</p></div>';
    $newData = forum_module_new_data($section);
    $out .= '<nav aria-label="' . site_escape($labels[0]) . '"><a href="?">' . site_escape($labels[1]) . '</a> / '
        . ($topic !== '' ? '<a href="?forum_section=' . rawurlencode($section) . '">' . site_escape($sections[$section]['title']) . '</a>' : site_escape($sections[$section]['title'])) . '</nav>';
    $lines = preg_split('/\r\n|\r|\n/', rtrim(forum_module_read('data/' . $section . '/topics.txt'), "\r\n"));
    if ($topic === '') {
        $topics = [];
        $newTopics = is_array($newData['topics'] ?? null) ? array_reverse($newData['topics'], true) : [];
        foreach ($newTopics as $id => $item) {
            if (!ctype_digit((string)$id) || !is_array($item)) continue;
            $topics[] = ['id'=>(string)$id, 'title'=>(string)($item['title'] ?? ''), 'count'=>count($item['posts'] ?? [])];
        }
        for ($i = count($lines) - 5; $i >= 0; $i -= 5) {
            if (!isset($lines[$i + 3]) || !ctype_digit(trim($lines[$i + 3]))) continue;
            $id = trim($lines[$i + 3]);
            $added = $newData['replies'][$id] ?? [];
            $topics[] = ['id'=>$id, 'title'=>$lines[$i + 2], 'count'=>max(0, (int)($lines[$i + 4] ?? 0)) + 1 + (is_array($added) ? count($added) : 0)];
        }
        $total = count($topics);
        $page = min(max(1, (int)($_GET['forum_page'] ?? 1)), max(1, (int)ceil($total / 25)));
        foreach (array_slice($topics, ($page - 1) * 25, 25) as $item) {
            $out .= '<article style="padding:.85rem 1rem;border:1px solid var(--line);border-radius:.7rem"><a href="?forum_section='
                . rawurlencode($section) . '&amp;forum_topic=' . rawurlencode($item['id']) . '"><strong>' . forum_module_text($item['title'])
                . '</strong></a> <span style="color:var(--muted)">' . site_escape($labels[3]) . ': ' . $item['count'] . '</span></article>';
        }
        $out .= forum_module_pagination($total, $page, 'forum_section=' . rawurlencode($section));
        $session = forum_module_public_user($context['base'] ?? '');
        if ($sections[$section]['create']) $out .= $session ? forum_module_form($section, '', $context['base'] ?? '', $session['token'], $ru) : forum_module_login_prompt($context['base'] ?? '', $ru);
        return $out . '</div>';
    }
    $listed = false;
    for ($i = 3; $i < count($lines); $i += 5) {
        if (trim($lines[$i]) === $topic) { $listed = true; break; }
    }
    $newTopic = $newData['topics'][$topic] ?? null;
    if (!$listed && !is_array($newTopic)) return $out . '<p>' . site_escape($labels[6]) . '</p></div>';
    $record = forum_module_read('data/' . $section . '/topic' . $topic . '.txt');
    if ($record === '' && !$newTopic) return $out . '<p>' . site_escape($labels[6]) . '</p></div>';
    $lines = $record === '' ? [] : preg_split('/\r\n|\r|\n/', rtrim($record, "\r\n"));
    $out .= '<h2 style="margin:.25rem 0">' . ($newTopic ? site_escape($newTopic['title'] ?? '') : forum_module_text(array_shift($lines) ?? '')) . '</h2>';
    $posts = [];
    for ($i = 0; $i + 2 < count($lines); $i += 3) {
        $author = explode('|', $lines[$i + 1]);
        $posts[] = ['author'=>($author[2] ?? '') !== '' ? $author[2] : ($author[0] ?? ''),
            'time'=>ctype_digit(trim($lines[$i])) ? (int)$lines[$i] : 0, 'message'=>$lines[$i + 2], 'legacy'=>true];
    }
    $addedPosts = $newTopic['posts'] ?? $newData['replies'][$topic] ?? [];
    foreach (is_array($addedPosts) ? $addedPosts : [] as $post) if (is_array($post)) $posts[] = $post;
    $total = count($posts);
    $page = min(max(1, (int)($_GET['forum_page'] ?? 1)), max(1, (int)ceil($total / 25)));
    foreach (array_slice($posts, ($page - 1) * 25, 25) as $post) {
        $out .= '<article style="padding:1rem;border:1px solid var(--line);border-radius:.7rem;overflow-wrap:anywhere"><p style="margin:0 0 .7rem"><strong>'
            . site_escape((string)($post['author'] ?? '')) . '</strong> <time style="color:var(--muted)">'
            . site_escape(date('d.m.Y H:i', (int)($post['time'] ?? 0))) . '</time></p><div>'
            . (!empty($post['legacy']) ? forum_module_message((string)($post['message'] ?? '')) : nl2br(site_escape((string)($post['message'] ?? '')), false)) . '</div></article>';
    }
    $out .= forum_module_pagination($total, $page, 'forum_section=' . rawurlencode($section) . '&amp;forum_topic=' . rawurlencode($topic));
    $session = forum_module_public_user($context['base'] ?? '');
    if (empty($sections[$section]['private']) && !forum_module_is_closed($section, $topic)) $out .= $session ? forum_module_form($section, $topic, $context['base'] ?? '', $session['token'], $ru) : forum_module_login_prompt($context['base'] ?? '', $ru);
    return $out . '</div>';
}
