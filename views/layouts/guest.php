<?php
/**
 * @var string $content
 * @var string|null $pageTitle
 */
$rawTheme = (string) ($_COOKIE['serviceanker_theme'] ?? 'system');
$currentTheme = in_array($rawTheme, ['system', 'light', 'dark'], true) ? $rawTheme : 'system';
?>
<!DOCTYPE html>
<html lang="de" data-theme="<?= e($currentTheme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(\App\Core\Session::getCsrfToken()) ?>">
    <title><?= e($pageTitle ?? 'ServiceAnker') ?></title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="stylesheet" href="/assets/css/main.css?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/css/main.css') ? filemtime(dirname(__DIR__, 2) . '/public/assets/css/main.css') : '1' ?>">
    <link rel="stylesheet" href="/assets/css/components.css?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/css/components.css') ? filemtime(dirname(__DIR__, 2) . '/public/assets/css/components.css') : '1' ?>">
</head>
<body class="layout-guest">
    <main class="guest-container">
        <?php require dirname(__DIR__) . '/partials/flash_messages.php'; ?>
        <?= $content ?>
    </main>
    <script type="module" src="/assets/js/app.js?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/js/app.js') ? filemtime(dirname(__DIR__, 2) . '/public/assets/js/app.js') : '1' ?>"></script>
</body>
</html>
