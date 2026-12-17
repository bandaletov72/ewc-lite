<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

const EWC_CHATGPT_CONFIG = SITE_ROOT . '/admin/.chatgpt-connect.php';
const EWC_CHATGPT_GRANTS = SITE_ROOT . '/data/.chatgpt-grants.php';
const EWC_CHATGPT_LIMIT = 65536;
const EWC_CHATGPT_CLIENT = 'ewc-lite-cms-admin';

function ewc_chatgpt_callback(): string
{
    $url = site_read_record(EWC_CHATGPT_CONFIG, 4096)['callback'] ?? '';
    return is_string($url) && ($url === 'https://eurowebcart.ru/ewc-mcp/settings'
        || preg_match('~\Ahttps://[a-z0-9.-]+/connect/callback\z~', $url)) ? $url : '';
}

function ewc_chatgpt_b64(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function ewc_chatgpt_options(array $data): ?array
{
    $callback = ewc_chatgpt_callback();
    if ($callback === '' || ($data['client_id'] ?? null) !== EWC_CHATGPT_CLIENT
        || ($data['redirect_uri'] ?? null) !== $callback
        || ($data['response_type'] ?? null) !== 'code'
        || ($data['code_challenge_method'] ?? null) !== 'S256'
        || !is_string($data['state'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $data['state'])
        || !is_string($data['code_challenge'] ?? null) || !preg_match('/\A[A-Za-z0-9_-]{43}\z/', $data['code_challenge'])) return null;
    return ['state' => $data['state'], 'challenge' => $data['code_challenge'], 'callback' => $callback, 'expires' => time() + 600];
}

function ewc_chatgpt_admin(): array
{
    require_once SITE_ROOT . '/admin/access.php';
    return admin_auth_state();
}

function ewc_chatgpt_site_scope(): string
{
    return hash('sha256', site_host() . "\n" . site_content_root());
}

function ewc_chatgpt_records(): array
{
    clearstatcache(true, EWC_CHATGPT_GRANTS);
    $rows = site_read_record(EWC_CHATGPT_GRANTS, EWC_CHATGPT_LIMIT);
    return array_filter($rows, static function ($row) { return is_array($row) && ($row['expires'] ?? 0) > time(); });
}

function ewc_chatgpt_issue(array $pending, array $auth, string $access): string
{
    $lock = admin_lock();
    try {
        $current = ewc_chatgpt_admin();
        if (!isset($current['password']) || !hash_equals(admin_auth_key($current), admin_auth_key($auth))
            || ewc_chatgpt_callback() === '' || ewc_chatgpt_callback() !== $pending['callback']
            || $pending['expires'] <= time()) throw new RuntimeException('Session changed.');
        $rows = ewc_chatgpt_records();
        if (count($rows) >= 100) throw new RuntimeException('Too many active grants.');
        $code = bin2hex(random_bytes(32));
        $rows[hash('sha256', $code)] = ['kind' => 'code', 'challenge' => $pending['challenge'],
            'access' => $access === 'write' ? 'write' : 'read', 'expires' => time() + 120,
            'admin' => hash('sha256', admin_auth_key($auth)), 'site' => ewc_chatgpt_site_scope()];
        admin_write_record(EWC_CHATGPT_GRANTS, $rows, EWC_CHATGPT_LIMIT);
        return $code;
    } finally { fclose($lock); }
}

function ewc_chatgpt_exchange(array $input): ?array
{
    $callback = ewc_chatgpt_callback();
    if ($callback === '' || ($input['grant_type'] ?? null) !== 'authorization_code'
        || ($input['client_id'] ?? null) !== EWC_CHATGPT_CLIENT || ($input['redirect_uri'] ?? null) !== $callback
        || !is_string($input['code'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $input['code'])
        || !is_string($input['code_verifier'] ?? null) || !preg_match('/\A[A-Za-z0-9._~-]{43,128}\z/', $input['code_verifier'])) return null;
    $lock = admin_lock();
    try {
        $rows = ewc_chatgpt_records();
        $id = hash('sha256', $input['code']);
        $row = $rows[$id] ?? [];
        $auth = ewc_chatgpt_admin();
        if (($row['kind'] ?? '') !== 'code' || ($row['site'] ?? '') !== ewc_chatgpt_site_scope() || !isset($auth['password'])
            || !hash_equals($row['admin'], hash('sha256', admin_auth_key($auth)))
            || !hash_equals($row['challenge'], ewc_chatgpt_b64(hash('sha256', $input['code_verifier'], true)))) return null;
        unset($rows[$id]);
        $token = 'ewco_' . bin2hex(random_bytes(32));
        $lifetime = 86400;
        $rows[hash('sha256', $token)] = ['kind' => 'token', 'access' => $row['access'],
            'expires' => time() + $lifetime, 'admin' => $row['admin'], 'site' => $row['site'], 'preview_key' => bin2hex(random_bytes(32))];
        admin_write_record(EWC_CHATGPT_GRANTS, $rows, EWC_CHATGPT_LIMIT);
        return ['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => $lifetime];
    } finally { fclose($lock); }
}

function ewc_chatgpt_api_settings(string $hash): ?array
{
    if (ewc_chatgpt_callback() === '') return null;
    $row = ewc_chatgpt_records()[$hash] ?? [];
    if (($row['kind'] ?? '') !== 'token' || ($row['site'] ?? '') !== ewc_chatgpt_site_scope()) return null;
    $auth = ewc_chatgpt_admin();
    if (!isset($auth['password']) || !hash_equals($row['admin'], hash('sha256', admin_auth_key($auth)))) return null;
    return ['hash' => $hash, 'access' => $row['access'], 'gpt' => true, 'gpt_shop' => true, 'preview_key' => $row['preview_key']];
}
