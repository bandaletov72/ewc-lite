<?php
define('SITE_ROOT', dirname(__DIR__));
require __DIR__ . '/site.php';
require __DIR__ . '/users.php';
require SITE_ROOT . '/admin/files.php';
if (!is_file(__DIR__ . '/forum-module.php') || !is_file(__DIR__ . '/extensions/forum.php')) { http_response_code(404); exit; }
require __DIR__ . '/forum-module.php';
$base = site_base('app/forum-route.php');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['smiley']) && is_string($_GET['smiley'])
    && preg_match('/\A[a-z0-9_]{1,48}\z/', $_GET['smiley']) && is_file(__DIR__ . '/forum-smileys.php')) {
    require __DIR__ . '/forum-smileys.php';
    $smileys = forum_smiley_map(); $encoded = $smileys[$_GET['smiley']] ?? '';
    $bytes = is_string($encoded) ? base64_decode($encoded, true) : false;
    if (!is_string($bytes) || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n") { http_response_code(404); exit; }
    header('Content-Type: image/png'); header('Cache-Control: public, max-age=86400'); echo $bytes; exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) {
    http_response_code(405); exit;
}
$admin = site_editor_session($base);
if (!forum_module_start_public_session($base)) { http_response_code(503); exit; }
$input = static function (string $key): string { return is_string($_POST[$key] ?? null) ? $_POST[$key] : ''; };
if ($admin) {
    $user = ['id'=>'site-admin', 'name'=>site_region_settings()['public'] === 'ru' ? 'Администратор' : 'Administrator', 'enabled'=>true, 'forum_admin'=>true];
    $token = $_SESSION['forumAdminCsrf'] ?? '';
} else {
    $user = site_account_current();
    if ($user) $token = site_account_token();
    else {
        $user = ['id'=>'', 'name'=>site_region_settings()['public'] === 'ru' ? 'Гость' : 'Guest', 'enabled'=>true, 'guest'=>true];
        $token = $_SESSION['forumGuestCsrf'] ?? '';
    }
}
if (!$user || !is_string($token) || $token === '' || !hash_equals($token, $input('csrf'))) { http_response_code(403); exit; }
if ($input('poll_vote') !== '') {
    try {
        if ($input('moderation') !== '' || !preg_match('/\A[0-9]{1,3}\z/', $input('poll_choice'))) throw new RuntimeException('Invalid vote.');
        $section = $input('section'); $topic = $input('topic'); $post = $input('post');
        forum_module_poll_vote($section, $topic, $post, $input('poll_vote'), (int)$input('poll_choice'), $user);
        $return = $input('return');
        if (!preg_match('~\A/[A-Za-z0-9_/-]*\z~', $return) || strpos($return, '//') !== false) $return = site_url($base);
        $page = max(1, min(1000000, (int)$input('forum_page')));
        session_write_close();
        header('Location: ' . $return . '?forum_section=' . rawurlencode($section) . '&forum_topic=' . rawurlencode($topic) . '&forum_page=' . $page . '#forum-post-' . rawurlencode($post), true, 303);
    } catch (RuntimeException $error) {
        session_write_close(); http_response_code(403); header('Content-Type: text/plain; charset=UTF-8');
        echo site_region_settings()['public'] === 'ru' ? 'Не удалось проголосовать. Обновите страницу и проверьте права.' : 'Could not vote. Reload and check your permissions.';
    }
    exit;
}
if ($input('moderation') === '') {
    require_once SITE_ROOT . '/app/spam.php';
    $rules = site_spam_rules();
    $ip = site_normalize_ip((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    if (site_spam_request_blocked($ip, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), $rules)) { http_response_code(403); exit; }
    foreach ($rules['words'] as $word) {
        if ($word !== '' && preg_match('~(?<![\p{L}\p{N}_])' . preg_quote($word, '~') . '(?![\p{L}\p{N}_])~iu', $input('message'))) { http_response_code(403); exit; }
    }
    $captcha = site_global_captcha();
    if (!empty($captcha['enabled'])) {
        try {
            if (!site_verify_captcha($captcha, $_POST['g-recaptcha-response'] ?? '', site_host())) {
                session_write_close(); http_response_code(422); header('Content-Type: text/plain; charset=UTF-8');
                exit(site_region_settings()['public'] === 'ru' ? 'Подтвердите, что вы не робот.' : 'Please verify that you are not a robot.');
            }
        } catch (RuntimeException $error) {
            session_write_close(); http_response_code(503); header('Content-Type: text/plain; charset=UTF-8');
            exit(site_region_settings()['public'] === 'ru' ? 'Не удалось проверить CAPTCHA. Попробуйте позже.' : 'Could not verify CAPTCHA. Please try again later.');
        }
    }
}
if (!empty($user['guest'])) {
    if ($input('moderation') !== '' || $input('topic') === '' || $input('website') !== '' || $ip === '') { http_response_code(403); exit; }
    $lock = admin_lock();
    try {
        $file = SITE_ROOT . '/data/.forum-section-0.php';
        $data = site_read_record($file, 8388608);
        $rates = is_array($data['_guest_rates'] ?? null) ? $data['_guest_rates'] : [];
        $rates = array_filter($rates, static function ($time): bool { return is_int($time) && $time > time() - 3600; });
        $key = hash('sha256', $ip);
        if (($rates[$key] ?? 0) > time() - 10 || count($rates) >= 10000) { http_response_code(429); exit; }
        $rates[$key] = time();
        $data['_guest_rates'] = $rates;
        admin_write_record($file, $data, 8388608);
    } finally { fclose($lock); }
}
if ($input('moderation') !== '') {
    try {
        $section = $input('section'); $topic = $input('topic'); $action = $input('moderation');
        if (in_array($action, ['delete-topic','delete-post'], true) && $input('confirm') !== '1') throw new RuntimeException('Confirmation required.');
        forum_module_moderate($section, $topic, $action, $input('post'), $input('message'), $input('revision'), $user, $action === 'edit-topic' ? $input('topic_icon') : null);
        $return = $input('return');
        if (!preg_match('~\A/[A-Za-z0-9_/-]*\z~', $return) || strpos($return, '//') !== false) $return = site_url($base);
        $page = max(1, min(1000000, (int)$input('forum_page')));
        $anchor = '';
        if ($action === 'edit-post' && preg_match('/\A[lnr][0-9]+\z/', $input('post'))) {
            $posts = forum_module_posts($section, $topic, forum_module_new_data($section));
            $index = array_search($input('post'), array_keys($posts), true);
            if ($index !== false) {
                $page = (int)floor($index / max(1, forum_module_settings()['posts_per_page'])) + 1;
                $anchor = '#forum-post-' . $input('post');
            }
        }
        session_write_close();
        header('Location: ' . $return . '?forum_section=' . rawurlencode($section) . ($action === 'delete-topic' ? '' : '&forum_topic=' . rawurlencode($topic) . '&forum_page=' . $page . $anchor), true, 303);
    } catch (RuntimeException $error) {
        session_write_close(); http_response_code(403); header('Content-Type: text/plain; charset=UTF-8');
        echo site_region_settings()['public'] === 'ru' ? 'Не удалось выполнить действие. Проверьте права и обновите страницу.' : 'Could not perform this action. Check permissions and reload.';
    }
    exit;
}
if (($_SESSION['forumLastPost'] ?? 0) > time() - (!empty($user['guest']) ? 30 : 5)) { http_response_code(429); exit; }
try {
    $section = $input('section');
    $rating = $input('rating');
    if ($rating !== '' && !preg_match('/\A[1-5]\z/', $rating)) throw new RuntimeException('Invalid rating.');
    $topic = forum_module_post($section, $input('topic'), $input('title'), $input('message'), $user, (int)$rating, $input('topic_icon'));
    $page = forum_module_last_page($section, $topic);
    $_SESSION['forumLastPost'] = time();
    $return = $input('return');
    if (!preg_match('~\A/[A-Za-z0-9_/-]*\z~', $return) || strpos($return, '//') !== false) $return = site_url($base);
    session_write_close();
    header('Location: ' . $return . '?forum_section=' . rawurlencode($section) . '&forum_topic=' . rawurlencode($topic) . '&forum_page=' . $page, true, 303);
} catch (RuntimeException $error) {
    session_write_close();
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    echo site_region_settings()['public'] === 'ru' ? 'Не удалось сохранить сообщение. Проверь поля и состояние темы.' : 'Could not save the message. Check the fields and topic.';
}
