<?php
declare(strict_types=1);

/**
 * Smoke-test INSERT, UPDATE, and DELETE outbox capture on localhost.
 * Usage: C:\xampp\php\php.exe sync/test_sync.php
 */

require_once __DIR__ . '/../config/db.php';

$pdo->exec('CREATE TABLE IF NOT EXISTS `_sync_test` (`id` INT AUTO_INCREMENT PRIMARY KEY, `val` VARCHAR(100))');

// Ensure triggers exist for _sync_test
passthru('C:\xampp\php\php.exe ' . escapeshellarg(__DIR__ . '/generate_triggers.php') . ' _sync_test');

$pdo->prepare('INSERT INTO _sync_test (val) VALUES (?)')->execute(['initial']);
$id = (int) $pdo->lastInsertId();
$pdo->prepare('UPDATE _sync_test SET val = ? WHERE id = ?')->execute(['updated', $id]);
$pdo->prepare('DELETE FROM _sync_test WHERE id = ?')->execute([$id]);

$rows = $pdo->prepare('SELECT operation, pk_value, status FROM sync_outbox WHERE table_name = "_sync_test" AND pk_value = ? ORDER BY id ASC');
$rows->execute([(string) $id]);
$events = $rows->fetchAll(PDO::FETCH_ASSOC);

echo "Captured events for _sync_test#{$id}:\n";
foreach ($events as $ev) {
    echo "  - {$ev['operation']} (PK={$ev['pk_value']}, status={$ev['status']})\n";
}

// Clean up test table & test outbox rows
$pdo->exec('DROP TABLE IF EXISTS `_sync_test`');
$pdo->prepare('DELETE FROM sync_outbox WHERE table_name = "_sync_test" AND pk_value = ?')->execute([(string) $id]);
