<?php
declare(strict_types=1);

/**
 * Generates AFTER INSERT / UPDATE / DELETE outbox triggers for localhost tables.
 * Usage: php sync/generate_triggers.php [table1,table2,...]
 */

require_once __DIR__ . '/../config/db.php';

$pdo->exec(file_get_contents(__DIR__ . '/setup_outbox.sql'));

$skipTables = ['sync_outbox', 'sync_applied_events'];
$filterArg = $argv[1] ?? '';
$requested = $filterArg !== '' ? array_map('trim', explode(',', $filterArg)) : [];

$tablesStmt = $pdo->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'");
$tables = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);

$createdCount = 0;

foreach ($tables as $table) {
    if (in_array($table, $skipTables, true)) {
        continue;
    }
    if ($requested && !in_array($table, $requested, true)) {
        continue;
    }

    // Find single-column PRIMARY KEY
    $pkStmt = $pdo->prepare(
        "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY'
         ORDER BY ORDINAL_POSITION ASC"
    );
    $pkStmt->execute([$table]);
    $pkCols = $pkStmt->fetchAll(PDO::FETCH_COLUMN);
    if (count($pkCols) !== 1) {
        echo "Skipping {$table}: requires single-column PRIMARY KEY.\n";
        continue;
    }
    $pkCol = $pkCols[0];

    $colStmt = $pdo->prepare(
        "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
         ORDER BY ORDINAL_POSITION ASC"
    );
    $colStmt->execute([$table]);
    $cols = $colStmt->fetchAll(PDO::FETCH_COLUMN);
    if (!$cols) {
        continue;
    }

    $jsonPairs = [];
    foreach ($cols as $col) {
        $safeCol = str_replace('`', '', $col);
        $jsonPairs[] = "'" . addslashes($safeCol) . "', NEW.`{$safeCol}`";
    }
    $jsonExpr = 'JSON_OBJECT(' . implode(', ', $jsonPairs) . ')';

    foreach (['INSERT', 'UPDATE', 'DELETE'] as $op) {
        $trgName = "trg_sync_{$table}_" . strtolower($op);
        $pdo->exec("DROP TRIGGER IF EXISTS `{$trgName}`");

        $pkExpr = $op === 'DELETE' ? "OLD.`{$pkCol}`" : "NEW.`{$pkCol}`";
        $payloadExpr = $op === 'DELETE' ? 'NULL' : $jsonExpr;

        $sql = "
        CREATE TRIGGER `{$trgName}` AFTER {$op} ON `{$table}`
        FOR EACH ROW
        BEGIN
          IF IFNULL(@SYNC_ORIGIN, '') <> 'sync_worker' THEN
            INSERT INTO `sync_outbox` (`event_uuid`, `table_name`, `operation`, `pk_column`, `pk_value`, `payload_json`)
            VALUES (UUID(), '{$table}', '{$op}', '{$pkCol}', CAST({$pkExpr} AS CHAR), {$payloadExpr});
          END IF;
        END";
        $pdo->exec($sql);
    }

    $createdCount++;
    echo "Triggers installed for `{$table}` (PK: {$pkCol})\n";
}

echo "Done. Installed triggers for {$createdCount} table(s).\n";
