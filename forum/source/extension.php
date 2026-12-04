<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }
require_once SITE_ROOT . '/app/forum-module.php';
return [
    'forum' => [
        'kind' => 'single',
        'label' => 'Forum',
        'render' => 'forum_module_render',
    ],
];
