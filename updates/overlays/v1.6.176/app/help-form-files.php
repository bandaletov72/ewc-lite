<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}

return [
    'ru' => ['Файл', 'Поле «Файл» позволяет приложить до пяти файлов на заявку. Вложения доступны в сообщении в админке. Кнопка выбора файлов использует акцентный цвет темы сайта. В письмах у вложений сохраняются расширения файлов.'],
    'en' => ['File', 'The File field accepts up to five files per submission. Download them from the message in the admin panel. The file picker button uses the site theme’s accent color. Email attachments keep their file extensions.'],
    'de' => ['Datei', 'Das Dateifeld erlaubt bis zu fünf Dateien pro Anfrage. Die Anhänge lassen sich in der Nachricht im Adminbereich herunterladen. Die Schaltfläche zur Dateiauswahl übernimmt die Akzentfarbe des Website-Themas. E-Mail-Anhänge behalten ihre Dateiendungen.'],
    'es' => ['Archivo', 'El campo Archivo admite hasta cinco archivos por envío. Descárguelos desde el mensaje en el panel de administración. El botón de selección de archivos usa el color de acento del tema del sitio. Los archivos adjuntos al correo conservan sus extensiones.'],
    'fr' => ['Fichier', 'Le champ Fichier accepte jusqu’à cinq fichiers par envoi. Téléchargez-les depuis le message dans l’administration. Le bouton de sélection des fichiers reprend la couleur d’accent du thème du site. Les pièces jointes aux e-mails conservent leurs extensions.'],
    'it' => ['File', 'Il campo File accetta fino a cinque file per invio. Scaricali dal messaggio nel pannello di amministrazione. Il pulsante di selezione dei file usa il colore di accento del tema del sito. Gli allegati delle email mantengono le estensioni dei file.'],
    'ja' => ['ファイル', 'ファイル欄では、1回の送信で最大5件を添付できます。管理画面のメッセージからダウンロードできます。 ファイル選択ボタンには、サイトテーマのアクセントカラーが適用されます。 メールの添付ファイルには元の拡張子が保持されます。'],
    'ko' => ['파일', '파일 필드는 제출당 최대 5개를 첨부할 수 있습니다. 관리자 패널의 메시지에서 다운로드할 수 있습니다. 파일 선택 버튼은 사이트 테마의 강조 색상을 사용합니다. 이메일 첨부 파일은 원래 파일 확장자를 유지합니다.'],
    'pt' => ['Ficheiro', 'O campo Ficheiro aceita até cinco ficheiros por envio. Descarregue-os na mensagem no painel de administração. O botão de seleção de ficheiros usa a cor de destaque do tema do site. Os anexos de email mantêm as extensões dos ficheiros.'],
    'uk' => ['Файл', 'Поле «Файл» дає змогу додати до п’яти файлів на заявку. Вкладення можна завантажити з повідомлення в адмінпанелі. Кнопка вибору файлів використовує акцентний колір теми сайту. У листах вкладення зберігають розширення файлів.'],
    'vi' => ['Tệp', 'Trường Tệp cho phép đính kèm tối đa năm tệp mỗi lần gửi. Tải tệp xuống từ tin nhắn trong trang quản trị. Nút chọn tệp sử dụng màu nhấn của giao diện trang web. Tệp đính kèm trong email giữ nguyên phần mở rộng.'],
    'zh' => ['文件', '文件字段支持每次提交最多五个附件，可在管理后台的消息中下载。 文件选择按钮使用网站主题的强调色。 电子邮件附件会保留原始文件扩展名。'],
];
