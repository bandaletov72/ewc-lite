<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}

function admin_contacts_draft(array $posted): array
{
    $draft = ['heading' => trim(admin_input($posted, 'heading')), 'phones' => [], 'channels' => []];
    foreach (is_array($posted['phones'] ?? null) ? $posted['phones'] : [] as $phone) {
        if (is_array($phone)) {
            $draft['phones'][] = ['number' => trim(admin_input($phone, 'number')), 'text' => trim(admin_input($phone, 'text'))];
        }
    }
    $draft['channels'] = admin_contact_channel_draft(is_array($posted['channels'] ?? null) ? $posted['channels'] : []);
    return $draft;
}

function admin_contact_channel_draft(array $posted): array
{
    $channels = [];
    foreach (site_channels() as $id => $name) {
        $channel = $posted[$id] ?? [];
        if (is_array($channel)) {
            $channels[$id] = ['url' => trim(admin_input($channel, 'url')), 'text' => trim(admin_input($channel, 'text'))];
        }
    }
    return $channels;
}

function admin_save_contacts(array $draft, string $revision, string $language = 'ru')
{
    if (!isset(site_languages()[$language])) throw new RuntimeException('Проверьте заголовок блока контактов.');
    if ($draft['heading'] !== '' && !admin_valid_form_label($draft['heading'])) {
        throw new RuntimeException('Проверьте заголовок блока контактов.');
    }
    $phones = [];
    foreach ($draft['phones'] as $phone) {
        if ($phone['number'] === '' && $phone['text'] === '') {
            continue;
        }
        $number = preg_match('~\A' . SITE_SNIPPET_TOKEN . '\z~i', $phone['number'])
            ? strtolower($phone['number'])
            : site_normalize_form_phone($phone['number'], site_region_for_language($language)['country']);
        if ($number === '' || ($phone['text'] !== '' && !admin_valid_form_label($phone['text']))) {
            throw new RuntimeException('Укажите полный номер телефона и проверьте его подпись.');
        }
        $phones[] = ['number' => $number, 'text' => $phone['text']];
    }
    $channels = admin_validate_contact_channels($draft['channels']);
    $lock = admin_lock();
    try {
        $record = site_read_record(site_content_record(SITE_CONTACTS_FILE), 524288);
        if (!hash_equals(admin_settings_revision($record), $revision)) {
            throw new RuntimeException('Контакты уже изменились. Скопируйте правки и откройте раздел заново.');
        }
        $contacts = ['heading' => $draft['heading'], 'phones' => $phones, 'channels' => $channels];
        $translations = is_array($record['translations'] ?? null) ? $record['translations'] : [];
        if ($language !== 'ru' && isset(site_languages()[$language])) {
            $translations[$language] = $contacts;
            $contacts = site_contact_settings('ru');
        }
        $contacts['translations'] = $translations;
        admin_write_record(site_content_record(SITE_CONTACTS_FILE), $contacts, 524288);
    } finally {
        fclose($lock);
    }
}

function admin_validate_contact_channels(array $draft): array
{
    $channels = [];
    foreach (site_channels() as $id => $name) {
        $channel = $draft[$id] ?? ['url' => '', 'text' => ''];
        if ($channel['url'] === '') {
            if ($channel['text'] !== '' && !admin_valid_form_label($channel['text'])) {
                throw new RuntimeException(admin_t('Проверьте подпись ссылки.') . ' ' . $name . '.');
            }
            if ($channel['text'] !== '') {
                $channels[$id] = $channel;
            }
            continue;
        }
        if (strlen($channel['url']) > 2048 || !preg_match('~\Ahttps?://~i', $channel['url'])
            || !filter_var($channel['url'], FILTER_VALIDATE_URL)
            || ($channel['text'] !== '' && !admin_valid_form_label($channel['text']))) {
            throw new RuntimeException(admin_t('Проверьте ссылку и её подпись.') . ' ' . $name . '.');
        }
        $channels[$id] = $channel;
    }

    return $channels;
}

function admin_theme_draft(array $posted): array
{
    $draft = ['mode' => admin_input($posted, 'mode')];
    foreach (['light', 'dark'] as $scheme) {
        $palette = is_array($posted[$scheme] ?? null) ? $posted[$scheme] : [];
        foreach (site_theme_fields() as $name => $label) {
            $draft[$scheme][$name] = strtolower(trim(admin_input($palette, $name)));
        }
    }
    return $draft;
}

function admin_validate_theme(array $draft)
{
    if (!in_array($draft['mode'], ['auto', 'light', 'dark'], true)) {
        throw new RuntimeException('Выберите режим темы.');
    }
    foreach (['light', 'dark'] as $scheme) {
        foreach ($draft[$scheme] as $color) {
            if (!site_theme_color($color)) {
                throw new RuntimeException('Используйте цвет в формате #RRGGBB.');
            }
        }
    }
}

function admin_apply_palette(array &$state, array $palette, string $scope): void
{
    if ($scope === 'admin') {
        $state['adminTheme'] = $palette;
        return;
    }
    $state['adminTheme'] = $scope === 'both' ? null : ($state['adminTheme'] ?? $state['theme']);
    $state['theme'] = $palette;
}

function admin_update_theme(string $action, array $draft, string $name, string $id, string $revision, string $scope = 'both'): string
{
    if ($action === 'save-theme' || $action === 'save-theme-preset') {
        admin_validate_theme($draft);
    }
    if ($action === 'save-theme-preset' && $name !== '' && (strlen($name) > 320 || !admin_valid_form_label($name))) {
        throw new RuntimeException('Проверьте название темы.');
    }
    $lock = admin_lock();
    try {
        site_read_record(site_theme_storage_file());
        $state = site_theme_state();
        if (!hash_equals(admin_settings_revision($state), $revision)) {
            throw new RuntimeException('Тема уже изменилась. Скопируйте правки и откройте раздел заново.');
        }
        if ($action === 'save-theme') {
            admin_apply_palette($state, $draft, $scope);
            $message = 'Оформление сохранено.';
        } elseif ($action === 'save-theme-preset') {
            $names = array_column($state['presets'], 'name');
            if ($name === '') {
                $index = 1;
                do {
                    $name = 'Тема ' . $index++;
                } while (in_array($name, $names, true));
            }
            if (in_array($name, $names, true)) {
                throw new RuntimeException('Это название уже используется. Укажите другое.');
            }
            $state['presets']['theme-' . bin2hex(random_bytes(8))] = ['name' => $name, 'theme' => $draft];
            $message = 'Тема «' . $name . '» сохранена в списке.';
        } else {
            if ($action === 'restore-default-theme') {
                $id = $state[$scope === 'admin' ? 'adminDefault' : 'default'];
            }
            if (!isset($state['presets'][$id])) {
                throw new RuntimeException('Сохранённая тема не найдена.');
            }
            $preset = $state['presets'][$id];
            if ($action === 'delete-theme-preset') {
                if ($id === SITE_SYSTEM_THEME) {
                    throw new RuntimeException('Системная тема доступна всегда.');
                }
                unset($state['presets'][$id]);
                if ($state['default'] === $id) {
                    $state['default'] = '';
                }
                if ($state['adminDefault'] === $id) $state['adminDefault'] = '';
                $message = 'Тема «' . $preset['name'] . '» удалена.';
            } else {
                admin_apply_palette($state, $preset['theme'], $scope);
                if ($action === 'default-theme-preset') {
                    if ($scope !== 'admin') $state['default'] = $id;
                    if ($scope !== 'site') $state['adminDefault'] = $id;
                    $message = 'Тема «' . $preset['name'] . '» выбрана по умолчанию.';
                } else {
                    $message = 'Тема «' . $preset['name'] . '» применена.';
                }
            }
        }
        admin_write_theme_state($state);
        return $message;
    } finally {
        fclose($lock);
    }
}

function admin_write_theme_state(array $state)
{
    admin_write_record(site_theme_storage_file(), $state['theme'] + [
        'presets' => $state['presets'],
        'defaultPreset' => $state['default'],
        'adminTheme' => $state['adminTheme'],
        'adminDefaultPreset' => $state['adminDefault'],
        'starterThemesAdded' => true,
    ]);
}

function admin_components_draft(array $posted): array
{
    $draft = [];
    $saved = site_component_settings();
    foreach (site_component_schema() as $id => $component) {
        $values = is_array($posted[$id] ?? null) ? $posted[$id] : [];
        foreach ($component['settings'] as $key => $field) {
            $draft[$id][$key] = isset($values[$key]) ? admin_input($values, $key) : $saved[$id][$key];
        }
    }
    return $draft;
}

function admin_save_components(array $draft, string $revision)
{
    foreach (site_component_schema() as $id => $component) {
        foreach ($component['settings'] as $key => $field) {
            if (!isset($field['options'][$draft[$id][$key]])) {
                throw new RuntimeException('Проверьте настройки компонента «' . $component['label'] . '».');
            }
        }
    }
    $lock = admin_lock();
    try {
        $stored = site_read_record(SITE_COMPONENTS_FILE);
        if (!hash_equals(admin_settings_revision(site_component_settings()), $revision)) {
            throw new RuntimeException('Настройки компонентов уже изменились. Откройте раздел заново.');
        }
        admin_write_record(SITE_COMPONENTS_FILE, array_replace_recursive($stored, $draft));
    } finally {
        fclose($lock);
    }
}
