<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}

const SITE_FORM_FILE_LIMIT = 5 * 1024 * 1024;
const SITE_FORM_FILE_COUNT = 5;
const SITE_FORM_UPLOAD_REQUEST_LIMIT = 26 * 1024 * 1024;
const SITE_FORM_UPLOADS = SITE_ROOT . '/data/form-uploads';

function site_form_file_types(): array
{
    return [
        'jpg' => ['image/jpeg'],
        'png' => ['image/png'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
        '7z' => ['application/x-7z-compressed'],
        'pdf' => ['application/pdf'],
    ];
}

function site_form_file_accept(): string
{
    return '.' . implode(',.', array_keys(site_form_file_types()));
}

function site_form_has_files(array $form): bool
{
    return in_array('file', array_column($form['fields'], 'type'), true);
}

function site_form_file_messages(string $locale): array
{
    $messages = [
        'ru' => ['Приложите файл.', 'Максимальный размер файла — 5 МБ.', 'Можно приложить до 5 файлов на одну заявку.', 'Проверьте формат вложений.', 'Не удалось прочитать файл. Выберите его ещё раз.', 'Выберите файл'],
        'en' => ['Attach a file.', 'The maximum size per file is 5 MB.', 'Attach no more than five files per submission.', 'Check the attachment format.', 'The file could not be read. Select it again.', 'Choose a file'],
        'de' => ['Fügen Sie eine Datei an.', 'Eine Datei darf höchstens 5 MB groß sein.', 'Pro Anfrage sind höchstens fünf Dateien erlaubt.', 'Prüfen Sie das Format des Anhangs.', 'Die Datei konnte nicht gelesen werden. Wählen Sie sie erneut aus.', 'Wählen Sie eine Datei'],
        'es' => ['Adjunta un archivo.', 'El tamaño máximo por archivo es de 5 MB.', 'Adjunta como máximo cinco archivos por envío.', 'Comprueba el formato del archivo adjunto.', 'No se pudo leer el archivo. Vuelve a seleccionarlo.', 'Elige un archivo'],
        'fr' => ['Joignez un fichier.', 'La taille maximale par fichier est de 5 Mo.', 'Joignez au maximum cinq fichiers par envoi.', 'Vérifiez le format de la pièce jointe.', 'Impossible de lire le fichier. Sélectionnez-le à nouveau.', 'Choisissez un fichier'],
        'it' => ['Allega un file.', 'La dimensione massima per file è di 5 MB.', 'Allega al massimo cinque file per invio.', 'Controlla il formato dell’allegato.', 'Impossibile leggere il file. Selezionalo di nuovo.', 'Scegli un file'],
        'ja' => ['ファイルを添付してください。', '1ファイルの上限は5 MBです。', '1回に添付できるファイルは5件までです。', '添付ファイルの形式を確認してください。', 'ファイルを読み込めません。選択し直してください。', '選択できる形式'],
        'ko' => ['파일을 첨부하세요.', '파일당 최대 크기는 5 MB입니다.', '제출당 파일은 최대 5개까지 첨부할 수 있습니다.', '첨부 파일의 형식을 확인하세요.', '파일을 읽을 수 없습니다. 다시 선택하세요.', '허용 파일 형식'],
        'pt' => ['Anexe um ficheiro.', 'O tamanho máximo por ficheiro é de 5 MB.', 'Anexe até cinco ficheiros por envio.', 'Verifique o formato do anexo.', 'Não foi possível ler o ficheiro. Selecione-o novamente.', 'Escolha um ficheiro'],
        'uk' => ['Додайте файл.', 'Максимальний розмір файлу — 5 МБ.', 'До однієї заявки можна додати до п’яти файлів.', 'Перевірте формат вкладення.', 'Не вдалося прочитати файл. Виберіть його ще раз.', 'Виберіть файл'],
        'vi' => ['Hãy đính kèm một tệp.', 'Kích thước tối đa mỗi tệp là 5 MB.', 'Chỉ đính kèm tối đa năm tệp mỗi lần gửi.', 'Kiểm tra định dạng tệp đính kèm.', 'Không thể đọc tệp. Hãy chọn lại.', 'Chọn tệp'],
        'zh' => ['请添加附件。', '每个文件最大为 5 MB。', '每次提交最多可添加五个附件。', '请检查附件格式。', '无法读取文件，请重新选择。', '请选择以下格式的文件'],
    ];
    return $messages[$locale] ?? $messages['en'];
}

function site_form_file_matches(string $path, string $extension): bool
{
    if (!class_exists('finfo')) {
        return false;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!in_array($mime, site_form_file_types()[$extension] ?? [], true)) {
        return false;
    }
    if ($extension === 'jpg' || $extension === 'png') {
        $image = @getimagesize($path);
        return ($image['mime'] ?? '') === $mime;
    }
    if ($extension === 'docx' || $extension === 'xlsx') {
        if (!class_exists('ZipArchive')) {
            return $mime !== 'application/zip';
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS) !== true) {
            return false;
        }
        try {
            $document = $extension === 'docx' ? 'word/document.xml' : 'xl/workbook.xml';
            return $zip->locateName('[Content_Types].xml') !== false && $zip->locateName($document) !== false;
        } finally {
            $zip->close();
        }
    }
    return true;
}

function site_validate_form_files(array $form, array $upload, string $locale): array
{
    $files = [];
    $errors = [];
    $count = 0;
    list($required, $sizeLimit, $countLimit, $format, $unreadable, $choose) = site_form_file_messages($locale);
    foreach ($form['fields'] as $field) {
        if ($field['type'] !== 'file') {
            continue;
        }
        $key = $field['name'];
        $entries = $upload['error'][$key] ?? [];
        if (!is_array($entries)) {
            $errors[$key] = $format;
            continue;
        }
        $selected = [];
        foreach ($entries as $index => $error) {
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (++$count > SITE_FORM_FILE_COUNT) {
                $errors[$key] = $countLimit;
                break;
            }
            $path = $upload['tmp_name'][$key][$index] ?? null;
            $name = $upload['name'][$key][$index] ?? null;
            $size = $upload['size'][$key][$index] ?? null;
            if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (is_int($size) && $size > SITE_FORM_FILE_LIMIT)) {
                $errors[$key] = $sizeLimit;
                break;
            }
            if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)
                || !is_int($size) || $size < 1 || filesize($path) !== $size || !is_string($name)
                || strlen($name) > 240 || preg_match('//u', $name) !== 1
                || preg_match('~[\x00-\x1f\x7f/\\\\]~', $name)) {
                $errors[$key] = $unreadable;
                break;
            }
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!site_form_file_matches($path, $extension)) {
                $errors[$key] = $choose . ': ' . strtoupper(implode(', ', array_keys(site_form_file_types()))) . '.';
                break;
            }
            $selected[] = ['name' => $name, 'size' => $size, 'tmp' => $path];
        }
        if (!isset($errors[$key]) && !$selected && $field['required']) {
            $errors[$key] = $required;
        }
        if ($selected) {
            $files[$key] = $selected;
        }
    }
    return [$files, $errors];
}

function site_download_form_file(string $id, array $message, string $fileId)
{
    if (!preg_match('/\A[0-9]{14}-[a-f0-9]{16}\z/', $id) || !preg_match('/\A[a-f0-9]{32}\z/', $fileId)) {
        return false;
    }
    foreach ($message['attachments'] ?? [] as $files) {
        if (!isset($files[$fileId])) {
            continue;
        }
        $file = $files[$fileId];
        $path = SITE_FORM_UPLOADS . '/' . $id . '/' . $fileId;
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            return false;
        }
        session_write_close();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="attachment"; filename*=UTF-8\'\'' . rawurlencode($file['name']));
        header('Content-Length: ' . $file['size']);
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        fpassthru($stream);
        fclose($stream);
        exit;
    }
    return false;
}
