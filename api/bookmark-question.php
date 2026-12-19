<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'success' => false, 'error' => 'Session expired. Please log in again.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'success' => false, 'error' => 'Method not allowed.']);
    exit;
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    $body = $_POST;
}

$csrfSession = (string) ($_SESSION['exam_csrf'] ?? $_SESSION['csrf_token'] ?? '');
$csrfProvided = (string) ($body['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if ($csrfSession === '' || $csrfProvided === '' || !hash_equals($csrfSession, $csrfProvided)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'success' => false, 'error' => 'Invalid CSRF token.']);
    exit;
}

$qId = (int) ($body['question_id'] ?? 0);
$pId = !empty($body['paper_id']) ? (int) $body['paper_id'] : (!empty($body['ywp_id']) ? (int) $body['ywp_id'] : null);

if ($qId <= 0) {
    http_response_code(422);
    echo json_encode(['status' => 'error', 'success' => false, 'error' => 'Invalid question_id.']);
    exit;
}

try {
    // Ensure table exists (safe fallback)
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS student_bookmarks (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            question_id BIGINT UNSIGNED NOT NULL,
            paper_id BIGINT UNSIGNED NULL,
            personal_note TEXT NULL,
            revision_status ENUM("to_revise","mastered") NOT NULL DEFAULT "to_revise",
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_sb_user_question (user_id, question_id),
            KEY idx_sb_user_status (user_id, revision_status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $chk = $pdo->prepare('SELECT id FROM student_bookmarks WHERE user_id = ? AND question_id = ? LIMIT 1');
    $chk->execute([$userId, $qId]);

    if ($chk->fetch()) {
        $pdo->prepare('DELETE FROM student_bookmarks WHERE user_id = ? AND question_id = ?')->execute([$userId, $qId]);
        try {
            $pdo->prepare('DELETE FROM bookmarks WHERE user_id = ? AND question_id = ?')->execute([$userId, $qId]);
        } catch (Throwable) {}
        echo json_encode(['status' => 'success', 'success' => true, 'bookmarked' => false]);
    } else {
        $pdo->prepare('INSERT INTO student_bookmarks (user_id, question_id, paper_id, revision_status) VALUES (?, ?, ?, "to_revise")')
            ->execute([$userId, $qId, $pId]);
        try {
            $pdo->prepare('INSERT IGNORE INTO bookmarks (user_id, question_id) VALUES (?, ?)')->execute([$userId, $qId]);
        } catch (Throwable) {}
        echo json_encode(['status' => 'success', 'success' => true, 'bookmarked' => true]);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'success' => false, 'error' => 'Could not update bookmark.']);
}
