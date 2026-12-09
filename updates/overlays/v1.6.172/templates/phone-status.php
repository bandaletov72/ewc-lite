<?php
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

define('SITE_ROOT', dirname(__DIR__));
require SITE_ROOT . '/app/site.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
echo json_encode(['version' => site_phone_failover_version(site_phone_failover_state())]);
