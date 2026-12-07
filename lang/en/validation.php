<?php
declare(strict_types=1);

/**
 * Validation & domain error messages (EN, F-074).
 */
return [
    'locale' => [
        'db_unavailable'            => 'Database connection is unavailable; language settings cannot be saved at this time.',
        'invalid_default'           => 'The selected default language is not installed or invalid.',
        'default_not_in_env_enabled'=> 'The default language must be included in the languages enabled via APP_ENABLED_LOCALES.',
        'not_enabled'               => 'The requested language is not enabled in this instance.',
    ],
];
