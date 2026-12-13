<?php
/** Standalone EWC Lite installer. Place this file in the intended site directory. */
const EWC_INSTALL_KEY_FILE = __DIR__ . '/.ewc-install-key.php';
const EWC_INSTALL_MIGRATOR = __DIR__ . '/.ewc-install-migrator.php';
const EWC_INSTALL_REPO = 'bandaletov72/ewc-lite';
const EWC_INSTALL_MIGRATOR_VERSION = 'v1.6.177';
const EWC_INSTALL_MIGRATOR_SHA256 = '7158094be8b7f434ccfb489d5a98c7e7088df46c048588c51d820ee50c9d0457';
const EWC_INSTALL_LOGO = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="16" fill="#235844"/><path transform="translate(8 8) scale(2)" d="M16.8 20.2C10.6 22.3 4 18.5 4 12.5C4 7.5 7.8 4 12.7 4C17 4 20 6.7 20 10.2C20 13.4 17.5 15.7 14.4 15.7C11.9 15.7 10.1 14 10.1 11.9C10.1 10.1 11.5 8.9 13.1 9.1" fill="none" stroke="#e9faed" stroke-width="1.75" stroke-linecap="round"/></svg>';
const EWC_INSTALL_PUBLIC_KEY = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEAuBb3Wz7EaCTvv5t4YzJO
dxUqBfXojrm0Z+s6w1ZqRWehkkNMEQN2HwBeRGkp90ITyTeNJKSyiyRXaGQCINSW
7D/LYCbT7fFuNBhbhv3eIIl+s1iJxYtZCmNL6vIviZWU6tDYp+B3sIpSAUkGpRH9
fNXD6tJt/+yyNZRRVMCHPSkHH7GspPUunbTOrQsBGI5e5CzT/ZwXGahqsv/jSZIp
ZyZK9/Ue4b9YjyPoI9wbbFYgDjhACLD1pyrCP/ymA052ltyWJUXSRrcKVB8R0KK9
YO0k1XP0f5uXZTE6yXfhYVm4F5wUkkW6SakE2C7cAJeeXEREexVA3OpkeO/1s55+
Gt2R+5ijJe0OiHCK2XMQbu9dbkICTmHZQVteWpf4YyPacBcMtj0sHw8B0YYkrSCe
RJStEL/Wmt2dNKm1DSEmcLnRlbfNF6+YHLGpKtNOFUwZLu47wMwPlrIzzqTL090F
LdZyff7naZbWNjNzo7BXin/VEL8LsD3wJ1HRDU3hVG+fAgMBAAE=
-----END PUBLIC KEY-----
PEM;

function ewc_install_input(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function ewc_install_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ewc_install_write_new(string $file, string $contents): void
{
    $handle = @fopen($file, 'xb');
    if ($handle === false) {
        throw new RuntimeException('Cannot create ' . basename($file) . '. Check permissions and existing files.');
    }
    try {
        @chmod($file, 0600);
        if (fwrite($handle, $contents) !== strlen($contents)) {
            throw new RuntimeException('Cannot write ' . basename($file) . '.');
        }
    } catch (Throwable $error) {
        fclose($handle);
        @unlink($file);
        throw $error;
    }
    fclose($handle);
}

function ewc_install_download(string $url, int $limit, ?callable $progress = null): string
{
    $context = stream_context_create(['http' => [
        'timeout' => 60,
        'max_redirects' => 5,
        'header' => "User-Agent: EWC-Lite-Installer\r\nAccept: */*\r\n",
    ]]);
    $stream = @fopen($url, 'rb', false, $context);
    if ($stream === false) {
        throw new RuntimeException('Could not download from GitHub. Check outbound HTTPS on your hosting.');
    }
    try {
        $total = null;
        foreach (stream_get_meta_data($stream)['wrapper_data'] ?? [] as $header) {
            if (strpos($header, 'HTTP/') === 0) $total = null;
            if (stripos($header, 'Content-Length: ') === 0) $total = (int) substr($header, 16);
        }
        $contents = '';
        $reported = 0.0;
        if ($progress !== null) $progress(0, $total);
        while (!feof($stream) && strlen($contents) <= $limit) {
            $chunk = fread($stream, min(65536, $limit + 1 - strlen($contents)));
            if ($chunk === false || $chunk === '') break;
            $contents .= $chunk;
            if ($progress !== null && microtime(true) - $reported >= .15) {
                $progress(strlen($contents), $total);
                $reported = microtime(true);
            }
        }
        if ($contents === '' || strlen($contents) > $limit || !empty(stream_get_meta_data($stream)['timed_out'])
            || ($total !== null && strlen($contents) !== $total)) {
            throw new RuntimeException('GitHub returned an incomplete or oversized file.');
        }
        if ($progress !== null) $progress(strlen($contents), $total);
        return $contents;
    } finally {
        fclose($stream);
    }
}

function ewc_install_remove_stage(string $stage): void
{
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $path = $item->getPathname();
        if ($item->isDir() && !$item->isLink()) {
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($stage);
}

function ewc_install_clean_directory(): bool
{
    $entries = scandir(__DIR__);
    if ($entries === false) return false;
    foreach (array_diff($entries, ['.', '..', basename(__FILE__), basename(EWC_INSTALL_KEY_FILE), '.well-known']) as $entry) {
        if ($entry !== '') return false;
    }
    return true;
}

function ewc_install_unpack(string $archiveFile, string $stage): array
{
    $zip = new ZipArchive();
    if ($zip->open($archiveFile, ZipArchive::CHECKCONS) !== true) {
        throw new RuntimeException('The signed ZIP could not be opened.');
    }
    $top = [];
    try {
        if ($zip->numFiles > 20000 || $zip->locateName('php-site/index.php') === false
            || $zip->locateName('php-site/admin/access.php') === false
            || $zip->locateName('php-site/admin/.access.php') !== false) {
            throw new RuntimeException('This archive is not a clean EWC Lite distribution.');
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            $name = $entry['name'];
            if ($name === 'php-site/') continue;
            $relative = substr($name, strlen('php-site/'));
            $segments = explode('/', rtrim($relative, '/'));
            $isDirectory = substr($name, -1) === '/';
            $zip->getExternalAttributesIndex($i, $system, $attributes);
            if (strpos($name, 'php-site/') !== 0 || !preg_match('~\A[^\x00-\x1f\\\\:]+/?\z~', $relative)
                || array_intersect(['.', '..', ''], $segments) || ($attributes >> 16 & 0170000) === 0120000
                || in_array(strtolower($segments[0]), ['install.php', '.ewc-install-key.php', '.ewc-install-migrator.php'], true)
                || $entry['size'] > 64 * 1024 * 1024 || ($total += $entry['size']) > 256 * 1024 * 1024) {
                throw new RuntimeException('An unsafe or oversized ZIP entry was rejected.');
            }
            $top[$segments[0]] = true;
            $destination = $stage . '/files/' . $relative;
            $directory = $isDirectory ? $destination : dirname($destination);
            if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
                throw new RuntimeException('Cannot prepare the destination directory.');
            }
            if ($isDirectory) continue;
            $source = $zip->getStream($name);
            $target = $source === false ? false : @fopen($destination, 'xb');
            if ($target === false) {
                if (is_resource($source)) fclose($source);
                throw new RuntimeException('Cannot create a file from the distribution.');
            }
            try {
                if (stream_copy_to_stream($source, $target, $entry['size'] + 1) !== $entry['size']) {
                    throw new RuntimeException('Could not extract a complete file.');
                }
            } finally {
                fclose($source);
                fclose($target);
            }
        }
        return array_keys($top);
    } finally {
        $zip->close();
    }
}

function ewc_install_release(callable $report): string
{
    if (!ewc_install_clean_directory()) {
        throw new RuntimeException('For a new installation, use a folder containing only install.php and the access key.');
    }
    $report('release');
    try {
        $release = json_decode(ewc_install_download('https://api.github.com/repos/' . EWC_INSTALL_REPO . '/releases/latest', 1048576), true);
    } catch (RuntimeException $error) {
        // Shared hosting IPs can exhaust the anonymous GitHub API quota.
        $metadata = json_decode(ewc_install_download('https://raw.githubusercontent.com/' . EWC_INSTALL_REPO . '/HEAD/updates/latest.json', 16384), true);
        $release = ['tag_name' => is_string($metadata['version'] ?? null) ? 'v' . $metadata['version'] : ''];
    }
    $tag = $release['tag_name'] ?? '';
    if (!is_string($tag) || !preg_match('/\Av[0-9]+\.[0-9]+\.[0-9]+\z/', $tag)) {
        throw new RuntimeException('GitHub did not return a valid release version.');
    }
    $url = 'https://github.com/' . EWC_INSTALL_REPO . '/releases/download/' . $tag . '/ewc-lite.zip';
    $signature = ewc_install_download($url . '.sig', 8192);
    $archive = ewc_install_download($url, 32 * 1024 * 1024, static function (int $received, ?int $total) use ($report) {
        $report('download', $received, $total);
    });
    $report('verify');
    if (openssl_verify($archive, $signature, EWC_INSTALL_PUBLIC_KEY, OPENSSL_ALGO_SHA256) !== 1) {
        throw new RuntimeException('The EWC Lite distribution signature is invalid.');
    }
    $stage = __DIR__ . '/.ewc-stage-' . bin2hex(random_bytes(16));
    if (!mkdir($stage, 0700)) {
        throw new RuntimeException('Cannot create a staging directory.');
    }
    $moved = [];
    try {
        $archiveFile = $stage . '/distribution.zip';
        ewc_install_write_new($archiveFile, $archive);
        unset($archive);
        $report('unpack');
        $entries = ewc_install_unpack($archiveFile, $stage);
        foreach ($entries as $entry) {
            $destination = __DIR__ . '/' . $entry;
            if (file_exists($destination) || is_link($destination)
                || !@rename($stage . '/files/' . $entry, $destination)) {
                throw new RuntimeException('Cannot install ' . $entry . ' without overwriting existing files.');
            }
            $moved[] = $entry;
        }
    } catch (Throwable $error) {
        foreach (array_reverse($moved) as $entry) {
            if (!@rename(__DIR__ . '/' . $entry, $stage . '/files/' . $entry)) {
                throw new RuntimeException('Installation stopped and could not roll back ' . $entry . '. Restore the directory before retrying.', 0, $error);
            }
        }
        throw $error;
    } finally {
        ewc_install_remove_stage($stage);
    }
    return $tag;
}

function ewc_install_admin_api(): void
{
    if (!defined('SITE_ROOT')) define('SITE_ROOT', __DIR__);
    require_once __DIR__ . '/app/site.php';
    require_once __DIR__ . '/admin/files.php';
    require_once __DIR__ . '/admin/access.php';
}

function ewc_install_component_page(string $folder, string $title): void
{
    $page = $folder . '/index.php';
    if (site_read_page($page, SITE_ROOT) !== null) return;
    $directory = SITE_ROOT . '/' . $folder;
    if (is_link($directory) || (!is_dir($directory) && !mkdir($directory, 0755))) {
        throw new RuntimeException('Could not create the component page.');
    }
    ewc_install_write_new(SITE_ROOT . '/' . $page, site_page_header($page)
        . "\nTitle: " . $title . "\nHeading: " . $title . "\nMenu: " . $title . "\n\n[" . $folder . "]\n");
    @chmod(SITE_ROOT . '/' . $page, 0644);
}

function ewc_install_components(string $tag, array $choices, array $componentWords, callable $report): void
{
    require_once __DIR__ . '/app/updater.php';
    $base = 'https://github.com/' . EWC_INSTALL_REPO . '/releases/download/' . $tag . '/';
    if (in_array('marketplace', $choices, true)) {
        $report('marketplace');
        require_once __DIR__ . '/app/shop-package.php';
        if (site_shop_version() === '') {
            $asset = $base . 'marketplace.zip';
            ewc_install_component_archive($asset, static function (string $archive): string {
                return site_shop_install_package(site_shop_read_package($archive), null);
            }, static function (int $received, ?int $total) use ($report) {
                $report('marketplace', $received, $total);
            });
        }
        admin_shop_module(['action' => 'shop-toggle', 'enabled' => '1']);
        ewc_install_component_page('shop', $componentWords[2]);
    }
    if (in_array('forum', $choices, true)) {
        $report('forum');
        require_once __DIR__ . '/app/forum-package.php';
        if (site_forum_version() === '') {
            $asset = $base . 'forum.zip';
            ewc_install_component_archive($asset, static function (string $archive): string {
                $package = site_forum_read_package($archive);
                $lock = admin_lock();
                try {
                    if (site_forum_version() === '') site_update_replace($package['files']);
                } finally {
                    fclose($lock);
                }
                return $package['version'];
            }, static function (int $received, ?int $total) use ($report) {
                $report('forum', $received, $total);
            });
        }
        ewc_install_component_page('forum', $componentWords[3]);
    }
}

function ewc_install_component_archive(string $url, callable $install, callable $progress): void
{
    $signature = ewc_install_download($url . '.sig', 8192);
    $bytes = ewc_install_download($url, 32 * 1024 * 1024, $progress);
    if (openssl_verify($bytes, $signature, EWC_INSTALL_PUBLIC_KEY, OPENSSL_ALGO_SHA256) !== 1) {
        throw new RuntimeException('An optional component signature is invalid.');
    }
    $file = tempnam(sys_get_temp_dir(), 'ewc-component-');
    if ($file === false) throw new RuntimeException('Could not create a temporary file for an optional component.');
    try {
        if (file_put_contents($file, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Could not store the optional component ZIP.');
        }
        unset($bytes);
        $install($file);
    } finally {
        @unlink($file);
    }
}

function ewc_install_defaults(): void
{
    require_once __DIR__ . '/admin/branding.php';
    $lock = admin_lock();
    try {
        $citiesFile = site_content_record(SITE_CITIES_FILE);
        if (!is_file($citiesFile)) {
            $cities = site_cities();
            if (isset($cities['moscow'])) {
                admin_write_record($citiesFile, ['moscow' => $cities['moscow']], SITE_CITIES_LIMIT);
            }
        }
        $settingsFile = site_content_record(SITE_SETTINGS_FILE);
        $settings = site_read_record($settingsFile, 524288);
        if (!array_key_exists('searchMode', $settings)) {
            $settings['searchMode'] = 'compact';
            admin_write_record($settingsFile, $settings, 524288);
        }
        if (!is_file(SITE_BRAND_FILE)) {
            admin_write_record(SITE_BRAND_FILE, [
                'logo' => admin_brand_write('logo', EWC_INSTALL_LOGO, 'ewc-lite.svg', 'svg'),
                'favicon' => admin_brand_write('favicon', EWC_INSTALL_LOGO, 'ewc-lite.svg', 'svg'),
            ]);
        }
    } finally {
        fclose($lock);
    }
}

function ewc_install_migrate(): void
{
    if (!is_file(__DIR__ . '/templates/lang.inc') && empty($_SESSION['ewc_migration_cutover_result'])) {
        throw new RuntimeException('Old EWC was not detected. Place install.php in the root of the old site.');
    }
    $url = 'https://raw.githubusercontent.com/' . EWC_INSTALL_REPO . '/' . EWC_INSTALL_MIGRATOR_VERSION . '/migrator.php';
    $source = ewc_install_download($url, 524288);
    if (strpos($source, "<?php\n") !== 0 || !hash_equals(EWC_INSTALL_MIGRATOR_SHA256, hash('sha256', $source))) {
        throw new RuntimeException('The migration helper could not be verified.');
    }
    $guard = "<?php\nif (!defined('EWC_INSTALL_MIGRATION_AUTHORIZED')) { http_response_code(404); exit; }\n";
    $expected = $guard . substr($source, 6);
    if (is_link(EWC_INSTALL_MIGRATOR)) throw new RuntimeException('Unexpected migration helper path.');
    if (!is_file(EWC_INSTALL_MIGRATOR)) {
        ewc_install_write_new(EWC_INSTALL_MIGRATOR, $expected);
    }
    if (!hash_equals(hash('sha256', $expected), (string) hash_file('sha256', EWC_INSTALL_MIGRATOR))) {
        throw new RuntimeException('The migration helper on disk is different from the verified copy.');
    }
    $_SESSION['ewcInstallMigration'] = true;
}

function ewc_install_cleanup(string $directory): void
{
    foreach ([basename(EWC_INSTALL_KEY_FILE), basename(EWC_INSTALL_MIGRATOR), basename(__FILE__)] as $name) {
        $file = $directory . '/' . $name;
        if (is_file($file) && !is_link($file) && !@unlink($file)) {
            error_log('EWC installer: could not remove ' . $file);
        }
    }
}

if (PHP_SAPI === 'cli') {
    if (($argv[1] ?? '') !== 'key') {
        fwrite(STDERR, "Usage: php install.php key\n");
        exit(1);
    }
    try {
        $key = bin2hex(random_bytes(24));
        ewc_install_write_new(EWC_INSTALL_KEY_FILE, "<?php http_response_code(404); exit; __halt_compiler();\n" . hash('sha256', $key));
        echo $key, PHP_EOL;
        exit(0);
    } catch (RuntimeException $error) {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
        exit(1);
    }
}

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$local = PHP_SAPI === 'cli-server'
    && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?\z/i', $_SERVER['HTTP_HOST'] ?? '')
    && !array_intersect(['HTTP_FORWARDED', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_REAL_IP'], array_keys($_SERVER));
if (!$https && !$local) {
    http_response_code(403);
    exit('Open install.php over HTTPS.');
}
if (!function_exists('session_start')) {
    http_response_code(503);
    exit('The PHP session extension is required.');
}
$path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/install.php')), '/') . '/';
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params(0, $path, '', $https, true);
if (!session_start()) {
    http_response_code(503);
    exit('PHP could not start a session. Check session.save_path.');
}
$scope = hash('sha256', __DIR__);
$grant = $_SESSION['ewcInstallGrant'][$scope] ?? 0;
$authorized = $local || (is_int($grant) && $grant > time());
$_SESSION['ewcInstallCsrf'][$scope] = $_SESSION['ewcInstallCsrf'][$scope] ?? bin2hex(random_bytes(32));
$csrf = $_SESSION['ewcInstallCsrf'][$scope];
$languages = ['en' => 'English', 'ru' => 'Русский', 'uk' => 'Українська', 'de' => 'Deutsch', 'fr' => 'Français', 'es' => 'Español', 'pt' => 'Português', 'ja' => '日本語', 'ko' => '한국어', 'vi' => 'Tiếng Việt', 'zh' => '简体中文'];
$translations = [
    'en' => 'EWC Lite installer|Language|On the server, run php install.php key and enter the key below. It unlocks the installer only.|Installer access key|Unlock installer|Create the administrator|Username|Password|Confirm password|Create administrator|Hosting checks|OK|Missing|GD and mbstring are optional. A new install uses files and needs no database.|Install the latest EWC Lite|Migrate from an older EWC|For a clean install, use an empty folder. To migrate, place this file in the old site\'s root and back up the old site first.|Outbound HTTPS (allow_url_fopen)|Writable site folder|Writable temporary folder|The installer could not continue.',
    'ru' => 'Установщик EWC Lite|Язык|Выполните на сервере php install.php key и введите полученный ключ. Он открывает только установщик.|Ключ доступа к установщику|Открыть установщик|Создание администратора|Логин|Пароль|Повторите пароль|Создать администратора|Проверка хостинга|Готово|Недоступно|GD и mbstring необязательны. Чистая установка хранит данные в файлах и не требует базы данных.|Установить последнюю EWC Lite|Перенести сайт со старой EWC|Для чистой установки выберите пустую папку. Для миграции поместите файл в корень старого сайта и заранее сделайте резервную копию.|Исходящий HTTPS (allow_url_fopen)|Папка сайта доступна на запись|Временная папка доступна на запись|Не удалось продолжить установку.',
    'uk' => 'Інсталятор EWC Lite|Мова|Виконайте на сервері php install.php key і введіть отриманий ключ. Він відкриває лише інсталятор.|Ключ доступу до інсталятора|Відкрити інсталятор|Створення адміністратора|Ім’я користувача|Пароль|Підтвердьте пароль|Створити адміністратора|Перевірка хостингу|Готово|Недоступно|GD та mbstring необов’язкові. Чиста інсталяція зберігає дані у файлах і не потребує бази даних.|Встановити останню EWC Lite|Перенести сайт зі старої EWC|Для чистої інсталяції виберіть порожню папку. Для міграції помістіть файл у корінь старого сайту та спочатку створіть резервну копію.|Вихідний HTTPS (allow_url_fopen)|Дозволено запис у папку сайту|Дозволено запис у тимчасову папку|Не вдалося продовжити інсталяцію.',
    'de' => 'EWC Lite installieren|Sprache|Führen Sie auf dem Server php install.php key aus und geben Sie den Schlüssel ein. Er schaltet nur den Installer frei.|Zugangsschlüssel für den Installer|Installer freischalten|Administratorkonto einrichten|Benutzername|Passwort|Passwort bestätigen|Administratorkonto erstellen|Hosting prüfen|OK|Fehlt|GD und mbstring sind optional. Eine Neuinstallation speichert Daten in Dateien und benötigt keine Datenbank.|Neueste EWC Lite installieren|Von einer älteren EWC-Version wechseln|Verwenden Sie für die Neuinstallation einen leeren Ordner. Legen Sie die Datei zur Migration in das Stammverzeichnis der alten Website und erstellen Sie vorher eine Sicherung.|Ausgehendes HTTPS (allow_url_fopen)|Beschreibbares Website-Verzeichnis|Beschreibbares temporäres Verzeichnis|Die Installation konnte nicht fortgesetzt werden.',
    'fr' => 'Installation d’EWC Lite|Langue|Sur le serveur, exécutez php install.php key et saisissez la clé obtenue. Elle déverrouille uniquement l’installateur.|Clé d’accès à l’installateur|Déverrouiller l’installateur|Création du compte administrateur|Identifiant|Mot de passe|Confirmer le mot de passe|Créer le compte administrateur|Vérification de l’hébergement|OK|Manquant|GD et mbstring sont facultatifs. Une nouvelle installation utilise des fichiers sans base de données.|Installer la dernière version d’EWC Lite|Migrer depuis une ancienne version d’EWC|Pour une nouvelle installation, utilisez un dossier vide. Pour migrer, placez ce fichier à la racine de l’ancien site et effectuez d’abord une sauvegarde.|HTTPS sortant (allow_url_fopen)|Dossier du site accessible en écriture|Dossier temporaire accessible en écriture|L’installation ne peut pas continuer.',
    'es' => 'Instalador de EWC Lite|Idioma|Ejecute php install.php key en el servidor e introduzca la clave obtenida. Solo permite abrir el instalador.|Clave de acceso al instalador|Desbloquear el instalador|Creación de la cuenta de administrador|Usuario|Contraseña|Confirmar contraseña|Crear administrador|Comprobación del alojamiento|Correcto|No disponible|GD y mbstring son opcionales. Una instalación nueva guarda los datos en archivos y no requiere una base de datos.|Instalar la última versión de EWC Lite|Migrar desde una versión anterior de EWC|Para una instalación nueva, use una carpeta vacía. Para migrar, coloque este archivo en la raíz del sitio antiguo y haga una copia de seguridad primero.|HTTPS saliente (allow_url_fopen)|Carpeta del sitio con permiso de escritura|Carpeta temporal con permiso de escritura|La instalación no pudo continuar.',
    'pt' => 'Instalador do EWC Lite|Idioma|Execute php install.php key no servidor e informe a chave gerada. Ela libera apenas o instalador.|Chave de acesso ao instalador|Desbloquear instalador|Criação da conta de administrador|Usuário|Senha|Confirmar senha|Criar administrador|Verificação da hospedagem|OK|Indisponível|GD e mbstring são opcionais. A instalação nova usa arquivos e dispensa banco de dados.|Instalar a versão mais recente do EWC Lite|Migrar de uma versão antiga do EWC|Para uma instalação nova, use uma pasta vazia. Para migrar, coloque este arquivo na raiz do site antigo e faça um backup antes.|HTTPS de saída (allow_url_fopen)|Pasta do site com permissão de escrita|Pasta temporária com permissão de escrita|Não foi possível continuar a instalação.',
    'ja' => 'EWC Lite インストーラー|言語|サーバーで php install.php key を実行し、発行されたキーを入力してください。キーはインストーラー専用です。|インストーラーのアクセスキー|インストーラーのロックを解除|管理者アカウントの設定|ユーザー名|パスワード|パスワードの確認|管理者アカウントを作成|ホスティング環境の確認|正常|利用不可|GD と mbstring は任意です。新規インストールではファイルを使用するため、データベースは不要です。|最新版の EWC Lite をインストール|旧バージョンの EWC から移行|新規の場合は空のフォルダーを使用してください。移行する場合は旧サイトをバックアップしてから、このファイルをルートに置いてください。|外部 HTTPS 接続 (allow_url_fopen)|サイトのフォルダーに書き込み可能|一時フォルダーに書き込み可能|インストールを続行できませんでした。',
    'ko' => 'EWC Lite 설치 프로그램|언어|서버에서 php install.php key를 실행하고 생성된 키를 입력하세요. 이 키는 설치 프로그램의 잠금만 해제합니다.|설치 프로그램 접근 키|설치 프로그램 잠금 해제|관리자 계정 설정|사용자 이름|비밀번호|비밀번호 확인|관리자 계정 만들기|호스팅 환경 확인|정상|사용 불가|GD와 mbstring은 선택 사항입니다. 새 설치는 파일을 사용하며 데이터베이스가 필요하지 않습니다.|최신 EWC Lite 설치|이전 EWC에서 마이그레이션|새로 설치하려면 빈 폴더를 사용하세요. 이전하려면 기존 사이트를 백업한 뒤 이 파일을 사이트 루트에 넣으세요.|외부 HTTPS 연결 (allow_url_fopen)|사이트 폴더에 쓰기 가능|임시 폴더에 쓰기 가능|설치를 계속할 수 없습니다.',
    'vi' => 'Trình cài đặt EWC Lite|Ngôn ngữ|Chạy php install.php key trên máy chủ rồi nhập khóa vừa tạo. Khóa chỉ dùng để mở trình cài đặt.|Khóa truy cập trình cài đặt|Mở khóa trình cài đặt|Thiết lập tài khoản quản trị|Tên đăng nhập|Mật khẩu|Xác nhận mật khẩu|Tạo tài khoản quản trị|Kiểm tra hosting|Đạt|Không khả dụng|GD và mbstring là tùy chọn. Bản cài đặt mới lưu dữ liệu bằng tệp và không cần cơ sở dữ liệu.|Cài phiên bản EWC Lite mới nhất|Di chuyển từ EWC cũ|Để cài mới, hãy dùng thư mục trống. Để di chuyển, hãy sao lưu trang cũ trước và đặt tệp này ở thư mục gốc.|Kết nối HTTPS ra ngoài (allow_url_fopen)|Thư mục trang web có quyền ghi|Thư mục tạm có quyền ghi|Không thể tiếp tục cài đặt.',
    'zh' => 'EWC Lite 安装程序|语言|在服务器上运行 php install.php key，然后输入生成的密钥。该密钥仅用于解锁安装程序。|安装程序访问密钥|解锁安装程序|设置管理员账号|用户名|密码|确认密码|创建管理员|检查主机环境|正常|不可用|GD 和 mbstring 为可选项。全新安装使用文件存储，无需数据库。|安装最新版 EWC Lite|从旧版 EWC 迁移|全新安装请使用空目录。迁移时请先备份旧站点，再将此文件放在旧站点根目录。|出站 HTTPS (allow_url_fopen)|站点目录可写|临时目录可写|无法继续安装。',
];
$selected = $_GET['lang'] ?? $_SESSION['ewcInstallLanguage'][$scope] ?? '';
if (!is_string($selected) || !isset($languages[$selected])) {
    $preferred = strtolower(substr((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 2));
    $selected = isset($languages[$preferred]) ? $preferred : 'en';
}
$_SESSION['ewcInstallLanguage'][$scope] = $selected;
$componentLabels = [
    'en' => ['Components', 'Website', 'Marketplace', 'Forum'],
    'ru' => ['Компоненты', 'Сайт', 'Маркетплейс', 'Форум'],
    'uk' => ['Компоненти', 'Сайт', 'Маркетплейс', 'Форум'],
    'de' => ['Komponenten', 'Website', 'Marktplatz', 'Forum'],
    'fr' => ['Composants', 'Site web', 'Place de marché', 'Forum'],
    'es' => ['Componentes', 'Sitio web', 'Marketplace', 'Foro'],
    'pt' => ['Componentes', 'Site', 'Marketplace', 'Fórum'],
    'ja' => ['コンポーネント', 'ウェブサイト', 'マーケットプレイス', 'フォーラム'],
    'ko' => ['구성 요소', '웹사이트', '마켓플레이스', '포럼'],
    'vi' => ['Thành phần', 'Trang web', 'Sàn thương mại', 'Diễn đàn'],
    'zh' => ['组件', '网站', '商城', '论坛'],
];
$componentWords = $componentLabels[$selected];
$progressTranslations = [
    'en' => 'Finding the latest release|Downloading EWC Lite|Verifying the signature|Extracting and installing files|Installing Marketplace|Installing Forum|Preparing the administrator form|Installation complete|Show password|Hide password',
    'ru' => 'Поиск последнего релиза|Скачивание EWC Lite|Проверка подписи|Распаковка и установка файлов|Установка маркетплейса|Установка форума|Подготовка формы администратора|Установка завершена|Показать пароль|Скрыть пароль',
    'uk' => 'Пошук останнього випуску|Завантаження EWC Lite|Перевірка підпису|Розпакування та встановлення файлів|Встановлення маркетплейсу|Встановлення форуму|Підготовка форми адміністратора|Встановлення завершено|Показати пароль|Приховати пароль',
    'de' => 'Neueste Version wird gesucht|EWC Lite wird heruntergeladen|Signatur wird geprüft|Dateien werden entpackt und installiert|Marktplatz wird installiert|Forum wird installiert|Administratorformular wird vorbereitet|Installation abgeschlossen|Passwort anzeigen|Passwort ausblenden',
    'fr' => 'Recherche de la dernière version|Téléchargement d’EWC Lite|Vérification de la signature|Extraction et installation des fichiers|Installation de la place de marché|Installation du forum|Préparation du formulaire administrateur|Installation terminée|Afficher le mot de passe|Masquer le mot de passe',
    'es' => 'Buscando la última versión|Descargando EWC Lite|Verificando la firma|Descomprimiendo e instalando archivos|Instalando Marketplace|Instalando el foro|Preparando el formulario de administrador|Instalación finalizada|Mostrar contraseña|Ocultar contraseña',
    'pt' => 'Buscando a versão mais recente|Baixando o EWC Lite|Verificando a assinatura|Extraindo e instalando arquivos|Instalando o Marketplace|Instalando o fórum|Preparando o formulário de administrador|Instalação concluída|Mostrar senha|Ocultar senha',
    'ja' => '最新版を検索中|EWC Lite をダウンロード中|署名を検証中|ファイルを展開してインストール中|マーケットプレイスをインストール中|フォーラムをインストール中|管理者フォームを準備中|インストール完了|パスワードを表示|パスワードを非表示',
    'ko' => '최신 버전 확인 중|EWC Lite 다운로드 중|서명 확인 중|파일 압축 해제 및 설치 중|마켓플레이스 설치 중|포럼 설치 중|관리자 양식 준비 중|설치 완료|비밀번호 표시|비밀번호 숨기기',
    'vi' => 'Đang tìm bản phát hành mới nhất|Đang tải EWC Lite|Đang xác minh chữ ký|Đang giải nén và cài đặt tệp|Đang cài sàn thương mại|Đang cài diễn đàn|Đang chuẩn bị biểu mẫu quản trị|Đã cài đặt xong|Hiện mật khẩu|Ẩn mật khẩu',
    'zh' => '正在查找最新版本|正在下载 EWC Lite|正在验证签名|正在解压并安装文件|正在安装商城|正在安装论坛|正在准备管理员表单|安装完成|显示密码|隐藏密码',
];
$progressWords = array_combine(['release', 'download', 'verify', 'unpack', 'marketplace', 'forum', 'admin', 'done', 'show', 'hide'],
    explode('|', $progressTranslations[$selected]));
$themeLabels = [
    'en' => ['Switch to dark theme', 'Switch to light theme'],
    'ru' => ['Включить тёмную тему', 'Включить светлую тему'],
    'uk' => ['Увімкнути темну тему', 'Увімкнути світлу тему'],
    'de' => ['Dunkles Design aktivieren', 'Helles Design aktivieren'],
    'fr' => ['Activer le thème sombre', 'Activer le thème clair'],
    'es' => ['Activar el tema oscuro', 'Activar el tema claro'],
    'pt' => ['Ativar tema escuro', 'Ativar tema claro'],
    'ja' => ['ダークテーマに切り替え', 'ライトテーマに切り替え'],
    'ko' => ['다크 테마로 전환', '라이트 테마로 전환'],
    'vi' => ['Bật giao diện tối', 'Bật giao diện sáng'],
    'zh' => ['切换到深色主题', '切换到浅色主题'],
];
$words = array_combine(['title', 'language', 'unlockHelp', 'key', 'unlock', 'admin', 'user', 'password', 'confirm', 'create', 'checks', 'ok', 'missing', 'optional', 'install', 'migrate', 'instructions', 'outbound', 'siteDir', 'tempDir', 'error'], explode('|', $translations[$selected]));
$t = static function (string $key) use ($words): string {
    return ewc_install_escape($words[$key]);
};

if ($authorized && isset($_GET['migration']) && !empty($_SESSION['ewcInstallMigration'])) {
    $backupId = $_SESSION['ewc_migration_cutover']['id'] ?? '';
    register_shutdown_function(static function () use ($backupId) {
        $result = $_SESSION['ewc_migration_cutover_result'] ?? [];
        $backup = $result['backup'] ?? '';
        if (preg_match('/\A[a-f0-9]{32}\z/', $backupId)
            && $backup === dirname(__DIR__) . '/.ewc-backup-' . $backupId && is_dir($backup)) {
            ewc_install_cleanup($backup);
            ewc_install_cleanup(__DIR__);
        }
    });
    session_write_close();
    define('EWC_INSTALL_MIGRATION_AUTHORIZED', true);
    require EWC_INSTALL_MIGRATOR;
    exit;
}

$checks = [
    'PHP 7.2+' => version_compare(PHP_VERSION, '7.2.0', '>='),
    'ZIP (ZipArchive)' => class_exists('ZipArchive'),
    'OpenSSL' => function_exists('openssl_verify'),
    'JSON' => function_exists('json_decode'),
    $words['outbound'] => (bool) ini_get('allow_url_fopen') && in_array('https', stream_get_wrappers(), true),
    $words['siteDir'] => is_writable(__DIR__),
    $words['tempDir'] => is_writable(sys_get_temp_dir()),
];
$ready = !in_array(false, $checks, true);
$old = is_file(__DIR__ . '/templates/lang.inc');
$installed = $_SESSION['ewcInstallSetup'][$scope] ?? '';
$pending = $_SESSION['ewcInstallPending'][$scope] ?? null;
$errorMessage = '';
$streaming = $authorized && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && ewc_install_input('action') === 'install' && ($_SERVER['HTTP_X_EWC_INSTALL_PROGRESS'] ?? '') === '1';
$report = static function (string $stage, ?int $received = null, ?int $total = null, array $extra = []) use ($streaming): void {
    if (!$streaming) return;
    echo json_encode(['stage' => $stage, 'received' => $received, 'total' => $total] + $extra, JSON_UNESCAPED_UNICODE), "\n";
    if (ob_get_level()) @ob_flush();
    flush();
};
if ($streaming) {
    header('Content-Type: application/x-ndjson; charset=UTF-8');
    header('X-Accel-Buffering: no');
    @ini_set('display_errors', '0');
    @ini_set('zlib.output_compression', '0');
    @set_time_limit(300);
}
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!hash_equals($csrf, ewc_install_input('csrf'))) throw new RuntimeException('The form expired. Reload the installer.');
        $action = ewc_install_input('action');
        if (!$authorized) {
            $keyFile = !is_link(EWC_INSTALL_KEY_FILE) && is_file(EWC_INSTALL_KEY_FILE)
                ? file(EWC_INSTALL_KEY_FILE, FILE_IGNORE_NEW_LINES) : [];
            if ($action !== 'unlock' || !isset($keyFile[1]) || !hash_equals($keyFile[1], hash('sha256', ewc_install_input('key')))) {
                throw new RuntimeException('The installer access key is invalid.');
            }
            session_regenerate_id(true);
            $_SESSION['ewcInstallGrant'][$scope] = time() + 7200;
            header('Location: install.php', true, 303);
            exit;
        }
        if (!$ready) throw new RuntimeException('Resolve the failed hosting checks first.');
        if ($action === 'install') {
            $lock = fopen(__FILE__, 'rb');
            if ($lock === false || !flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock the installer.');
            try {
                if ($pending === null) {
                    $options = is_array($_POST['components'] ?? null) ? $_POST['components'] : [];
                    $pending = ['tag' => ewc_install_release($report),
                        'choices' => array_values(array_intersect(['marketplace', 'forum'], array_filter($options, 'is_string')))];
                    $_SESSION['ewcInstallPending'][$scope] = $pending;
                }
                ewc_install_admin_api();
                if ($pending['choices']) {
                    ewc_install_components($pending['tag'], $pending['choices'], $componentWords, $report);
                }
                ewc_install_defaults();
                $report('admin');
                $_SESSION['ewcInstallSetup'][$scope] = admin_make_setup_code();
                unset($_SESSION['ewcInstallPending'][$scope]);
            } finally {
                fclose($lock);
            }
            if ($streaming) {
                $report('done');
            } else {
                header('Location: install.php?admin=1', true, 303);
            }
            exit;
        }
        if ($action === 'migration') {
            if (!function_exists('iconv')) throw new RuntimeException('Migration requires the PHP iconv extension.');
            ewc_install_migrate();
            header('Location: install.php?migration=1&lang=' . $selected, true, 303);
            exit;
        }
        if ($action === 'admin' && $installed !== '') {
            ewc_install_admin_api();
            $state = admin_install(trim(ewc_install_input('user')), ewc_install_input('password'),
                ewc_install_input('confirmation'), $installed, false);
            unset($_SESSION['ewcInstallSetup'][$scope], $_SESSION['ewcInstallGrant'][$scope]);
            session_write_close();
            ewc_install_cleanup(__DIR__);
            session_id('');
            session_name('FILE_SITE_ADMIN');
            if (session_start()) {
                admin_sign_in($state, $path . 'admin/');
            }
            header('Location: ' . $path . 'admin/', true, 303);
            exit;
        }
        throw new RuntimeException('Unknown installer action.');
    }
} catch (Throwable $error) {
    $errorMessage = $error instanceof RuntimeException ? $error->getMessage() : 'Installation could not continue. Check the PHP error log.';
    if (!$error instanceof RuntimeException) error_log((string) $error);
    if ($streaming) {
        $report('error', null, null, ['message' => $errorMessage]);
        exit;
    }
}

$scriptNonce = base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'none'; script-src 'nonce-" . $scriptNonce
    . "'; connect-src 'self'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
?><!doctype html>
<html lang="<?= $selected ?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $t('title') ?></title>
<script nonce="<?= ewc_install_escape($scriptNonce) ?>">
try {
    const savedTheme = localStorage.getItem('ewc-install-theme');
    if (savedTheme === 'light' || savedTheme === 'dark') document.documentElement.dataset.theme = savedTheme;
} catch {}
</script>
<style>
:root{color-scheme:light}
@media(prefers-color-scheme:dark){:root:not([data-theme=light]){color-scheme:dark}}
:root[data-theme=dark]{color-scheme:dark}
:root{--surface:light-dark(#fff,#19271f);--paper:light-dark(#f2f7f3,#132019);--ink:light-dark(#1a2e26,#edf4ee);--line:light-dark(#b7c9bd,#536d5d);--accent:light-dark(#235844,#a9e2c6);--wash:light-dark(#e5f1e9,#30493b)}
body{font:1rem/1.6 system-ui,sans-serif;max-width:42rem;margin:3rem auto;padding:0 1rem;color:#1a2e26;background:#f2f7f3}
main{background:white;border:1px solid #b7c9bd;border-radius:1rem;padding:clamp(1rem,4vw,2rem)}
h1,h2{line-height:1.2}.installer-brand{display:flex;align-items:center;gap:.8rem;margin:0}.installer-brand svg{width:3.25rem;height:3.25rem;flex:none}
.installer-header{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:.8rem 1rem;margin-block:0 1.5rem}
.installer-language{position:relative}.installer-language summary{display:flex;align-items:center;gap:.4rem;padding:.45rem .6rem;border-radius:.5rem;cursor:pointer;color:#235844;font-weight:650;list-style:none}
.installer-language summary::-webkit-details-marker{display:none}.installer-language summary:hover,.installer-language summary:focus-visible{background:#e5f1e9}.installer-language svg{width:1.2rem;height:1.2rem}
.installer-language ul{position:absolute;z-index:1;right:0;min-width:9rem;margin:.25rem 0 0;padding:.3rem;list-style:none;background:#fff;border:1px solid #b7c9bd;border-radius:.55rem;box-shadow:0 .5rem 1rem #193b2921}
.installer-language a{display:block;padding:.27rem .5rem;color:#235844;text-decoration:none;border-radius:.3rem;white-space:nowrap}.installer-language a:hover,.installer-language a:focus-visible,.installer-language a[aria-current]{background:#e5f1e9}
label{display:block;margin:.7rem 0}input,button{box-sizing:border-box;font:inherit;padding:.45rem .65rem}
.installer-field{position:relative;display:block}.installer-field input{padding-left:2.55rem;padding-right:2.8rem;min-height:2.9rem}
.installer-field>svg,.installer-eye svg{width:1.15rem;height:1.15rem;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
.installer-field>svg{position:absolute;top:50%;left:.8rem;transform:translateY(-50%);pointer-events:none;color:#466c58}
button.installer-eye{position:absolute;right:.3rem;top:50%;transform:translateY(-50%);display:grid;place-items:center;width:2.4rem;height:2.4rem;margin:0;padding:0;border:0;background:transparent;color:var(--accent,#235844);cursor:pointer}
button.installer-eye[hidden]{display:none}
button.installer-eye:hover{background:var(--wash,#e5f1e9)}
button.installer-eye:focus:not(:focus-visible){outline:none}
button.installer-eye:focus-visible{outline:2px solid currentColor;outline-offset:-2px}
.installer-eye svg{width:1.35rem;height:1.35rem;stroke-width:2}
.installer-eye .slash{visibility:hidden}.installer-eye[aria-pressed=true] .slash{visibility:visible}
.installer-progress{margin-block:1.3rem}.installer-progress progress{width:100%;height:1.15rem;accent-color:#1a5d44}.installer-progress p{margin-block:.45rem}.installer-progress ol{margin-block:.5rem}
input:not([type=checkbox]){display:block;width:100%;margin-top:.25rem;border:1px solid #5b7767;border-radius:.35rem}fieldset{border:1px solid #b7c9bd;border-radius:.55rem;margin:0 0 .65rem}fieldset input{accent-color:#1a5d44}button{margin:.5rem .5rem 0 0;background:#1a5d44;color:white;border:0;border-radius:.35rem}button:disabled{background:#465b51}
[role=alert]{padding:.6rem;border-left:3px solid #a13227;background:#fff0ed}.passed{color:#17643e}.failed{color:#a13227}
body{color:var(--ink,#1a2e26);background:var(--paper,#f2f7f3)}main{background:var(--surface,#fff);border-color:var(--line,#b7c9bd)}
.installer-controls{display:flex;align-items:flex-start;gap:.2rem}.installer-language summary,.installer-language a,.installer-field>svg{color:var(--accent,#235844)}
.installer-language ul{background:var(--surface,#fff);border-color:var(--line,#b7c9bd)}
.installer-language a:hover,.installer-language a:focus-visible,.installer-language a[aria-current],.installer-language summary:hover,.installer-language summary:focus-visible,.installer-theme:hover,.installer-theme:focus-visible{background:var(--wash,#e5f1e9)}
input:not([type=checkbox]){background:var(--surface,#fff);border-color:var(--line,#b7c9bd);color:inherit}fieldset{border-color:var(--line,#b7c9bd)}
.passed{color:light-dark(#17643e,#a9e2c6)}.failed{color:light-dark(#a13227,#ffb7a9)}[role=alert]{background:light-dark(#fff0ed,#512e28)}
button.installer-theme{margin:0;padding:.48rem;background:transparent;color:var(--accent,#235844);line-height:0}.installer-theme svg{width:1.2rem;height:1.2rem;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round}
</style>
<main>
<header class="installer-header">
    <h1 class="installer-brand"><?= EWC_INSTALL_LOGO ?><?= $t('title') ?></h1>
    <div class="installer-controls">
    <details class="installer-language">
        <summary aria-label="<?= $t('language') ?>: <?= ewc_install_escape($languages[$selected]) ?>">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 5h12M9 3v2m4 0C12 10 8 14 3 16m2-8c1 3 4 6 8 8m1 4 4-10 4 10m-7-3h6"/></svg>
            <span><?= ewc_install_escape($languages[$selected]) ?></span>
        </summary>
        <ul><?php foreach ($languages as $code => $name): ?>
            <li><a href="?<?= $installed !== '' ? 'admin=1&amp;' : '' ?>lang=<?= $code ?>" lang="<?= $code ?>" hreflang="<?= $code ?>"<?= $selected === $code ? ' aria-current="true"' : '' ?>><?= ewc_install_escape($name) ?></a></li>
        <?php endforeach; ?></ul>
    </details>
    <button type="button" class="installer-theme" id="installer-theme" data-dark="<?= ewc_install_escape($themeLabels[$selected][0]) ?>" data-light="<?= ewc_install_escape($themeLabels[$selected][1]) ?>" hidden>
        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M20 15.4A8.4 8.4 0 0 1 8.6 4 8.5 8.5 0 1 0 20 15.4Z"/></svg>
    </button>
    </div>
</header>
<?php if ($errorMessage !== ''): ?><p role="alert"><?php if ($selected !== 'en'): ?><?= $t('error') ?> <?php endif; ?><span lang="en"><?= ewc_install_escape($errorMessage) ?></span></p><?php endif; ?>
<?php if (!$authorized): ?>
    <p><?= str_replace('php install.php key', '<code>php install.php key</code>', $t('unlockHelp')) ?></p>
    <form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="unlock">
        <label><?= $t('key') ?><input name="key" type="password" required autocomplete="off"></label>
        <button><?= $t('unlock') ?></button>
    </form>
<?php elseif ($installed !== ''): ?>
    <h2><?= $t('admin') ?></h2>
    <form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="admin">
        <label><?= $t('user') ?><span class="installer-field">
            <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.5"/><path d="M5 21v-2a7 7 0 0 1 14 0v2"/></svg>
            <input name="user" required autocomplete="username" maxlength="64">
        </span></label>
        <?php foreach (['password' => 'password', 'confirmation' => 'confirm'] as $name => $label): ?>
        <label for="installer-<?= $name ?>"><?= $t($label) ?></label>
        <span class="installer-field">
            <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3"/></svg>
            <input id="installer-<?= $name ?>" name="<?= $name ?>" type="password" required autocomplete="new-password" minlength="8">
            <button type="button" class="installer-eye" aria-controls="installer-<?= $name ?>" aria-pressed="false" aria-label="<?= ewc_install_escape($progressWords['show']) ?>" hidden>
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s4-6 10-6 10 6 10 6-4 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/><path class="slash" d="M4 20 20 4"/></svg>
            </button>
        </span>
        <?php endforeach; ?>
        <button><?= $t('create') ?></button>
    </form>
<?php else: ?>
    <h2><?= $t('checks') ?></h2>
    <ul><?php foreach ($checks + ['iconv (migration)' => function_exists('iconv')] as $name => $passed): ?>
        <li><?= ewc_install_escape($name) ?> <strong class="<?= $passed ? 'passed' : 'failed' ?>"><?= $t($passed ? 'ok' : 'missing') ?></strong></li>
    <?php endforeach; ?></ul>
    <p><?= $t('optional') ?></p>
    <form method="post" id="installer-options"><input type="hidden" name="csrf" value="<?= $csrf ?>">
        <?php if (!$old): ?>
        <fieldset>
            <legend><?= ewc_install_escape($componentWords[0]) ?></legend>
            <label><input type="checkbox" checked disabled> <?= ewc_install_escape($componentWords[1]) ?></label>
            <label><input type="checkbox" name="components[]" value="marketplace" <?= $pending === null ? '' : (in_array('marketplace', $pending['choices'], true) ? 'checked disabled' : 'disabled') ?>> <?= ewc_install_escape($componentWords[2]) ?></label>
            <label><input type="checkbox" name="components[]" value="forum" <?= $pending === null ? '' : (in_array('forum', $pending['choices'], true) ? 'checked disabled' : 'disabled') ?>> <?= ewc_install_escape($componentWords[3]) ?></label>
        </fieldset>
        <?php endif; ?>
        <button name="action" value="install" <?= !$ready || ($pending === null && !ewc_install_clean_directory()) ? 'disabled' : '' ?>><?= $t('install') ?></button>
        <button name="action" value="migration" <?= !$ready || !$old || !function_exists('iconv') ? 'disabled' : '' ?>><?= $t('migrate') ?></button>
    </form>
    <section class="installer-progress" id="installer-progress" hidden>
        <progress aria-labelledby="installer-status"></progress>
        <p id="installer-status" role="status"></p>
        <ol></ol>
        <p role="alert" hidden></p>
    </section>
    <p><?= $t('instructions') ?></p>
<?php endif; ?>
</main>
<script nonce="<?= ewc_install_escape($scriptNonce) ?>">
const words = <?= json_encode($progressWords + ['error' => $words['error']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
const themeButton = document.getElementById('installer-theme');
const systemTheme = matchMedia('(prefers-color-scheme: dark)');
const currentTheme = () => document.documentElement.dataset.theme || (systemTheme.matches ? 'dark' : 'light');
const updateThemeButton = () => {
    const dark = currentTheme() === 'dark';
    const label = dark ? themeButton.dataset.light : themeButton.dataset.dark;
    themeButton.title = label;
    themeButton.setAttribute('aria-label', label);
    themeButton.setAttribute('aria-pressed', String(dark));
};
themeButton.hidden = false;
updateThemeButton();
systemTheme.addEventListener('change', updateThemeButton);
themeButton.addEventListener('click', () => {
    const next = currentTheme() === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    try { localStorage.setItem('ewc-install-theme', next); } catch {}
    updateThemeButton();
});
document.querySelectorAll('.installer-eye').forEach(button => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    button.hidden = false;
    button.addEventListener('mousedown', event => {
        if (event.button === 0) event.preventDefault();
    });
    button.addEventListener('click', () => {
        const showing = input.type === 'password';
        input.type = showing ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(showing));
        button.setAttribute('aria-label', showing ? words.hide : words.show);
    });
});
const form = document.getElementById('installer-options');
const panel = document.getElementById('installer-progress');
if (form && panel && window.ReadableStream && window.fetch && window.TextDecoder) {
    const status = panel.querySelector('[role=status]');
    const alert = panel.querySelector('[role=alert]');
    const bar = panel.querySelector('progress');
    const log = panel.querySelector('ol');
    const number = new Intl.NumberFormat(document.documentElement.lang, {maximumFractionDigits: 1});
    form.addEventListener('submit', async event => {
        if (!event.submitter || event.submitter.value !== 'install') return;
        event.preventDefault();
        const fields = new FormData(form);
        fields.set('action', 'install');
        const buttons = Array.from(form.querySelectorAll('button:not(:disabled)'));
        buttons.forEach(button => { button.disabled = true; });
        panel.hidden = false;
        alert.hidden = true;
        log.replaceChildren();
        status.textContent = words.release;
        bar.removeAttribute('value');
        let last = '';
        const show = message => {
            if (message.stage === 'error') throw new Error(message.message || '');
            const label = words[message.stage];
            if (!label) return;
            if (message.stage !== last) {
                const item = document.createElement('li');
                item.textContent = label;
                log.append(item);
                last = message.stage;
            }
            if (message.total > 0) {
                bar.max = message.total;
                bar.value = message.received;
                status.textContent = label + ' · ' + number.format(message.received / 1048576) + ' / '
                    + number.format(message.total / 1048576) + ' MiB';
            } else {
                bar.removeAttribute('value');
                status.textContent = label;
            }
        };
        try {
            const response = await fetch(window.location.href, {method: 'POST', body: fields, headers: {'X-EWC-Install-Progress': '1'}});
            if (!response.ok || !response.body || !response.headers.get('Content-Type')?.includes('application/x-ndjson')) throw new Error('');
            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            while (true) {
                const chunk = await reader.read();
                if (chunk.done) break;
                buffer += decoder.decode(chunk.value, {stream: true});
                const lines = buffer.split('\n');
                buffer = lines.pop();
                for (const line of lines) if (line.trim()) show(JSON.parse(line));
            }
            if (buffer.trim()) show(JSON.parse(buffer));
            if (last !== 'done') throw new Error('');
            window.location.assign('install.php?admin=1');
        } catch (error) {
            alert.textContent = words.error + (error.message ? ' ' + error.message : '');
            alert.hidden = false;
            buttons.forEach(button => { button.disabled = false; });
            bar.removeAttribute('value');
        }
    });
}
</script>
