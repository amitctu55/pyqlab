<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$sendJson = static function (array $payload, int $code = 200): never {
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
};

try {
    $config = require __DIR__ . '/../config/app.php';
    require_once __DIR__ . '/../config/db.php';
    require_once __DIR__ . '/helpers.php';
    require_once __DIR__ . '/middleware/AuthMiddleware.php';

    $user = AuthMiddleware::authenticate($pdo, $config);
    $userId = (int) $user['id'];

    $rawBody = file_get_contents('php://input');
    $body = is_string($rawBody) && trim($rawBody) !== '' ? json_decode($rawBody, true) : null;
    if (!is_array($body)) {
        $body = $_POST;
    }

    $action = trim((string) ($_GET['action'] ?? $body['action'] ?? 'sync'));
    $attemptId = (int) ($body['attempt_id'] ?? $_GET['attempt_id'] ?? 0);

    if ($attemptId <= 0) {
        $sendJson(['success' => false, 'error' => 'Valid attempt_id is required.'], 422);
    }

    $stmt = $pdo->prepare(
        'SELECT ta.*, t.allow_test_pause, t.max_pauses,
                TIMESTAMPDIFF(SECOND, ta.last_tick_at, NOW()) AS elapsed_since_tick
         FROM test_attempts ta
         JOIN tests t ON t.id = ta.test_id
         WHERE ta.id = ? AND ta.user_id = ? LIMIT 1'
    );
    $stmt->execute([$attemptId, $userId]);
    $attempt = $stmt->fetch();

    if (!$attempt) {
        $sendJson(['success' => false, 'error' => 'Attempt not found.'], 404);
    }

    if ($attempt['status'] !== 'in_progress' || $attempt['timer_status'] === 'submitted') {
        $sendJson([
            'success' => true,
            'timer_status' => 'submitted',
            'remaining_seconds' => 0,
            'pause_count' => (int) ($attempt['pause_count'] ?? 0),
            'auto_submit' => true,
        ]);
    }

    $remaining = (int) $attempt['time_remaining_seconds'];
    $timerStatus = (string) ($attempt['timer_status'] ?: 'running');
    $pauseCount = (int) ($attempt['pause_count'] ?? 0);
    $elapsed = ($attempt['last_tick_at'] !== null && $attempt['elapsed_since_tick'] !== null)
        ? max(0, (int) $attempt['elapsed_since_tick'])
        : 0;

    // Helper: deduct elapsed seconds if currently running
    if ($timerStatus === 'running' && $elapsed > 0) {
        $remaining = max(0, $remaining - $elapsed);
    }

    switch ($action) {
        case 'sync':
        case 'tick':
            if ($timerStatus === 'running') {
                $pdo->prepare('UPDATE test_attempts SET time_remaining_seconds = ?, last_tick_at = NOW() WHERE id = ?')
                    ->execute([$remaining, $attemptId]);
            }
            $sendJson([
                'success' => true,
                'timer_status' => $timerStatus,
                'remaining_seconds' => $remaining,
                'pause_count' => $pauseCount,
                'auto_submit' => $remaining <= 0,
            ]);

        case 'pause':
            if ((int) ($attempt['allow_test_pause'] ?? 1) !== 1) {
                $sendJson(['success' => false, 'error' => 'Pausing is disabled for this test.'], 403);
            }
            $maxPauses = (int) ($attempt['max_pauses'] ?? 0);
            if ($maxPauses > 0 && $pauseCount >= $maxPauses && $timerStatus !== 'paused') {
                $sendJson(['success' => false, 'error' => "Maximum pause limit ({$maxPauses}) reached."], 422);
            }
            if ($timerStatus !== 'paused') {
                $pauseCount++;
                $pdo->prepare(
                    'UPDATE test_attempts
                     SET time_remaining_seconds = ?, timer_status = "paused", paused_at = NOW(), last_tick_at = NOW(), pause_count = ?
                     WHERE id = ?'
                )->execute([$remaining, $pauseCount, $attemptId]);
            }
            $sendJson([
                'success' => true,
                'timer_status' => 'paused',
                'remaining_seconds' => $remaining,
                'pause_count' => $pauseCount,
                'auto_submit' => $remaining <= 0,
            ]);

        case 'resume':
            $pdo->prepare(
                'UPDATE test_attempts
                 SET timer_status = "running", last_tick_at = NOW(), paused_at = NULL
                 WHERE id = ?'
            )->execute([$attemptId]);
            $sendJson([
                'success' => true,
                'timer_status' => 'running',
                'remaining_seconds' => $remaining,
                'pause_count' => $pauseCount,
                'auto_submit' => $remaining <= 0,
            ]);

        default:
            $sendJson(['success' => false, 'error' => 'Unknown timer action.'], 404);
    }
} catch (Throwable $e) {
    $sendJson(['success' => false, 'error' => $e->getMessage()], 500);
}
