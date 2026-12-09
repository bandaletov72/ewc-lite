<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}

const SITE_BRAND_FILE = SITE_ROOT . '/admin/.site-brand.php';

function site_theme_toggle_labels(string $language): array
{
    $labels = [
        'ru'=>['Включить светлую тему','Включить тёмную тему'], 'en'=>['Switch to light theme','Switch to dark theme'],
        'uk'=>['Увімкнути світлу тему','Увімкнути темну тему'], 'de'=>['Helles Design aktivieren','Dunkles Design aktivieren'],
        'fr'=>['Activer le thème clair','Activer le thème sombre'], 'es'=>['Activar tema claro','Activar tema oscuro'],
        'pt'=>['Ativar tema claro','Ativar tema escuro'], 'ja'=>['ライトテーマに切り替え','ダークテーマに切り替え'],
        'ko'=>['라이트 테마로 전환','다크 테마로 전환'], 'vi'=>['Bật giao diện sáng','Bật giao diện tối'],
        'zh'=>['切换到浅色主题','切换到深色主题'],
    ];
    return $labels[$language] ?? $labels['en'];
}

function site_brand_storage_file(): string
{
    $directory = site_design_directory(site_design_active());
    return $directory === '' ? SITE_BRAND_FILE : $directory . '/.brand.php';
}

function site_brand_settings(): array
{
    $theme = site_design_active();
    $bundled = [];
    if ($theme !== '') {
        foreach (['logo' => 'images/logo.png', 'logo_dark' => 'images/logo-dark.png', 'favicon' => 'icons/favicon.png'] as $key => $asset) {
            if (site_design_file($theme, $asset) !== '') $bundled[$key] = 'templates/themes/' . $theme . '/' . $asset;
        }
    }
    try {
        $saved = $theme === 'kontur' ? [] : site_read_record(SITE_BRAND_FILE);
    } catch (RuntimeException $exception) {
        $saved = [];
    }
    if (isset($bundled['logo']) || isset($bundled['logo_dark'])) unset($saved['logo'], $saved['logo_dark']);
    if (isset($bundled['favicon'])) unset($saved['favicon']);
    if ($theme !== '') {
        try {
            $saved = array_replace($saved, site_read_record(site_brand_storage_file()));
        } catch (RuntimeException $exception) {
            // Continue using the shared branding.
        }
    }
    $brand = $bundled + ['logo' => '', 'logo_dark' => '', 'favicon' => ''];
    if ($theme === 'kontur') {
        foreach ($brand as $key => $value) $brand[$key] = 'templates/kontur-brand.php?asset=' . $key;
    }
    $root = $theme === '' ? 'templates/' : 'templates/(?:themes/' . preg_quote($theme, '~') . '/)?';
    foreach (['logo' => 'images', 'logo_dark' => 'images', 'favicon' => 'icons'] as $key => $directory) {
        $kind = str_replace('_', '-', $key);
        $path = $saved[$key] ?? '';
        if (is_string($path)
            && preg_match('~\A' . $root . $directory . '/branding/' . $kind . '-(?:[A-Za-z0-9_-]{1,64}-)?[a-f0-9]{64}\.(?:png|svg)\z~', $path)
            && is_file(SITE_ROOT . '/' . $path)
            && realpath(SITE_ROOT . '/' . $path) === str_replace('/', DIRECTORY_SEPARATOR, SITE_ROOT . '/' . $path)) {
            $brand[$key] = $path;
        }
    }
    return $brand;
}

function site_brand_image_bytes(string $path)
{
    if (preg_match('~\Atemplates/kontur-brand\.php\?asset=(logo|logo_dark|favicon)\z~', $path, $match)) {
        $images = require SITE_ROOT . '/app/kontur-brand.php';
        return base64_decode($images[$match[1]], true);
    }
    return @file_get_contents(SITE_ROOT . '/' . $path);
}

function site_brand_logo_html(array $brand, string $base): string
{
    $light = $brand['logo'] ?: $brand['logo_dark'];
    $dark = $brand['logo_dark'] ?: $light;
    $mode = site_theme_settings()['mode'];
    if ($light === '') {
        return '';
    }
    $src = site_escape(site_url($base, $mode === 'dark' ? $dark : $light));
    $image = '<img class="site-logo" src="' . $src . '" alt="">';
    return $mode === 'auto' && $dark !== $light
        ? '<picture><source media="(prefers-color-scheme: dark)" srcset="' . site_escape(site_url($base, $dark)) . '">' . $image . '</picture>'
        : $image;
}

const SITE_CONTACTS_FILE = SITE_ROOT . '/admin/.contacts.php';
const SITE_THEME_FILE = SITE_ROOT . '/admin/.theme.php';
const SITE_SYSTEM_THEME = 'theme-0000000000000000';

function site_channels(): array
{
    return ['tg' => 'Telegram', 'vk' => 'ВКонтакте', 'whatsapp' => 'WhatsApp',
        'youtube' => 'YouTube', 'instagram' => 'Instagram', 'max' => 'MAX'];
}

function site_contact_settings(string $language = ''): array
{
    $defaults = ['heading' => 'Связаться с нами', 'phones' => [], 'channels' => []];
    try {
        $record = site_read_record(site_content_record(SITE_CONTACTS_FILE), 524288);
        $settings = array_intersect_key(array_replace($defaults, $record), $defaults);
        if ($language === '') $language = $GLOBALS['sitePublicLanguage'] ?? '';
        if ($language !== '' && $language !== 'ru' && isset(site_languages()[$language]) && is_array($record['translations'][$language] ?? null)) {
            $settings = array_replace($settings, array_intersect_key($record['translations'][$language], $defaults));
        }
        return $settings;
    } catch (RuntimeException $exception) {
        return $defaults;
    }
}

function site_contact_tokens(): array
{
    $codes = array_keys(site_channels());
    return ['wa' => 'whatsapp', 'yt' => 'youtube', 'ig' => 'instagram', 'phones' => 'phones',
        'contacts' => 'contacts', 'soc-icons' => 'soc-icons']
        + array_combine($codes, $codes);
}

function site_contact_markup(string $code, string $base, array $settings): string
{
    $items = [];
    if ($code === 'phones' || $code === 'contacts') {
        $snippets = null;
        foreach ($settings['phones'] as $phone) {
            $number = $phone['number'];
            if (preg_match('~\A' . SITE_SNIPPET_TOKEN . '\z~i', $number, $match)) {
                if ($snippets === null) $snippets = site_snippet_values(site_content_host($base));
                $number = site_phone_snippet_number(strtolower($match['snippet']), $snippets);
            }
            if ($number === '') continue;
            $href = 'tel:' . preg_replace('/[^0-9+]/', '', $number);
            $items[] = ['href' => $href, 'icon' => 'phone', 'text' => $phone['text'] !== '' ? $phone['text'] : $number, 'label' => $number];
        }
    }
    if ($code !== 'phones') {
        foreach (site_channels() as $id => $name) {
            if (($code === 'contacts' || $code === 'soc-icons' || $id === $code) && !empty($settings['channels'][$id]['url'])) {
                $item = $settings['channels'][$id];
                $items[] = ['href' => $item['url'], 'icon' => $id, 'text' => $item['text'] !== '' ? $item['text'] : $name, 'label' => $name];
            }
        }
    }
    if (!$items) {
        return '';
    }

    ob_start();
    require site_template_file('components/contact-links.php');
    return (string) ob_get_clean();
}

function site_theme_fields(): array
{
    return ['paper' => 'Фон страницы', 'surface' => 'Поверхности и поля', 'ink' => 'Основной текст',
        'muted' => 'Второстепенный текст', 'accent' => 'Ссылки и кнопки',
        'accent-wash' => 'Выделение', 'line' => 'Разделители и обводки'];
}

function site_theme_color(string $value): bool
{
    return preg_match('/\A#[0-9a-fA-F]{6}\z/', $value) === 1;
}

function site_normalize_theme(array $record): array
{
    $defaults = [
        'mode' => 'auto',
        'light' => ['paper' => '#f7f8f6', 'surface' => '#ffffff', 'ink' => '#192823',
            'muted' => '#50645b', 'accent' => '#12634e', 'accent-wash' => '#e5f2eb', 'line' => '#d8e2dc'],
        'dark' => ['paper' => '#141c19', 'surface' => '#1c2822', 'ink' => '#ecf4ee',
            'muted' => '#b0c3b8', 'accent' => '#79d4b1', 'accent-wash' => '#2b4339', 'line' => '#466054'],
    ];
    if (in_array($record['mode'] ?? '', ['auto', 'light', 'dark'], true)) {
        $defaults['mode'] = $record['mode'];
    }
    foreach (['light', 'dark'] as $scheme) {
        foreach ($defaults[$scheme] as $name => $color) {
            $candidate = $record[$scheme][$name] ?? null;
            if (is_string($candidate) && site_theme_color($candidate)) {
                $defaults[$scheme][$name] = strtolower($candidate);
            }
        }
    }
    return $defaults;
}

function site_theme_storage_file(): string
{
    $id = site_design_active();
    $file = site_content_record(SITE_THEME_FILE);
    if ($file === SITE_THEME_FILE && !empty(site_design_info($id)['storePackage'])) {
        return site_design_directory($id) . '/theme-colors.php';
    }
    return $file;
}

function site_theme_state(): array
{
    try {
        $record = site_read_record(site_theme_storage_file());
    } catch (RuntimeException $exception) {
        $record = [];
    }

    $presets = [];
    foreach (is_array($record['presets'] ?? null) ? $record['presets'] : [] as $id => $preset) {
        if (preg_match('/\Atheme-[a-f0-9]{16}\z/', (string) $id) === 1 && is_array($preset)
            && is_string($preset['name'] ?? null) && is_array($preset['theme'] ?? null)) {
            $presets[$id] = ['name' => $preset['name'], 'theme' => site_normalize_theme($preset['theme'])];
        }
    }
    if (($record['starterThemesAdded'] ?? false) !== true) {
        $usedNames = array_column($presets, 'name');
        foreach (site_starter_themes() as $id => $preset) {
            if (!isset($presets[$id]) && !in_array($preset['name'], $usedNames, true)) {
                $presets[$id] = $preset;
            }
        }
    }
    $bundled = site_design_store_palette(site_design_active());
    $presets = [SITE_SYSTEM_THEME => ['name' => 'Системная', 'theme' => site_normalize_theme($bundled)]] + $presets;
    $default = $record['defaultPreset'] ?? SITE_SYSTEM_THEME;
    $adminDefault = $record['adminDefaultPreset'] ?? $default;
    return [
        'theme' => site_normalize_theme($record + $bundled),
        'adminTheme' => is_array($record['adminTheme'] ?? null) ? site_normalize_theme($record['adminTheme']) : null,
        'presets' => $presets,
        'default' => is_string($default) && isset($presets[$default]) ? $default : '',
        'adminDefault' => is_string($adminDefault) && isset($presets[$adminDefault]) ? $adminDefault : '',
    ];
}

function site_starter_themes(): array
{
    $palettes = [
        ['Северное сияние', '#edf8f6 #ffffff #122e2b #38615c #08685c #cbebe4 #afcdc6',
            '#0e221f #16302c #e6fff8 #a9d3cb #69e1c8 #214944 #42635e'],
        ['Тёплый песок', '#fff7e9 #fffdf7 #3b2616 #72563f #8a440b #f8dfbc #ddc3a5',
            '#241b14 #32251a #fff1dc #e6b994 #ffba72 #523725 #76573b'],
        ['Сумеречная лаванда', '#f7f4ff #fefcff #271b3d #5f517a #6540a1 #ebe0fb #d5c7e6',
            '#1c1729 #29203b #f9eeff #d3bfe9 #cfadff #44315f #645285'],
        ['Киноварь', '#fff4f0 #fffdfb #381c18 #74504c #a32625 #fbded8 #e5c1bb',
            '#2a1918 #382221 #fff1ec #e4b9b1 #ff9b8b #572e29 #7b524a'],
        ['Океанская синь', '#eff7ff #fafdff #112940 #425e78 #135ca3 #d9eaff #b7cde4',
            '#102133 #172d44 #eef7ff #b1cae2 #84c8ff #24496a #466887'],
    ];
    $keys = array_keys(site_theme_fields());
    $themes = [];
    foreach ($palettes as list($name, $light, $dark)) {
        $id = 'theme-' . substr(hash('sha256', 'starter:' . $name), 0, 16);
        $themes[$id] = ['name' => $name, 'theme' => ['mode' => 'auto',
            'light' => array_combine($keys, explode(' ', $light)),
            'dark' => array_combine($keys, explode(' ', $dark))]];
    }
    return $themes;
}

function site_theme_settings(bool $admin = false): array
{
    $state = site_theme_state();
    return $admin && $state['adminTheme'] !== null ? $state['adminTheme'] : $state['theme'];
}

function site_theme_scope_labels(string $language): array
{
    $labels = [
        'ru'=>'Применить оформление к|Сайту|Админке|Сайту и админке',
        'en'=>'Apply appearance to|Website|Admin panel|Website and admin panel',
        'de'=>'Design anwenden auf|Website|Adminbereich|Website und Adminbereich',
        'es'=>'Aplicar el diseño a|Sitio web|Panel de administración|Sitio web y panel de administración',
        'fr'=>'Appliquer l’apparence à|Site web|Administration|Site web et administration',
        'ja'=>'デザインの適用先|サイト|管理画面|サイトと管理画面',
        'ko'=>'디자인 적용 대상|웹사이트|관리자 패널|웹사이트 및 관리자 패널',
        'pt'=>'Aplicar o visual a|Site|Painel de administração|Site e painel de administração',
        'uk'=>'Застосувати оформлення до|Сайту|Адмінки|Сайту й адмінки',
        'vi'=>'Áp dụng giao diện cho|Trang web|Bảng quản trị|Trang web và bảng quản trị',
        'zh'=>'外观应用范围|网站|管理后台|网站和管理后台',
    ];
    return explode('|', $labels[$language] ?? $labels['en']);
}

function site_theme_css(string $scheme, array $palette): string
{
    $channels = [];
    foreach ([1, 3, 5] as $offset) {
        $channel = hexdec(substr($palette['accent'], $offset, 2)) / 255;
        $channels[] = $channel <= 0.04045 ? $channel / 12.92 : pow(($channel + 0.055) / 1.055, 2.4);
    }
    $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    $palette['on-accent'] = $luminance > 0.179 ? '#000000' : '#ffffff';
    $palette['error-surface'] = $scheme === 'dark' ? '#422626' : '#fbe8e6';
    $palette['error-ink'] = $scheme === 'dark' ? '#ffb4aa' : '#782a24';
    $css = ':root { color-scheme: ' . $scheme . ';';
    foreach ($palette as $name => $color) {
        $css .= ' --' . $name . ': ' . $color . ';';
    }
    return $css . " }\n";
}
