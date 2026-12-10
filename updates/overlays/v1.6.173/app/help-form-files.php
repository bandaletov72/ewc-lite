<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}

return [
    'ru' => ['Файл', 'Поле «Файл» позволяет приложить до пяти файлов на заявку. Вложения доступны в сообщении в админке.'],
    'en' => ['File', 'The File field accepts up to five files per submission. Download them from the message in the admin panel.'],
    'de' => ['Datei', 'Das Dateifeld erlaubt bis zu fünf Dateien pro Anfrage. Die Anhänge lassen sich in der Nachricht im Adminbereich herunterladen.'],
    'es' => ['Archivo', 'El campo Archivo admite hasta cinco archivos por envío. Descárguelos desde el mensaje en el panel de administración.'],
    'fr' => ['Fichier', 'Le champ Fichier accepte jusqu’à cinq fichiers par envoi. Téléchargez-les depuis le message dans l’administration.'],
    'it' => ['File', 'Il campo File accetta fino a cinque file per invio. Scaricali dal messaggio nel pannello di amministrazione.'],
    'ja' => ['ファイル', 'ファイル欄では、1回の送信で最大5件を添付できます。管理画面のメッセージからダウンロードできます。'],
    'ko' => ['파일', '파일 필드는 제출당 최대 5개를 첨부할 수 있습니다. 관리자 패널의 메시지에서 다운로드할 수 있습니다.'],
    'pt' => ['Ficheiro', 'O campo Ficheiro aceita até cinco ficheiros por envio. Descarregue-os na mensagem no painel de administração.'],
    'uk' => ['Файл', 'Поле «Файл» дає змогу додати до п’яти файлів на заявку. Вкладення можна завантажити з повідомлення в адмінпанелі.'],
    'vi' => ['Tệp', 'Trường Tệp cho phép đính kèm tối đa năm tệp mỗi lần gửi. Tải tệp xuống từ tin nhắn trong trang quản trị.'],
    'zh' => ['文件', '文件字段支持每次提交最多五个附件，可在管理后台的消息中下载。'],
];
