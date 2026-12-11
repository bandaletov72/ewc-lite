<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}
?>
<p class="hint"><?= site_escape(site_captcha_mode_labels($adminLanguage)[6]) ?>
    <a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener noreferrer"><?= admin_l('Кабинет Google reCAPTCHA') ?></a> ·
    <a href="https://developers.google.com/recaptcha/docs/invisible" target="_blank" rel="noopener noreferrer"><?= admin_l('Документация') ?></a>
</p>
