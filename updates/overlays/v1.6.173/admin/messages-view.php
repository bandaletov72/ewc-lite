<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}
?>
<h1><?= admin_l('Сообщения') ?></h1>
<?php if ($message): ?>
    <article class="panel">
        <a href="<?= site_escape($messagesUrl . '&inbox_page=' . $messagePagination['page']) ?>"><?= admin_l('К списку сообщений') ?></a>
        <h2><?= admin_l('Сообщение из [') ?><?= site_escape($message['form']) ?>]</h2>
        <p class="hint"><?= site_escape($message['host'] . ' / ' . $message['page']) ?></p>
        <dl class="message-fields">
            <?php foreach ($message['fields'] as $key => $field): ?>
                <dt><?= site_escape($field['label']) ?></dt>
                <dd>
                    <?php if (!empty($message['attachments'][$key])): ?>
                        <ul>
                            <?php foreach ($message['attachments'][$key] as $fileId => $file): ?>
                                <li><a href="<?= site_escape($messagesUrl . '&message=' . $messageId . '&attachment=' . $fileId) ?>"><?= site_escape($file['name']) ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <?= $field['value'] === '' ? '—' : site_escape($field['value']) ?>
                    <?php endif; ?>
                </dd>
            <?php endforeach; ?>
        </dl>
    </article>
<?php elseif (!$messagePagination['rows']): ?>
    <p class="panel"><?= admin_l('Сообщений пока нет.') ?></p>
<?php else: ?>
    <div class="panel">
        <ul class="page-list">
            <?php foreach ($messagePagination['rows'] as $id => $unread): ?>
                <li>
                    <a href="<?= site_escape($messagesUrl . '&inbox_page=' . $messagePagination['page'] . '&message=' . $id) ?>">
                        <?= site_escape(admin_inbox_date($id)) ?> <?php if ($unread): ?><strong><?= admin_l('Новое') ?></strong><?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php admin_inbox_pager($messagePagination, $messagesUrl); ?>
    </div>
<?php endif; ?>
