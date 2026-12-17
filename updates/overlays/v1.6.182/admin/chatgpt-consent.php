<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

function ewc_chatgpt_consent(array $auth, string $adminUrl, string $csrf): void
{
    $pending = $_SESSION['ewc_chatgpt_pending'] ?? [];
    $callback = ewc_chatgpt_callback();
    if ($callback === '' || !site_content_api_secure() || isset($_SESSION['legacyAdminId'])) {
        http_response_code(403); exit;
    }
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST') {
        if (!hash_equals($csrf, admin_input($_POST, 'csrf'))) { http_response_code(403); exit; }
        $action = admin_input($_POST, 'chatgpt_action');
        if ($action === 'revoke') {
            $lock = admin_lock();
            try {
                $current = ewc_chatgpt_admin();
                if (!isset($current['password']) || !hash_equals(admin_auth_key($current), admin_auth_key($auth))) { http_response_code(403); exit; }
                $scope = ewc_chatgpt_site_scope();
                $keep = array_filter(ewc_chatgpt_records(), static function (array $row) use ($scope): bool { return ($row['site'] ?? '') !== $scope; });
                admin_write_record(EWC_CHATGPT_GRANTS, $keep, EWC_CHATGPT_LIMIT);
            } finally { fclose($lock); }
            unset($_SESSION['ewc_chatgpt_pending']);
            header('Location: ' . $adminUrl . '?chatgpt-connect=1', true, 303); exit;
        }
        if (($pending['expires'] ?? 0) <= time() || ($pending['callback'] ?? '') !== $callback
            || !in_array($action, ['approve', 'deny'], true)) { http_response_code(400); exit; }
        unset($_SESSION['ewc_chatgpt_pending']);
        $params = ['state' => $pending['state']];
        if ($action === 'approve') $params['code'] = ewc_chatgpt_issue($pending, $auth, admin_input($_POST, 'access'));
        else $params['error'] = 'access_denied';
        header('Location: ' . $callback . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986), true, 303);
        exit;
    }
    if ($method !== 'GET') { http_response_code(405); exit; }
    $lang = $_SESSION['ui_language'] ?? 'en';
    $translations = [
        'en' => ['Connect ChatGPT to this EWC site','Approve access for 24 hours. Changes in ChatGPT still require a separate confirmation.','Allow editing','Allow','Cancel','Revoke all ChatGPT connections for this site','Back to EWC'],
        'ru' => ['Подключить ChatGPT к этому сайту EWC','Разрешите доступ на 24 часа. Правки из ChatGPT по-прежнему требуют отдельного подтверждения.','Разрешить правки','Разрешить','Отмена','Отозвать все подключения ChatGPT к этому сайту','Назад в EWC'],
        'uk' => ['Підключити ChatGPT до цього сайту EWC','Доступ надається на 24 години. Зміни з ChatGPT потрібно підтверджувати окремо.','Дозволити зміни','Дозволити','Скасувати','Відкликати всі підключення ChatGPT до цього сайту','Назад до EWC'],
        'de' => ['ChatGPT mit dieser EWC-Website verbinden','Der Zugriff gilt 24 Stunden. Änderungen aus ChatGPT müssen separat bestätigt werden.','Bearbeitung zulassen','Zulassen','Abbrechen','Alle ChatGPT-Verbindungen für diese Website widerrufen','Zurück zu EWC'],
        'fr' => ['Connecter ChatGPT à ce site EWC','L’accès est valable 24 heures. Les modifications depuis ChatGPT nécessitent une confirmation séparée.','Autoriser les modifications','Autoriser','Annuler','Révoquer toutes les connexions ChatGPT à ce site','Retour à EWC'],
        'es' => ['Conectar ChatGPT a este sitio EWC','El acceso dura 24 horas. Los cambios desde ChatGPT requieren una confirmación aparte.','Permitir cambios','Permitir','Cancelar','Revocar todas las conexiones de ChatGPT con este sitio','Volver a EWC'],
        'pt' => ['Ligar o ChatGPT a este site EWC','O acesso dura 24 horas. As alterações no ChatGPT exigem confirmação separada.','Permitir alterações','Permitir','Cancelar','Revogar todas as ligações do ChatGPT a este site','Voltar ao EWC'],
        'ja' => ['ChatGPT をこの EWC サイトに接続','アクセスは24時間有効です。ChatGPT からの変更には別途確認が必要です。','編集を許可','許可','キャンセル','このサイトへの ChatGPT 接続をすべて取り消す','EWC に戻る'],
        'ko' => ['ChatGPT를 이 EWC 사이트에 연결','접근 권한은 24시간 동안 유효합니다. ChatGPT에서 변경하려면 별도 확인이 필요합니다.','편집 허용','허용','취소','이 사이트의 모든 ChatGPT 연결 취소','EWC로 돌아가기'],
        'vi' => ['Kết nối ChatGPT với trang EWC này','Quyền truy cập có hiệu lực 24 giờ. Mọi chỉnh sửa từ ChatGPT cần được xác nhận riêng.','Cho phép chỉnh sửa','Cho phép','Hủy','Thu hồi mọi kết nối ChatGPT với trang này','Quay lại EWC'],
        'zh' => ['将 ChatGPT 连接到此 EWC 网站','访问权限有效期为 24 小时。通过 ChatGPT 修改内容仍需另行确认。','允许编辑','允许','取消','撤销此网站的所有 ChatGPT 连接','返回 EWC'],
    ];
    if (!isset($translations[$lang])) $lang = 'en';
    $text = $translations[$lang];
    $escape = static function (string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); };
    $form = '<form method="post" action="' . $escape($adminUrl) . '?chatgpt-connect=1"><input type="hidden" name="csrf" value="' . $escape($csrf) . '">';
    echo '<!doctype html><html lang="' . $lang . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $text[0] . '</title><h1>' . $text[0] . '</h1>';
    if (($pending['expires'] ?? 0) > time()) {
        echo '<p>' . $text[1] . '</p><p>' . $escape((string)parse_url($callback, PHP_URL_HOST)) . '</p>' . $form . '<label><input type="checkbox" name="access" value="write"> ' . $text[2] . '</label><p><button name="chatgpt_action" value="approve">' . $text[3] . '</button> <button name="chatgpt_action" value="deny">' . $text[4] . '</button></form>';
    }
    echo $form . '<p><button name="chatgpt_action" value="revoke">' . $text[5] . '</button></form><p><a href="' . $escape($adminUrl) . '">' . $text[6] . '</a>';
    exit;
}
