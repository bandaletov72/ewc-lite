<?php
/* Standalone legacy-site bootstrap. It never overwrites the old site. */
function ewc_migrator_key() { return <<<PEM
-----BEGIN PUBLIC KEY-----
MIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEAuBb3Wz7EaCTvv5t4YzJO
dxUqBfXojrm0Z+s6w1ZqRWehkkNMEQN2HwBeRGkp90ITyTeNJKSyiyRXaGQCINSW
7D/LYCbT7fFuNBhbhv3eIIl+s1iJxYtZCmNL6vIviZWU6tDYp+B3sIpSAUkGpRH9
fNXD6tJt/+yyNZRRVMCHPSkHH7GspPUunbTOrQsBGI5e5CzT/ZwXGahqsv/jSZIp
ZyZK9/Ue4b9YjyPoI9wbbFYgDjhACLD1pyrCP/ymA052ltyWJUXSRrcKVB8R0KK9
YO0k1XP0f5uXZTE6yXfhYVm4F5wUkkW6SakE2C7cAJeeXEREexVA3OpkeO/1s55+
Gt2R+5ijJe0OiHCK2XMQbu9dbkICTmHZQVteWpf4YyPacBcMtj0sHw8B0YYkrSCe
RJStEL/Wmt2dNKm1DSEmcLnRlbfNF6+YHLGpKtNOFUwZLu47wMwPlrIzzqTL090F
LdZyff7naZbWNjNzo7BXin/VEL8LsD3wJ1HRDU3hVG+fAgMBAAE=
-----END PUBLIC KEY-----
PEM;
}

function ewc_migrator_verify($bytes,$signature,$key) {
    return is_string($bytes)&&is_string($signature)&&function_exists('openssl_verify')&&@openssl_verify($bytes,$signature,$key,OPENSSL_ALGO_SHA256)===1;
}
function ewc_migrator_norm($path) { return rtrim(str_replace('\\','/',strtolower($path)),'/').'/'; }

/** Save the original server rules outside the web root, without exposing their contents. */
function ewc_migrator_capture_htaccess($root,$workspace) {
    $rootReal=realpath($root);$workspaceReal=realpath($workspace);
    if(!$rootReal||!$workspaceReal||!is_dir($workspaceReal)||is_link($root)||is_link($workspace))throw new RuntimeException('Не удалось защитить резервную копию правил сервера.');
    $source=$rootReal.'/.htaccess';$target=$workspaceReal.'/.source-htaccess.php';
    if(is_link($source)||is_link($target)||file_exists($target))throw new RuntimeException('Небезопасный путь к .htaccess.');
    $exists=file_exists($source);$bytes='';
    if($exists){if(!is_file($source)||filesize($source)>1048576)throw new RuntimeException('Не удалось прочитать .htaccess.');$bytes=file_get_contents($source);if(!is_string($bytes))throw new RuntimeException('Не удалось прочитать .htaccess.');}
    $hash=hash('sha256',$bytes);$header="<?php http_response_code(404); exit; __halt_compiler();\n";
    $record=$header.json_encode(['present'=>$exists,'sha256'=>$hash,'bytes'=>base64_encode($bytes)],JSON_UNESCAPED_SLASHES);
    $handle=@fopen($target,'xb');if(!$handle)throw new RuntimeException('Не удалось сохранить резервную копию .htaccess.');
    try{if(fwrite($handle,$record)!==strlen($record)||!fflush($handle))throw new RuntimeException('Не удалось сохранить резервную копию .htaccess.');}finally{fclose($handle);}
    @chmod($target,0600);
    if(!is_file($target)||file_get_contents($target)!==$record)throw new RuntimeException('Не удалось проверить резервную копию .htaccess.');
    if($exists&&(!is_file($source)||!hash_equals($hash,(string)hash_file('sha256',$source))))throw new RuntimeException('Правила сервера изменились во время сохранения.');
    if(!$exists&&file_exists($source))throw new RuntimeException('Правила сервера изменились во время сохранения.');
    return ['present'=>$exists,'sha256'=>$hash];
}

function ewc_migrator_verify_htaccess($root,$workspace) {
    $rootReal=realpath($root);$workspaceReal=realpath($workspace);
    if(!$rootReal||!$workspaceReal||is_link($root)||is_link($workspace))throw new RuntimeException('Резервная копия правил сервера недоступна.');
    $target=$workspaceReal.'/.source-htaccess.php';$source=$rootReal.'/.htaccess';
    if(is_link($target)||is_link($source)||!is_file($target)||filesize($target)>1500000)throw new RuntimeException('Резервная копия правил сервера недоступна.');
    $header="<?php http_response_code(404); exit; __halt_compiler();\n";$raw=file_get_contents($target);
    $saved=is_string($raw)&&strpos($raw,$header)===0?json_decode(substr($raw,strlen($header)),true):null;
    if(!is_array($saved)||!is_bool($saved['present']??null)||!is_string($saved['sha256']??null)||!preg_match('/\A[a-f0-9]{64}\z/',$saved['sha256']))throw new RuntimeException('Резервная копия правил сервера повреждена.');
    $bytes=base64_decode($saved['bytes']??'',true);
    if(!is_string($bytes)||!hash_equals($saved['sha256'],hash('sha256',$bytes)))throw new RuntimeException('Резервная копия правил сервера повреждена.');
    if($saved['present']){if(!is_file($source)||!hash_equals($saved['sha256'],(string)hash_file('sha256',$source)))throw new RuntimeException('Файл .htaccess изменился. Повторите подготовку.');}
    elseif(file_exists($source))throw new RuntimeException('Файл .htaccess появился после подготовки. Повторите подготовку.');
    return true;
}

/** Choose a supported browser language; English is the fallback. */
function ewc_migrator_language($requested, $saved, $accept) {
    $supported=array('en','ru','de','es','fr','ja','ko','pt','uk','vi','zh');
    foreach(array($requested,$saved) as $choice)if(is_string($choice)&&in_array($choice,$supported,true))return $choice;
    $ranked=array();$sequence=0;
    foreach(explode(',',substr((string)$accept,0,4096)) as $item){
        if(!preg_match('/^\s*([a-z]{2})(?:-[a-z0-9]{1,8})*(?:\s*;\s*q=(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?\s*$/i',$item,$match))continue;
        $language=strtolower($match[1]);$quality=isset($match[2])?(float)$match[2]:1.0;
        if($quality<=0||!in_array($language,$supported,true))continue;
        $ranked[]=array('language'=>$language,'quality'=>$quality,'sequence'=>$sequence++);
    }
    usort($ranked,static function($a,$b){$q=$b['quality']<=>$a['quality'];return $q!==0?$q:$a['sequence']<=>$b['sequence'];});
    return $ranked?$ranked[0]['language']:'en';
}

function ewc_migrator_strings($language) {
    $keys=array('language','title','access_help','access','login','found','not_found','separate','download','settings','users','prepare','undo','prepare_copy','pages','public_pages','warnings','accept','apply');
    $rows=array(
        'en'=>array('Language','Migrate to EWC','Open migrator-access.php in your server file manager and enter its code. It is valid for two hours.','Access code','Sign in','Old EWC detected','Old EWC not detected','Preparation is separate from the current site.','Download signed EWC','Transfer matching settings','Transfer users','Check and prepare','Undo transfer to the separate installation','Prepare a copy for switching','Pages','Public pages','Warnings','Continue with warnings','Write data to the separate installation'),
        'ru'=>array('Язык','Миграция в новую EWC','Открой файл migrator-access.php через файловый менеджер сервера и введи код. Он действует два часа.','Код доступа','Войти','Старая EWC обнаружена','Старая EWC не обнаружена','Подготовка выполняется отдельно от текущего сайта.','Загрузить подписанную EWC','Перенести подходящие настройки','Перенести пользователей','Проверить и подготовить','Отменить перенос в отдельную установку','Подготовить копию для переключения','Страниц','Страниц public','Предупреждений','Продолжить с предупреждениями','Записать данные в отдельную установку'),
        'de'=>array('Sprache','Migration zu EWC','Öffne migrator-access.php im Dateimanager des Servers und gib den zwei Stunden gültigen Code ein.','Zugangscode','Anmelden','Altes EWC erkannt','Altes EWC nicht erkannt','Die Vorbereitung erfolgt getrennt von der aktuellen Website.','Signiertes EWC herunterladen','Passende Einstellungen übertragen','Benutzer übertragen','Prüfen und vorbereiten','Übertragung in die separate Installation rückgängig machen','Kopie für die Umstellung vorbereiten','Seiten','Public-Seiten','Warnungen','Trotz Warnungen fortfahren','Daten in die separate Installation schreiben'),
        'es'=>array('Idioma','Migración a EWC','Abre migrator-access.php en el administrador de archivos del servidor e introduce el código válido durante dos horas.','Código de acceso','Entrar','EWC antiguo detectado','EWC antiguo no detectado','La preparación se realiza por separado del sitio actual.','Descargar EWC firmado','Transferir ajustes compatibles','Transferir usuarios','Comprobar y preparar','Deshacer la transferencia a la instalación separada','Preparar copia para el cambio','Páginas','Páginas public','Advertencias','Continuar con advertencias','Escribir datos en la instalación separada'),
        'fr'=>array('Langue','Migration vers EWC','Ouvrez migrator-access.php dans le gestionnaire de fichiers du serveur et saisissez le code valable deux heures.','Code d’accès','Se connecter','Ancien EWC détecté','Ancien EWC non détecté','La préparation est séparée du site actuel.','Télécharger EWC signé','Transférer les réglages compatibles','Transférer les utilisateurs','Vérifier et préparer','Annuler le transfert dans l’installation séparée','Préparer une copie pour la bascule','Pages','Pages public','Avertissements','Continuer avec les avertissements','Écrire les données dans l’installation séparée'),
        'ja'=>array('言語','EWC への移行','サーバーのファイルマネージャーで migrator-access.php を開き、2時間有効なコードを入力してください。','アクセスコード','ログイン','旧 EWC を検出','旧 EWC が見つかりません','現在のサイトとは別に準備します。','署名済み EWC をダウンロード','対応する設定を移行','ユーザーを移行','確認して準備','別のインストールへの移行を取り消す','切り替え用コピーを準備','ページ','public ページ','警告','警告を確認して続行','別のインストールにデータを書き込む'),
        'ko'=>array('언어','EWC로 이전','서버 파일 관리자에서 migrator-access.php를 열고 두 시간 동안 유효한 코드를 입력하세요.','접근 코드','로그인','이전 EWC 감지됨','이전 EWC를 찾을 수 없음','현재 사이트와 별도로 준비합니다.','서명된 EWC 다운로드','호환 설정 이전','사용자 이전','확인 및 준비','별도 설치로의 이전 취소','전환할 복사본 준비','페이지','public 페이지','경고','경고를 확인하고 계속','별도 설치에 데이터 기록'),
        'pt'=>array('Idioma','Migração para EWC','Abra migrator-access.php no gestor de ficheiros do servidor e introduza o código válido por duas horas.','Código de acesso','Entrar','EWC antigo detetado','EWC antigo não detetado','A preparação é separada do site atual.','Descarregar EWC assinado','Transferir definições compatíveis','Transferir utilizadores','Verificar e preparar','Anular transferência para a instalação separada','Preparar cópia para a mudança','Páginas','Páginas public','Avisos','Continuar com avisos','Gravar dados na instalação separada'),
        'uk'=>array('Мова','Міграція на EWC','Відкрий файл migrator-access.php у файловому менеджері сервера та введи код. Він діє дві години.','Код доступу','Увійти','Стару EWC знайдено','Стару EWC не знайдено','Підготовка виконується окремо від поточного сайту.','Завантажити підписану EWC','Перенести відповідні налаштування','Перенести користувачів','Перевірити та підготувати','Скасувати перенесення в окрему установку','Підготувати копію для перемикання','Сторінок','Сторінок public','Попереджень','Продовжити з попередженнями','Записати дані в окрему установку'),
        'vi'=>array('Ngôn ngữ','Chuyển sang EWC','Mở migrator-access.php trong trình quản lý tệp của máy chủ và nhập mã có hiệu lực trong hai giờ.','Mã truy cập','Đăng nhập','Đã tìm thấy EWC cũ','Không tìm thấy EWC cũ','Quá trình chuẩn bị tách biệt với trang hiện tại.','Tải EWC có chữ ký','Chuyển cài đặt phù hợp','Chuyển người dùng','Kiểm tra và chuẩn bị','Hoàn tác chuyển sang bản cài đặt riêng','Chuẩn bị bản sao để chuyển đổi','Trang','Trang public','Cảnh báo','Tiếp tục với cảnh báo','Ghi dữ liệu vào bản cài đặt riêng'),
        'zh'=>array('语言','迁移到 EWC','在服务器文件管理器中打开 migrator-access.php，输入两小时内有效的代码。','访问代码','登录','已检测到旧版 EWC','未检测到旧版 EWC','准备过程与当前网站隔离。','下载已签名的 EWC','迁移适用设置','迁移用户','检查并准备','撤销向独立安装的迁移','准备切换副本','页面','public 页面','警告','继续并接受警告','将数据写入独立安装')
    );
    return array_combine($keys,$rows[$language]??$rows['en']);
}

function ewc_migrator_report_strings($language) {
    $keys=['missing','accounts','products','texts','php_warning','iblock_warning','data_warning','paths','loaded','prepared','written','copy_ready','rules_warning','rolled_back','problem','details'];
    $rows=[
        'en'=>['Missing files','User warnings','Products to review','Unmatched texts','Legacy PHP inserts require review and are not executed automatically.','Some legacy infoblock components require review.','Some infoblock data or column settings are missing.','Missing files (first 100)','The signed release was verified and prepared separately from the old site.','Data prepared. The old site was not changed.','Data written to the separate installation. The old site has not been switched.','The switch copy is prepared and checked. The active site was not changed.','Existing .htaccess rules require review before switching.','Transfer to the separate installation was undone. The old site was not changed.','The operation failed.','Technical details'],
        'ru'=>['Отсутствует файлов','Замечаний по пользователям','Товаров для проверки','Несопоставленных текстов','Старые PHP-вставки не выполняются автоматически и требуют проверки.','Некоторые старые компоненты инфоблоков требуют проверки.','Для некоторых инфоблоков отсутствуют данные или настройки столбцов.','Отсутствующие файлы (первые 100)','Подписанный выпуск проверен и подготовлен отдельно от старого сайта.','Данные подготовлены. Старый сайт не изменён.','Данные записаны в отдельную установку. Переключение старого сайта пока не выполнено.','Копия для переключения подготовлена и проверена. Действующий сайт не изменён.','Существующие правила .htaccess требуют проверки перед переключением.','Перенос в отдельную установку отменён. Старый сайт не изменён.','Не удалось выполнить операцию.','Технические подробности'],
        'de'=>['Fehlende Dateien','Benutzerhinweise','Zu prüfende Produkte','Nicht zugeordnete Texte','Alte PHP-Einfügungen werden nicht automatisch ausgeführt und müssen geprüft werden.','Einige alte Infoblock-Komponenten müssen geprüft werden.','Für einige Infoblöcke fehlen Daten oder Spalteneinstellungen.','Fehlende Dateien (erste 100)','Die signierte Version wurde getrennt von der alten Website vorbereitet.','Daten vorbereitet. Die alte Website wurde nicht geändert.','Daten in die separate Installation geschrieben. Die alte Website wurde nicht umgestellt.','Die Kopie für die Umstellung ist vorbereitet. Die aktive Website wurde nicht geändert.','Vorhandene .htaccess-Regeln müssen vor der Umstellung geprüft werden.','Die Übertragung in die separate Installation wurde rückgängig gemacht.','Der Vorgang ist fehlgeschlagen.','Technische Details'],
        'es'=>['Archivos ausentes','Avisos de usuarios','Productos por revisar','Textos sin correspondencia','El código PHP antiguo requiere revisión y no se ejecuta automáticamente.','Algunos componentes antiguos requieren revisión.','Faltan datos o ajustes de columnas de algunos bloques.','Archivos ausentes (primeros 100)','La versión firmada se preparó por separado del sitio antiguo.','Datos preparados. El sitio antiguo no cambió.','Datos escritos en la instalación separada. El sitio antiguo no se ha cambiado.','La copia para el cambio está preparada. El sitio activo no cambió.','Las reglas .htaccess existentes requieren revisión antes del cambio.','Se deshizo la transferencia a la instalación separada.','La operación falló.','Detalles técnicos'],
        'fr'=>['Fichiers manquants','Remarques sur les utilisateurs','Produits à vérifier','Textes non associés','Les insertions PHP anciennes doivent être vérifiées et ne sont pas exécutées automatiquement.','Certains anciens composants doivent être vérifiés.','Des données ou réglages de colonnes sont manquants.','Fichiers manquants (100 premiers)','La version signée a été préparée séparément de l’ancien site.','Données préparées. L’ancien site n’a pas été modifié.','Données écrites dans l’installation séparée. L’ancien site n’a pas été basculé.','La copie de bascule est prête. Le site actif n’a pas été modifié.','Les règles .htaccess existantes doivent être vérifiées avant la bascule.','Le transfert vers l’installation séparée a été annulé.','L’opération a échoué.','Détails techniques'],
        'ja'=>['不足ファイル','ユーザーの警告','確認が必要な商品','対応付けられていないテキスト','旧 PHP は自動実行されず確認が必要です。','一部の旧インフォブロックは確認が必要です。','一部のデータまたは列設定がありません。','不足ファイル（先頭100件）','署名済み版を旧サイトとは別に準備しました。','データを準備しました。旧サイトは変更されていません。','別のインストールに書き込みました。旧サイトは切り替えていません。','切り替え用コピーを準備しました。稼働中のサイトは変更されていません。','切り替え前に既存の .htaccess を確認してください。','別のインストールへの移行を取り消しました。','処理に失敗しました。','技術的な詳細'],
        'ko'=>['누락 파일','사용자 경고','확인할 상품','연결되지 않은 텍스트','기존 PHP 삽입은 자동 실행되지 않으며 확인이 필요합니다.','일부 기존 인포블록을 확인해야 합니다.','일부 데이터 또는 열 설정이 없습니다.','누락 파일(처음 100개)','서명된 버전을 기존 사이트와 별도로 준비했습니다.','데이터를 준비했습니다. 기존 사이트는 변경되지 않았습니다.','별도 설치에 데이터를 기록했습니다. 기존 사이트는 전환되지 않았습니다.','전환용 복사본을 준비했습니다. 운영 사이트는 변경되지 않았습니다.','전환 전에 기존 .htaccess 규칙을 확인해야 합니다.','별도 설치로의 이전을 취소했습니다.','작업에 실패했습니다.','기술 세부 정보'],
        'pt'=>['Ficheiros em falta','Avisos de utilizadores','Produtos a rever','Textos sem correspondência','As inserções PHP antigas exigem revisão e não são executadas automaticamente.','Alguns componentes antigos exigem revisão.','Faltam dados ou definições de colunas.','Ficheiros em falta (primeiros 100)','A versão assinada foi preparada separadamente do site antigo.','Dados preparados. O site antigo não foi alterado.','Dados gravados na instalação separada. O site antigo não foi mudado.','A cópia para mudança está preparada. O site ativo não foi alterado.','As regras .htaccess existentes exigem revisão antes da mudança.','A transferência para a instalação separada foi anulada.','A operação falhou.','Detalhes técnicos'],
        'uk'=>['Відсутніх файлів','Зауважень щодо користувачів','Товарів для перевірки','Незіставлених текстів','Старі PHP-вставки не виконуються автоматично та потребують перевірки.','Деякі старі компоненти інфоблоків потребують перевірки.','Для деяких інфоблоків відсутні дані або налаштування стовпців.','Відсутні файли (перші 100)','Підписаний випуск перевірено та підготовлено окремо від старого сайту.','Дані підготовлено. Старий сайт не змінено.','Дані записано в окрему установку. Старий сайт ще не перемкнено.','Копію для перемикання підготовлено. Дійсний сайт не змінено.','Наявні правила .htaccess потрібно перевірити перед перемиканням.','Перенесення в окрему установку скасовано.','Не вдалося виконати операцію.','Технічні подробиці'],
        'vi'=>['Tệp bị thiếu','Cảnh báo người dùng','Sản phẩm cần kiểm tra','Văn bản chưa đối chiếu','Mã PHP cũ cần được kiểm tra và không tự động chạy.','Một số thành phần cũ cần được kiểm tra.','Thiếu dữ liệu hoặc cấu hình cột của một số khối.','Tệp bị thiếu (100 tệp đầu)','Bản phát hành có chữ ký đã được chuẩn bị riêng với trang cũ.','Đã chuẩn bị dữ liệu. Trang cũ không thay đổi.','Đã ghi dữ liệu vào bản cài đặt riêng. Trang cũ chưa được chuyển đổi.','Đã chuẩn bị bản sao để chuyển đổi. Trang đang hoạt động không thay đổi.','Cần kiểm tra quy tắc .htaccess hiện tại trước khi chuyển đổi.','Đã hoàn tác chuyển dữ liệu vào bản cài đặt riêng.','Thao tác thất bại.','Chi tiết kỹ thuật'],
        'zh'=>['缺失文件','用户警告','待检查商品','未匹配文本','旧版 PHP 内容需要检查，不会自动执行。','部分旧信息块组件需要检查。','部分信息块缺少数据或列设置。','缺失文件（前100个）','已验证签名版本并在旧网站之外准备完成。','数据已准备，旧网站未更改。','数据已写入独立安装，旧网站尚未切换。','切换副本已准备完成，当前网站未更改。','切换前需要检查现有 .htaccess 规则。','已撤销向独立安装的数据迁移。','操作失败。','技术详情']
    ];
    return array_combine($keys,$rows[$language]??$rows['en']);
}

/** Standalone applications and certificate files that retain their original URLs. */
function ewc_migrator_preserved_names() {
    return ['ewc-lite','.well-known','ewc-mcp','ewc-gateway','demo','ewc-lite-media'];
}

/** Detect changes to source records or selected assets between preview and apply. */
function ewc_migrator_source_fingerprint($root, $includeUsers, $assets = array()) {
    $root = realpath($root);
    if (!$root || is_link($root)) throw new RuntimeException('Исходный сайт недоступен.');
    $paths = array('.htaccess', 'index.php', 'modules/user_migrate.php', 'admin/db_rus/content', 'admin/db_rus/db_index.txt', 'admin/db_rus/catid.txt', 'admin/db_rus/raz.inc',
        'public', 'iblocks/data', 'chart', 'config.inc', 'templates/lang.inc', 'templates/config.inc', 'templates/1/config.inc', 'templates/1/rus');
    $paths = array_merge($paths, ewc_migrator_preserved_names());
    if ($includeUsers) $paths = array_merge($paths, array('admin/userstat', 'admin/db/users.txt', 'admin/db/tmp_users.txt'));
    foreach ($assets as $asset) {
        if (!is_string($asset)) throw new RuntimeException('Недопустимый путь исходного файла.');
        $asset = ltrim($asset, '/');
        if ($asset === '' || preg_match('~(?:\A|/)\.{1,2}(?:/|\z)|[\\\\:\x00-\x1f]~', $asset)) throw new RuntimeException('Недопустимый путь исходного файла.');
        $paths[] = $asset;
    }
    $entries = array();
    foreach (array_unique($paths) as $relative) {
        $file = $root; foreach (explode('/', $relative) as $part) { $file .= DIRECTORY_SEPARATOR . $part; if (is_link($file)) throw new RuntimeException('Символические ссылки в исходных данных требуют проверки.'); }
        if (!file_exists($file)) { $entries[$relative] = 'missing'; continue; }
        if (is_file($file)) { $hash = hash_file('sha256', $file); if (!is_string($hash)) throw new RuntimeException('Не удалось проверить исходный файл.'); $entries[$relative] = $hash; continue; }
        if (!is_dir($file)) throw new RuntimeException('Недопустимый исходный файл.');
        $entries[$relative.'/'] = 'directory';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($file, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $entry) {
            if ($entry->isLink()) throw new RuntimeException('Символические ссылки в исходных данных требуют проверки.');
            $name = str_replace('\\', '/', substr($entry->getPathname(), strlen($root) + 1));
            if ($entry->isDir()) $entries[$name.'/'] = 'directory';
            elseif ($entry->isFile()) { $hash = hash_file('sha256', $entry->getPathname()); if (!is_string($hash)) throw new RuntimeException('Не удалось проверить исходный файл.'); $entries[$name] = $hash; }
            else throw new RuntimeException('Недопустимый исходный файл.');
            if (count($entries) > 100000) throw new RuntimeException('Слишком много исходных файлов для проверки.');
        }
    }
    ksort($entries, SORT_STRING); $hash = hash_init('sha256');
    foreach ($entries as $path=>$value) hash_update($hash, $path . "\0" . $value . "\0");
    return hash_final($hash);
}

/** Extract a verified full distribution only into a new, private directory. */
function ewc_migrator_extract($bytes,$destination) {
    if(!class_exists('ZipArchive')||!is_dir($destination)||is_link($destination))throw new RuntimeException('Нужен новый пустой каталог для установки.');
    $entries=array_values(array_diff(scandir($destination),['.','..']));
    if($entries&&($entries!==['.source-htaccess.php']||is_link($destination.'/.source-htaccess.php')||!is_file($destination.'/.source-htaccess.php')))throw new RuntimeException('Нужен новый пустой каталог для установки.');
    $archive=$destination.'/distribution.zip';$stream=fopen($archive,'xb');if(!$stream)throw new RuntimeException('Не удалось подготовить архив.');
    if(fwrite($stream,$bytes)!==strlen($bytes)){fclose($stream);throw new RuntimeException('Не удалось записать архив.');}fclose($stream);@chmod($archive,0600);
    $zip=new ZipArchive();if($zip->open($archive,ZipArchive::CHECKCONS)!==true)throw new RuntimeException('Не удалось открыть архив.');
    $seen=array();$total=0;
    try {
        if($zip->numFiles>100000)throw new RuntimeException('В архиве слишком много файлов.');
        for($i=0;$i<$zip->numFiles;$i++){
            $stat=$zip->statIndex($i);$name=isset($stat['name'])?$stat['name']:'';
            if(!is_string($name)||strlen($name)>2000||!preg_match('~\Aphp-site/(?:[^/]+/)*[^/]*\z~',$name)||preg_match('~(?:\A|/)\.{1,2}(?:/|\z)|[\\\\:\x00-\x1f\x7f]~',$name))throw new RuntimeException('Недопустимый путь в архиве.');
            foreach(explode('/',rtrim($name,'/')) as $part)if($part===''||preg_match('/[. ]\z|[<>|?*]/',$part))throw new RuntimeException('Недопустимое имя в архиве.');
            $canonical=strtolower(rtrim($name,'/'));if(isset($seen[$canonical]))throw new RuntimeException('Повторяющийся путь в архиве.');$seen[$canonical]=true;
            if(method_exists($zip,'getExternalAttributesIndex')){$system=0;$attributes=0;if($zip->getExternalAttributesIndex($i,$system,$attributes)&&$system===3&&(($attributes>>16)&0170000)===0120000)throw new RuntimeException('Ссылки в архиве запрещены.');}
            $size=isset($stat['size'])?(int)$stat['size']:-1;if($size<0||$size>33554432||($total+=$size)>268435456)throw new RuntimeException('Архив превышает допустимый размер.');
        }
        for($i=0;$i<$zip->numFiles;$i++){
            $name=$zip->getNameIndex($i);$target=$destination.'/'.$name;
            if(substr($name,-1)==='/'){if(!is_dir($target)&&!mkdir($target,0700,true))throw new RuntimeException('Не удалось создать каталог.');continue;}
            $parent=dirname($target);if(!is_dir($parent)&&!mkdir($parent,0700,true))throw new RuntimeException('Не удалось создать каталог.');
            $data=$zip->getFromIndex($i);if(!is_string($data)||file_exists($target)||file_put_contents($target,$data,LOCK_EX)!==strlen($data))throw new RuntimeException('Не удалось распаковать файл.');@chmod($target,0600);
        }
    } catch(Exception $error) { $zip->close(); throw $error; }
    catch(Throwable $error) { $zip->close(); throw $error; }
    $zip->close();
    if(!is_file($destination.'/php-site/app/site.php')||!is_file($destination.'/php-site/admin/files.php'))throw new RuntimeException('В архиве нет полной установки EWC.');
    return $destination.'/php-site';
}

function ewc_migrator_download_length($headers,$limit) {
    $size=null;
    foreach(is_array($headers)?$headers:array() as $header){if(!is_string($header))continue;if(preg_match('~^HTTP/\S+\s+\d+~i',$header))$size=null;elseif(preg_match('/^Content-Length:\s*(\d+)\s*$/i',$header,$m))$size=(float)$m[1];}
    if($size!==null&&$size>$limit)throw new RuntimeException('Размер загрузки превышен.');
    return $size;
}

function ewc_migrator_download($url,$limit,$progress=null) {
    if(strpos($url,'https://')!==0)throw new RuntimeException('Загрузка разрешена только по HTTPS.');
    $context=stream_context_create(array('http'=>array('timeout'=>45,'header'=>"User-Agent: EWC-Migrator\r\nAccept: application/vnd.github+json\r\n"),'ssl'=>array('verify_peer'=>true,'verify_peer_name'=>true)));
    $stream=@fopen($url,'rb',false,$context);if(!$stream)throw new RuntimeException('Не удалось загрузить выпуск с GitHub.');
    $meta=stream_get_meta_data($stream);
    try{$size=ewc_migrator_download_length($meta['wrapper_data']??null,$limit);}catch(Throwable $error){fclose($stream);throw $error;}
    $data='';if(is_callable($progress))$progress(0,$size);
    while(!feof($stream)){$chunk=fread($stream,65536);$meta=stream_get_meta_data($stream);if($chunk===false||!empty($meta['timed_out'])||($chunk===''&&!feof($stream))){fclose($stream);throw new RuntimeException('Ошибка загрузки.');}$data.=$chunk;if(strlen($data)>$limit){fclose($stream);throw new RuntimeException('Размер загрузки превышен.');}if(is_callable($progress))$progress(strlen($data),$size);}fclose($stream);return $data;
}

/** Confirm the legacy entry point actually stops serving requests before switching. */
function ewc_migrator_probe_pause($server,$id) {
    if(!is_array($server)||!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/',$id))return false;
    $host=strtolower((string)($server['HTTP_HOST']??''));$name=strtolower((string)($server['SERVER_NAME']??''));
    if(!preg_match('/\A[a-z0-9.-]+(?::[0-9]{1,5})?\z/',$host)||!preg_match('/\A[a-z0-9.-]+\z/',$name)||preg_replace('/:\d+\z/','',$host)!==$name)return false;
    $local=in_array((string)($server['REMOTE_ADDR']??''),['127.0.0.1','::1'],true);$secure=!empty($server['HTTPS'])&&$server['HTTPS']!=='off';if(!$secure&&!$local)return false;
    $context=stream_context_create(['http'=>['timeout'=>8,'ignore_errors'=>true,'follow_location'=>0,'header'=>"User-Agent: Mozilla/5.0\r\nCache-Control: no-cache\r\nConnection: close\r\n"],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
    $http_response_header=[];$body=@file_get_contents(($secure?'https://':'http://').$host.'/index.php?ewc_pause='.$id,false,$context,0,1024);
    return is_string($body)&&hash_equals($id,$body)&&isset($http_response_header[0])&&preg_match('~\AHTTP/\S+\s+503(?:\s|\z)~i',$http_response_header[0])===1;
}

/** Verify that the newly promoted site, rather than a cached or redirected page, answers over HTTP. */
function ewc_migrator_probe_site($server,$id) {
    if(!is_array($server)||!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/',$id))return false;
    $host=strtolower((string)($server['HTTP_HOST']??''));$serverName=strtolower((string)($server['SERVER_NAME']??''));
    if(!preg_match('/\A[a-z0-9.-]+(?::[0-9]{1,5})?\z/',$host)||!preg_match('/\A[a-z0-9.-]+\z/',$serverName)||preg_replace('/:\d+\z/','',$host)!==$serverName)return false;
    $local=in_array((string)($server['REMOTE_ADDR']??''),['127.0.0.1','::1'],true);
    $secure=!empty($server['HTTPS'])&&$server['HTTPS']!=='off';if(!$secure&&!$local)return false;
    $base=($secure?'https://':'http://').$host;$context=stream_context_create(['http'=>['timeout'=>8,'ignore_errors'=>true,'follow_location'=>0,'header'=>"User-Agent: Mozilla/5.0\r\nCache-Control: no-cache\r\nConnection: close\r\n"],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
    $http_response_header=[];$health=@file_get_contents($base.'/ewc-migration-health-'.$id.'.php',false,$context,0,1024);
    if(!is_string($health)||!hash_equals($id,$health)||!isset($http_response_header[0])||!preg_match('~\AHTTP/\S+\s+200(?:\s|\z)~i',$http_response_header[0]))return false;
    $http_response_header=[];$home=@file_get_contents($base.'/',false,$context,0,262144);
    if(!is_string($home)||stripos($home,'<html')===false||!isset($http_response_header[0])||preg_match('~\AHTTP/\S+\s+200(?:\s|\z)~i',$http_response_header[0])!==1)return false;
    $http_response_header=[];$css=@file_get_contents($base.'/templates/css/site.css',false,$context,0,1024);
    return is_string($css)&&$css!==''&&stripos($css,'<html')===false&&isset($http_response_header[0])&&preg_match('~\AHTTP/\S+\s+200(?:\s|\z)~i',$http_response_header[0])===1;
}

if(defined('EWC_MIGRATOR_LIBRARY_ONLY')&&EWC_MIGRATOR_LIBRARY_ONLY)return;
if(version_compare(PHP_VERSION,'7.2.0','<')){header('HTTP/1.1 503 Service Unavailable');exit('Для миграции необходим PHP 7.2 или новее. Старый сайт не изменён.');}
$bootstrapLanguage=ewc_migrator_language($_GET['lang']??null,null,$_SERVER['HTTP_ACCEPT_LANGUAGE']??'');
$bootstrapLabels=[
    'en'=>['Open the migrator over HTTPS.','OpenSSL, ZIP and iconv are required.','Access file unavailable.','Could not create the access file.','Access expired. Delete migrator-access.php and reopen the migrator.'],
    'ru'=>['Откройте мигратор по HTTPS.','Для миграции необходимы расширения OpenSSL, ZIP и iconv.','Файл доступа недоступен.','Не удалось создать файл доступа.','Срок доступа истёк. Удалите файл migrator-access.php и откройте мигратор снова.'],
    'de'=>['Öffne den Migrator über HTTPS.','OpenSSL, ZIP und iconv sind erforderlich.','Zugriffsdatei nicht verfügbar.','Zugriffsdatei konnte nicht erstellt werden.','Zugang abgelaufen. Lösche migrator-access.php und öffne den Migrator erneut.'],
    'es'=>['Abre el migrador mediante HTTPS.','Se necesitan OpenSSL, ZIP e iconv.','Archivo de acceso no disponible.','No se pudo crear el archivo de acceso.','El acceso caducó. Elimina migrator-access.php y vuelve a abrir el migrador.'],
    'fr'=>['Ouvrez le migrateur en HTTPS.','OpenSSL, ZIP et iconv sont requis.','Fichier d’accès indisponible.','Impossible de créer le fichier d’accès.','Accès expiré. Supprimez migrator-access.php et rouvrez le migrateur.'],
    'ja'=>['HTTPS で移行ツールを開いてください。','OpenSSL、ZIP、iconv が必要です。','アクセスファイルを利用できません。','アクセスファイルを作成できません。','アクセス期限切れです。migrator-access.php を削除して再度開いてください。'],
    'ko'=>['HTTPS로 마이그레이터를 여세요.','OpenSSL, ZIP, iconv가 필요합니다.','접근 파일을 사용할 수 없습니다.','접근 파일을 만들 수 없습니다.','접근이 만료되었습니다. migrator-access.php를 삭제하고 다시 여세요.'],
    'pt'=>['Abra o migrador por HTTPS.','São necessários OpenSSL, ZIP e iconv.','Ficheiro de acesso indisponível.','Não foi possível criar o ficheiro de acesso.','O acesso expirou. Elimine migrator-access.php e abra o migrador novamente.'],
    'uk'=>['Відкрийте мігратор через HTTPS.','Для міграції потрібні OpenSSL, ZIP та iconv.','Файл доступу недоступний.','Не вдалося створити файл доступу.','Термін доступу минув. Видаліть migrator-access.php та відкрийте мігратор знову.'],
    'vi'=>['Mở trình di chuyển qua HTTPS.','Cần có OpenSSL, ZIP và iconv.','Không thể truy cập tệp truy cập.','Không thể tạo tệp truy cập.','Quyền truy cập đã hết hạn. Xóa migrator-access.php và mở lại trình di chuyển.'],
    'zh'=>['请通过 HTTPS 打开迁移工具。','需要 OpenSSL、ZIP 和 iconv。','无法访问访问文件。','无法创建访问文件。','访问已过期。请删除 migrator-access.php 并重新打开迁移工具。']
];
$bootstrap=$bootstrapLabels[$bootstrapLanguage];
header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
$scriptNonce=base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'nonce-".$scriptNonce."'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$local=isset($_SERVER['REMOTE_ADDR'])&&in_array($_SERVER['REMOTE_ADDR'],array('127.0.0.1','::1'),true);
if(!$local&&(empty($_SERVER['HTTPS'])||$_SERVER['HTTPS']==='off')){http_response_code(403);exit($bootstrap[0]);}
if(!function_exists('openssl_verify')||!class_exists('ZipArchive')||!function_exists('iconv')){http_response_code(503);exit($bootstrap[1]);}
session_set_cookie_params(0,'/','',!$local,true);session_start();
$language=ewc_migrator_language($_GET['lang']??null,$_SESSION['ewc_migration_language']??null,$_SERVER['HTTP_ACCEPT_LANGUAGE']??'');
$_SESSION['ewc_migration_language']=$language;$words=ewc_migrator_strings($language);
$reportWords=ewc_migrator_report_strings($language);
$bootstrap=$bootstrapLabels[$language];
$progressLabels=array('en'=>'Downloading','ru'=>'Загрузка','de'=>'Herunterladen','es'=>'Descargando','fr'=>'Téléchargement','ja'=>'ダウンロード中','ko'=>'다운로드 중','pt'=>'A transferir','uk'=>'Завантаження','vi'=>'Đang tải','zh'=>'正在下载');
$verifyLabels=array('en'=>'Checking signature and preparing files…','ru'=>'Проверка подписи и подготовка файлов…','de'=>'Signatur und Dateien werden geprüft…','es'=>'Comprobando firma y preparando archivos…','fr'=>'Vérification de la signature et préparation des fichiers…','ja'=>'署名を確認しファイルを準備しています…','ko'=>'서명을 확인하고 파일을 준비하는 중…','pt'=>'A verificar a assinatura e preparar ficheiros…','uk'=>'Перевірка підпису та підготовка файлів…','vi'=>'Đang kiểm tra chữ ký và chuẩn bị tệp…','zh'=>'正在检查签名并准备文件…');
$networkLabels=array('en'=>'Download failed. Try again.','ru'=>'Загрузка не удалась. Повтори попытку.','de'=>'Download fehlgeschlagen. Bitte erneut versuchen.','es'=>'No se pudo descargar. Inténtalo de nuevo.','fr'=>'Échec du téléchargement. Réessayez.','ja'=>'ダウンロードに失敗しました。再試行してください。','ko'=>'다운로드에 실패했습니다. 다시 시도하세요.','pt'=>'A transferência falhou. Tente novamente.','uk'=>'Завантаження не вдалося. Спробуй ще раз.','vi'=>'Tải xuống thất bại. Vui lòng thử lại.','zh'=>'下载失败，请重试。');
$switchLabels=['en'=>'Switch site','ru'=>'Переключить сайт','de'=>'Website umstellen','es'=>'Cambiar el sitio','fr'=>'Basculer le site','ja'=>'サイトを切り替える','ko'=>'사이트 전환','pt'=>'Mudar o site','uk'=>'Перемкнути сайт','vi'=>'Chuyển đổi trang web','zh'=>'切换网站'];
$switchDone=['en'=>'The new site is active and passed its checks. The previous site has been retained.','ru'=>'Новый сайт включён и прошёл проверку. Предыдущая версия сохранена.','de'=>'Die neue Website ist aktiv und geprüft. Die vorherige Version wurde aufbewahrt.','es'=>'El nuevo sitio está activo y verificado. La versión anterior se conserva.','fr'=>'Le nouveau site est actif et vérifié. La version précédente est conservée.','ja'=>'新しいサイトを有効化し、確認しました。旧版は保持されています。','ko'=>'새 사이트가 활성화되고 확인되었습니다. 이전 버전은 보존됩니다.','pt'=>'O novo site está ativo e verificado. A versão anterior foi guardada.','uk'=>'Новий сайт увімкнено та перевірено. Попередню версію збережено.','vi'=>'Trang mới đã hoạt động và được kiểm tra. Phiên bản cũ được giữ lại.','zh'=>'新网站已启用并通过检查。旧版本已保留。'];
$preservedLabels=['en'=>'Folders kept at their existing addresses','ru'=>'Папки, которые сохранятся по прежним адресам','de'=>'Ordner mit unveränderten Adressen','es'=>'Carpetas que conservarán sus direcciones','fr'=>'Dossiers conservés à leurs adresses','ja'=>'元のアドレスを維持するフォルダー','ko'=>'기존 주소를 유지할 폴더','pt'=>'Pastas mantidas nos endereços atuais','uk'=>'Папки, які збережуться за попередніми адресами','vi'=>'Thư mục giữ nguyên địa chỉ','zh'=>'保留原地址的文件夹'];
if(!isset($_SESSION['ewc_migration_csrf']))$_SESSION['ewc_migration_csrf']=bin2hex(random_bytes(32));
$message=isset($_SESSION['ewc_migration_flash'])?(string)$_SESSION['ewc_migration_flash']:'';unset($_SESSION['ewc_migration_flash']);$technicalDetails='';$report=isset($_SESSION['ewc_migration_report'])?$_SESSION['ewc_migration_report']:null;$action=isset($_POST['action'])?$_POST['action']:'';$progressMode=false;
if($action!==''){
 try {
    if(!isset($_POST['csrf'])||!hash_equals($_SESSION['ewc_migration_csrf'],(string)$_POST['csrf']))throw new RuntimeException('Сессия истекла. Обновите страницу.');
    if($action==='download'){
        if(!empty($_SESSION['ewc_migration_rollback']))throw new RuntimeException('Сначала отмените предыдущий перенос в отдельную установку.');
        @set_time_limit(300);
        $progressMode=($_SERVER['HTTP_X_EWC_PROGRESS']??'')==='1';
        $emit=static function($value){echo json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";if(ob_get_level())@ob_flush();flush();};
        if($progressMode){header('Content-Type: application/x-ndjson; charset=UTF-8');header('X-Accel-Buffering: no');@ini_set('display_errors','0');@ini_set('zlib.output_compression','0');$emit(['phase'=>'metadata']);}
        $tmp=realpath(sys_get_temp_dir());$root=realpath(__DIR__);$web=isset($_SERVER['DOCUMENT_ROOT'])?realpath($_SERVER['DOCUMENT_ROOT']):false;
        if(!$tmp||!$root||($web&&strpos(ewc_migrator_norm($tmp),ewc_migrator_norm($web))===0)||strpos(ewc_migrator_norm($tmp),ewc_migrator_norm($root))===0)throw new RuntimeException('Нет защищённого временного каталога вне сайта.');
        $workspace=$tmp.'/ewc-migration-'.bin2hex(random_bytes(16));if(!mkdir($workspace,0700))throw new RuntimeException('Не удалось создать временный каталог.');
        ewc_migrator_capture_htaccess(__DIR__,$workspace);
        $release=json_decode(ewc_migrator_download('https://api.github.com/repos/bandaletov72/ewc-lite/releases/latest',1048576),true);
        $tag=isset($release['tag_name'])?$release['tag_name']:'';if(!is_string($tag)||!preg_match('/\Av[0-9]+\.[0-9]+\.[0-9]+\z/',$tag))throw new RuntimeException('Некорректная версия выпуска.');
        $url='https://github.com/bandaletov72/ewc-lite/releases/download/'.$tag.'/ewc-lite.zip';
        $lastProgress=0.0;$progress=$progressMode?static function($received,$total)use($emit,&$lastProgress){$now=microtime(true);if($received!==0&&$total!==null&&$received<$total&&$now-$lastProgress<0.15)return;$lastProgress=$now;$emit(['phase'=>'download','received'=>$received,'total'=>$total]);}:null;
        $bytes=ewc_migrator_download($url,25165824,$progress);if($progressMode)$emit(['phase'=>'verify']);$sig=ewc_migrator_download($url.'.sig',8192);
        if(!ewc_migrator_verify($bytes,$sig,ewc_migrator_key()))throw new RuntimeException('Подпись выпуска EWC не прошла проверку.');
        $newRoot=ewc_migrator_extract($bytes,$workspace);
        if(!is_file($newRoot.'/app/legacy-migration-prepare.php')||!is_file($newRoot.'/app/legacy-migration-apply.php'))throw new RuntimeException('Этот выпуск EWC ещё не содержит мигратор.');
        unset($_SESSION['ewc_migration_stage'], $_SESSION['ewc_migration_report'], $_SESSION['ewc_migration_source'], $_SESSION['ewc_migration_rollback'], $_SESSION['ewc_migration_cutover']);
        $_SESSION['ewc_migration_workspace']=$newRoot;$message=$reportWords['loaded'];
        if($progressMode){$_SESSION['ewc_migration_flash']=$message;$emit(['phase'=>'complete']);exit;}
    }elseif($action==='stage'||$action==='apply'||$action==='rollback'||$action==='prepare_cutover'||$action==='execute_cutover'){
        if($action!=='execute_cutover')@set_time_limit(600);
        $newRoot=isset($_SESSION['ewc_migration_workspace'])?$_SESSION['ewc_migration_workspace']:'';$tmp=realpath(sys_get_temp_dir());$resolved=realpath($newRoot);
        if(!$resolved||!$tmp||strpos(str_replace('\\','/',strtolower($resolved)),rtrim(str_replace('\\','/',strtolower($tmp)),'/').'/ewc-migration-')!==0||basename($resolved)!=='php-site')throw new RuntimeException('Подготовленная установка недоступна.');
        if($action!=='rollback')ewc_migrator_verify_htaccess(__DIR__,dirname($resolved));
        define('SITE_ROOT',$resolved);require SITE_ROOT.'/app/site.php';require SITE_ROOT.'/admin/files.php';require SITE_ROOT.'/admin/save.php';require SITE_ROOT.'/app/legacy-migration-prepare.php';require SITE_ROOT.'/app/legacy-migration-apply.php';
        if($action==='stage'){
            if(!empty($_SESSION['ewc_migration_rollback']))throw new RuntimeException('Сначала отмените предыдущий перенос в отдельную установку.');
            $host=isset($_SERVER['HTTP_HOST'])?strtolower(preg_replace('/:\d+\z/','',$_SERVER['HTTP_HOST'])):'';if(!preg_match('/\A[a-z0-9.-]+\z/',$host))throw new RuntimeException('Не удалось определить домен старого сайта.');
            unset($_SESSION['ewc_migration_stage'], $_SESSION['ewc_migration_report'], $_SESSION['ewc_migration_source']);
            $includeUsers = !empty($_POST['users']); $sourceBefore = ewc_migrator_source_fingerprint(__DIR__, $includeUsers);
            $mode=legacy_ewc_site_mode(__DIR__);if($mode['mode']==='shop'){require SITE_ROOT.'/admin/shop/module.php';require SITE_ROOT.'/admin/shop/import.php';require SITE_ROOT.'/admin/shop/legacy-import.php';}
            $prepared=legacy_ewc_prepare_migration(__DIR__,$host,array('settings'=>!empty($_POST['settings']),'users'=>!empty($_POST['users']),'current_settings'=>site_default_settings(),'current_contacts'=>array()));
            if(!hash_equals($sourceBefore, ewc_migrator_source_fingerprint(__DIR__, $includeUsers)))throw new RuntimeException('Данные старого сайта изменились во время подготовки. Повторите проверку.');
            $assets = array_values(array_unique(array_merge($prepared['assets']['available']??array(), $prepared['catalog']['assets']??array())));
            $sourceWithAssets = ewc_migrator_source_fingerprint(__DIR__, $includeUsers, $assets);
            $stage=legacy_ewc_stage_migration($prepared,__DIR__);$verified=legacy_ewc_verify_stage($stage['id']);
            if(!hash_equals($sourceWithAssets, ewc_migrator_source_fingerprint(__DIR__, $includeUsers, $assets)))throw new RuntimeException('Данные старого сайта изменились во время подготовки. Повторите проверку.');
            $_SESSION['ewc_migration_stage']=$stage['id'];
            $_SESSION['ewc_migration_source'] = array('users'=>$includeUsers, 'assets'=>$assets, 'hash'=>$sourceWithAssets);
            $reasons=array();foreach($prepared['warnings'] as $warning){$reason=is_array($warning)&&isset($warning['reason'])?$warning['reason']:'unknown';$reasons[$reason]=isset($reasons[$reason])?$reasons[$reason]+1:1;}
            $preserved=[];foreach(ewc_migrator_preserved_names() as $folder)if(is_dir(__DIR__.'/'.$folder)&&!is_link(__DIR__.'/'.$folder))$preserved[]=$folder;
            $report=array('page_count'=>$verified['page_count'],'public_page_count'=>$verified['public_page_count'],'warning_count'=>$verified['warning_count'],'requires_review'=>$verified['requires_review'],'reasons'=>$reasons,'preserved'=>$preserved,
                'missing_files'=>count($prepared['assets']['missing']),'missing_paths'=>array_slice($prepared['assets']['missing'],0,100),'account_warnings'=>count(isset($prepared['accounts']['warnings'])?$prepared['accounts']['warnings']:array()),
                'product_issues'=>count(isset($prepared['catalog']['unresolved'])?$prepared['catalog']['unresolved']:array()),'unmapped_texts'=>count(isset($prepared['catalog']['unmapped_product_texts'])?$prepared['catalog']['unmapped_product_texts']:array()));
            $_SESSION['ewc_migration_report']=$report;
            $message=$reportWords['prepared'];
        }elseif($action==='apply'){
            if(!empty($_SESSION['ewc_migration_rollback']))throw new RuntimeException('Перенос уже выполнен.');
            $id=isset($_SESSION['ewc_migration_stage'])?$_SESSION['ewc_migration_stage']:'';
            $source=isset($_SESSION['ewc_migration_source'])?$_SESSION['ewc_migration_source']:null;
            if(!is_array($source)||!isset($source['hash'],$source['users'],$source['assets'])||!is_array($source['assets'])||!hash_equals($source['hash'],ewc_migrator_source_fingerprint(__DIR__,(bool)$source['users'],$source['assets'])))throw new RuntimeException('Данные старого сайта изменились после проверки. Повторите подготовку.');
            $rollback=legacy_ewc_apply_site_stage($id,!empty($_POST['accept_review']));$_SESSION['ewc_migration_rollback']=$rollback;
            $message=$reportWords['written'];
        }elseif($action==='prepare_cutover'){
            if(empty($_SESSION['ewc_migration_rollback'])||empty($_SESSION['ewc_migration_source']))throw new RuntimeException('Сначала перенесите данные в отдельную установку.');
            if(!empty($_SESSION['ewc_migration_cutover']))throw new RuntimeException('Копия для переключения уже подготовлена.');
            $source=$_SESSION['ewc_migration_source'];
            if(!is_array($source)||!isset($source['hash'],$source['users'],$source['assets'])||!is_array($source['assets'])||!hash_equals($source['hash'],ewc_migrator_source_fingerprint(__DIR__,(bool)$source['users'],$source['assets'])))throw new RuntimeException('Данные старого сайта изменились после проверки. Повторите подготовку.');
            require_once SITE_ROOT.'/app/compat-ewc-old-cutover.php';
            $documentRoot=isset($_SERVER['DOCUMENT_ROOT'])?(string)$_SERVER['DOCUMENT_ROOT']:'';
            $_SESSION['ewc_migration_cutover']=ewc_cutover_prepare(__DIR__,SITE_ROOT,$documentRoot,$source['assets'],ewc_migrator_preserved_names());
            $message=$reportWords['copy_ready'];
            if(!empty($_SESSION['ewc_migration_cutover']['htaccess_warnings']))$message.=' '.$reportWords['rules_warning'];
        }elseif($action==='execute_cutover'){
            $maxExecution=(int)ini_get('max_execution_time');@set_time_limit(180);
            $cutover=$_SESSION['ewc_migration_cutover']??null;$source=$_SESSION['ewc_migration_source']??null;
            if(!is_array($cutover)||!is_array($source)||!isset($source['hash'],$source['users'],$source['assets'])||!is_array($source['assets']))throw new RuntimeException('Копия для переключения не подготовлена.');
            if(!hash_equals($source['hash'],ewc_migrator_source_fingerprint(__DIR__,(bool)$source['users'],$source['assets'])))throw new RuntimeException('Данные старого сайта изменились. Повторите подготовку.');
            $documentRoot=isset($_SERVER['DOCUMENT_ROOT'])?realpath($_SERVER['DOCUMENT_ROOT']):false;
            if(!$documentRoot||$documentRoot!==realpath(__DIR__)||$documentRoot!==realpath((string)($cutover['active']??'')))throw new RuntimeException('Корень сайта изменился.');
            require_once SITE_ROOT.'/app/compat-ewc-old-cutover.php';$server=$_SERVER;$id=(string)($cutover['id']??'');$workspace=dirname(SITE_ROOT);
            if(!preg_match('/\A[a-f0-9]{32}\z/',$id))throw new RuntimeException('Некорректная подготовленная копия.');
            $backup=dirname($documentRoot).'/.ewc-backup-'.$id;
            $recheck=static function($step)use($backup,$workspace,$source){
                ewc_migrator_verify_htaccess($backup,$workspace);
                if(!hash_equals($source['hash'],ewc_migrator_source_fingerprint($backup,(bool)$source['users'],$source['assets'])))throw new RuntimeException('Данные старого сайта изменились во время переключения.');};
            $drain=$maxExecution>0?min(45,max(3,$maxExecution+2)):30;
            $result=ewc_cutover_execute($cutover,static function()use($server,$id){return ewc_migrator_probe_site($server,$id);},$recheck,static function()use($server,$id){return ewc_migrator_probe_pause($server,$id);},$drain);
            $_SESSION['ewc_migration_cutover_result']=$result;
            unset($_SESSION['ewc_migration_cutover'],$_SESSION['ewc_migration_report'],$_SESSION['ewc_migration_rollback'],$_SESSION['ewc_migration_stage'],$_SESSION['ewc_migration_source'],$_SESSION['ewc_migration_workspace']);
            $report=null;$message=$switchDone[$language];
        }else{
            $rollback=isset($_SESSION['ewc_migration_rollback'])?$_SESSION['ewc_migration_rollback']:'';
            if(!is_string($rollback)||!preg_match('/\Amigration-rollback-[a-f0-9]{32}\z/',$rollback))throw new RuntimeException('Нет переноса для отката.');
            legacy_ewc_transaction_rollback($rollback);
            unset($_SESSION['ewc_migration_rollback'],$_SESSION['ewc_migration_stage'],$_SESSION['ewc_migration_report'],$_SESSION['ewc_migration_source'],$_SESSION['ewc_migration_cutover']);
            $report=null;$message=$reportWords['rolled_back'];
        }
    }else throw new RuntimeException('Неизвестное действие.');
 }catch(Throwable $error){$technicalDetails=$error->getMessage();$message=$language==='ru'?$technicalDetails:$reportWords['problem'];if($progressMode){$emit(['phase'=>'error','message'=>$message,'detail'=>$language==='ru'?'':$technicalDetails]);exit;}}
}
function ewc_migrator_h($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
?><!doctype html><html lang="<?=ewc_migrator_h($language)?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ewc_migrator_h($words['title'])?></title><style>body{font:16px system-ui;max-width:56rem;margin:2rem auto;padding:0 1rem;background:#f5f8f6;color:#18251f}section{background:white;border:1px solid #ccdcd3;border-radius:12px;padding:1.2rem;margin:1rem 0}label{display:block;margin:.8rem 0}button,input{font:inherit;padding:.65rem}button{cursor:pointer}code{overflow-wrap:anywhere}.notice{padding:1rem;background:#e5f3eb}</style>
<form method="get"><label><?=ewc_migrator_h($words['language'])?> <select name="lang" id="ewc-language"><?php foreach(array('en'=>'English','ru'=>'Русский','de'=>'Deutsch','es'=>'Español','fr'=>'Français','ja'=>'日本語','ko'=>'한국어','pt'=>'Português','uk'=>'Українська','vi'=>'Tiếng Việt','zh'=>'中文') as $code=>$name):?><option value="<?=ewc_migrator_h($code)?>"<?=$language===$code?' selected':''?> ><?=ewc_migrator_h($name)?></option><?php endforeach;?></select></label></form><h1><?=ewc_migrator_h($words['title'])?></h1><?php if($message!==''):?><p class="notice"><?=ewc_migrator_h($message)?></p><?php if($technicalDetails!=='' && $language!=='ru'):?><details><summary><?=ewc_migrator_h($reportWords['details'])?></summary><p><?=ewc_migrator_h($technicalDetails)?></p></details><?php endif;?><?php endif;?>
<section><p><?=ewc_migrator_h(is_file(__DIR__.'/templates/lang.inc')?$words['found']:$words['not_found'])?>. <?=ewc_migrator_h($words['separate'])?></p><form method="post" id="ewc-download" data-progress="<?=ewc_migrator_h($progressLabels[$language])?>" data-verify="<?=ewc_migrator_h($verifyLabels[$language])?>" data-error="<?=ewc_migrator_h($networkLabels[$language])?>"><input type="hidden" name="csrf" value="<?=ewc_migrator_h($_SESSION['ewc_migration_csrf'])?>"><input type="hidden" name="action" value="download"><button><?=ewc_migrator_h($words['download'])?></button><div id="ewc-download-status" hidden aria-live="polite"><p id="ewc-download-text"></p><progress id="ewc-download-progress" max="100" style="width:100%"></progress></div></form></section>
<?php if(!empty($_SESSION['ewc_migration_workspace'])):?><section><form method="post"><input type="hidden" name="csrf" value="<?=ewc_migrator_h($_SESSION['ewc_migration_csrf'])?>"><input type="hidden" name="action" value="stage"><label><input type="checkbox" name="settings" value="1" checked> <?=ewc_migrator_h($words['settings'])?></label><label><input type="checkbox" name="users" value="1" checked> <?=ewc_migrator_h($words['users'])?></label><button><?=ewc_migrator_h($words['prepare'])?></button></form><?php if(!empty($_SESSION['ewc_migration_rollback'])):?><form method="post"><input type="hidden" name="csrf" value="<?=ewc_migrator_h($_SESSION['ewc_migration_csrf'])?>"><input type="hidden" name="action" value="rollback"><button><?=ewc_migrator_h($words['undo'])?></button></form><?php endif;?></section><?php endif;?>
<?php if(!empty($_SESSION['ewc_migration_rollback']) && empty($_SESSION['ewc_migration_cutover'])):?><section><form method="post"><input type="hidden" name="csrf" value="<?=ewc_migrator_h($_SESSION['ewc_migration_csrf'])?>"><input type="hidden" name="action" value="prepare_cutover"><button><?=ewc_migrator_h($words['prepare_copy'])?></button></form></section><?php endif;?><?php if(!empty($_SESSION['ewc_migration_cutover'])):?><section><?php if(!empty($_SESSION['ewc_migration_cutover']['htaccess_warnings'])):?><p><?=ewc_migrator_h($reportWords['rules_warning'])?></p><?php else:?><form method="post"><input type="hidden" name="csrf" value="<?=ewc_migrator_h($_SESSION['ewc_migration_csrf'])?>"><input type="hidden" name="action" value="execute_cutover"><button><?=ewc_migrator_h($switchLabels[$language])?></button></form><?php endif;?></section><?php endif;?><?php if(is_array($report) && !empty($report["preserved"])):?><section><p><?=ewc_migrator_h($preservedLabels[$language])?>: <?php foreach($report["preserved"] as $folder):?><code>/<?=ewc_migrator_h($folder)?>/</code> <?php endforeach;?></p></section><?php endif;?><?php if(is_array($report)):?><section><p><?=ewc_migrator_h($words['pages'])?>: <?=(int)$report['page_count']?>; <?=ewc_migrator_h($words['public_pages'])?>: <?=(int)$report['public_page_count']?>; <?=ewc_migrator_h($words['warnings'])?>: <?=(int)$report['warning_count']?>.</p><?php if(!empty($report['requires_review'])):?><p><?=ewc_migrator_h($reportWords['missing'])?>: <?=(int)$report['missing_files']?>; <?=ewc_migrator_h($reportWords['accounts'])?>: <?=(int)$report['account_warnings']?>; <?=ewc_migrator_h($reportWords['products'])?>: <?=(int)$report['product_issues']?>; <?=ewc_migrator_h($reportWords['texts'])?>: <?=(int)$report['unmapped_texts']?>.</p><?php if(!empty($report['reasons']['legacy_php_requires_review'])):?><p><?=ewc_migrator_h($reportWords['php_warning'])?></p><?php endif;?><?php if(!empty($report['reasons']['legacy_iblock_requires_review'])):?><p><?=ewc_migrator_h($reportWords['iblock_warning'])?></p><?php endif;?><?php if(!empty($report['reasons']['iblock_data_missing'])):?><p><?=ewc_migrator_h($reportWords['data_warning'])?></p><?php endif;?><?php if(!empty($report['missing_paths'])):?><details><summary><?=ewc_migrator_h($reportWords['paths'])?></summary><ul><?php foreach($report['missing_paths'] as $missing):?><li><code><?=ewc_migrator_h($missing)?></code></li><?php endforeach;?></ul></details><?php endif;?><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=ewc_migrator_h($_SESSION['ewc_migration_csrf'])?>"><input type="hidden" name="action" value="apply"><?php if(!empty($report['requires_review'])):?><label><input type="checkbox" name="accept_review" value="1"> <?=ewc_migrator_h($words['accept'])?></label><?php endif;?><button><?=ewc_migrator_h($words['apply'])?></button></form></section><?php endif;?><script nonce="<?=ewc_migrator_h($scriptNonce)?>">
(function(){
  var language=document.getElementById('ewc-language');
  if(language)language.addEventListener('change',function(){language.form.submit();});
  var form=document.getElementById('ewc-download');
  if(!form||!window.fetch||!window.TextDecoder||!window.ReadableStream)return;
  form.addEventListener('submit',async function(event){
    event.preventDefault();
    var button=form.querySelector('button'),box=document.getElementById('ewc-download-status'),label=document.getElementById('ewc-download-text'),bar=document.getElementById('ewc-download-progress');
    button.disabled=true;box.hidden=false;bar.hidden=false;bar.removeAttribute('value');label.textContent=form.dataset.progress+'…';
    try {
      var response=await fetch(location.href,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{'X-EWC-Progress':'1'}});
      if(!response.ok||!response.body||!(response.headers.get('content-type')||'').includes('application/x-ndjson'))throw new Error(form.dataset.error);
      var reader=response.body.getReader(),decoder=new TextDecoder(),pending='',complete=false;
      while(true){var part=await reader.read();pending+=decoder.decode(part.value||new Uint8Array(),{stream:!part.done});var lines=pending.split('\n');pending=lines.pop();
        for(var i=0;i<lines.length;i++){if(!lines[i].trim())continue;var state=JSON.parse(lines[i]);
          if(state.phase==='download'){var received=Number(state.received)||0,total=Number(state.total)||0,mb=(received/1048576).toFixed(1);if(total>0){var percent=Math.min(100,Math.floor(received*100/total));bar.value=percent;label.textContent=form.dataset.progress+': '+percent+'% ('+mb+' / '+(total/1048576).toFixed(1)+' MiB)';}else{bar.removeAttribute('value');label.textContent=form.dataset.progress+': '+mb+' MiB';}}
          else if(state.phase==='verify'){bar.removeAttribute('value');label.textContent=form.dataset.verify;}
          else if(state.phase==='error')throw new Error((state.message||form.dataset.error)+(state.detail?' — '+state.detail:''));
          else if(state.phase==='complete')complete=true;
        }
        if(part.done)break;
      }
      if(!complete)throw new Error(form.dataset.error);location.reload();
    }catch(error){bar.hidden=true;label.textContent=error.message||form.dataset.error;button.disabled=false;}
  });
})();
</script></html>
