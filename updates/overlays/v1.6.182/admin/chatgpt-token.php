<?php
define('SITE_ROOT', dirname(__DIR__));
require SITE_ROOT . '/app/site.php';
require SITE_ROOT . '/app/content-api.php';
require __DIR__ . '/files.php';

if (!site_content_api_secure()) { site_content_api_error(403, 'https_required'); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST'); site_content_api_error(405, 'method_not_allowed'); exit;
}
if (!preg_match('~\Aapplication/x-www-form-urlencoded(?:;|\z)~i', $_SERVER['CONTENT_TYPE'] ?? '')
    || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 4096) { site_content_api_error(400, 'invalid_request'); exit; }
try {
    $result = ewc_chatgpt_exchange($_POST);
    site_content_api_response($result === null ? 400 : 200, $result ?? ['error' => 'invalid_grant']);
} catch (Throwable $error) { site_content_api_response(503, ['error' => 'temporarily_unavailable']); }
