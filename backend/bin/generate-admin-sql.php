<?php
declare(strict_types=1);

/**
 * Generate a one-time Admin INSERT statement for hosts without CLI access.
 *
 * Run locally, then execute the generated SQL in the hosting provider's
 * private SQL editor. The password is hashed here and is never written
 * into the repository or sent to the hosting provider as plain text.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

$name = trim((string) getenv('ADMIN_BOOTSTRAP_NAME'));
$email = strtolower(trim((string) getenv('ADMIN_BOOTSTRAP_EMAIL')));
$password = (string) getenv('ADMIN_BOOTSTRAP_PASSWORD');

$nameLength = function_exists('mb_strlen')
    ? mb_strlen($name, 'UTF-8')
    : strlen($name);

if ($nameLength < 2 || $nameLength > 150
    || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || strlen($email) > 190
    || strlen($password) < 12
    || strlen($password) > 72) {
    fwrite(STDERR, "Set ADMIN_BOOTSTRAP_NAME, ADMIN_BOOTSTRAP_EMAIL and a 12-72 byte ADMIN_BOOTSTRAP_PASSWORD.\n");
    exit(1);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
if (!is_string($passwordHash)) {
    fwrite(STDERR, "Unable to hash the Admin password.\n");
    exit(1);
}

$toSqlText = static fn (string $value): string =>
    "CONVERT(0x" . bin2hex($value) . " USING utf8mb4)";

$nameSql = $toSqlText($name);
$emailSql = $toSqlText($email);
$passwordHashSql = $toSqlText($passwordHash);

$sql = <<<SQL
-- Run once in the target database after importing database/schema.sql.
-- This creates an active Admin only when no Admin account exists.
INSERT INTO users (role_id, full_name, email, password_hash, account_status)
SELECT
    roles.id,
    {$nameSql},
    {$emailSql},
    {$passwordHashSql},
    'active'
FROM roles
WHERE roles.name = 'admin'
  AND NOT EXISTS (
      SELECT 1
      FROM users AS existing_admin
      WHERE existing_admin.role_id = roles.id
  );

SELECT ROW_COUNT() AS admin_accounts_created;
SQL;

fwrite(STDOUT, $sql . PHP_EOL);

putenv('ADMIN_BOOTSTRAP_NAME');
putenv('ADMIN_BOOTSTRAP_EMAIL');
putenv('ADMIN_BOOTSTRAP_PASSWORD');
