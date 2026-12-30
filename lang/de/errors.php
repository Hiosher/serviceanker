<?php
declare(strict_types=1);

/**
 * Fehlerseiten, HTTP-Metadaten, Wartungsmodus & Modul-deaktiviert-Hinweise (DE, F-074).
 */
return [
    'back_to_home'  => 'Zur Startseite',
    'back_to_login' => 'Zur Anmeldung',
    'go_back'       => 'Zurück',

    'http' => [
        '401_title'        => 'Sitzung abgelaufen',
        '403_title'        => 'Zugriff verweigert',
        '403_message'      => 'Du hast keine Berechtigung für diese Aktion.',
        '404_title'        => 'Seite nicht gefunden',
        '404_message'      => 'Die angeforderte Ressource wurde nicht gefunden.',
        '419_title'        => 'Sitzung oder Formular abgelaufen',
        '500_title'        => 'Systemfehler aufgetreten',
        '500_message'      => 'Ein interner Systemfehler ist aufgetreten.',
        'reference_label'  => 'Fehler-Referenz-ID:',
        'reference_hint'   => 'Nenne diese ID bitte dem Support, damit der Fehler gezielt im Systemprotokoll gefunden werden kann.',
        'reference_copy'   => 'ID kopieren',
        'search_in_logs'   => 'In System-Logs suchen',
        'generic_title'    => 'Fehler aufgetreten',
        'generic_message'  => 'Die angeforderte Aktion konnte nicht ausgeführt werden.',
    ],

    'module_disabled' => [
        'heading'           => 'Funktion nicht aktiviert',
        'module_inactive'   => 'Das Modul {module} ist in deiner ServiceAnker-Instanz derzeit nicht aktiviert.',
        'contact_admin'     => 'Wenn du Zugriff auf diese Funktion benötigst, wende dich bitte an deinen zuständigen Systemadministrator.',
        'admin_hint_title'  => 'Hinweis für Administratoren',
        'admin_hint_body'   => 'Du kannst dieses Modul in den Systemeinstellungen unter Module & Funktionen aktivieren. Die Aktivierung unterliegt dem technischen Vier-Augen-Prinzip.',
        'goto_modules_btn'  => 'Zur Modulverwaltung',
        'back_home_btn'     => 'Zurück zur Startseite',
    ],

    'maintenance' => [
        'page_title'           => 'Wartungsmodus',
        'heading'              => 'Wartungsarbeiten im Gange',
        'description'          => 'ServiceAnker befindet sich aktuell im geplanten Wartungsmodus. Um Datenverluste und Inkonsistenzen während der laufenden Systemarbeiten zu verhindern, werden alle Zugriffe vorübergehend auf diese Hinweisseite umgeleitet.',
        'reason_label'         => 'Grund:',
        'reload_btn'           => 'Seite neu laden',
        'status_btn'           => 'Systemstatus',
        'eta_note'             => 'Voraussichtliche Dauer: wenige Minuten. Vielen Dank für deine Geduld!',
        'eta_until_label'      => 'Voraussichtlicher Abschluss:',
        'eta_until_value'      => '{datetime} Uhr',
        'eta_thanks_note'      => 'Vielen Dank für deine Geduld!',
        'eta_overdue_box'      => 'Geplanter Abschluss ({datetime} Uhr) überschritten – die Wartungsarbeiten dauern etwas länger als ursprünglich geplant.',
        'eta_overdue_note'     => 'Wir arbeiten mit Hochdruck am Abschluss. Vielen Dank für deine Geduld!',
        'json_message'         => 'Das System befindet sich aktuell im geplanten Wartungsmodus. Bitte versuche es in wenigen Minuten erneut.',
        'json_message_until'   => 'Das System befindet sich aktuell im geplanten Wartungsmodus (voraussichtlicher Abschluss: {datetime} Uhr).',
        'json_message_overdue' => 'Das System befindet sich aktuell im geplanten Wartungsmodus. Der ursprünglich geplante Abschluss ({datetime} Uhr) wurde überschritten; wir arbeiten am Abschluss.',
    ],
];
