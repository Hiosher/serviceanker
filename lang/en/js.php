<?php
declare(strict_types=1);

/**
 * Single Source of Truth for all frontend ES6 modules (`GET /i18n/{locale}.js`, EN, F-074).
 */
return [
    'common' => [
        'ok'      => 'OK',
        'cancel'  => 'Cancel',
        'close'   => 'Close',
        'confirm' => 'Confirm',
        'delete'  => 'Delete',
        'save'    => 'Save',
        'loading' => 'Loading...',
        'copied'  => 'Copied to clipboard.',
    ],

    'theme' => [
        'system' => 'System Default (Automatic)',
        'light'  => 'Light Mode',
        'dark'   => 'Dark Mode',
    ],

    'modal' => [
        'confirm_delete_title' => 'Confirm Deletion',
        'confirm_title'        => 'Confirmation Required',
        'alert_title'          => 'Notice',
        'prompt_title'         => 'Input Required',
        'prompt_placeholder'   => 'Enter value...',
        'error_default_title'  => 'An Error Occurred',
        'understood'           => 'Understood',
        'close_aria'           => 'Close',
    ],

    'topbar' => [
        'search_min_chars'    => 'Type at least 2 characters to search active modules available to you.',
        'search_loading'      => 'Searching active modules...',
        'search_no_results'   => 'No matching results found.',
        'search_error'        => 'Global search failed.',
        'pin_added'           => 'View pinned to your quick links.',
        'pin_removed'         => 'View removed from your quick links.',
        'pin_error'           => 'Quick link could not be updated.',
        'quick_links_empty'   => 'No personal quick links saved yet.',
        'quick_link_saved'    => 'Quick link saved.',
        'quick_link_deleted'  => 'Quick link removed.',
    ],
];
