# Форум

Форум устанавливается и обновляется отдельно от движка в разделе «Форум» админки. Добавьте код `[forum]` на обычную страницу. Удаление файлов модуля сохраняет импортированные данные и новые сообщения; они входят в резервную копию CMS.

В разделе форума можно выбрать найденную копию старой EWC либо загрузить ZIP с папкой `forum/`. Импорт не меняет исходные файлы и не заменяет уже перенесённый форум. Текст Windows-1251 преобразуется в UTF-8, уже корректный UTF-8 сохраняется, двоичные файлы копируются без преобразования. Если преобразование невозможно без потерь, импорт отменяется.

Доступны просмотр разделов, тем и сообщений, создание тем и ответы авторизованных пользователей. Закрытые темы запрещают новые ответы. Закрытые разделы доступны администратору форума и назначенным модераторам. При включённой совместимости прежние ссылки `index.php?action=forum&fr=...&nr=...` перенаправляются на `/pages/forum/`, если эта страница существует и содержит `[forum]`.

Администратор сайта может писать на форуме, не создавая отдельную учётную запись. В настройках форума задаются количество тем и сообщений на странице и номер раздела отзывов. У старых отзывов показываются сохранённые оценки; доступны некоторые BB-коды, изображения и смайлы. Разделы и темы показывают статистику и последнее сообщение.

В настройках форума для каждого открытого раздела можно выбрать, кто создаёт темы: все зарегистрированные пользователи или только администраторы. Исходные ограничения старого форума сохраняются при переносе. Панель сообщения вставляет BB-коды и смайлы в текст.

Администратор форума управляет сообщениями всех разделов; модераторы, указанные в настройках раздела через запятую, — только назначенными разделами. Они могут изменять и удалять сообщения, закрывать и удалять темы. При удалении исходные записи сохраняются в данных форума. Роли пользователей меняет только системный администратор.

Старые PHP-скрипты форума не исполняются. Изображения из открытых разделов можно восстановить из найденной резервной копии по исходным адресам; существующие файлы не перезаписываются. Связанные файлы, не найденные в этой копии, необходимо сохранить отдельно. Подписки, создание оценок и загрузка вложений пока не перенесены.

# Forum

Install and update the forum separately in the admin's Forum section. Add `[forum]` to a normal page. Removing module files preserves imported data and new posts; CMS backups include them.

Import from a detected old EWC backup or upload a ZIP containing `forum/`. Import leaves the source untouched and never overwrites an existing imported forum. Windows-1251 text is converted to UTF-8, valid UTF-8 remains unchanged and binary files are copied byte for byte. An import is aborted if conversion would lose data.

Visitors can browse sections, topics and messages. Signed-in users can create topics and post replies; closed topics cannot be replied to. Private sections are available to forum administrators and assigned section moderators. With compatibility enabled, old `index.php?action=forum&fr=...&nr=...` links redirect to `/pages/forum/` when the page exists and contains `[forum]`.

Site administrators can post without a separate forum account. Forum settings control topic and post page sizes and the review section number. Imported review ratings, common BBCode, images and smileys are displayed, along with section and topic statistics.

For each public section, forum settings allow either all registered users or only administrators to create topics. Legacy restrictions are preserved on import. The message toolbar inserts BBCode and smileys.

Forum administrators can edit and delete messages, close and delete topics in all sections. Moderators listed in section settings have these permissions only in their assigned sections. Removed content remains in the forum data. Only system administrators manage user roles.

Old forum PHP is never executed. Images referenced by public sections can be restored from a detected backup to their original paths without overwriting existing files. Keep a separate backup of linked files not found in that backup. Subscriptions, creating ratings and attachment uploads are not yet available.
