<?php
declare(strict_types=1);

/*
 * Shared-hosting front controller.
 *
 * EthioDeploy serves the repository's top-level public/ directory. Keep the
 * application source in backend/ and delegate API requests to its existing
 * router so the same controllers, security checks, and database config apply.
 */
require __DIR__ . '/../backend/public/index.php';
