<?php
declare(strict_types=1);

/**
 * Real-time Outbox Sync Worker (Localhost -> Remote MySQL/MariaDB over SSL/TLS).
 * Run as a CLI daemon: C:\xampp\php\php.exe sync/worker.php
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

function loadSyncEnv(string $path): array
{
    $vars = [];
    if (!is_file($path)) {
        return $vars;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $k = trim(substr($line, 0, $pos));
        $v = trim(substr($line, $pos + 1));
        $vars[$k] = trim($v, "\"'");
    }
    return $vars;
}

$envFile = is_file(__DIR__ . '/.env.sync') ? __DIR__ . '/.env.sync' : __DIR__ . '/.env.sync.example';
$cfg = loadSyncEnv($envFile);

$localDsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $cfg['LOCAL_DB_HOST'] ?? '127.0.0.1',
    $cfg['LOCAL_DB_PORT'] ?? '3306',
    $cfg['LOCAL_DB_NAME'] ?? 'pyq_ai'
);
$localPdo = new PDO($localDsn, $cfg['LOCAL_DB_USER'] ?? 'root', $cfg['LOCAL_DB_PASS'] ?? '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

function connectRemote(array $cfg): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $cfg['REMOTE_DB_HOST'] ?? '',
        $cfg['REMOTE_DB_PORT'] ?? '3306',
        $cfg['REMOTE_DB_NAME'] ?? ''
    );
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 8,
    ];
    if (!empty($cfg['REMOTE_SSL_CA']) && is_file($cfg['REMOTE_SSL_CA'])) {
        $opts[PDO::MYSQL_ATTR_SSL_CA] = $cfg['REMOTE_SSL_CA'];
        $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    } else {
        $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }
    $pdo = new PDO($dsn, $cfg['REMOTE_DB_USER'] ?? '', $cfg['REMOTE_DB_PASS'] ?? '', $opts);
    $pdo->exec("SET @SYNC_ORIGIN = 'sync_worker'");
    if (($cfg['SYNC_FK_CHECKS'] ?? '0') === '0') {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    }
    return $pdo;
}

$pollMs = max(200, (int) ($cfg['SYNC_POLL_MS'] ?? 1000));
$batchSize = max(1, min(500, (int) ($cfg['SYNC_BATCH_SIZE'] ?? 50)));
$remotePdo = null;

echo "[" . date('Y-m-d H:i:s') . "] Sync worker started (poll={$pollMs}ms, batch={$batchSize}).\n";

while (true) {
    try {
        $stmt = $localPdo->prepare(
            "SELECT * FROM sync_outbox
             WHERE status IN ('pending', 'failed') AND next_retry_at <= NOW()
             ORDER BY id ASC
             LIMIT ?"
        );
        $stmt->bindValue(1, $batchSize, PDO::PARAM_INT);
        $stmt->execute();
        $events = $stmt->fetchAll();

        if (!$events) {
            usleep($pollMs * 1000);
            continue;
        }

        if ($remotePdo === null) {
            $remotePdo = connectRemote($cfg);
            echo "[" . date('Y-m-d H:i:s') . "] Connected to remote DB.\n";
        }

        foreach ($events as $ev) {
            $id = (int) $ev['id'];
            $uuid = (string) $ev['event_uuid'];
            $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $ev['table_name']);
            $pkCol = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $ev['pk_column']);
            $pkVal = (string) $ev['pk_value'];
            $op = (string) $ev['operation'];

            try {
                $remotePdo->beginTransaction();

                // Idempotency check on remote
                $chk = $remotePdo->prepare('SELECT 1 FROM sync_applied_events WHERE event_uuid = ? LIMIT 1');
                $chk->execute([$uuid]);
                if (!$chk->fetchColumn()) {
                    if ($op === 'DELETE') {
                        $del = $remotePdo->prepare("DELETE FROM `{$table}` WHERE `{$pkCol}` = ?");
                        $del->execute([$pkVal]);
                    } else {
                        $row = json_decode((string) $ev['payload_json'], true);
                        if (!is_array($row) || !$row) {
                            throw new RuntimeException('Invalid JSON payload.');
                        }
                        $cols = array_keys($row);
                        $quotedCols = array_map(static fn($c) => '`' . preg_replace('/[^a-zA-Z0-9_]/', '', (string) $c) . '`', $cols);
                        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
                        $updates = [];
                        foreach ($quotedCols as $qc) {
                            $updates[] = "{$qc} = VALUES({$qc})";
                        }
                        $sql = "INSERT INTO `{$table}` (" . implode(', ', $quotedCols) . ")
                                VALUES ({$placeholders})
                                ON DUPLICATE KEY UPDATE " . implode(', ', $updates);
                        $ins = $remotePdo->prepare($sql);
                        $ins->execute(array_values($row));
                    }

                    $remotePdo->prepare('INSERT IGNORE INTO sync_applied_events (event_uuid) VALUES (?)')->execute([$uuid]);
                }

                $remotePdo->commit();

                $localPdo->prepare("UPDATE sync_outbox SET status = 'synced', synced_at = NOW(), last_error = NULL WHERE id = ?")
                    ->execute([$id]);
            } catch (Throwable $e) {
                if ($remotePdo && $remotePdo->inTransaction()) {
                    $remotePdo->rollBack();
                }
                $attempts = (int) $ev['attempts'] + 1;
                $backoffSec = min(300, (int) pow(2, min(8, $attempts)));
                $localPdo->prepare(
                    "UPDATE sync_outbox
                     SET status = 'failed', attempts = ?, last_error = ?, next_retry_at = DATE_ADD(NOW(), INTERVAL ? SECOND)
                     WHERE id = ?"
                )->execute([$attempts, substr($e->getMessage(), 0, 1000), $backoffSec, $id]);

                echo "[" . date('Y-m-d H:i:s') . "] Event #{$id} failed (retry in {$backoffSec}s): {$e->getMessage()}\n";
                // Reset remote connection on transport errors
                $remotePdo = null;
                break;
            }
        }
    } catch (Throwable $outerErr) {
        echo "[" . date('Y-m-d H:i:s') . "] Worker loop error: {$outerErr->getMessage()}\n";
        $remotePdo = null;
        sleep(3);
    }
}
