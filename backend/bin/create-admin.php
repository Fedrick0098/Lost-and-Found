<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';

$name = trim((string) getenv('ADMIN_BOOTSTRAP_NAME'));
$email = strtolower(trim((string) getenv('ADMIN_BOOTSTRAP_EMAIL')));
$password = (string) getenv('ADMIN_BOOTSTRAP_PASSWORD');
$nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);

if ($nameLength < 2 || $nameLength > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || strlen($email) > 190 || strlen($password) < 12 || strlen($password) > 72) {
    fwrite(STDERR, "Set ADMIN_BOOTSTRAP_NAME, ADMIN_BOOTSTRAP_EMAIL and a 12-72 byte ADMIN_BOOTSTRAP_PASSWORD.\n");
    exit(1);
}

try {
    $pdo->beginTransaction();

    $adminRole = $pdo->query("SELECT id FROM roles WHERE name = 'admin' LIMIT 1 FOR UPDATE")->fetchColumn();

    if ($adminRole === false) {
        throw new RuntimeException('The admin role is missing. Import database/schema.sql first.');
    }

    $existingAdmin = $pdo->query(
        "SELECT COUNT(*)
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE r.name = 'admin'"
    )->fetchColumn();

    if ((int) $existingAdmin > 0) {
        throw new RuntimeException('An admin account already exists. Bootstrap is one-time only.');
    }

    $statement = $pdo->prepare(
        'INSERT INTO users (role_id, full_name, email, password_hash, account_status)
         VALUES (:role_id, :full_name, :email, :password_hash, \'active\')'
    );
    $statement->execute([
        'role_id' => $adminRole,
        'full_name' => $name,
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);

    $pdo->commit();
    fwrite(STDOUT, "Initial administrator created successfully. Remove bootstrap environment variables now.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, "Admin bootstrap failed: " . $exception->getMessage() . "\n");
    exit(1);
} finally {
    putenv('ADMIN_BOOTSTRAP_NAME');
    putenv('ADMIN_BOOTSTRAP_EMAIL');
    putenv('ADMIN_BOOTSTRAP_PASSWORD');
}
