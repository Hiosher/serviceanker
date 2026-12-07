<?php
declare(strict_types=1);

/**
 * Single Source of Truth für alle Frontend-ES6-Module (`GET /i18n/{locale}.js`, DE, F-074).
 */
return [
    'common' => [
        'ok'      => 'OK',
        'cancel'  => 'Abbrechen',
        'close'   => 'Schließen',
        'confirm' => 'Bestätigen',
        'delete'  => 'Löschen',
        'save'    => 'Speichern',
        'loading' => 'Wird geladen...',
        'copied'  => 'In die Zwischenablage kopiert.',
    ],

    'theme' => [
        'system' => 'Systemstandard (Automatisch)',
        'light'  => 'Heller Modus',
        'dark'   => 'Dunkler Modus',
    ],

    'modal' => [
        'confirm_delete_title' => 'Löschen bestätigen',
        'confirm_title'        => 'Bestätigung erforderlich',
        'alert_title'          => 'Hinweis',
        'prompt_title'         => 'Eingabe erforderlich',
        'prompt_placeholder'   => 'Eingabe...',
        'error_default_title'  => 'Fehler aufgetreten',
        'understood'           => 'Verstanden',
        'close_aria'           => 'Schließen',
    ],

    'topbar' => [
        'search_min_chars'    => 'Gib mindestens 2 Zeichen ein, um aktive und für dich freigegebene Module zu durchsuchen.',
        'search_loading'      => 'Durchsuche aktive Module...',
        'search_no_results'   => 'Keine passenden Treffer gefunden.',
        'search_error'        => 'Fehler bei der globalen Suche.',
        'pin_added'           => 'Ansicht zu deinen Schnellzugriffen hinzugefügt.',
        'pin_removed'         => 'Ansicht aus deinen Schnellzugriffen entfernt.',
        'pin_error'           => 'Schnellzugriff konnte nicht aktualisiert werden.',
        'quick_links_empty'   => 'Noch keine persönlichen Schnellzugriffe hinterlegt.',
        'quick_link_saved'    => 'Schnellzugriff gespeichert.',
        'quick_link_deleted'  => 'Schnellzugriff entfernt.',
    ],
];
