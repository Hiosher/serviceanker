<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI Seeder Entrypoint
 * Aufruf im Container: docker compose exec app php cli/seed.php
 */

require_once dirname(__DIR__) . '/database/seeds/seed.php';
