<?php
declare(strict_types=1);

/**
 * Error pages, HTTP error metadata, maintenance screen, and disabled module notice (EN, F-074).
 */
return [
    'back_to_home'  => 'Back to Home',
    'back_to_login' => 'Go to Sign In',
    'go_back'       => 'Back',

    'http' => [
        '401_title'        => 'Session Expired',
        '403_title'        => 'Access Denied',
        '403_message'      => 'You do not have permission to perform this action.',
        '404_title'        => 'Page Not Found',
        '404_message'      => 'The requested resource could not be found.',
        '419_title'        => 'Session or Form Expired',
        '500_title'        => 'System Error Occurred',
        '500_message'      => 'An internal system error occurred.',
        'reference_label'  => 'Error reference ID:',
        'reference_hint'   => 'Please share this ID with support so the error can be located in the system logs.',
        'reference_copy'   => 'Copy ID',
        'search_in_logs'   => 'Search in system logs',
        'generic_title'    => 'An Error Occurred',
        'generic_message'  => 'The requested action could not be completed.',
    ],

    'module_disabled' => [
        'heading'           => 'Feature Not Enabled',
        'module_inactive'   => 'The module {module} is currently not enabled in your ServiceAnker instance.',
        'contact_admin'     => 'If you need access to this feature, please contact your system administrator.',
        'admin_hint_title'  => 'Note for Administrators',
        'admin_hint_body'   => 'You can enable this module under System Settings → Modules & Features. Activation requires technical dual control (four-eyes principle).',
        'goto_modules_btn'  => 'Open Module Management',
        'back_home_btn'     => 'Back to Home',
    ],

    'maintenance' => [
        'page_title'           => 'Maintenance Mode',
        'heading'              => 'Maintenance in Progress',
        'description'          => 'ServiceAnker is currently in scheduled maintenance mode. To prevent data loss or inconsistencies during ongoing system work, all requests are temporarily redirected to this page.',
        'reason_label'         => 'Reason:',
        'reload_btn'           => 'Reload Page',
        'status_btn'           => 'System Status',
        'eta_note'             => 'Expected duration: a few minutes. Thank you for your patience!',
        'eta_until_label'      => 'Expected completion:',
        'eta_until_value'      => '{datetime}',
        'eta_thanks_note'      => 'Thank you for your patience!',
        'eta_overdue_box'      => 'Scheduled completion ({datetime}) has passed – maintenance is taking slightly longer than originally planned.',
        'eta_overdue_note'     => 'We are working hard to complete the maintenance. Thank you for your patience!',
        'json_message'         => 'The system is currently in scheduled maintenance mode. Please try again in a few minutes.',
        'json_message_until'   => 'The system is currently in scheduled maintenance mode (expected completion: {datetime}).',
        'json_message_overdue' => 'The system is currently in scheduled maintenance mode. The originally scheduled completion ({datetime}) has passed; we are working to complete maintenance.',
    ],
];
