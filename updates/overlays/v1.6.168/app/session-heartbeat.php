<?php
define('SITE_ROOT', dirname(__DIR__));
require __DIR__ . '/site.php';
require __DIR__ . '/forms.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit;
}

$base = site_base('app/session-heartbeat.php');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
if (!site_public_session($base)) {
    http_response_code(503);
    exit;
}
session_write_close();
http_response_code(204);

