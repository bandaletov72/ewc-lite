<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}

const ADMIN_ACCESS_FILE = SITE_ROOT . '/admin/.access.php';
const ADMIN_LOGIN_RATE_FILE = SITE_ROOT . '/data/.admin-login-rate.php';
const ADMIN_LOGIN_RATE_WINDOW = 900;
const ADMIN_LOGIN_RATE_MAX = 10;
const ADMIN_LOGIN_RATE_BLOCK = 900;

function admin_valid_username(string $name): bool
{
    return preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}\z/', $name) === 1;
}

function admin_auth_state(): array
{
    $state = site_read_record(ADMIN_ACCESS_FILE);
    if (array_key_exists('password', $state)) {
        if (!isset($state['user']) || !is_string($state['user']) || !admin_valid_username($state['user'])
            || !is_string($state['password']) || password_get_info($state['password'])['algoName'] === 'unknown') {
            throw new RuntimeException('Неверный формат файла учётной записи.');
        }
        return $state;
    }

    if ($state && (!isset($state['setup']) || !is_string($state['setup'])
            || preg_match('/\A[a-f0-9]{64}\z/', $state['setup']) !== 1)) {
        throw new RuntimeException('Неверный формат файла установки.');
    }

    $legacyHash = getenv('SITE_ADMIN_PASSWORD_HASH');
    if (is_string($legacyHash) && password_get_info($legacyHash)['algoName'] !== 'unknown') {
        return ['user' => 'admin', 'password' => $legacyHash];
    }
    return $state;
}

function admin_local_setup(): bool
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    return PHP_SAPI === 'cli-server'
        && preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?\z/i', $host) === 1
        && in_array($remote, ['127.0.0.1', '::1'], true)
        && !isset($_SERVER['HTTP_FORWARDED'])
        && !isset($_SERVER['HTTP_X_FORWARDED_FOR'])
        && !isset($_SERVER['HTTP_X_FORWARDED_HOST'])
        && !isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
        && !isset($_SERVER['HTTP_X_REAL_IP']);
}

function admin_make_setup_code(): string
{
    $lock = admin_lock();
    try {
        $state = admin_auth_state();
        if (isset($state['password'])) {
            throw new RuntimeException('Учётная запись уже настроена.');
        }

        $code = bin2hex(random_bytes(16));
        admin_write_record(ADMIN_ACCESS_FILE, ['setup' => hash('sha256', $code)]);
        return $code;
    } finally {
        fclose($lock);
    }
}

function admin_password_hash(string $password, string $confirmation): string
{
    if (strlen($password) > 72 || strpos($password, "\0") !== false || preg_match('/\A.{8,}\z/us', $password) !== 1) {
        throw new RuntimeException('Пароль должен содержать от 8 символов и занимать не более 72 байт.');
    }
    if ($password !== $confirmation) {
        throw new RuntimeException('Пароли не совпадают.');
    }
    $hash = password_hash($password, PASSWORD_BCRYPT);
    if (!is_string($hash)) {
        throw new RuntimeException('Не удалось сохранить пароль.');
    }
    return $hash;
}

function admin_install(string $user, string $password, string $confirmation, string $code, bool $local, array $recovery = []): array
{
    if (!admin_valid_username($user)) {
        throw new RuntimeException('Укажите логин из латинских букв и цифр. Внутри логина допустимы точка, дефис и подчёркивание.');
    }
    $lock = admin_lock();
    try {
        $state = admin_auth_state();
        if (isset($state['password'])) {
            throw new RuntimeException('Учётная запись уже создана. Обновите страницу для входа.');
        }
        if (isset($state['setup']) || !$local) {
            if (!isset($state['setup']) || !hash_equals($state['setup'], hash('sha256', trim($code)))) {
                throw new RuntimeException('Неверный одноразовый код установки.');
            }
        }

        $state = ['user' => $user, 'password' => admin_password_hash($password, $confirmation), 'setupPending' => true, 'chatgptSetupPending' => true] + $recovery;
        admin_write_record(ADMIN_ACCESS_FILE, $state);
        return $state;
    } finally {
        fclose($lock);
    }
}

function admin_auth_key(array $state): string
{
    return hash('sha256', $state['user'] . ':' . $state['password']);
}

/** Resolve only explicitly migrated, enabled legacy administrators. */
function admin_legacy_account(string $id): ?array
{
    if (!preg_match('/\A[a-f0-9]{24}\z/', $id)) return null;
    require_once SITE_ROOT . '/app/users.php';
    try { $account = site_accounts()[$id] ?? null; } catch (Throwable $error) { return null; }
    $explicit = is_array($account) && in_array('system-admin', explode(',', (string)($account['roles'] ?? '')), true);
    $legacy = is_array($account) && !empty(site_settings()['legacyEwcCompatibility']) && strtoupper((string)($account['legacy_status'] ?? '')) === 'ADMIN'
        && is_string($account['legacy_login'] ?? null) && $account['legacy_login'] !== '';
    if (!is_array($account) || ($account['id'] ?? null) !== $id || empty($account['enabled']) || (!$explicit && !$legacy)
        || !is_string($account['password'] ?? null) || password_get_info($account['password'])['algoName'] === 'unknown') return null;
    return $account;
}

function admin_legacy_session_key(array $primary, array $account): string
{
    return hash_hmac('sha256', 'legacy-admin:' . $account['id'] . ':' . $account['password'], admin_auth_key($primary));
}

function admin_session_authenticated(array $primary, array $session): bool
{
    if (!isset($primary['user'], $primary['password']) || !is_string($session['auth'] ?? null)) return false;
    if (isset($session['legacyAdminId'])) {
        if (!is_string($session['legacyAdminId'])) return false;
        $account = admin_legacy_account($session['legacyAdminId']);
        return $account !== null && hash_equals(admin_legacy_session_key($primary, $account), $session['auth']);
    }
    return hash_equals(admin_auth_key($primary), $session['auth']);
}

function admin_legacy_authenticate(string $username, string $password): ?array
{
    if ($username === '' || $password === '' || strlen($password) > 72) return null;
    require_once SITE_ROOT . '/app/users.php';
    try { $accounts = site_accounts(); } catch (Throwable $error) { return null; }
    $matches = [];
    foreach ($accounts as $id => $account) {
        if (!is_array($account)) continue;
        $legacyName = !empty(site_settings()['legacyEwcCompatibility']) && is_string($account['legacy_login'] ?? null) && hash_equals($account['legacy_login'], $username);
        $email = in_array('system-admin', explode(',', (string)($account['roles'] ?? '')), true)
            && is_string($account['email'] ?? null) && strcasecmp($account['email'], $username) === 0;
        if ($legacyName || $email) $matches[] = (string) $id;
    }
    if (count($matches) !== 1) return null;
    $account = admin_legacy_account($matches[0]);
    if($account===null||!site_account_password_matches($account,$password,!empty(site_settings()['legacyEwcCompatibility'])))return null;
    try{return site_account_upgrade_legacy_password($account,$password);}catch(Throwable $error){return null;}
}

function admin_sign_in_legacy(array $primary, array $account, string $adminUrl)
{
    session_regenerate_id(true);
    $_SESSION['legacyAdminId'] = $account['id'];
    $_SESSION['auth'] = admin_legacy_session_key($primary, $account);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['public_scope'] = true;
    header('Location: ' . $adminUrl, true, 303);
    exit;
}

function admin_sign_in(array $state, string $adminUrl)
{
    session_regenerate_id(true);
    unset($_SESSION['legacyAdminId']);
    $_SESSION['auth'] = admin_auth_key($state);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['public_scope'] = true;
    header('Location: ' . $adminUrl, true, 303);
    exit;
}

/** Reserve an admin login attempt per remote IP before checking credentials. */
function admin_login_rate_attempt(): array
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!is_string($remote) || filter_var($remote, FILTER_VALIDATE_IP) === false) $remote = 'unknown';
    $key = hash('sha256', strtolower($remote));
    $now = time();
    $lock = admin_lock();
    try {
        $buckets = site_read_record(ADMIN_LOGIN_RATE_FILE, 1048576);
        foreach ($buckets as $bucketKey => $entry) {
            if (!is_string($bucketKey) || !preg_match('/\A[a-f0-9]{64}\z/', $bucketKey)
                || !is_array($entry) || !is_numeric($entry['window'] ?? null)
                || !is_numeric($entry['attempts'] ?? null) || !is_numeric($entry['blocked_until'] ?? null)) {
                unset($buckets[$bucketKey]);
                continue;
            }
            if ((int)$entry['window'] < $now - (2 * ADMIN_LOGIN_RATE_WINDOW)
                && (int)$entry['blocked_until'] <= $now) unset($buckets[$bucketKey]);
        }

        $entry = $buckets[$key] ?? ['window' => $now, 'attempts' => 0, 'blocked_until' => 0];
        if ((int)$entry['blocked_until'] > $now) {
            return ['locked' => true, 'retry_after' => (int)$entry['blocked_until'] - $now, 'delay_ms' => 0];
        }
        if ($now - (int)$entry['window'] >= ADMIN_LOGIN_RATE_WINDOW) {
            $entry = ['window' => $now, 'attempts' => 0, 'blocked_until' => 0];
        }
        if ((int)$entry['attempts'] >= ADMIN_LOGIN_RATE_MAX) {
            $entry['blocked_until'] = $now + ADMIN_LOGIN_RATE_BLOCK;
            $buckets[$key] = $entry;
            admin_write_record(ADMIN_LOGIN_RATE_FILE, $buckets, 1048576);
            return ['locked' => true, 'retry_after' => ADMIN_LOGIN_RATE_BLOCK, 'delay_ms' => 0];
        }

        $entry['attempts'] = (int)$entry['attempts'] + 1;
        if ($entry['attempts'] >= ADMIN_LOGIN_RATE_MAX) $entry['blocked_until'] = $now + ADMIN_LOGIN_RATE_BLOCK;
        $buckets[$key] = $entry;
        if (count($buckets) > 5000) {
            uasort($buckets, static function (array $left, array $right): int {
                return (int)$left['window'] <=> (int)$right['window'];
            });
            $buckets = array_slice($buckets, -5000, null, true);
        }
        admin_write_record(ADMIN_LOGIN_RATE_FILE, $buckets, 1048576);

        $attempt = (int)$entry['attempts'];
        $delay = $attempt < 3 ? 0 : min(30000, 500 * (1 << min(6, $attempt - 3)));
        return ['locked' => false, 'retry_after' => 0, 'delay_ms' => $delay];
    } finally {
        fclose($lock);
    }
}

/** Clear this IP's bucket after successful authentication. */
function admin_login_rate_reset(): void
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!is_string($remote) || filter_var($remote, FILTER_VALIDATE_IP) === false) $remote = 'unknown';
    $key = hash('sha256', strtolower($remote));
    $lock = admin_lock();
    try {
        $buckets = site_read_record(ADMIN_LOGIN_RATE_FILE, 1048576);
        if (array_key_exists($key, $buckets)) {
            unset($buckets[$key]);
            admin_write_record(ADMIN_LOGIN_RATE_FILE, $buckets, 1048576);
        }
    } finally {
        fclose($lock);
    }
}

