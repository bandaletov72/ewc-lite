<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}
?>
<?php if ($error !== ''): ?>
    <p class="notice error" role="alert"><?= admin_l($error) ?></p>
<?php elseif ($notice !== ''): ?>
    <p class="notice" role="status"><?= admin_l($notice) ?></p>
<?php endif; ?>

<?php if ($section === 'breakpoints'): ?>
    <?php $breakpointRecord = site_read_record(SITE_ROOT . '/admin/.breakpoints.php', 65536); ?>
    <h1><?= admin_l('Брекпоинты') ?></h1>
    <form class="panel form-stack" method="post" action="<?= site_escape($adminUrl . '?breakpoints=1') ?>">
        <input type="hidden" name="action" value="save-breakpoints"><input type="hidden" name="csrf" value="<?= site_escape($token) ?>">
        <input type="hidden" name="revision" value="<?= site_escape(admin_settings_revision($breakpointRecord)) ?>">
        <p class="hint"><?= site_escape(admin_localized_label('Правила применяются от большей ширины к меньшей. Код используется в настройках компонентов.', 'Rules apply from larger widths to smaller widths. The code is used by component settings.')) ?></p>
        <?php $bpRows = site_breakpoints(); $bpRows[''] = ['label'=>'','max'=>'']; foreach ($bpRows as $bpId => $bp): ?>
            <?php if ($bpId === ''): ?><details><summary><?= site_escape(admin_localized_label('Добавить брекпоинт', 'Add breakpoint')) ?></summary><?php endif; ?>
            <div class="fields">
                <label class="field"><?= site_escape(admin_localized_label('Код', 'Code')) ?><input name="breakpoints[<?= site_escape($bpId ?: '__new') ?>][id]" value="<?= site_escape($bpId) ?>" <?= $bpId !== '' ? 'readonly' : '' ?> placeholder="large-phone" maxlength="31"></label>
                <label class="field"><?= site_escape(admin_localized_label('Название', 'Name')) ?><input name="breakpoints[<?= site_escape($bpId ?: '__new') ?>][label]" value="<?= site_escape($bp['label']) ?>" maxlength="120"></label>
                <label class="field"><?= site_escape(admin_localized_label('Ширина меньше, px', 'Width below, px')) ?><input type="number" min="100" max="8192" name="breakpoints[<?= site_escape($bpId ?: '__new') ?>][max]" value="<?= site_escape((string) $bp['max']) ?>"></label>
                <?php if ($bpId !== ''): ?><label class="choice"><input type="checkbox" name="breakpoints[<?= site_escape($bpId) ?>][delete]" value="1"><?= site_escape(admin_localized_label('Удалить', 'Delete')) ?></label><?php endif; ?>
            </div>
            <?php if ($bpId === ''): ?></details><?php endif; ?>
        <?php endforeach; ?>
        <small class="hint"><?= site_escape(admin_localized_label('Для добавления заполните последнюю строку. После сохранения появится следующая.', 'Fill in the last row to add a breakpoint. Another row will appear after saving.')) ?></small>
        <div><button class="button-primary" type="submit"><?= admin_l('Сохранить') ?></button></div>
    </form>
<?php elseif ($section === 'variables'): ?>
    <h1><?= admin_l('Переменные сайта') ?></h1>
    <?php
    $variableRows = [];
    $variableDescriptions = is_array($settingsRecord['variableDescriptions'] ?? null) ? $settingsRecord['variableDescriptions'] : [];
    foreach (($settingsRecord['variables'] ?? []) as $variableName => $variableValue) {
        if (is_string($variableName) && is_string($variableValue)) $variableRows[] = ['name'=>$variableName, 'value'=>$variableValue, 'description'=>$variableDescriptions[$variableName] ?? ''];
    }
    if ($error !== '' && is_array($_POST['variables'] ?? null)) $variableRows = array_values($_POST['variables']);
    $variableRows[] = ['name'=>'', 'value'=>'', 'description'=>''];
    ?>
    <form class="panel form-stack" method="post" action="<?= site_escape($adminUrl . '?variables=1') ?>">
        <input type="hidden" name="action" value="save-variable-rows">
        <input type="hidden" name="csrf" value="<?= site_escape($token) ?>">
        <input type="hidden" name="revision" value="<?= site_escape($settingsRevision) ?>">
        <?php foreach ($variableRows as $rowNumber => $variable): ?>
            <?php if (!is_array($variable)) continue; ?>
            <?php $newVariable = $rowNumber === count($variableRows) - 1; if ($newVariable): ?><details><summary><?= site_escape(admin_localized_label('Добавить переменную', 'Add variable')) ?></summary><?php endif; ?>
            <div class="fields">
                <label class="field"><?= admin_l('Имя') ?><input name="variables[<?= $rowNumber ?>][name]" value="<?= site_escape((string) ($variable['name'] ?? '')) ?>" placeholder="custom-koef-1" maxlength="64"></label>
                <label class="field"><?= admin_l('Описание') ?><input name="variables[<?= $rowNumber ?>][description]" value="<?= site_escape((string) ($variable['description'] ?? '')) ?>" maxlength="1500"></label>
                <label class="field"><?= admin_l('Значение') ?><input name="variables[<?= $rowNumber ?>][value]" value="<?= site_escape((string) ($variable['value'] ?? '')) ?>" maxlength="1500"></label>
                <?php if (($variable['name'] ?? '') !== ''): ?><label class="choice"><input type="checkbox" name="variables[<?= $rowNumber ?>][delete]" value="1"><?= admin_l('Удалить') ?></label><?php endif; ?>
            </div>
            <?php if ($newVariable): ?></details><?php endif; ?>
        <?php endforeach; ?>
        <div><button class="button-primary" type="submit"><?= admin_l('Сохранить') ?></button></div>
    </form>
<?php elseif ($section === 'settings'): ?>
    <h1><?= admin_l('Настройки сайта') ?></h1>
    <?php require __DIR__ . '/content-language-view.php'; ?>
    <form class="panel form-stack" method="post" action="<?= site_escape($settingsUrl) ?>">
        <input type="hidden" name="action" value="save-settings">
        <input type="hidden" name="csrf" value="<?= site_escape($token) ?>">
        <input type="hidden" name="revision" value="<?= site_escape($settingsRevision) ?>">
        <?php $brandHelp = require SITE_ROOT . '/app/help-site-subtitle.php'; ?>
        <?php foreach (['name' => admin_t('Название сайта'), 'subtitle' => ($brandHelp[$adminLanguage] ?? $brandHelp['ru'])[0],
            'description' => admin_t('Метаописание по умолчанию'), 'footer' => admin_t('Текст подвала')] as $name => $label): ?>
            <div class="field">
                <label for="setting-<?= $name ?>"><?= admin_l($label) ?></label>
                <?php if ($adminLanguage !== 'en'): ?><small class="hint" lang="en"><?= site_escape(['name' => 'Site name', 'subtitle' => 'Site subtitle', 'description' => 'Default meta description', 'footer' => 'Footer text'][$name]) ?></small><?php endif; ?>
                <input id="setting-<?= $name ?>" name="<?= $name ?>" value="<?= site_escape($settingsDraft[$name]) ?>" <?= $name === 'name' ? 'required' : '' ?> <?= $name === 'footer' ? 'aria-describedby="footer-hint"' : '' ?> maxlength="375">
                <?php if ($name === 'footer'): ?>
                    <small class="hint" id="footer-hint"><?= admin_l('Используйте [year] для текущего года, например «© [year] Название сайта».') ?></small>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php $contactLabels = site_city_contact_labels($adminLanguage); ?>
        <label class="field" id="message-recipients"><?= site_escape($contactLabels[0]) ?>
            <?php if ($adminLanguage !== 'en'): ?><small class="hint" lang="en">Message recipients (shared)</small><?php endif; ?>
            <input type="email" name="message_recipients" multiple maxlength="<?= SITE_MAIL_ADDRESS_LIMIT ?>"
                value="<?= site_escape($settingsDraft['messageRecipients']) ?>" placeholder="office@example.com, sales@example.com">
            <small class="hint"><?= site_escape($contactLabels[2]) ?></small>
        </label>
        <label class="field"><?= admin_l('Публичный адрес сайта') ?>
            <?php if ($adminLanguage !== 'en'): ?><small class="hint" lang="en">Public website address (shared)</small><?php endif; ?>
            <input type="url" name="public_url" value="<?= site_escape($settingsDraft['publicUrl']) ?>" placeholder="https://example.com/" maxlength="2048">
            <small class="hint"><?= admin_l('Пустое поле использует адрес открытого сайта.') ?> <code>[site-url]</code></small>
        </label>
        <input type="hidden" name="breadcrumb_option" value="1">
        <input type="hidden" name="legacy_ewc_option" value="1">
        <label class="choice">
            <input type="checkbox" name="legacy_ewc_compatibility" value="1"<?= $settingsDraft['legacyEwcCompatibility'] ? ' checked' : '' ?>>
            <?= site_escape(admin_localized_label('Совместимость со старой EWC', 'Compatibility with old EWC')) ?>
        </label>
        <input type="hidden" name="legacy_price_table_options" value="1">
        <label class="choice">
            <input type="checkbox" name="legacy_ewc_handle_links_only" value="1"<?= !empty($settingsDraft['legacyEwcHandleLinksOnly']) ? ' checked' : '' ?>>
            <?= site_escape(admin_localized_label('В старых ценах показывать ссылки только на ручках и дверных кольцах', 'Link only door handles and door knockers in legacy price tables')) ?>
        </label>
        <label class="choice">
            <input type="checkbox" name="legacy_ewc_striped_price_rows" value="1"<?= !empty($settingsDraft['legacyEwcStripedPriceRows']) ? ' checked' : '' ?>>
            <?= site_escape(admin_localized_label('Полосатые строки в старых таблицах цен', 'Striped rows in legacy price tables')) ?>
        </label>
        <label class="choice">
            <input type="checkbox" name="breadcrumbs" value="1"<?= $settingsDraft['breadcrumbs'] ? ' checked' : '' ?>>
            <?= admin_l('Показывать хлебные крошки') ?>
            <?php if ($adminLanguage !== 'en'): ?><small class="hint" lang="en">Show breadcrumbs (shared)</small><?php endif; ?>
        </label>
        <label class="field" id="site-search-settings"><?= admin_l('Вид поиска') ?>
            <?php if ($adminLanguage !== 'en'): ?><small class="hint" lang="en">Search layout (shared)</small><?php endif; ?>
            <select name="search_mode">
                <?php foreach (['off' => admin_t('Выключен'), 'compact' => admin_t('Компактный (лупа)'), 'expanded' => admin_t('Расширенный')] as $value => $label): ?>
                    <option value="<?= $value ?>"<?= $settingsDraft['searchMode'] === $value ? ' selected' : '' ?>><?= admin_l($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php $phpLabels = site_php_admin_labels($adminLanguage); ?>
        <?php $animationLabels = site_scroll_animation_labels($adminLanguage); ?>
        <label class="field" id="scroll-animation"><?= site_escape($animationLabels[0]) ?>
            <?php if ($adminLanguage !== 'en'): ?><small class="hint" lang="en">Scroll animation (shared)</small><?php endif; ?>
            <select name="scroll_animation">
                <?php foreach (SITE_SCROLL_ANIMATIONS as $index => $effect): ?>
                    <option value="<?= $effect ?>"<?= $settingsDraft['scrollAnimation'] === $effect ? ' selected' : '' ?>><?= site_escape($animationLabels[$index + 1]) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field" id="php-error-reporting"><?= site_escape($phpLabels[1]) ?> <code>error_reporting</code>
            <?php if ($adminLanguage !== 'en'): ?><small class="hint" lang="en">PHP error reporting (shared)</small><?php endif; ?>
            <select name="error_reporting">
                <?php foreach (array_keys(site_error_reporting_levels()) as $index => $level): ?>
                    <option value="<?= $level ?>"<?= $settingsDraft['errorReporting'] === $level ? ' selected' : '' ?>><?= site_escape($phpLabels[2][$index]) ?></option>
                <?php endforeach; ?>
            </select>
            <small class="hint"><?= site_escape($phpLabels[4]) ?></small>
        </label>
        <div class="field">
            <label for="variables"><?= admin_l('Переменные для шаблонов') ?></label>
            <?php if ($adminLanguage !== 'en'): ?><small class="hint" lang="en">Template variables</small><?php endif; ?>
            <textarea class="short-editor" id="variables" name="variables" rows="4" spellcheck="false" aria-describedby="variables-hint" placeholder="<?= admin_l('[city] = Москва
[spb] = Санкт-Петербург') ?>"><?= "\n" . site_escape($variablesDraft) ?></textarea>
            <small class="hint" id="variables-hint"><?= admin_l('Одна переменная на строку, например [city] = Москва. Для вставки используйте [city].') ?></small>
        </div>
        <div><button class="button-primary" type="submit"><?= admin_l('Сохранить') ?></button></div>
    </form>
    <?php
    $phoneFailoverPath = SITE_ROOT . '/admin/.phone-failover.php';
    try { $phoneFailover = site_read_record($phoneFailoverPath, 16384); } catch (RuntimeException $exception) { $phoneFailover = []; }
    $phoneFailoverCache = [];
    try { $phoneFailoverCache = site_read_record(SITE_ROOT . '/admin/.phone-failover-cache.php', 16384); } catch (RuntimeException $exception) { $phoneFailoverCache = []; }
    $phoneFailoverUrl = $phoneFailoverProbe['url'] ?? ($phoneFailover['url'] ?? '');
    $phoneFailoverMarker = $phoneFailoverProbe['marker'] ?? ($phoneFailover['normalMarker'] ?? '0');
    $phoneFailoverRules = isset($phoneFailoverProbe)
        ? $phoneFailoverProbe['replacements'] : ($phoneFailoverCache['replacements'] ?? []);
    $livePhoneHint = [
        'ru' => 'Открытая страница проверяет режим каждые 10 секунд и обновляет телефонные ссылки без перезагрузки. В фоновой вкладке проверка возобновляется при возвращении к ней.',
        'en' => 'An open page checks the status every 10 seconds and updates phone links without reloading. A background tab checks again when you return to it.',
        'de' => 'Eine geöffnete Seite prüft den Status alle 10 Sekunden und aktualisiert Telefonlinks ohne Neuladen. Ein Hintergrund-Tab prüft den Status erneut, sobald Sie zu ihm zurückkehren.',
        'es' => 'La página abierta comprueba el estado cada 10 segundos y actualiza los enlaces de teléfono sin recargarse. La comprobación se reanuda al volver a la pestaña.',
        'fr' => 'La page ouverte vérifie l’état toutes les 10 secondes et met à jour les liens d’appel sans se recharger. La vérification reprend au retour sur l’onglet.',
        'ja' => '開いているページは10秒ごとに状態を確認し、再読み込みせずに電話リンクを更新します。バックグラウンドのタブは、再表示すると確認を再開します。',
        'ko' => '열려 있는 페이지는 10초마다 상태를 확인하고 새로 고침 없이 전화 링크를 갱신합니다. 백그라운드 탭은 다시 열면 확인을 재개합니다.',
        'pt' => 'A página aberta verifica o estado a cada 10 segundos e atualiza os links de telefone sem recarregar. A verificação é retomada ao regressar ao separador.',
        'uk' => 'Відкрита сторінка перевіряє стан кожні 10 секунд і оновлює телефонні посилання без перезавантаження. Перевірка поновлюється після повернення до вкладки.',
        'vi' => 'Trang đang mở kiểm tra trạng thái mỗi 10 giây và cập nhật liên kết điện thoại mà không tải lại. Việc kiểm tra tiếp tục khi bạn quay lại thẻ.',
        'zh' => '打开的页面每 10 秒检查一次状态，无需刷新即可更新电话链接。返回后台标签页后会继续检查。',
    ];
    ?>
    <section class="panel form-stack" aria-labelledby="phone-failover-title">
        <h2 id="phone-failover-title">Аварийная подмена телефонов</h2>
        <p class="hint">При включённой подмене сервер проверяет адрес не чаще одного раза в 5 минут. Кнопка «Проверить аварию» сразу обновляет режим для сохранённых настроек. Ответ, равный маркеру (по умолчанию <code>0</code>), означает, что аварии нет.</p>
        <p class="hint"><?= site_escape($livePhoneHint[$adminLanguage] ?? $livePhoneHint['en']) ?></p>
        <p class="hint">При аварии сервис возвращает строку <code>домен|название:исходный номер:новый номер:подшаблон|…</code>. Домен должен совпадать с текущим сайтом. Пустой новый номер скрывает телефон. Если указан подшаблон, например <code>telef</code>, правило применяется только к нему. Неизвестный подшаблон пропускается. Если код пустой, правило действует на телефонные подшаблоны с указанным исходным номером.</p>
        <form class="form-stack" method="post" action="<?= site_escape($settingsUrl) ?>">
            <input type="hidden" name="csrf" value="<?= site_escape($token) ?>">
            <input type="hidden" name="phone_failover_revision" value="<?= site_escape(admin_settings_revision($phoneFailover)) ?>">
            <label class="choice"><input type="checkbox" name="phone_failover_enabled" value="1"<?= !empty($phoneFailover['enabled']) ? ' checked' : '' ?>> Включить аварийную подмену телефонов</label>
            <label class="field">URL проверки режима
                <input type="url" name="phone_failover_url" value="<?= site_escape($phoneFailoverUrl) ?>" maxlength="2048">
            </label>
            <label class="field">Маркер отсутствия аварии
                <input name="phone_failover_normal_marker" value="<?= site_escape($phoneFailoverMarker) ?>" maxlength="160" placeholder="0">
            </label>
            <?php if (isset($phoneFailoverProbe)): ?>
                <p class="notice" role="status"><?= $phoneFailoverRules === null
                    ? 'Сервис недоступен либо вернул другой домен или неверный формат.'
                    : ($phoneFailoverRules ? 'Сервис сообщает об аварии. Получены правила подмены.' : 'Сервис сообщает, что аварии нет.') ?></p>
            <?php elseif (!empty($phoneFailoverCache['checkedAt'])): ?>
                <small class="hint">Последняя автоматическая проверка: <?= site_escape(date('d.m.Y H:i:s', (int) $phoneFailoverCache['checkedAt'])) ?>
                    <?php if (!empty($phoneFailoverCache['failed'])): ?> · ответ недоступен или не распознан<?php endif; ?></small>
            <?php else: ?>
                <small class="hint">Режим и номера появятся после первой проверки сайта. Проверки выполняются при обращениях к сайту, не чаще раза в 5 минут.</small>
            <?php endif; ?>
            <?php if ($phoneFailoverRules): ?>
                <ul><?php foreach ($phoneFailoverRules as $rule): ?>
                    <?php if (!is_array($rule)) continue; ?>
                    <li><code>+<?= site_escape($rule['number']) ?></code> → <?= $rule['replacement'] === '' ? 'скрыть' : '<code>' . site_escape($rule['replacement']) . '</code>' ?>
                        <?php if ($rule['code'] !== ''): ?> <code>[<?= site_escape($rule['code']) ?>]</code><?php endif; ?></li>
                <?php endforeach; ?></ul>
            <?php endif; ?>
            <div class="header-actions">
                <button class="button-primary" type="submit" name="action" value="save-phone-failover">Сохранить настройки телефонии</button>
                <button class="button" type="submit" name="action" value="check-phone-failover">Проверить аварию</button>
            </div>
        </form>
    </section>
    <?php require __DIR__ . '/recovery-settings-view.php'; ?>
    <?php require __DIR__ . '/branding-view.php'; ?>
<?php elseif ($section === 'mail_templates'): ?>
    <?php require __DIR__ . '/mail-templates-view.php'; ?>
<?php elseif ($section === 'page_templates'): ?>
    <?php require __DIR__ . '/page-templates-view.php'; ?>
<?php elseif ($section === 'cities'): ?>
    <?php require __DIR__ . '/cities-view.php'; ?>
<?php elseif ($section === 'region'): ?>
    <?php require __DIR__ . '/region-view.php'; ?>
<?php elseif ($section === 'media'): ?>
    <?php require __DIR__ . '/media-library-view.php'; ?>
<?php elseif ($section === 'ai'): ?>
    <?php require __DIR__ . '/ai-view.php'; ?>
<?php elseif ($section === 'integrations'): ?>
    <?php require __DIR__ . '/integrations-view.php'; ?>
<?php elseif ($section === 'libraries'): ?>
    <?php require __DIR__ . '/libraries-view.php'; ?>
<?php elseif (in_array($section, ['layout', 'headers', 'functions', 'assets', 'design', 'theme', 'fonts'], true)): ?>
    <?php if ($section === 'design'): ?>
        <?php require __DIR__ . '/design-themes-view.php'; ?>
    <?php elseif ($section === 'theme'): ?>
        <?php require __DIR__ . '/appearance-view.php'; ?>
    <?php elseif ($section === 'fonts'): ?>
        <?php require __DIR__ . '/fonts-view.php'; ?>
    <?php elseif ($section === 'headers'): ?>
        <?php require __DIR__ . '/headers-view.php'; ?>
    <?php elseif ($section === 'functions'): ?>
        <?php require __DIR__ . '/functions-view.php'; ?>
    <?php elseif ($section === 'assets'): ?>
        <?php require __DIR__ . '/assets-view.php'; ?>
    <?php elseif (!empty($layoutError)): ?>
        <p class="notice error" role="alert"><?= admin_l($layoutError) ?></p>
    <?php elseif ($layoutDraft !== null): ?>
        <h1><?= admin_l('Шаблоны оформления') ?></h1>
        <?php require __DIR__ . '/domain-templates-view.php'; ?>
    <?php endif; ?>
<?php elseif (in_array($section, ['contacts', 'components'], true)): ?>
    <?php require __DIR__ . '/appearance-view.php'; ?>
<?php elseif ($section === 'shop'): ?>
    <?php require __DIR__ . '/shop-module-view.php'; ?>
<?php elseif ($section === 'forum'): ?>
    <?php require __DIR__ . '/forum-view.php'; ?>
<?php elseif ($section === 'users'): ?>
    <?php require_once SITE_ROOT . '/app/users.php'; require __DIR__ . '/users-view.php'; ?>
<?php elseif ($section === 'backups'): ?>
    <?php require __DIR__ . '/content-backup-view.php'; ?>
<?php elseif ($section === 'updates'): ?>
    <?php require __DIR__ . '/updates-view.php'; ?>
<?php elseif ($section === 'migration'): ?>
    <?php require __DIR__ . '/migration-view.php'; ?>
<?php elseif ($section === 'domains'): ?>
    <h1><?= admin_l('Домены и поддомены') ?></h1>
    <?php if ($domainsError !== ''): ?>
        <p class="notice error" role="alert"><?= admin_l($domainsError) ?></p>
    <?php else: ?>
        <div class="editor-grid">
            <section class="panel">
                <h2><?= admin_l('Добавленные домены') ?></h2>
                <div class="header-actions">
                    <a class="button" href="<?= site_escape($layoutEditorUrl) ?>"><?= admin_l('Общие шаблоны') ?></a>
                    <?php if ($currentHost !== '' && !in_array($currentHost, $domains, true)): ?>
                        <a class="button" href="<?= site_escape($domainsUrl . '&templates=current') ?>"<?= $layoutSelection === 'current' ? ' aria-current="page"' : '' ?>><?= admin_l('Шаблоны текущего домена') ?></a>
                    <?php endif; ?>
                </div>
                <?php if (!$domains): ?>
                    <p><?= admin_l('Список пока пуст.') ?></p>
                <?php else: ?>
                    <ul class="page-list">
                        <?php foreach ($domains as $domain): ?>
                            <li class="domain-template-row">
                                <strong><?= site_escape($domain) ?></strong>
                                <div class="header-actions">
                                    <a href="<?= site_escape($domainsUrl . '&templates=' . rawurlencode($domain)) ?>"<?= $layoutHost === $domain && $layoutSelection !== '' ? ' aria-current="page"' : '' ?>><?= admin_l('Шаблоны') ?></a>
                                    <a href="<?= site_escape($snippetsUrl . '&domain=' . rawurlencode($domain)) ?>"><?= admin_l('Подшаблоны') ?></a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
            <form class="panel form-stack" id="add-domain" method="post" action="<?= site_escape($domainsUrl) ?>">
                <input type="hidden" name="action" value="add-domain">
                <input type="hidden" name="csrf" value="<?= site_escape($token) ?>">
                <div class="field">
                    <label for="domain"><?= admin_l('Имя нового поддомена') ?></label>
                    <input id="domain" name="domain" value="<?= site_escape($domainDraft) ?>" placeholder="msk.example.ru" maxlength="253" required>
                </div>
                <div><button class="button-primary" type="submit"><?= admin_l('Добавить поддомен') ?></button></div>
            </form>
        </div>
        <?php if (!empty($layoutError)): ?>
            <p class="notice error" role="alert"><?= admin_l($layoutError) ?></p>
        <?php elseif ($layoutDraft !== null): ?>
            <?php require __DIR__ . '/domain-templates-view.php'; ?>
        <?php endif; ?>
    <?php endif; ?>
<?php elseif ($section === 'snippets'): ?>
    <?php
    $snippetTheme = site_design_active();
    $snippetThemeName = site_design_content($snippetTheme) === '' ? '' : site_design_name($snippetTheme);
    $themeSnippetLabels = require SITE_ROOT . '/app/help-theme-snippets.php';
    list($themeScopeLabel, $themeScopeHint) = $themeSnippetLabels[$adminLanguage] ?? $themeSnippetLabels['en'];
    $sharedScopeLabel = $snippetThemeName === '' ? admin_t('Общие значения') : $themeScopeLabel;
    ?>
    <?php if (!$embeddedData): ?>
    <h1><?= admin_l('Подшаблоны') ?></h1>
    <nav class="site-menu scope-menu" aria-label="<?= admin_l('Область подшаблонов') ?>">
        <?php if ($currentHost !== ''): ?>
            <a href="<?= site_escape($snippetsUrl) ?>"<?= !$sharedScope && $domainSelection === '' ? ' aria-current="page"' : '' ?>><?= admin_l('Текущий домен') ?></a>
        <?php endif; ?>
        <a href="<?= site_escape($snippetsUrl . '&scope=shared') ?>"<?= $sharedScope ? ' aria-current="page"' : '' ?>><?= site_escape($sharedScopeLabel) ?></a>
        <?php foreach ($domains as $domain): ?>
            <a href="<?= site_escape($snippetsUrl . '&domain=' . rawurlencode($domain)) ?>"<?= !$sharedScope && $domainSelection !== '' && $scopeHost === $domain ? ' aria-current="page"' : '' ?>><?= site_escape($domain) ?></a>
        <?php endforeach; ?>
        <a class="button" href="<?= site_escape($domainsUrl) ?>#add-domain">+ <?= $adminLanguage === 'ru' ? 'Добавить домен' : admin_l('Добавить поддомен') ?></a>
    </nav>
    <?php endif; ?>
    <?php if ($snippetError !== ''): ?>
        <p class="notice error" role="alert"><?= admin_l($snippetError) ?></p>
    <?php endif; ?>
    <?php if ($scopeValid && ($embeddedData ? $snippet !== null : ($snippetError === '' || $snippetEntries))): ?>
        <p class="hint"><?php
            if ($sharedScope && $snippetThemeName !== '') {
                echo site_escape(sprintf($themeScopeHint, $snippetThemeName));
            } elseif ($sharedScope) {
                echo admin_l('Общие значения применяются на доменах без своего значения.');
            } else {
                echo admin_t('Значения домена ') . site_escape($scopeHost) . admin_t(' имеют приоритет перед общими.');
            }
        ?></p>
        <?php if (!$embeddedData): ?>
        <div class="editor-grid">
            <nav class="panel" aria-label="<?= admin_l('Список подшаблонов') ?>">
                <ul class="page-list snippet-list">
                    <li><a href="<?= site_escape($scopeUrl) ?>"<?= $snippet === null ? ' aria-current="page"' : '' ?>><?= admin_l('Добавить подшаблон') ?></a></li>
                    <?php foreach ($snippetEntries as $key => $item): ?>
                        <li><a href="<?= site_escape($scopeUrl . '&snippet=' . rawurlencode($key)) ?>"<?= $snippet !== null && $snippet['name'] === $key ? ' aria-current="page"' : '' ?>>
                            <strong class="snippet-list-code"><code>[<?= site_escape($key) ?>]</code></strong>
                            <small><?= site_escape($item['description']) ?><?php if (!isset($own[$key])): ?><?= $snippetThemeName === '' ? admin_t(' · общее значение') : ' · ' . site_escape($snippetThemeName) ?><?php endif; ?></small>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endif; ?>
            <?php
            $editor = $snippet ?? ['name' => '', 'values' => ['description' => '', 'value' => ''], 'revision' => '', 'locked' => false];
            $inherited = !$sharedScope && $editor['locked'] && $editor['revision'] === '';
            ?>
            <form class="panel form-stack" method="post" action="<?= site_escape($scopeUrl . ($editor['locked'] ? '&snippet=' . rawurlencode($editor['name']) : '')) ?>">
                <h2><?= $inherited ? admin_t('Переопределить общее значение') : ($editor['locked'] ? admin_t('Редактировать подшаблон') : admin_t('Новый подшаблон')) ?></h2>
                <input type="hidden" name="csrf" value="<?= site_escape($token) ?>">
                <input type="hidden" name="revision" value="<?= site_escape($editor['revision']) ?>">
                <input type="hidden" name="locked" value="<?= $editor['locked'] ? '1' : '0' ?>">
                <div class="field">
                    <?php $snippetCode = $editor['name'] === '' ? '' : '[' . $editor['name'] . ']'; ?>
                    <?php if ($editor['locked']): ?>
                        <input type="hidden" name="snippet" value="<?= site_escape($snippetCode) ?>">
                        <?= site_copy_code($snippetCode, $adminLanguage, admin_t('Подшаблон')) ?>
                    <?php else: ?>
                        <label for="snippet"><?= admin_l('Подшаблон') ?></label>
                        <input id="snippet" name="snippet" value="<?= site_escape($snippetCode) ?>" placeholder="[tel]" maxlength="66" required>
                    <?php endif; ?>
                </div>
                <div class="field">
                    <label for="snippet-description"><?= admin_l('Описание') ?></label>
                    <input id="snippet-description" name="description" value="<?= site_escape($editor['values']['description']) ?>" placeholder="<?= admin_l('Телефон для связи') ?>" maxlength="375" required>
                </div>
                <div class="field">
                    <label for="snippet-value"><?= admin_l('Значение') ?></label>
                    <textarea id="snippet-value" class="short-editor code-editor" name="value" rows="5" spellcheck="false" aria-describedby="snippet-hint"><?= "\n" . site_escape($editor['values']['value']) ?></textarea>
                    <small class="hint" id="snippet-hint"><?= admin_l('Здесь можно указать текст или HTML. Имя в квадратных скобках вставляется в страницу или её заголовок.') ?></small>
                </div>
                <div class="header-actions">
                    <button class="button-primary" type="submit" name="action" value="save-snippet"><?= admin_l('Сохранить') ?></button>
                    <?php if (!$embeddedData && $editor['revision'] !== ''): ?>
                        <button type="submit" name="action" value="delete-snippet" formnovalidate><?= !$sharedScope && isset($shared[$editor['name']]) ? admin_t('Вернуть общее значение') : admin_t('Удалить значение') ?></button>
                    <?php endif; ?>
                </div>
            </form>
        <?php if (!$embeddedData): ?></div><?php endif; ?>
    <?php endif; ?>
<?php elseif ($section === 'forms'): ?>
    <?php require __DIR__ . '/forms-view.php'; ?>
<?php elseif ($section === 'spam'): ?>
    <?php $spamLabels = site_spam_admin_labels($adminLanguage); ?>
    <h1><?= admin_l('Антиспам') ?></h1>
    <?php if ($spamEditorError !== ''): ?>
        <p class="notice error" role="alert"><?= admin_l($spamEditorError) ?></p>
    <?php elseif ($spamDraft !== null): ?>
        <form class="panel form-stack" method="post" action="<?= site_escape($spamUrl) ?>">
            <input type="hidden" name="csrf" value="<?= site_escape($token) ?>">
            <input type="hidden" name="revision" value="<?= site_escape($spamRevision) ?>">
            <p class="hint"><?= site_escape($spamLabels[3]) ?></p>
            <div class="fields">
                <div class="field">
                    <label for="spam-words"><?= admin_l('Запрещённые слова и выражения') ?></label>
                    <textarea class="short-editor" id="spam-words" name="words" rows="7" spellcheck="false" placeholder="casino"><?= "\n" . site_escape($spamDraft['words']) ?></textarea>
                </div>
                <div class="field">
                    <label for="spam-ips"><?= admin_l('Заблокированные IP-адреса') ?></label>
                    <textarea class="short-editor" id="spam-ips" name="ips" rows="7" spellcheck="false" placeholder="192.0.2.*"><?= "\n" . site_escape($spamDraft['ips']) ?></textarea>
                </div>
                <div class="field field-wide">
                    <label for="spam-agents"><?= site_escape($spamLabels[1]) ?></label>
                    <textarea class="short-editor" id="spam-agents" name="agents" rows="5" spellcheck="false" placeholder="Bad Robot"><?= "\n" . site_escape($spamDraft['agents'] ?? '') ?></textarea>
                </div>
            </div>
            <p class="hint"><?= site_escape($spamLabels[4]) ?></p>
            <div class="header-actions">
                <button class="button-primary" type="submit" name="action" value="save-spam"><?= admin_l('Сохранить правила') ?></button>
                <a class="button" href="<?= site_escape($updatesUrl . '#update-spam') ?>"><?= site_escape($spamLabels[0]) ?></a>
            </div>
        </form>
    <?php endif; ?>
<?php elseif ($section === 'messages'): ?>
    <?php require __DIR__ . '/messages-view.php'; ?>
<?php elseif ($section === 'reviews'): ?>
    <?php require __DIR__ . '/reviews-view.php'; ?>
<?php elseif ($section === 'callbacks'): ?>
    <?php require __DIR__ . '/callbacks-view.php'; ?>
<?php elseif ($section === 'purchases'): ?>
    <?php require __DIR__ . '/purchases-view.php'; ?>
<?php elseif ($section === 'iblocks'): ?>
    <?php require __DIR__ . '/iblocks-view.php'; ?>
<?php elseif ($section === 'captcha'): ?>
    <?php require __DIR__ . '/captcha-view.php'; ?>
<?php elseif ($section === 'maintenance'): ?>
    <?php require __DIR__ . '/maintenance-view.php'; ?>
<?php elseif ($section === 'modules'): ?>
    <?php require __DIR__ . '/modules-view.php'; ?>
<?php elseif ($section === 'find'): ?>
    <?php require __DIR__ . '/settings-search.php'; ?>
<?php elseif ($section === 'help'): ?>
    <?php require __DIR__ . '/help-view.php'; ?>
<?php endif; ?>
