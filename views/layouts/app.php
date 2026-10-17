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
    <title><?= e($pageTitle ?? 'ServiceAnker ITSM') ?></title>
    <link rel="stylesheet" href="/assets/css/main.css">
    <link rel="stylesheet" href="/assets/css/components.css">
</head>
<body class="layout-app">
    <?php require dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <div class="app-main">
        <header class="app-topbar">
            <div class="topbar-title">
                <h1><?= e($pageTitle ?? 'ServiceAnker ITSM') ?></h1>
                <?php if ($currentRole === 'revisor'): ?>
                    <span class="badge badge-revisor" title="Alle schreibenden Aktionen sind durch die RevisorReadOnlyMiddleware gesperrt.">
                        🔒 Revisor-Prüfmodus (Read-Only)
                    </span>
                <?php endif; ?>
            </div>

            <div class="topbar-user">
                <div class="user-meta">
                    <strong><?= e($currentUser['full_name'] ?? 'Unbekannt') ?></strong>
                    <span class="user-role"><?= e($currentUser['role_label'] ?? $currentRole) ?></span>
                </div>
                <form method="post" action="/logout" class="logout-form">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-outline btn-sm">Abmelden</button>
                </form>
            </div>
        </header>

        <main class="app-content">
            <?php require dirname(__DIR__) . '/partials/flash_messages.php'; ?>
            <?= $content ?>
        </main>
    </div>

    <script type="module" src="/assets/js/app.js"></script>
</body>
</html>
