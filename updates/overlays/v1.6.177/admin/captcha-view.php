<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}
$captcha = site_global_captcha();
$captchaLabels = site_captcha_mode_labels($adminLanguage);
$missingKeys = $captcha['enabled'] && (!site_valid_captcha_key($captcha['sitekey']) || !site_valid_captcha_key($captcha['secret']));
$captchaThemeHelp = require SITE_ROOT . '/app/help-captcha-theme.php';
?>
<h1><?= site_escape(admin_l('Общие настройки CAPTCHA')) ?></h1>
<form method="post" action="<?= site_escape($captchaUrl) ?>" class="panel form-stack" data-captcha-config
    data-captcha-stored-secret="<?= site_valid_captcha_key($captcha['secret']) ? '1' : '0' ?>">
    <input type="hidden" name="csrf" value="<?= site_escape($token) ?>">
    <input type="hidden" name="action" value="save-captcha">
    <div class="notice">
        <strong>✓ Google reCAPTCHA v2</strong> · <span>✗ reCAPTCHA v3</span>
        <?php require __DIR__ . '/captcha-links.php'; ?>
    </div>
    <label class="choice">
        <input type="checkbox" name="enabled" value="1" data-captcha-enabled<?= $captcha['enabled'] ? ' checked' : '' ?>>
        <?= site_escape(admin_l('Использовать CAPTCHA во всех формах')) ?>
    </label>
    <input type="hidden" name="mode" value="checkbox">
    <label class="choice">
        <input type="checkbox" name="mode" value="invisible"<?= $captcha['mode'] === 'invisible' ? ' checked' : '' ?>>
        <?= site_escape($captchaLabels[2]) ?>
    </label>
    <div class="fields">
        <label class="field"><?= site_escape(admin_l('Ключ сайта')) ?>
            <input name="sitekey" data-captcha-key maxlength="256" value="<?= site_escape($captcha['sitekey']) ?>" autocomplete="off">
        </label>
        <label class="field"><?= site_escape(admin_l('Секретный ключ')) ?>
            <input type="password" name="secret" data-captcha-secret maxlength="256" autocomplete="new-password">
            <small class="hint"><?= site_escape(admin_l('Пустое поле сохраняет прежний секретный ключ.')) ?></small>
        </label>
    </div>
    <p class="hint"><?= site_escape(admin_l('Укажите ключи Google reCAPTCHA v2 для домена сайта. Общие ключи также доступны при включении CAPTCHA в отдельной форме.')) ?></p>
    <p class="notice error" data-captcha-keys-warning role="status"<?= $missingKeys ? '' : ' hidden' ?>><?= site_escape($captchaLabels[5]) ?></p>
    <p class="hint"><?= site_escape($captchaThemeHelp[$adminLanguage] ?? $captchaThemeHelp['ru']) ?></p>
    <div><button class="button-primary"><?= site_escape(admin_l('Сохранить')) ?></button></div>
</form>
