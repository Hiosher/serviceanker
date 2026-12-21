<?php
declare(strict_types=1);

/**
 * Knowledge Base (KB) Strings (EN, F-074 – Milestone 2).
 */
return [
    'page_title'       => 'Knowledge Base – ServiceAnker',
    'show_page_title'  => '{title} – Knowledge Base – ServiceAnker',
    'edit_page_title'  => 'Edit {title} – Knowledge Base – ServiceAnker',

    'index' => [
        'count_badge'            => '{count, plural, one {1 Article} other {# Articles}}',
        'btn_new_article'        => 'New Article',
        'filter_search_label'    => 'Search',
        'filter_search_ph'       => 'Search keyword…',
        'filter_category_label'  => 'Category',
        'filter_category_all'    => 'All Categories',
        'btn_filter'             => 'Filter',
        'btn_reset'              => 'Reset',

        'doc_banner_title'       => 'ServiceAnker Documentation Center & Manuals',
        'doc_banner_desc'        => 'Central access to the user manual, system policies, and further documentation for your role.',
        'doc_banner_btn'         => 'Open Documentation Center',

        'empty'                  => 'No articles found.',
        'author_fallback'        => 'Support',
        'btn_view'               => 'View',
    ],

    'categories' => [
        'network_vpn'            => 'Network & VPN',
        'workplace_hardware'     => 'Workplace & Hardware',
        'email_collaboration'    => 'Email & Collaboration',
        'software_licenses'      => 'Software & Licenses',
        'security_identity'      => 'Security & Identity',
    ],

    'modal' => [
        'title'                  => 'New Article',
        'close_aria'             => 'Close dialog',
        'field_title'            => 'Title *',
        'field_title_ph'         => 'e.g. Set up VPN connection',
        'field_category'         => 'Category *',
        'field_visibility'       => 'Visibility *',
        'visibility_public'      => 'Public (all users)',
        'visibility_internal'    => 'Internal (staff only)',
        'field_content'          => 'Description *',
        'field_content_ph'       => 'Problem description and symptoms...',
        'field_solution'         => 'Solution *',
        'field_solution_ph'      => 'Resolution steps...',
        'field_keywords'         => 'Keywords (comma-separated)',
        'field_keywords_ph'      => 'e.g. password, reset, vpn',
        'btn_cancel'             => 'Cancel',
        'btn_publish'            => 'Publish',
    ],

    'show' => [
        'btn_back'               => 'Back',
        'meta_by_on'             => 'By {author} on {date}',
        'meta_views'             => '{count, plural, one {1 view} other {# views}}',
        'meta_helpful'           => '{count} helpful',
        'badge_internal'         => 'Internal',
        'heading_description'    => 'Description',
        'heading_solution'       => 'Solution',
        'helpful_question'       => 'Was this article helpful?',
        'btn_helpful_yes'        => 'Yes, helpful',
        'btn_helpful_no'         => 'No, report incident',
        'btn_edit'               => 'Edit',
        'btn_delete'             => 'Delete',
        'confirm_delete'         => 'Do you really want to permanently delete this knowledge base article?',
        'confirm_delete_title'   => 'Delete Article',
    ],

    'edit' => [
        'btn_back_article'       => 'Back to Article',
        'heading'                => 'Edit Article',
        'btn_save'               => 'Save Changes',
    ],

    'messages' => [
        'not_found'              => 'Knowledge base article not found.',
        'internal_only'          => 'This article is visible to internal IT staff only.',
        'published'              => 'Article \'{title}\' has been published.',
        'updated'                => 'Article \'{title}\' has been updated.',
        'deleted'                => 'Knowledge base article has been deleted.',
        'feedback_recorded'      => 'Feedback recorded.',
        'feedback_thanks'        => 'Thank you for your feedback!',
        'admin_manual_denied'    => 'Access denied: The Administrator Manual requires administrative privileges.',
    ],
];
