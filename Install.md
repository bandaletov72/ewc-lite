## Как установить EWC Lite на хостинг

[install.php](https://github.com/bandaletov72/ewc-lite/releases/latest/download/install.php) · [GitHub Releases](https://github.com/bandaletov72/ewc-lite/releases/latest) · [Eurowebcart](https://eurowebcart.ru/install/#hosting)

**Установка через `install.php`.** Загрузите файл в пустую папку сайта и откройте его по HTTPS. На хостинге выполните `php install.php key` и введите ключ доступа к установщику. Выберите маркетплейс и форум по необходимости. После загрузки создайте администратора в той же сессии. Вводить код администратора вручную не нужно. После создания учётной записи установщик удалится. На встроенном PHP-сервере по адресу `127.0.0.1` ключ доступа не нужен.

### Ручная установка

Для новой установки нужен хостинг с HTTPS, PHP 7.2 или новее и доступом к файловому менеджеру или SFTP. EWC Lite хранит данные в файлах, поэтому создавать базу MySQL не требуется.

1. **Скачайте установочный архив.** В разделе Assets [последнего релиза](https://github.com/bandaletov72/ewc-lite/releases/latest) выберите `ewc-lite.zip`. Архив `ewc-lite-update.zip` предназначен для обновления уже установленной EWC Lite.
2. **Распакуйте архив на хостинге.** Загрузите его в папку домена, например `public_html`. Если архив распаковался в дополнительную папку, переместите её содержимое так, чтобы `index.php` и каталог `admin/` лежали непосредственно в папке сайта. Сохраните скрытые файлы, включая `.htaccess`. Для пробной установки рядом с действующим сайтом используйте пустую подпапку, например `ewc/`.
3. **Откройте мастер первого входа.** Для установки в корне это `https://example.ru/admin/`, а в подпапке `ewc/` — `https://example.ru/ewc/admin/`. Нажмите «Скачать утилиту для FTP», создайте одноразовый код и скачайте ZIP с файлом `.access.php`.
4. **Создайте администратора.** Распакуйте ZIP и загрузите `.access.php` в каталог `admin/` вашей установки через файловый менеджер или SFTP. При необходимости включите показ скрытых файлов. Обновите страницу мастера, введите код и задайте логин и пароль. Если у вас есть терминал хостинга, код можно получить из папки сайта командой `php admin/setup.php`.
5. **Проверьте установку.** Задайте название сайта в мастере, сохраните настройки и проверьте, что открываются главная страница и панель управления.

Если мастер сообщает, что не может сохранить данные, проверьте права записи PHP в `admin/` и `data/`. На Apache должны применяться защитные правила `.htaccess`. На Nginx настройте закрытие служебных каталогов по [документации EWC Lite](https://github.com/bandaletov72/ewc-lite#установка-и-первый-вход).

## Install on your hosting

Upload `install.php` to an empty website folder and open it over HTTPS. On hosting, run `php install.php key` and enter the installer access key. Select Marketplace or Forum if needed. Follow the progress display, then create the administrator in the same session. The installer removes itself when finished.

To install manually, download `ewc-lite.zip`, extract it into the site folder and open `/admin/`. Use the FTP utility to generate the setup code, upload `.access.php` to `admin/`, enter the code and create the administrator.

## Як встановити на хостинг

Завантажте `install.php` у порожню папку сайту та відкрийте через HTTPS. На хостингу виконайте `php install.php key` і введіть ключ доступу. За потреби виберіть маркетплейс або форум. Дочекайтеся завершення та створіть адміністратора в цій самій сесії. Інсталятор видалиться сам.

Для ручної інсталяції розпакуйте `ewc-lite.zip` у папку сайту й відкрийте `/admin/`. Створіть код утилітою FTP, завантажте `.access.php` до каталогу `admin/`, введіть код і створіть адміністратора.

## Auf dem Webhosting installieren

Laden Sie `install.php` in einen leeren Website-Ordner und öffnen Sie die Datei per HTTPS. Führen Sie `php install.php key` auf dem Server aus und geben Sie den Schlüssel ein. Wählen Sie bei Bedarf Marktplatz oder Forum. Richten Sie das Administratorkonto in derselben Sitzung ein. Anschließend löscht sich der Installer selbst.

Entpacken Sie bei der manuellen Installation `ewc-lite.zip` im Website-Verzeichnis. Öffnen Sie `/admin/`, erstellen Sie mit dem FTP-Dienstprogramm einen Code und laden Sie `.access.php` in `admin/`. Geben Sie anschließend den Code ein und erstellen Sie das Administratorkonto.

## Installer sur un hébergement

Placez `install.php` dans un dossier vide et ouvrez-le en HTTPS. Sur l’hébergement, exécutez `php install.php key` et saisissez la clé. Cochez la place de marché ou le forum si nécessaire. Créez le compte administrateur dans la même session. L’installateur se supprime à la fin.

Pour une installation manuelle, décompressez `ewc-lite.zip` dans le dossier du site et ouvrez `/admin/`. Générez le code avec l’utilitaire FTP, téléversez `.access.php` dans `admin/`, saisissez le code et créez le compte administrateur.

## Instalar en un alojamiento web

Suba `install.php` a una carpeta vacía y ábralo por HTTPS. En el servidor, ejecute `php install.php key` e introduzca la clave. Seleccione Marketplace o Foro si lo necesita. Cree el administrador en la misma sesión. El instalador se elimina al finalizar.

Para la instalación manual, extraiga `ewc-lite.zip` en la carpeta del sitio y abra `/admin/`. Genere el código con la utilidad FTP, suba `.access.php` a `admin/`, introduzca el código y cree el administrador.

## Instalar na hospedagem

Envie `install.php` para uma pasta vazia e abra-o via HTTPS. Execute `php install.php key` no servidor e informe a chave gerada. Se necessário, selecione Marketplace ou Fórum. Crie o administrador na mesma sessão. O instalador é removido ao concluir.

Na instalação manual, extraia `ewc-lite.zip` na pasta do site e abra `/admin/`. Gere o código com o utilitário FTP, envie `.access.php` para `admin/`, informe o código e crie o administrador.

## ホスティングにインストール

空のサイト用フォルダーに `install.php` をアップロードし、HTTPS で開きます。サーバーで `php install.php key` を実行してキーを入力します。必要に応じてマーケットプレイスやフォーラムを選択し、同じセッションで管理者を作成します。完了後、インストーラーは自動で削除されます。

手動の場合は `ewc-lite.zip` をサイト用フォルダーに展開し、`/admin/` を開きます。FTP 用ツールでコードを作り、`.access.php` を `admin/` にアップロードしてから、コードを入力して管理者を作成します。

## 웹 호스팅에 설치

빈 사이트 폴더에 `install.php`를 올리고 HTTPS로 엽니다. 서버에서 `php install.php key`를 실행한 뒤 키를 입력합니다. 필요하면 마켓플레이스나 포럼을 선택하고 같은 세션에서 관리자 계정을 만듭니다. 설치가 완료되면 설치 프로그램은 자동으로 삭제됩니다.

수동 설치를 하려면 `ewc-lite.zip`을 사이트 폴더에 풀고 `/admin/`을 엽니다. FTP 도구로 코드를 만들고 `.access.php`를 `admin/`에 올린 뒤 코드를 입력하여 관리자 계정을 만듭니다.

## Cài đặt trên hosting

Tải `install.php` lên thư mục trang web trống rồi mở qua HTTPS. Chạy `php install.php key` trên máy chủ và nhập khóa. Chọn sàn thương mại hoặc diễn đàn nếu cần. Tạo tài khoản quản trị trong cùng phiên. Trình cài đặt tự xóa khi hoàn tất.

Để cài thủ công, giải nén `ewc-lite.zip` vào thư mục trang web rồi mở `/admin/`. Dùng tiện ích FTP để tạo mã, tải `.access.php` vào `admin/`, nhập mã và tạo tài khoản quản trị.

## 安装到主机

将 `install.php` 上传到空的网站目录，通过 HTTPS 打开。先在服务器运行 `php install.php key`，再输入生成的密钥。按需选择商城或论坛，在同一会话中创建管理员。安装完成后，安装程序会自行删除。

手动安装时，将 `ewc-lite.zip` 解压到网站目录并打开 `/admin/`。用 FTP 工具生成验证码，把 `.access.php` 上传到 `admin/`，输入验证码并创建管理员。
