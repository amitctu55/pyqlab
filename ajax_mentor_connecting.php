<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
pyqlab_start_session();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

$staffId = !empty($_SESSION['staff_id'])
    ? (int) $_SESSION['staff_id']
    : (!empty($_SESSION['user_id']) && ($_SESSION['role_slug'] ?? 'student') !== 'student' ? (int) $_SESSION['user_id'] : 0);

if ($staffId <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Mentor or Admin authentication required.']);
    exit;
}

$uStmt = $pdo->prepare(
    'SELECT u.id, u.full_name, u.status, r.slug AS role_slug
     FROM users u
     JOIN roles r ON r.id = u.role_id
     WHERE u.id = ? LIMIT 1'
);
$uStmt->execute([$staffId]);
$staffUser = $uStmt->fetch();
if (!$staffUser || $staffUser['status'] !== 'active' || $staffUser['role_slug'] === 'student') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Mentor or Admin authorization required.']);
    exit;
}

$raw = file_get_contents('php://input');
$input = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
if (!is_array($input)) {
    $input = $_POST;
}

$csrf = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf_token'] ?? '');
if (!pyqlab_verify_csrf($csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']);
    exit;
}

$reqId = (int) ($input['request_id'] ?? 0);
$connAction = strtolower(trim((string) ($input['action'] ?? 'connecting')));
if ($reqId <= 0 || !in_array($connAction, ['connecting', 'idle'], true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Valid request_id and action (connecting/idle) are required.']);
    exit;
}

$rStmt = $pdo->prepare(
    'SELECT mr.id, mr.status, mr.meeting_link, mr.mentor_id, m.user_id AS mentor_user_id
     FROM mentorship_requests mr
     JOIN mentors m ON m.id = mr.mentor_id
     WHERE mr.id = ? LIMIT 1'
);
$rStmt->execute([$reqId]);
$reqRow = $rStmt->fetch();
if (!$reqRow) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Mentorship request not found.']);
    exit;
}

$roleSlug = (string) $staffUser['role_slug'];
if (!in_array($roleSlug, ['super_admin', 'admin', 'sub_admin'], true) && (int) $reqRow['mentor_user_id'] > 0 && (int) $reqRow['mentor_user_id'] !== $staffId) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'You do not have permission to access this mentorship request.']);
    exit;
}

if (($reqRow['status'] ?? '') === 'Completed') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Session is already completed.']);
    exit;
}

try {
    $pdo->beginTransaction();

    $pdo->prepare(
        'UPDATE mentorship_requests
         SET chat_connection_status = ?, connecting_updated_at = NOW()
         WHERE id = ?'
    )->execute([$connAction, $reqId]);

    $insertedMsg = null;
    if ($connAction === 'connecting') {
        $senderRole = in_array($roleSlug, ['super_admin', 'admin'], true) ? 'ADMIN' : 'MENTOR';
        $sysText = 'Mentor is connecting to the session...';
        $ins = $pdo->prepare(
            'INSERT INTO mentorship_messages (request_id, sender_user_id, sender_role, message_type, message_text)
             VALUES (?, ?, ?, "system_connecting", ?)'
        );
        $ins->execute([$reqId, $staffId, $senderRole, $sysText]);
        $msgId = (int) $pdo->lastInsertId();
        $insertedMsg = [
            'id' => $msgId,
            'request_id' => $reqId,
            'sender_user_id' => $staffId,
            'sender_name' => (string) $staffUser['full_name'],
            'sender_role' => $senderRole,
            'message_type' => 'system_connecting',
            'message_text' => $sysText,
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'connection_status' => $connAction,
        'meeting_link' => (string) ($reqRow['meeting_link'] ?? ''),
        'message' => $insertedMsg,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ajax_mentor_connecting error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not update connection status.']);
}
