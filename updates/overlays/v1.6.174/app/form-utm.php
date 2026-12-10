<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}

const SITE_UTM_COOKIE = 'FILE_SITE_UTM';
const SITE_UTM_LIFETIME = 30 * 86400;
const SITE_UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
    'utm_id', 'utm_source_platform', 'utm_creative_format', 'utm_marketing_tactic', 'utm_referrer'];

function site_utm_values(array $input): array
{
    $values = [];
    foreach (SITE_UTM_KEYS as $key) {
        $value = $input[$key] ?? null;
        if (!is_string($value) || strlen($value) > 2048 || preg_match('//u', $value) !== 1) {
            continue;
        }
        $value = site_mail_utf8_prefix(trim(preg_replace('/[\p{C}\p{Zl}\p{Zp}]+/u', ' ', $value)), 160);
        if ($value !== '') {
            $values[$key] = $value;
        }
    }
    return $values;
}

function site_utm_set_cookie(string $base, string $value, int $maxAge): void
{
    $path = site_url($base);
    if (preg_match('#\A/[A-Za-z0-9._~%/-]*\z#D', $path) !== 1) {
        return;
    }
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    header('Set-Cookie: ' . SITE_UTM_COOKIE . '=' . $value . '; Path=' . $path . '; Max-Age=' . $maxAge
        . '; HttpOnly; SameSite=Lax' . ($secure ? '; Secure' : ''), false);
}

function site_utm_capture(string $base): void
{
    if (!site_cookie_allows('analytics')) {
        if (isset($_COOKIE[SITE_UTM_COOKIE])) {
            site_utm_set_cookie($base, '', 0);
        }
        return;
    }
    $values = site_utm_values($_GET);
    if ($values) {
        $encoded = rtrim(strtr(base64_encode(json_encode($values, JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
        site_utm_set_cookie($base, $encoded, SITE_UTM_LIFETIME);
    }
}

function site_utm_from_cookie(): array
{
    $cookie = $_COOKIE[SITE_UTM_COOKIE] ?? null;
    if (!site_cookie_allows('analytics') || !is_string($cookie)
        || preg_match('/\A[A-Za-z0-9_-]{1,3800}\z/', $cookie) !== 1) {
        return [];
    }
    $decoded = base64_decode(strtr($cookie, '-_', '+/'), true);
    $values = $decoded === false ? null : json_decode($decoded, true, 3);
    return is_array($values) ? site_utm_values($values) : [];
}
