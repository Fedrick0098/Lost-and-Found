<?php
declare(strict_types=1);

/**
 * Disposable CI-only users for HTTP workflow tests.
 * Never run against a production database.
 */
$pdo = require __DIR__ . '/../config/database.php';
// Reset mutable settings left by the preceding MySQL integration test.
$pdo->exec("DELETE FROM system_settings WHERE setting_key = 'matching'");

$roles = $pdo->query("SELECT name, id FROM roles WHERE name IN ('student', 'admin')")->fetchAll(PDO::FETCH_KEY_PAIR);
if (!isset($roles['student'], $roles['admin'])) {
    throw new RuntimeException('Required roles are missing from the test schema.');
}

$suffix = bin2hex(random_bytes(6));
$password = 'HttpE2e-Only-Password-2026!';
$insert = $pdo->prepare(
    'INSERT INTO users (role_id, full_name, email, password_hash, account_status)
     VALUES (:role_id, :full_name, :email, :password_hash, \'active\')'
);
$accounts = [];
foreach ([
    ['key' => 'admin', 'role' => 'admin', 'name' => 'HTTP E2E Admin'],
    ['key' => 'lost', 'role' => 'student', 'name' => 'HTTP E2E Lost Owner'],
    ['key' => 'finder', 'role' => 'student', 'name' => 'HTTP E2E Finder'],
] as $account) {
    $email = $account['key'] . '-' . $suffix . '@http-e2e.test';
    $insert->execute([
        'role_id' => $roles[$account['role']],
        'full_name' => $account['name'],
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);
    $accounts[$account['key']] = ['email' => $email, 'password' => $password];
}
$accounts['category_id'] = (int) $pdo->query('SELECT id FROM item_categories WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
echo json_encode($accounts, JSON_THROW_ON_ERROR);
