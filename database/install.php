<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: installer can only be executed from CLI.');
}

$config = require __DIR__ . '/../config/app.php';
$db = $config['db'];

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=%s', $db['host'], $db['port'], $db['charset']),
        $db['user'],
        $db['pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
        ]
    );

    $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
    $pdo->exec($schemaSql);

    // Reconnect directly to the created database
    $pdo->exec("USE `{$db['name']}`");

    $seedSql = file_get_contents(__DIR__ . '/seed.sql');
    $pdo->exec($seedSql);

    // Seed demo accounts for all 6 RBAC roles (password: Password@123)
    $passwordHash = password_hash('Password@123', PASSWORD_BCRYPT);
    $demoUsers = [
        [1, 'Dr. Arvind Sharma (Super Admin)', 'admin@pyqlab.in', '9876543210', 'UPSC', 'en'],
        [2, 'Meera Nair (Sub-Admin)', 'subadmin@pyqlab.in', '9876543211', 'UPSC', 'en'],
        [3, 'Prof. Rajesh Verma (SME)', 'sme@pyqlab.in', '9876543212', 'UGC_NET', 'hi'],
        [4, 'Ananya Gupta (Moderator)', 'moderator@pyqlab.in', '9876543213', 'UPPSC', 'en'],
        [5, 'Karan Singh (Support)', 'support@pyqlab.in', '9876543214', 'BPSC', 'hi'],
        [6, 'Priya Mishra (Student)', 'student@pyqlab.in', '9876543215', 'UPSC', 'en'],
    ];

    $stmt = $pdo->prepare(
        'INSERT INTO users (role_id, full_name, email, phone, password_hash, preferred_exam, preferred_lang, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, "active")
         ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), role_id = VALUES(role_id), password_hash = VALUES(password_hash)'
    );

    foreach ($demoUsers as $u) {
        $stmt->execute([$u[0], $u[1], $u[2], $u[3], $passwordHash, $u[4], $u[5]]);
    }

    echo "Database '{$db['name']}' initialized and seeded successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Installation failed: " . $e->getMessage() . "\n");
    exit(1);
}
