<?php
declare(strict_types=1);

/**
 * Hierarchische Standorte & Räume (F-126) – Deutsch.
 */
return [
    'page_title'    => 'Standorte & Räume',
    'nav_label'     => 'Standorte & Räume',
    'btn_open_cmdb' => 'CMDB-Inventar',
    'btn_new_site'  => 'Neuer Standort',

    'stats' => [
        'total'     => '{count} Einträge',
        'sites'     => '{count} Standorte',
        'buildings' => '{count} Gebäude',
        'floors'    => '{count} Etagen',
        'rooms'     => '{count} Räume',
    ],

    'filter' => [
        'search_label'   => 'Suche',
        'search_ph'      => 'Name, Kürzel, Pfad oder Hinweis...',
        'site_label'     => 'Standort',
        'all_sites'      => 'Alle Standorte',
        'building_label' => 'Gebäude',
        'all_buildings'  => 'Alle Gebäude',
        'type_label'     => 'Ebene',
        'all_types'      => 'Alle Ebenen',
        'status_label'   => 'Status',
        'all_statuses'   => 'Alle Status',
        'btn_apply'      => 'Filtern',
        'btn_reset'      => 'Zurücksetzen',
    ],

    'status' => [
        'active'   => 'Aktiv',
        'inactive' => 'Deaktiviert',
    ],

    'table' => [
        'col_name'            => 'Standort / Hierarchie',
        'col_type'            => 'Ebene',
        'col_code'            => 'Kürzel',
        'col_usage'           => 'Verwendung',
        'col_status'          => 'Status',
        'col_actions'         => 'Aktionen',
        'empty'               => 'Es wurden noch keine Standorte angelegt. Starte mit einem Standort (z. B. Hauptsitz).',
        'empty_filtered'      => 'Keine Standorte entsprechen den gewählten Filterkriterien.',
        'usage_cis'           => '{count} CIs',
        'usage_users'         => '{count} Benutzer',
        'usage_children'      => '{count} Unterebenen',
        'usage_none'          => 'Unbenutzt',
        'btn_add_child_title' => 'Unterebene ({type}) hinzufügen',
        'btn_edit'            => 'Bearbeiten',
        'btn_activate'        => 'Aktivieren',
        'btn_deactivate'      => 'Deaktivieren',
        'btn_delete'          => 'Löschen',
    ],

    'confirm_delete'       => 'Möchtest du den Standort „{name}“ dauerhaft löschen?',
    'confirm_delete_title' => 'Standort löschen',
    'confirm_delete_btn'   => 'Dauerhaft löschen',

    'modal' => [
        'create_title' => 'Neuen Standort anlegen',
        'edit_title'   => 'Standort bearbeiten',
        'btn_close'    => 'Schließen',
        'btn_cancel'   => 'Abbrechen',
        'btn_save'     => 'Speichern',
    ],

    'form' => [
        'type_label'       => 'Ebene *',
        'parent_label'     => 'Übergeordneter Standort',
        'parent_none'      => '– Kein übergeordneter Standort (Oberste Ebene) –',
        'name_label'       => 'Bezeichnung *',
        'name_ph'          => 'z. B. Hauptsitz, Gebäude B, 2. OG, Raum 214',
        'code_label'       => 'Kürzel (Optional)',
        'code_ph'          => 'z. B. HQ, GEB-B, R-214',
        'description_label'=> 'Adresse / Orientierungshinweis (Optional)',
        'description_ph'   => 'z. B. Musterstraße 1 oder Nordflügel neben Aufzug',
        'sort_order_label' => 'Sortierung',
        'status_label'     => 'Status',
    ],

    'messages' => [
        'created'     => 'Standort „{name}“ wurde erfolgreich angelegt.',
        'updated'     => 'Standort „{name}“ wurde aktualisiert.',
        'activated'   => 'Standort „{name}“ wurde aktiviert.',
        'deactivated' => 'Standort „{name}“ wurde deaktiviert.',
        'deleted'     => 'Standort wurde dauerhaft gelöscht.',
        'save_error'  => 'Standort konnte nicht gespeichert werden: {message}',
    ],

    'errors' => [
        'not_found'                      => 'Der ausgewählte Standort wurde nicht gefunden.',
        'inactive'                       => 'Der ausgewählte Standort (oder eine übergeordnete Ebene) ist deaktiviert.',
        'duplicate_name'                 => 'Auf dieser Ebene existiert bereits ein Standort mit derselben Bezeichnung.',
        'type_change_blocked_by_children'=> 'Die Ebene kann nicht geändert werden, solange untergeordnete Einträge nicht dazu passen.',
        'parent_required'                => 'Für diese Ebene muss ein übergeordneter Standort gewählt werden.',
        'parent_not_found'               => 'Der gewählte übergeordnete Standort existiert nicht.',
        'parent_inactive'                => 'Der übergeordnete Standort ist deaktiviert und muss zuerst aktiviert werden.',
        'invalid_hierarchy'              => 'Die Ebene „{type}“ kann nicht unterhalb von „{parent_type}“ angelegt werden.',
        'cycle_detected'                 => 'Ein Standort kann nicht sich selbst oder einem eigenen Unterelement zugeordnet werden.',
        'delete_blocked_children'        => 'Löschen nicht möglich: Es sind noch {count} Unterebenen zugeordnet. Bitte zuerst entfernen oder deaktivieren.',
        'delete_blocked_cis'             => 'Löschen nicht möglich: Diesem Standort sind noch {count} CMDB-Assets zugeordnet. Bitte stattdessen deaktivieren.',
        'delete_blocked_users'           => 'Löschen nicht möglich: Diesem Standort sind noch {count} Benutzer zugeordnet. Bitte stattdessen deaktivieren.',
        'invalid_name'                   => 'Bitte gib eine gültige Bezeichnung (1 bis 150 Zeichen) an.',
        'invalid_code'                   => 'Das Kürzel darf maximal 50 Zeichen lang sein.',
        'invalid_description'            => 'Die Beschreibung darf maximal 500 Zeichen lang sein.',
    ],
];
