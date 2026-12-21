<?php
declare(strict_types=1);

/**
 * Wissensdatenbank (KB) Texte (DE, F-074 – Meilenstein 2).
 */
return [
    'page_title'       => 'Wissensdatenbank – ServiceAnker',
    'show_page_title'  => '{title} – Wissensdatenbank – ServiceAnker',
    'edit_page_title'  => '{title} bearbeiten – Wissensdatenbank – ServiceAnker',

    'index' => [
        'count_badge'            => '{count} Artikel',
        'btn_new_article'        => 'Neuer Artikel',
        'filter_search_label'    => 'Suche',
        'filter_search_ph'       => 'Suchbegriff…',
        'filter_category_label'  => 'Kategorie',
        'filter_category_all'    => 'Alle Kategorien',
        'btn_filter'             => 'Filtern',
        'btn_reset'              => 'Zurücksetzen',

        'doc_banner_title'       => 'ServiceAnker Dokumentations-Center & Handbücher',
        'doc_banner_desc'        => 'Zentraler Zugriff auf das Benutzer-Handbuch, Systemrichtlinien und weiterführende Dokumentationen für deine Rolle.',
        'doc_banner_btn'         => 'Dokumentations-Center öffnen',

        'empty'                  => 'Keine Artikel gefunden.',
        'author_fallback'        => 'Support',
        'btn_view'               => 'Ansehen',
    ],

    'categories' => [
        'network_vpn'            => 'Netzwerk & VPN',
        'workplace_hardware'     => 'Arbeitsplatz & Hardware',
        'email_collaboration'    => 'E-Mail & Collaboration',
        'software_licenses'      => 'Software & Lizenzen',
        'security_identity'      => 'Sicherheit & Identität',
    ],

    'modal' => [
        'title'                  => 'Neuer Artikel',
        'close_aria'             => 'Dialog schließen',
        'field_title'            => 'Titel *',
        'field_title_ph'         => 'z.B. VPN-Verbindung einrichten',
        'field_category'         => 'Kategorie *',
        'field_visibility'       => 'Sichtbarkeit *',
        'visibility_public'      => 'Öffentlich (alle Benutzer)',
        'visibility_internal'    => 'Intern (nur Mitarbeiter)',
        'field_content'          => 'Beschreibung *',
        'field_content_ph'       => 'Problembeschreibung und Anzeichen...',
        'field_solution'         => 'Lösung *',
        'field_solution_ph'      => 'Schritte zur Lösung...',
        'field_keywords'         => 'Schlagwörter (kommagetrennt)',
        'field_keywords_ph'      => 'z.B. passwort, reset, vpn',
        'btn_cancel'             => 'Abbrechen',
        'btn_publish'            => 'Veröffentlichen',
    ],

    'show' => [
        'btn_back'               => 'Zurück',
        'meta_by_on'             => 'Von {author} am {date}',
        'meta_views'             => '{count, plural, one {1 Aufruf} other {# Aufrufe}}',
        'meta_helpful'           => '{count} positiv',
        'badge_internal'         => 'Intern',
        'heading_description'    => 'Beschreibung',
        'heading_solution'       => 'Lösung',
        'helpful_question'       => 'War dieser Artikel hilfreich?',
        'btn_helpful_yes'        => 'Ja, hilfreich',
        'btn_helpful_no'         => 'Nein, Störung melden',
        'btn_edit'               => 'Bearbeiten',
        'btn_delete'             => 'Löschen',
        'confirm_delete'         => 'Möchtest du diesen Wissensdatenbank-Artikel wirklich unwiderruflich löschen?',
        'confirm_delete_title'   => 'Artikel löschen',
    ],

    'edit' => [
        'btn_back_article'       => 'Zurück zum Artikel',
        'heading'                => 'Artikel bearbeiten',
        'btn_save'               => 'Änderungen speichern',
    ],

    'messages' => [
        'not_found'              => 'Wissensdatenbank-Artikel nicht gefunden.',
        'internal_only'          => 'Dieser Artikel ist nur für interne IT-Mitarbeiter sichtbar.',
        'published'              => 'Artikel \'{title}\' wurde veröffentlicht.',
        'updated'                => 'Artikel \'{title}\' wurde erfolgreich aktualisiert.',
        'deleted'                => 'Wissensdatenbank-Artikel wurde gelöscht.',
        'feedback_recorded'      => 'Feedback erfasst.',
        'feedback_thanks'        => 'Vielen Dank für deine Rückmeldung!',
        'admin_manual_denied'    => 'Zugriff verweigert: Das Administrator-Handbuch erfordert Administrationsrechte.',
    ],
];
