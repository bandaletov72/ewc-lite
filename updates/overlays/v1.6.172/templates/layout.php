<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}
if (array_key_exists('print', $_GET) && preg_match('~(?:^|/)print/index\.php$~', $page['path'] ?? '')) {
    require __DIR__ . '/print-layout.php';
    return;
}
$description = site_expand_text($fields['Description'] !== '' ? $fields['Description'] : $settings['description'], $snippets);
$keywords = site_expand_text($fields['Keywords'] ?? '', $snippets);
$assetUrls = site_asset_urls($base, $page);
foreach (['CSS','JS'] as $type) {
    if (!empty($components['shopTemplateAssets'][$type])) {
        $assetUrls[$type][] = site_url($base, 'templates/custom-assets.php') . '?' . http_build_query([
            'type'=>strtolower($type), 'shop_template'=>$components['shopPageTemplate'],
        ]);
    }
}
if (!empty($GLOBALS['siteShopUsedFragments']) && site_shop_widgets_enabled()) {
    require_once site_shop_directory() . '/module.php';
    $fragmentSettings = shop_settings();
    $seenFragmentAssets = ['CSS'=>[], 'JS'=>[]];
    foreach (array_keys($GLOBALS['siteShopUsedFragments']) as $fragmentKey) {
        foreach (['CSS','JS'] as $type) {
            $code = $fragmentSettings['templateAssets'][$fragmentKey][$type] ?? '';
            if (!is_string($code) || $code === '') continue;
            $hash = hash('sha256', $code);
            if (isset($seenFragmentAssets[$type][$hash])) continue;
            $seenFragmentAssets[$type][$hash] = true;
            $assetUrls[$type][] = site_url($base, 'templates/custom-assets.php') . '?' . http_build_query([
                'type'=>strtolower($type), 'shop_fragment'=>$fragmentKey, 'v'=>substr($hash, 0, 16),
            ]);
        }
    }
}
$designCss = site_design_asset($base, 'css/theme.css');
$storePalette = $designCss !== '' && !empty(site_design_info(site_design_active())['storePackage']);
$designJs = site_design_asset($base, 'js/theme.js');
$phoneState = site_phone_failover_state();
$canonical = site_canonical_url($base, $virtual['canonicalPath'] ?? $page['path']);
try {
    $headerInserts = site_header_inserts();
} catch (RuntimeException $exception) {
    $headerInserts = ['head' => '', 'bodyEnd' => ''];
}
$accountHeader = [];
if ((site_shop_enabled() || is_file(SITE_ROOT . '/app/extensions/forum.php')) && site_account_cabinet_enabled()) {
    require_once SITE_ROOT . '/app/users.php';
    if (site_public_session($base)) {
        $accountHeader['user'] = site_account_current();
        if ($accountHeader['user']) $accountHeader['token'] = site_account_token();
        session_write_close();
    }
    $accountHeader['enabled'] = true;
}
$accountHeaderLabels = [
    'ru'=>['Войти','Личный кабинет','Выйти','Регистрация'], 'en'=>['Sign in','My account','Sign out','Register'],
    'de'=>['Anmelden','Mein Konto','Abmelden','Registrieren'], 'fr'=>['Connexion','Mon compte','Déconnexion','Inscription'],
    'es'=>['Entrar','Mi cuenta','Salir','Registrarse'], 'it'=>['Accedi','Il mio account','Esci','Registrati'],
    'pt'=>['Entrar','Minha conta','Sair','Cadastrar'], 'uk'=>['Увійти','Особистий кабінет','Вийти','Реєстрація'],
    'ja'=>['ログイン','マイアカウント','ログアウト','新規登録'], 'ko'=>['로그인','내 계정','로그아웃','가입'],
    'vi'=>['Đăng nhập','Tài khoản','Đăng xuất','Đăng ký'],
    'zh'=>['登录','我的账户','退出','注册'],
][$locale] ?? ['Sign in','My account','Sign out','Register'];
$heartbeatAdminUrl = !empty($_COOKIE['FILE_SITE_ADMIN']) ? site_url($base, 'admin/') . '?session-heartbeat=1' : '';
$publicSessionCookie = function_exists('site_public_session_name') ? site_public_session_name() : 'FILE_SITE_PUBLIC';
$heartbeatPublicUrl = !empty($accountHeader['user']) && !empty($_COOKIE[$publicSessionCookie])
    ? site_url($base, 'app/session-heartbeat.php') : '';
?>
<!doctype html>
<html lang="<?= site_escape($locale) ?>" data-ewc-phone-version="<?= site_escape(site_phone_failover_version($phoneState)) ?>">
<head>
    <meta charset="UTF-8">
    <script src="<?= site_escape(site_url($base, 'templates/theme-preference.php') . '?v=' . (require SITE_ROOT . '/app/version.php')) ?>"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if (isset($public['fragment'])): ?>
        <meta name="site-fragment-token" content="<?= site_escape($public['fragment']) ?>">
    <?php endif; ?>
    <title><?= site_escape($title . ' | ' . $settings['name']) ?></title>
    <?php if ($searchMode || http_response_code() === 404 || !empty($virtual['noindex'])): ?>
        <meta name="robots" content="noindex,follow">
    <?php endif; ?>
    <?php if (!$searchMode && http_response_code() !== 404 && $canonical !== ''): ?>
        <link rel="canonical" href="<?= site_escape($canonical) ?>">
    <?php endif; ?>
    <?php if ($description !== ''): ?>
        <meta name="description" content="<?= site_escape($description) ?>">
    <?php endif; ?>
    <?php if ($keywords !== ''): ?>
        <meta name="keywords" content="<?= site_escape($keywords) ?>">
    <?php endif; ?>
    <link rel="icon" type="<?= substr($brand['favicon'], -4) === '.svg' ? 'image/svg+xml' : 'image/png' ?>" href="<?= site_escape(site_url($base, $brand['favicon'] ?: 'templates/icons/site.png')) ?>">
    <?php require site_template_file('library-assets.php'); ?>
    <?php if ($editor): ?>
        <script src="<?= site_escape(site_url($base, 'templates/copy-code-script.php') . '?v=' . (require SITE_ROOT . '/app/version.php')) ?>" defer></script>
        <script src="<?= site_escape(site_url($base, 'templates/iblock-file-picker-script.php') . '?v=' . (require SITE_ROOT . '/app/version.php')) ?>" defer></script>
    <?php endif; ?>
    <?php if (($editor || site_shop_enabled()) && empty($libraries['enabled']['fontawesome'])): ?>
        <link rel="stylesheet" href="<?= site_escape(site_font_awesome_stylesheet($base)) ?>">
    <?php endif; ?>
    <?php if (site_shop_enabled()): ?>
        <link rel="stylesheet" href="<?= site_escape(site_url($base, site_shop_public_folder() . '/') . '?asset=css&v=' . site_shop_version() . '.' . filemtime(site_shop_directory() . '/shop.css')) ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= site_escape(site_url($base, 'templates/css/site.css') . '?v=' . (require SITE_ROOT . '/app/version.php') . '.' . filemtime(SITE_ROOT . '/templates/css/site.css')) ?>">
    <?php if ($storePalette): ?><link rel="stylesheet" href="<?= site_escape($designCss) ?>"><?php endif; ?>
    <link rel="stylesheet" href="<?= site_escape(site_url($base, 'templates/theme.php')) ?>">
    <?php if ($designCss !== '' && !$storePalette): ?><link rel="stylesheet" href="<?= site_escape($designCss) ?>"><?php endif; ?>
    <?php foreach ($assetUrls['CSS'] as $url): ?>
        <link rel="stylesheet" href="<?= site_escape($url) ?>">
    <?php endforeach; ?>
    <script src="<?= site_escape(site_url($base, 'templates/session-heartbeat.php') . '?v=' . (require SITE_ROOT . '/app/version.php')) ?>" defer></script>
    <script src="<?= site_escape(site_url($base, 'templates/js/site.js') . '?v=' . (require SITE_ROOT . '/app/version.php') . '.' . filemtime(SITE_ROOT . '/templates/js/site.js')) ?>" defer></script>
    <?php if ($phoneState['enabled']): ?>
        <script src="<?= site_escape(site_url($base, 'templates/phone-update.php') . '?v=' . (require SITE_ROOT . '/app/version.php')) ?>"
            data-ewc-phone-status-url="<?= site_escape(site_url($base, 'templates/phone-status.php')) ?>" defer></script>
    <?php endif; ?>
    <?php if ($settings['searchMode'] !== 'off'): ?>
        <script src="<?= site_escape(site_url($base, 'templates/search-browser.php') . '?v=' . (require SITE_ROOT . '/app/version.php')) ?>" defer></script>
    <?php endif; ?>
    <?php if ($editor && site_code_editor_on()): ?>
        <script src="<?= site_escape(site_code_editor_url($base)) ?>" defer></script>
    <?php endif; ?>
    <?php $analytics = site_cookie_allows('analytics') ? site_public_analytics() : []; ?>
    <?php if ($analytics): ?>
        <meta name="site-analytics" content="<?= site_escape((string) json_encode($analytics)) ?>">
    <?php endif; ?>
    <?php if (site_cookie_allows('analytics')): ?>
        <?php $botfaqtor = site_integration_settings()['botfaqtor'] ?? []; ?>
        <?php if (!empty($botfaqtor['enabled']) && is_string($botfaqtor['code'] ?? null) && site_valid_botfaqtor_code($botfaqtor['code'])): ?>
            <?= $botfaqtor['code'] ?>
        <?php endif; ?>
    <?php endif; ?>
    <?php $jivo = site_cookie_allows('chat') ? site_jivo_widget() : ''; ?>
    <?php if ($jivo !== ''): ?>
        <script async src="https://code.jivosite.com/widget/<?= site_escape($jivo) ?>"></script>
    <?php endif; ?>
    <?php foreach ($assetUrls['JS'] as $url): ?>
        <script src="<?= site_escape($url) ?>" defer></script>
    <?php endforeach; ?>
    <?php if ($designJs !== ''): ?><script src="<?= site_escape($designJs) ?>" defer></script><?php endif; ?>
    <?= $headerInserts['head'] ?>
</head>
<body id="site-top"<?= $heartbeatAdminUrl !== '' ? ' data-session-heartbeat-admin="' . site_escape($heartbeatAdminUrl) . '"' : '' ?><?= $heartbeatPublicUrl !== '' ? ' data-session-heartbeat-public="' . site_escape($heartbeatPublicUrl) . '"' : '' ?><?= $settings['scrollAnimation'] !== 'off'
    ? ' data-scroll-animation="' . site_escape($settings['scrollAnimation']) . '"' : '' ?><?= $editor ? ' data-code-auto="' . site_escape(site_translation('Авто', $editor['language']))
    . '" data-code-syntax="' . site_escape(site_translation('Язык подсветки', $editor['language'])) . '"' : '' ?>>
    <a class="skip-link" href="#content"><?= site_escape(site_translation('Перейти к содержимому', $locale)) ?></a>
    <?php if ($editor): require site_template_file('editor-bar.php'); endif; ?>
    <?php if ($components['layoutEdit']): ?>
        <div class="layout-edit-outline" data-layout-edit-outline
            data-page-label="<?= site_escape(site_translation('Править страницу', $editor['language'])) ?>"
            data-snippet-label="<?= site_escape(site_translation('Редактировать подшаблон', $editor['language'])) ?>"
            data-page-hint="<?= site_escape(site_edit_layout_labels($editor['language'])[7]) ?>" hidden>
            <div class="layout-edit-actions">
                <a class="button" data-layout-edit-control href="<?= site_escape(site_url($base, 'admin/') . '?layout=1') ?>"><?= site_escape(site_edit_layout_labels($editor['language'])[0]) ?></a>
                <small data-layout-edit-hint><?= site_escape(site_edit_layout_labels($editor['language'])[5]) ?></small>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($editor): ?>
        <?php if (!$searchMode && $page['path'] !== ''): ?>
            <?php $pageEditLabel = site_escape(site_translation('Править страницу', $editor['language'])); ?>
            <dialog class="editor-dialog component-data-dialog" id="page-content-editor" aria-labelledby="page-content-editor-title">
                <div class="header-actions editor-dialog-heading">
                    <h2 id="page-content-editor-title"><?= $pageEditLabel ?></h2>
                    <button class="dialog-close" type="button" data-close-page-dialog aria-label="<?= site_escape(site_translation('Закрыть', $editor['language'])) ?>"></button>
                </div>
                <iframe data-component-data-iframe title="<?= $pageEditLabel ?>"></iframe>
            </dialog>
        <?php endif; ?>
        <dialog class="editor-dialog component-data-dialog" id="page-layout-editor" aria-labelledby="page-layout-editor-title">
            <div class="header-actions editor-dialog-heading">
                <h2 id="page-layout-editor-title"><?= site_escape(site_edit_layout_labels($editor['language'])[0]) ?></h2>
                <button class="dialog-close" type="button" data-close-page-dialog aria-label="<?= site_escape(site_translation('Закрыть', $editor['language'])) ?>"></button>
            </div>
            <iframe data-component-data-iframe title="<?= site_escape(site_edit_layout_labels($editor['language'])[0]) ?>"></iframe>
        </dialog>
    <?php endif; ?>
    <header class="site-header">
        <div class="container header-row">
            <div class="desktop-header"><?= site_layout_block('header', $components) ?></div>
            <?= site_layout_block('mobile-menu', $components) ?>
            <div class="layout-desktop-only header-language"><?= site_layout_placeholder('lang', true) ?></div>
            <?php if (!empty($accountHeader['enabled'])): ?>
                <div style="display:flex;align-items:center;gap:.55rem">
                <?php if (!empty($accountHeader['user'])): ?>
                    <a href="<?= site_escape(site_url($base, 'app/users-route.php')) ?>" title="<?= site_escape($accountHeaderLabels[1]) ?>" aria-label="<?= site_escape($accountHeaderLabels[1]) ?>" style="display:grid;place-items:center;width:2.5rem;height:2.5rem;border:1px solid var(--line);border-radius:50%;color:var(--accent)"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></a>
                    <form method="post" action="<?= site_escape(site_url($base, 'app/users-route.php')) ?>" style="margin:0"><input type="hidden" name="action" value="logout"><input type="hidden" name="csrf" value="<?= site_escape($accountHeader['token']) ?>"><button type="submit"><?= site_escape($accountHeaderLabels[2]) ?></button></form>
                <?php else: ?>
                    <a class="button" href="<?= site_escape(site_url($base, 'app/users-route.php')) ?>"><?= site_escape($accountHeaderLabels[0]) ?></a>
                    <?php if (site_account_registration()): ?><a href="<?= site_escape(site_url($base, 'app/users-route.php') . '?register=1') ?>"><?= site_escape($accountHeaderLabels[3]) ?></a><?php endif; ?>
                <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <?= site_layout_placeholder('main-menu', true) ?>
    <?= site_layout_placeholder('search', true) ?>
    <?= site_layout_placeholder('bread-crumbs', true) ?>
    <?php $sidebar = site_layout_block('menu', $components); ?>
    <div class="container site-layout<?= trim($sidebar) !== '' ? ' has-sidebar' : '' ?>">
        <?php $embeddedContent = true; require site_template_file('content.php'); ?>
        <?php if (trim($sidebar) !== ''): ?>
            <aside class="site-sidebar"><?= $sidebar ?></aside>
        <?php endif; ?>
    </div>

    <?= site_layout_block('footer', $components) ?>
    <?= $headerInserts['bodyEnd'] ?>
</body>
</html>


