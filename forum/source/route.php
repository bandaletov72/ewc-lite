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
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) {
    http_response_code(405); exit;
}
if (!site_public_session($base)) { http_response_code(503); exit; }
$input = static function (string $key): string { return is_string($_POST[$key] ?? null) ? $_POST[$key] : ''; };
$user = site_account_current();
if (!$user || !hash_equals(site_account_token(), $input('csrf'))) { http_response_code(403); exit; }
if (($_SESSION['forumLastPost'] ?? 0) > time() - 5) { http_response_code(429); exit; }
try {
    $section = $input('section');
    $topic = forum_module_post($section, $input('topic'), $input('title'), $input('message'), $user);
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
