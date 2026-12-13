## Как перейти со старой EWC на EWC Lite

[install.php](https://github.com/bandaletov72/ewc-lite/releases/latest/download/install.php) · [GitHub Releases](https://github.com/bandaletov72/ewc-lite/releases/latest) · [Eurowebcart](https://eurowebcart.ru/install/#migration)

**Миграция через `install.php`.** Загрузите файл в корень старого сайта, откройте по HTTPS, введите ключ доступа и выберите миграцию. Установщик откроет официальный мигратор и удалится после успешного переключения. Для запуска мигратора отдельно используйте ручной способ ниже.

### Отдельный запуск `migrator.php`

Для переноса со старой Eurowebcart используйте официальный мигратор. Он готовит данные в отдельной установке. Действующий сайт переключается отдельной командой после проверки отчёта. Мигратору нужны HTTPS, PHP 7.2 или новее, расширения OpenSSL, ZIP и iconv и доступ хостинга к GitHub.

1. **Сделайте резервную копию.** Скачайте все файлы старого сайта, включая скрытые файлы и `.htaccess`. Если старый сайт использует MySQL, сохраните также дамп базы. По возможности сначала проверьте перенос на закрытой копии сайта.
2. **Запустите мигратор.** Скачайте [официальный `migrator.php`](https://github.com/bandaletov72/ewc-lite/raw/v1.6.177/migrator.php), положите его рядом с `index.php` старого сайта и откройте `https://example.ru/migrator.php`. Ограничьте доступ к файлу средствами хостинга на время переноса.
3. **Проверьте отчёт.** Убедитесь, что мигратор обнаружил старую EWC. Нажмите «Загрузить подписанную EWC», отметьте перенос подходящих настроек и пользователей, если это нужно, затем нажмите «Проверить и подготовить». Проверьте число страниц, список отсутствующих файлов и замечания по пользователям, товарам, инфоблокам и старым PHP-вставкам. Сверьте результат с данными старого сайта, особенно если он использовал MySQL или собственные модули.
4. **Подготовьте переключение.** После разбора предупреждений нажмите «Записать данные в отдельную установку», затем «Подготовить копию для переключения». Если мигратор сообщает о несовместимых правилах `.htaccess`, разберите их до переключения.
5. **Переключите сайт и проверьте его.** Выберите время с низкой нагрузкой и нажмите «Переключить сайт». Проверьте главную страницу, старые адреса и переадресации, изображения, каталог, формы и вход в админку. Сохраните резервную копию старого сайта. После завершения удалите `migrator.php` из публичной папки, если он ещё там.

Если у вас уже установлена EWC Lite, для перехода на свежую версию используйте раздел «Обновления» в админке.

## Migrate from an older EWC

Back up the old files and any MySQL database. Put `install.php` in the old site's root, open it over HTTPS, unlock it and choose migration. You can also launch the official `migrator.php` directly with access restricted by the hosting provider.

The migrator requires PHP 7.2+, OpenSSL, ZIP and iconv. Download the signed release, review the preparation report, then write the data to a separate installation. Check missing files, legacy PHP snippets, user accounts and catalog data. Prepare the cutover copy, review `.htaccess` rules, switch the site and verify pages, forms and sign-in.

## Як перейти зі старої EWC

Зробіть резервні копії файлів старого сайту та бази MySQL, якщо вона використовується. Помістіть `install.php` у корінь старого сайту, відкрийте через HTTPS, введіть ключ і виберіть міграцію. Також можна окремо запустити офіційний `migrator.php`, обмеживши доступ через хостинг.

Для міграції потрібні PHP 7.2+, OpenSSL, ZIP та iconv. Завантажте підписаний випуск, перевірте звіт і запишіть дані в окрему інсталяцію. Перегляньте відсутні файли, старі PHP-вставки, облікові записи й товари. Підготуйте копію та правила `.htaccess`, перемкніть сайт і перевірте сторінки, форми та вхід.

## Von einer älteren EWC-Version wechseln

Sichern Sie die Dateien und gegebenenfalls die MySQL-Datenbank. Laden Sie `install.php` in das Stammverzeichnis der alten Website. Öffnen Sie es per HTTPS, geben Sie den Schlüssel ein und wählen Sie Migration. Alternativ starten Sie das offizielle `migrator.php` mit einem Zugriffsschutz beim Hoster.

Für die Migration sind PHP 7.2+, OpenSSL, ZIP und iconv erforderlich. Laden Sie die signierte Version, prüfen Sie den Bericht und schreiben Sie die Daten in eine separate Installation. Prüfen Sie fehlende Dateien, alten PHP-Code, Benutzer und Produkte. Bereiten Sie die Kopie vor, prüfen Sie `.htaccess`, schalten Sie um und testen Sie Seiten, Formulare und Anmeldung.

## Migrer depuis une ancienne version d’EWC

Sauvegardez les fichiers et, le cas échéant, la base MySQL. Placez `install.php` à la racine de l’ancien site, ouvrez-le en HTTPS, saisissez la clé et choisissez la migration. Vous pouvez aussi lancer le `migrator.php` officiel après avoir restreint son accès chez l’hébergeur.

La migration exige PHP 7.2+, OpenSSL, ZIP et iconv. Téléchargez la version signée, vérifiez le rapport et transférez les données vers une installation séparée. Contrôlez les fichiers manquants, les anciens scripts PHP, les comptes et les produits. Préparez la copie et vérifiez `.htaccess`, puis basculez et testez les pages, les formulaires et la connexion.

## Migrar desde una versión anterior de EWC

Haga una copia de los archivos del sitio antiguo y de la base MySQL, si existe. Coloque `install.php` en la raíz del sitio antiguo, ábralo por HTTPS, introduzca la clave y elija la migración. También puede ejecutar el `migrator.php` oficial con el acceso restringido desde el alojamiento.

La migración requiere PHP 7.2+, OpenSSL, ZIP e iconv. Descargue la versión firmada, revise el informe y escriba los datos en una instalación separada. Compruebe los archivos ausentes, el código PHP antiguo, las cuentas y los productos. Prepare la copia, revise `.htaccess`, cambie de sitio y compruebe las páginas, los formularios y el inicio de sesión.

## Migrar de uma versão antiga do EWC

Faça backup dos arquivos do site antigo e do banco MySQL, se houver. Coloque `install.php` na raiz do site antigo, abra-o via HTTPS, informe a chave e escolha a migração. Também é possível executar o `migrator.php` oficial com acesso restrito pela hospedagem.

A migração exige PHP 7.2+, OpenSSL, ZIP e iconv. Baixe a versão assinada, revise o relatório e grave os dados em uma instalação separada. Confira arquivos ausentes, códigos PHP antigos, contas e produtos. Prepare a cópia, revise o `.htaccess`, altere o site ativo e teste páginas, formulários e login.

## 旧バージョンの EWC から移行

旧サイトのファイルと、使用している場合は MySQL データベースをバックアップします。`install.php` を旧サイトのルートに置き、HTTPS で開いてキーを入力し、移行を選択します。ホスティング側でアクセスを制限したうえで、公式の `migrator.php` を直接実行することもできます。

移行には PHP 7.2 以降、OpenSSL、ZIP、iconv が必要です。署名済みリリースを取得し、レポートを確認して別のインストール先にデータを書き込みます。不足ファイル、旧 PHP コード、ユーザー、商品を確認し、切り替え用コピーと `.htaccess` を確認してからサイトを切り替えます。ページ、フォーム、ログインをテストしてください。

## 이전 EWC에서 마이그레이션

이전 사이트의 파일과 사용 중인 MySQL 데이터베이스를 백업합니다. `install.php`를 기존 사이트 루트에 넣고 HTTPS로 열어 키를 입력한 뒤 마이그레이션을 선택합니다. 호스팅에서 접근을 제한한 뒤 공식 `migrator.php`를 직접 실행할 수도 있습니다.

마이그레이션에는 PHP 7.2 이상과 OpenSSL, ZIP, iconv가 필요합니다. 서명된 릴리스를 내려받고 보고서를 확인한 다음 별도 설치에 데이터를 기록합니다. 누락 파일, 이전 PHP 코드, 사용자 및 상품을 검토한 뒤 전환용 복사본과 `.htaccess`를 확인합니다. 전환 후 페이지, 양식, 로그인을 테스트합니다.

## Di chuyển từ EWC cũ

Sao lưu tệp trang cũ và cơ sở dữ liệu MySQL nếu có. Đặt `install.php` trong thư mục gốc của trang cũ, mở qua HTTPS, nhập khóa và chọn di chuyển. Bạn cũng có thể chạy trực tiếp `migrator.php` chính thức sau khi giới hạn quyền truy cập trên hosting.

Di chuyển yêu cầu PHP 7.2 trở lên, OpenSSL, ZIP và iconv. Tải bản phát hành có chữ ký, kiểm tra báo cáo và ghi dữ liệu vào bản cài riêng. Kiểm tra tệp thiếu, mã PHP cũ, tài khoản và sản phẩm. Chuẩn bị bản sao, rà soát `.htaccess`, chuyển sang trang mới rồi kiểm tra các trang, biểu mẫu và đăng nhập.

## 从旧版 EWC 迁移

备份旧站点文件以及使用中的 MySQL 数据库。将 `install.php` 放入旧站点根目录，通过 HTTPS 打开，输入密钥并选择迁移。也可以在主机上限制访问后直接运行官方 `migrator.php`。

迁移需要 PHP 7.2 或更高版本以及 OpenSSL、ZIP 和 iconv。下载已签名的版本，核对报告并将数据写入独立安装。检查缺失文件、旧 PHP 代码、用户和商品，准备切换副本并检查 `.htaccess`。切换站点后测试页面、表单及登录。
