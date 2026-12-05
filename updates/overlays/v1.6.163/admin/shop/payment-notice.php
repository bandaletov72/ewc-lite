<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

function shop_payment_notice_key(string $id, string $driver, array $values): string
{
    $secret = ['tbank'=>'terminal_password','cloudpayments'=>'api_secret','robokassa'=>'password2'][$driver] ?? 'secret_key';
    return empty($values[$secret]) ? '' : hash_hmac('sha256', 'ewc:payment-notice:' . $id, $values[$secret]);
}

function shop_payment_notice_url(string $base, string $id, string $driver): string
{
    $values = shop_integration_values($id, shop_integration_config()[$id] ?? []);
    $key = shop_payment_notice_key($id, $driver, $values);
    $root = site_settings()['publicUrl'] ?: site_canonical_url($base, 'index.php');
    if ($key === '' || strpos($root, 'https://') !== 0) return '';
    return rtrim($root, '/') . '/' . site_shop_public_folder() . '/?' . http_build_query(['payment_notice'=>$id,'key'=>$key], '', '&', PHP_QUERY_RFC3986);
}

function shop_payment_notice_amount($amount): string
{
    if (!is_string($amount) && !is_int($amount) && !is_float($amount)) return '';
    if (!preg_match('/\A([0-9]{1,13})(?:\.([0-9]{1,2})0*)?\z/', (string) $amount, $matches)) return '';
    return ltrim($matches[1] . str_pad($matches[2] ?? '', 2, '0'), '0') ?: '0';
}

function shop_payment_notice_tbank(array $body, string $password): bool
{
    $token = shop_input($body, 'Token');
    unset($body['Token'], $body['Password']);
    $body = array_filter($body, static function ($value): bool { return is_scalar($value); });
    $body['Password'] = $password;
    ksort($body, SORT_STRING);
    $values = array_map(static function ($value): string {
        return is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
    }, $body);
    return hash_equals(hash('sha256', implode('', $values)), strtolower($token));
}

function shop_payment_notice_response(string $id, string $key, string $raw, array $posted, string $hmac): ?array
{
    $module = shop_integration_catalog()[$id] ?? [];
    $driver = $module['driver'] ?? '';
    if (!isset(shop_integration_drivers()[$driver]) || shop_integration_drivers()[$driver][1] !== 'payment_api') return null;
    $values = shop_integration_values($id, shop_integration_config()[$id] ?? []);
    $expected = shop_payment_notice_key($id, $driver, $values);
    if ($expected === '' || !hash_equals($expected, $key)) return null;
    $json = json_decode($raw, true, 16, JSON_BIGINT_AS_STRING);
    $body = is_array($json) ? $json : $posted;
    $response = 'OK';
    $mime = 'text/plain; charset=UTF-8';
    $amount = '';
    $paymentId = '';
    if ($driver === 'robokassa') {
        $orderId = shop_input($body, 'Shp_order');
        $invoice = shop_input($body, 'InvId');
        $total = shop_input($body, 'OutSum');
        $signature = md5(implode(':', [$total, $invoice, $values['password2'], 'Shp_order=' . $orderId]));
        if (!hash_equals($signature, strtolower(shop_input($body, 'SignatureValue'))) || shop_input($body, 'IsTest') === '1') return null;
        $response .= $invoice;
        $amount = shop_payment_notice_amount($total);
        $paymentId = $invoice;
    } elseif ($driver === 'tbank') {
        if (!shop_payment_notice_tbank($body, $values['terminal_password'])
            || ($body['TerminalKey'] ?? '') !== $values['terminal_key']) return null;
        if (($body['Status'] ?? '') !== 'CONFIRMED') return [$mime,$response];
        if (($body['Success'] ?? null) !== true || preg_match('/DEMO$/i', $values['terminal_key'])) return null;
        $orderId = shop_input($body, 'OrderId');
        $total = $body['Amount'] ?? '';
        $amount = (is_int($total) || is_string($total)) && ctype_digit((string) $total) ? (string) $total : '';
        $pay = $body['PaymentId'] ?? '';
        $paymentId = is_int($pay) || is_string($pay) ? (string) $pay : '';
    } elseif ($driver === 'cloudpayments') {
        if (!hash_equals(base64_encode(hash_hmac('sha256', $raw, $values['api_secret'], true)), $hmac)) return null;
        $orderId = shop_input($body, 'InvoiceId');
        $transaction = $body['TransactionId'] ?? '';
        if ((!is_int($transaction) && !is_string($transaction)) || !ctype_digit((string) $transaction)) return null;
        $paymentId = (string) $transaction;
        $mime = 'application/json; charset=UTF-8';
        $response = '{"code":0}';
    } else {
        if (($body['event'] ?? '') !== 'payment.succeeded') return [$mime,$response];
        $object = $body['object'] ?? [];
        if (!is_array($object) || !is_array($object['metadata'] ?? null)) return null;
        $orderId = shop_input($object['metadata'], 'order');
        $paymentId = shop_input($object, 'id');
        if (!preg_match('/\A[a-f0-9-]{36}\z/i', $paymentId)) return null;
    }
    $order = shop_order($orderId);
    if (!$order || $order['head'][11] !== 'RUB') return null;
    $file = SHOP_DIR . '/payment-' . $orderId . '.php';
    $record = site_read_record($file, 16384);
    if (($record['integration'] ?? '') !== $id || $paymentId === '') return null;
    if ($driver === 'robokassa' && (string) ($record['invoice'] ?? '') !== $paymentId) return null;
    if (!empty($record['providerPaymentId']) && $record['providerPaymentId'] !== $paymentId) return null;
    if ($driver === 'cloudpayments') {
        $remote = shop_integration_request('https://api.cloudpayments.ru/payments/get', [
            'Authorization: Basic ' . base64_encode($values['public_id'] . ':' . $values['api_secret']),
        ], ['TransactionId'=>$paymentId]);
        $model = $remote['Model'] ?? [];
        if (($remote['Success'] ?? false) !== true || ($model['InvoiceId'] ?? '') !== $orderId
            || ($model['Currency'] ?? '') !== 'RUB' || ($model['TestMode'] ?? true) !== false) return null;
        if (($model['Status'] ?? '') !== 'Completed') return [$mime,$response];
        $amount = shop_payment_notice_amount($model['Amount'] ?? '');
    } elseif (!in_array($driver, ['robokassa','tbank'], true)) {
        $remote = shop_integration_request('https://api.yookassa.ru/v3/payments/' . rawurlencode($paymentId), [
            'Authorization: Basic ' . base64_encode($values['shop_id'] . ':' . $values['secret_key']),
        ]);
        if (($remote['metadata']['order'] ?? '') !== $orderId || ($remote['status'] ?? '') !== 'succeeded'
            || ($remote['paid'] ?? false) !== true || ($remote['test'] ?? true) !== false || ($remote['amount']['currency'] ?? '') !== 'RUB') return null;
        $amount = shop_payment_notice_amount($remote['amount']['value'] ?? '');
    }
    if ((string) $order['head'][10] !== $amount) return null;
    $lock = shop_lock();
    try {
        $latest = site_read_record($file, 16384);
        if (($latest['integration'] ?? '') !== $id || (!empty($latest['providerPaymentId']) && $latest['providerPaymentId'] !== $paymentId)) return null;
        if (empty($latest['paidAt'])) {
            $latest['paidAt'] = gmdate('c');
            $latest['providerPaymentId'] = $paymentId;
            admin_write_record($file, $latest, 16384);
        }
    } finally {
        fclose($lock);
    }
    return [$mime,$response];
}

