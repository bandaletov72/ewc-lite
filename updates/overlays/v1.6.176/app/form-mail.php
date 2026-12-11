<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}

const SITE_MAIL_DEFAULT_SUBJECT = 'Новое сообщение с сайта';
const SITE_MAIL_ADDRESS_LIMIT = 900;
const SITE_MAIL_SUBJECT_LIMIT = 300;
const SITE_MAIL_TEMPLATE_LIMIT = 12000;

function site_form_mail_settings(array $form): array
{
    $settings = ['recipient' => '', 'copies' => '', 'mail_subject' => '', 'mail_body' => ''];
    foreach ($settings as $key => $default) {
        if (isset($form[$key]) && is_string($form[$key])) {
            $settings[$key] = $form[$key];
        }
    }
    return $settings;
}

/** @return array|null */
function site_mail_addresses(string $list)
{
    if (strlen($list) > SITE_MAIL_ADDRESS_LIMIT || preg_match('/[\x00-\x1F\x7F]/', $list)) {
        return null;
    }
    if (trim($list) === '') {
        return [];
    }
    $addresses = [];
    foreach (explode(',', $list) as $item) {
        $address = trim($item);
        if (strlen($address) > 254 || !filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $key = strtolower($address);
        $addresses[$key] = $addresses[$key] ?? $address;
    }
    return strlen(implode(', ', $addresses)) <= SITE_MAIL_ADDRESS_LIMIT ? $addresses : null;
}

function site_message_recipients(string $base, string $fallback = ''): string
{
    $city = site_request_city($base);
    $cityAddress = $city['email'] ?? '';
    foreach ([$cityAddress, site_settings()['messageRecipients'], $fallback] as $value) {
        $addresses = is_string($value) ? site_mail_addresses($value) : null;
        if ($addresses) return implode(', ', $addresses);
    }
    return '';
}

function site_mail_utf8_prefix(string $value, int $limit): string
{
    $prefix = substr($value, 0, $limit);
    for ($i = 0; $i < 3 && $prefix !== '' && preg_match('//u', $prefix) !== 1; $i++) {
        $prefix = substr($prefix, 0, -1);
    }
    return preg_match('//u', $prefix) === 1 ? $prefix : '';
}

function site_mail_expand(string $template, array $values, int $limit): string
{
    $result = '';
    $parts = preg_split('/(\[utm\]|\{[a-z][a-z0-9_]{0,63}\})/', $template, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as $part) {
        $value = $values[$part] ?? $part;
        $remaining = $limit - strlen($result);
        if (strlen($value) > $remaining) {
            return $result . site_mail_utf8_prefix($value, $remaining);
        }
        $result .= $value;
    }
    return $result;
}

function site_mail_encode_subject(string $subject): string
{
    $subject = trim(preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', $subject) ?? '');
    $remaining = site_mail_utf8_prefix($subject === '' ? SITE_MAIL_DEFAULT_SUBJECT : $subject, 480);
    $encoded = [];
    while ($remaining !== '') {
        // Each UTF-8 encoded word must fit within the RFC 2047 limit of 75 characters.
        $part = site_mail_utf8_prefix($remaining, 42);
        $encoded[] = '=?UTF-8?B?' . base64_encode($part) . '?=';
        $remaining = substr($remaining, strlen($part));
    }
    return implode(' ', $encoded);
}

function site_form_mail_event(string $id): string
{
    $design = site_design_active();
    return 'form-' . $id . ($design === '' ? '' : '-' . $design);
}

/** @return array|null */
function site_form_mail_message(array $form, string $replyTo, array $message)
{
    $settings = site_form_mail_settings($form);
    $recipients = site_mail_addresses($settings['recipient']);
    $copies = site_mail_addresses($settings['copies']);
    if (!$recipients || $copies === null) {
        return null;
    }

    $values = [];
    $lines = ['Форма: [' . $message['form'] . ']', 'Домен: ' . $message['host']];
    foreach ($message['fields'] as $key => $field) {
        $values['{' . $key . '}'] = $field['value'];
        $lines[] = $field['label'] . ': ' . $field['value'];
    }

    $utm = [];
    foreach ($message['utm'] ?? [] as $key => $value) {
        $utm[] = $key . ': ' . $value;
    }
    [$subjectText, $bodyText] = site_mail_template(site_form_mail_event($message['form']), [$settings['mail_subject'], $settings['mail_body']]);
    $subject = site_mail_expand($subjectText, $values + ['[utm]' => implode('; ', $utm)], 480);
    if ($bodyText === '' && $utm) {
        $lines = array_merge($lines, ['', 'UTM'], $utm);
    }
    $body = $bodyText === '' ? implode("\n", $lines) : site_mail_expand($bodyText, $values + ['[utm]' => implode("\n", $utm)], 65536);
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: quoted-printable',
    ];
    $copies = array_diff_key($copies, $recipients);
    if ($copies) {
        $headers[] = 'Cc: ' . implode(', ', $copies);
    }
    $senderFile = site_design_file(site_design_active(), 'mail-sender.php');
    if ($senderFile !== '') {
        $sender = site_read_record($senderFile);
        $addresses = site_mail_addresses($sender['address'] ?? '');
        if ($addresses && count($addresses) === 1) {
            $name = $sender['name'] ?? '';
            $address = reset($addresses);
            $headers[] = $name === '' ? 'From: ' . $address : 'From: ' . site_mail_encode_subject($name) . ' <' . $address . '>';
        }
    }
    if ($replyTo !== '' && strlen($replyTo) <= 254 && !preg_match('/[\x00-\x1F\x7F]/', $replyTo)
        && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'Reply-To: ' . $replyTo;
    }

    $body = quoted_printable_encode(str_replace("\n", "\r\n", $body));
    if (!empty($message['attachments']) && !empty($message['attachmentMessageId'])) {
        $boundary = 'ewc-' . bin2hex(random_bytes(16));
        $body = '--' . $boundary . "\r\n" . implode("\r\n", array_slice($headers, 1, 2)) . "\r\n\r\n" . $body . "\r\n";
        $headers[1] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
        array_splice($headers, 2, 1);
        foreach ($message['attachments'] as $files) {
            foreach ($files as $fileId => $file) {
                $path = SITE_FORM_UPLOADS . '/' . $message['attachmentMessageId'] . '/' . $fileId;
                $stream = @fopen($path, 'rb');
                if (!$stream) {
                    continue;
                }
                $name = $file['name'];
                $stem = trim(preg_replace('/[^A-Za-z0-9._ -]+/', '-', pathinfo($name, PATHINFO_FILENAME)), ' .-');
                $extension = preg_replace('/[^A-Za-z0-9]/', '', pathinfo($name, PATHINFO_EXTENSION));
                $fallback = ($stem !== '' ? $stem : 'attachment') . ($extension !== '' ? '.' . $extension : '');
                $body .= '--' . $boundary . "\r\nContent-Type: application/octet-stream\r\n"
                    . 'Content-Disposition: attachment; filename="' . $fallback . '";' . "\r\n "
                    . "filename*=UTF-8''" . rawurlencode($name) . "\r\nContent-Transfer-Encoding: base64\r\n\r\n";
                while (!feof($stream)) {
                    $part = fread($stream, 57 * 128);
                    if ($part === false) {
                        break;
                    }
                    $body .= chunk_split(base64_encode($part));
                }
                fclose($stream);
            }
        }
        $body .= '--' . $boundary . "--\r\n";
    }
    return [implode(', ', $recipients), site_mail_encode_subject($subject), $body, implode("\r\n", $headers)];
}

function site_notify_message(array $form, string $replyTo, array $message)
{
    if (!function_exists('mail')) {
        return;
    }
    try {
        $mail = site_form_mail_message($form, $replyTo, $message);
        if ($mail !== null && !@mail(...$mail)) {
            error_log('EWC: form mail was rejected by the mail transport.');
        }
    } catch (RuntimeException $exception) {
        error_log('EWC: form mail could not be prepared.');
    }
}
