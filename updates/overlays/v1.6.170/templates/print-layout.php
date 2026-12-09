<?php
if (!defined('SITE_ROOT')) {
    http_response_code(404);
    exit;
}

$printContent = preg_replace('~</?a\b[^>]*>~i', '', $content);
?>
<!doctype html>
<html lang="<?= site_escape($page['language'] ?? 'ru') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= site_escape($title) ?></title>
    <style>
        :root { color-scheme: light; }
        body { margin: 24px auto; padding: 0 16px; max-width: 1100px; background: #fff; color: #000; font: 14px/1.35 Arial, sans-serif; }
        h1, h2, h3 { break-after: avoid; }
        table { width: 100%; border-collapse: collapse; table-layout: auto; margin: 10px 0 16px; }
        thead { display: table-header-group; }
        th, td { padding: 3px 6px; border: 1px solid #aaa; text-align: left; vertical-align: top; }
        th, td, tr[style] { background: #fff !important; color: #000 !important; }
        tr { break-inside: avoid; }
        .legacy-price-wrap:has(tbody:empty), .legacy-price-photo, .legacy-price-thumb, .ss-print-navigation { display: none; }
        @page { margin: 12mm; }
        @media print { body { margin: 0; padding: 0; max-width: none; font-size: 10pt; } }
    </style>
</head>
<body>
    <main>
        <h1><?= site_escape($heading) ?></h1>
        <?= $printContent ?>
    </main>
</body>
</html>
