<?php
/**
 * @var string $content
 * @var string|null $pageTitle
 */
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(\App\Core\Session::getCsrfToken()) ?>">
    <title><?= e($pageTitle ?? 'ServiceAnker') ?></title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="stylesheet" href="/assets/css/main.css">
    <link rel="stylesheet" href="/assets/css/components.css">
</head>
<body class="layout-guest">
    <main class="guest-container">
        <?php require dirname(__DIR__) . '/partials/flash_messages.php'; ?>
        <?= $content ?>
    </main>
    <script type="module" src="/assets/js/app.js"></script>
</body>
</html>
