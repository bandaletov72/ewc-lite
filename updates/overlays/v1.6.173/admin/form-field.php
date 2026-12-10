<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}
$prefix = 'fields[' . $index . ']';
$lengths = site_form_length_limits();
$fileLabels = require SITE_ROOT . '/app/help-form-files.php';
?>
<fieldset class="field-config form-stack" data-form-row>
    <legend><?= admin_l('Поле формы') ?></legend>
    <div class="fields">
        <label class="field"><?= admin_l('Подпись') ?>
            <input name="<?= $prefix ?>[label]" value="<?= site_escape($field['label']) ?>" placeholder="<?= admin_l('Ваш телефон') ?>" maxlength="375" required>
        </label>
        <label class="field"><?= admin_l('Ключ поля') ?>
            <input name="<?= $prefix ?>[name]" value="<?= site_escape($field['name']) ?>" data-form-field-key placeholder="phone" maxlength="64" required>
        </label>
        <label class="field"><?= admin_l('Тип') ?>
            <select name="<?= $prefix ?>[type]" data-field-type>
                <?php foreach (site_form_types() as $type => $label): ?>
                    <option value="<?= $type ?>" data-default-length="<?= $lengths[$type][0] ?>" data-max-length="<?= $lengths[$type][1] ?>"<?= $field['type'] === $type ? ' selected' : '' ?>><?= $type === 'file' ? site_escape(($fileLabels[$adminLanguage] ?? $fileLabels['ru'])[0]) : admin_l($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field"><?= admin_l('Максимальная длина') ?>
            <input type="number" name="<?= $prefix ?>[maxLength]" data-field-length min="1"
                max="<?= $lengths[$field['type']][1] ?? 12000 ?>" placeholder="<?= $lengths[$field['type']][0] ?? 375 ?>"
                value="<?= site_escape((string) ($field['maxLength'] ?? '')) ?>">
            <small class="hint"><?= admin_l('Пустое поле использует предел по умолчанию для выбранного типа.') ?></small>
        </label>
        <label class="choice field-required"><input type="checkbox" name="<?= $prefix ?>[required]" value="1"<?= $field['required'] ? ' checked' : '' ?>> <?= admin_l('Обязательное поле') ?></label>
    </div>
    <label class="field" data-field-options><?= admin_l('Варианты для radio и select') ?>
        <textarea class="short-editor" name="<?= $prefix ?>[options]" rows="3" placeholder="<?= admin_l('Один вариант на строку') ?>"><?= "\n" . site_escape(implode("\n", $field['options'])) ?></textarea>
    </label>
    <div><button type="button" data-remove-field><?= admin_l('Удалить поле') ?></button></div>
</fieldset>
