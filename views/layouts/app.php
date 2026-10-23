<?php
$currentUser = (array) \App\Core\Session::get('user', []);
$currentRole = (string) \App\Core\Session::get('role_slug', 'guest');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(\App\Core\Session::getCsrfToken()) ?>">
    <title><?= e($pageTitle ?? 'ServiceAnker') ?></title>
    <link rel="stylesheet" href="/assets/css/main.css?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/css/main.css') ? filemtime(dirname(__DIR__, 2) . '/public/assets/css/main.css') : '1' ?>">
    <link rel="stylesheet" href="/assets/css/components.css?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/css/components.css') ? filemtime(dirname(__DIR__, 2) . '/public/assets/css/components.css') : '1' ?>">
</head>
<body class="layout-app">
    <?php require dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <div class="app-main">
        <header class="app-topbar">
            <div class="topbar-title">
                <h1><?= e($pageTitle ?? 'ServiceAnker') ?></h1>
                <?php if ($currentRole === 'revisor'): ?>
                    <span class="badge badge-revisor" title="Nur Lesezugriff">
                        <?= svg_icon('lock') ?> Prüfmodus (nur Lesen)
                    </span>
                <?php endif; ?>
            </div>

            <div class="topbar-user">
                <a href="/profile" class="user-meta" style="text-decoration: none; color: inherit;" title="Mein Profil anzeigen">
                    <strong><?= e($currentUser['full_name'] ?? 'Unbekannt') ?></strong>
                    <span class="user-role"><?= e($currentUser['role_label'] ?? $currentRole) ?></span>
                </a>
                <a href="/profile" class="btn btn-outline btn-sm" title="Mein Profil & Kennwort">
                    <?= svg_icon('user') ?> Profil
                </a>
                <form method="post" action="/logout" class="logout-form">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-outline btn-sm">Abmelden</button>
                </form>
            </div>
        </header>

        <div class="app-scroll-area">
            <main class="app-content">
                <?php require dirname(__DIR__) . '/partials/flash_messages.php'; ?>
                <?= $content ?>
            </main>
        </div>
    </div>

    <script type="module" src="/assets/js/app.js"></script>
</body>
</html>
