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
    require_once __DIR__ . '/../config/db.php';

    $userId = !empty($_SESSION['staff_id'])
        ? (int) $_SESSION['staff_id']
        : (!empty($_SESSION['student_id']) ? (int) $_SESSION['student_id'] : (!empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0));
    if ($userId <= 0) {
        $sendJson(['success' => false, 'error' => 'Authentication required.'], 401);
    }

    $uStmt = $pdo->prepare(
        'SELECT u.id, u.full_name, u.email, r.slug AS role_slug
         FROM users u LEFT JOIN roles r ON r.id = u.role_id
         WHERE u.id = ? LIMIT 1'
    );
    $uStmt->execute([$userId]);
    $currentUser = $uStmt->fetch();
    if (!$currentUser) {
        $sendJson(['success' => false, 'error' => 'User not found.'], 401);
    }

    $roleSlug = strtolower((string) ($currentUser['role_slug'] ?? 'student'));
    $isStaff = ($roleSlug !== 'student');

    $rawBody = file_get_contents('php://input');
    $body = is_string($rawBody) && trim($rawBody) !== '' ? json_decode($rawBody, true) : null;
    if (!is_array($body)) {
        $body = $_POST;
    }

    $action = trim((string) ($_GET['action'] ?? $body['action'] ?? ''));

    switch ($action) {
        case 'list_mentors':
            $rows = $pdo->query(
                'SELECT id, full_name, title_bio, exams_csv, subjects_csv, experience_years, rating, sessions_completed, slot_status
                 FROM mentors WHERE is_active = 1 ORDER BY id ASC'
            )->fetchAll();
            $sendJson(['success' => true, 'mentors' => $rows]);

        case 'student_requests':
            $stmt = $pdo->prepare(
                'SELECT mr.*, m.full_name AS mentor_name, m.title_bio AS mentor_bio,
                        t.title AS attempt_test_title, ta.score AS attempt_score, ta.accuracy_pct AS attempt_accuracy
                 FROM mentorship_requests mr
                 JOIN mentors m ON m.id = mr.mentor_id
                 LEFT JOIN test_attempts ta ON ta.id = mr.attempt_id
                 LEFT JOIN tests t ON t.id = ta.test_id
                 WHERE mr.student_id = ?
                 ORDER BY mr.id DESC'
            );
            $stmt->execute([$userId]);
            $sendJson(['success' => true, 'requests' => $stmt->fetchAll()]);

        case 'create_request':
            $mentorId = (int) ($body['mentor_id'] ?? 0);
            $targetExam = trim((string) ($body['target_exam'] ?? 'UPSC'));
            $sessionType = trim((string) ($body['session_type'] ?? '1-on-1 Call/Video'));
            $preferredSlot = trim((string) ($body['preferred_slot'] ?? ''));
            $attemptId = !empty($body['attempt_id']) ? (int) $body['attempt_id'] : null;
            $topicSummary = trim((string) ($body['topic_summary'] ?? ''));

            if ($mentorId <= 0 || $preferredSlot === '' || $topicSummary === '') {
                $sendJson(['success' => false, 'error' => 'Mentor, preferred date/time slot, and topic/query are required.'], 422);
            }

            if ($attemptId !== null) {
                $aChk = $pdo->prepare('SELECT id FROM test_attempts WHERE id = ? AND user_id = ? LIMIT 1');
                $aChk->execute([$attemptId, $userId]);
                if (!$aChk->fetch()) {
                    $attemptId = null;
                }
            }

            $mChk = $pdo->prepare('SELECT id, user_id, full_name FROM mentors WHERE id = ? AND is_active = 1 LIMIT 1');
            $mChk->execute([$mentorId]);
            $mentor = $mChk->fetch();
            if (!$mentor) {
                $sendJson(['success' => false, 'error' => 'Selected mentor is unavailable.'], 404);
            }

            $ins = $pdo->prepare(
                'INSERT INTO mentorship_requests
                 (student_id, mentor_id, target_exam, session_type, preferred_slot, attempt_id, topic_summary, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, "Pending Approval")'
            );
            $ins->execute([$userId, $mentorId, $targetExam, $sessionType, $preferredSlot, $attemptId, $topicSummary]);
            $reqId = (int) $pdo->lastInsertId();

            $pdo->prepare('INSERT INTO mentorship_messages (request_id, sender_user_id, sender_role, message_text) VALUES (?, ?, "STUDENT", ?)')
                ->execute([$reqId, $userId, $topicSummary]);

            try {
                require_once __DIR__ . '/../includes/notification_helper.php';
                $mentorUserId = !empty($mentor['user_id']) ? (int) $mentor['user_id'] : null;
                createNotification($pdo, [
                    'recipient_user_id' => $mentorUserId,
                    'recipient_role' => 'mentor',
                    'type' => 'booking',
                    'title' => 'New Mentorship Booking Request',
                    'message' => "Student requested {$sessionType} ({$targetExam}) for {$preferredSlot}.",
                    'action_url' => BASE_URL . '/mentor.php',
                    'actor_user_id' => $userId,
                ]);
                logActivity(
                    $pdo,
                    $userId,
                    'student',
                    'mentor.booking_created',
                    "Booked mentor {$mentor['full_name']} for {$preferredSlot}",
                    true,
                    ADMIN_URL . '/mentors.php'
                );
            } catch (Throwable) {}

            $sendJson(['success' => true, 'request_id' => $reqId, 'message' => 'Mentorship request sent to ' . $mentor['full_name'] . '!']);

        case 'cancel_request':
            $reqId = (int) ($body['request_id'] ?? 0);
            $upd = $pdo->prepare('UPDATE mentorship_requests SET status = "Cancelled" WHERE id = ? AND student_id = ? AND status IN ("Pending Approval", "Scheduled")');
            $upd->execute([$reqId, $userId]);
            if ($upd->rowCount() === 0) {
                $sendJson(['success' => false, 'error' => 'Request cannot be cancelled.'], 422);
            }
            $sendJson(['success' => true, 'message' => 'Mentorship request cancelled.']);

        case 'reschedule_request':
            $reqId = (int) ($body['request_id'] ?? 0);
            $newSlot = trim((string) ($body['preferred_slot'] ?? ''));
            if ($reqId <= 0 || $newSlot === '') {
                $sendJson(['success' => false, 'error' => 'Valid new slot required.'], 422);
            }
            $upd = $pdo->prepare('UPDATE mentorship_requests SET preferred_slot = ?, status = "Pending Approval" WHERE id = ? AND student_id = ? AND status IN ("Pending Approval", "Scheduled")');
            $upd->execute([$newSlot, $reqId, $userId]);
            $sendJson(['success' => true, 'message' => 'Reschedule requested for ' . $newSlot]);

        case 'rate_request':
            $reqId = (int) ($body['request_id'] ?? 0);
            $rating = max(1, min(5, (int) ($body['rating'] ?? 5)));
            $feedback = trim((string) ($body['feedback'] ?? ''));
            $upd = $pdo->prepare('UPDATE mentorship_requests SET status = "Completed", student_rating = ?, student_feedback = ? WHERE id = ? AND student_id = ?');
            $upd->execute([$rating, $feedback !== '' ? $feedback : null, $reqId, $userId]);
            $sendJson(['success' => true, 'message' => 'Thank you for your feedback!']);

        case 'get_messages':
            $reqId = (int) ($_GET['request_id'] ?? $body['request_id'] ?? 0);
            $rChk = $pdo->prepare('SELECT id, student_id, status, meeting_link, chat_connection_status, connecting_updated_at FROM mentorship_requests WHERE id = ? LIMIT 1');
            $rChk->execute([$reqId]);
            $reqRow = $rChk->fetch();
            if (!$reqRow || (!$isStaff && (int) $reqRow['student_id'] !== $userId)) {
                $sendJson(['success' => false, 'error' => 'Access denied.'], 403);
            }
            $mStmt = $pdo->prepare(
                'SELECT mm.*, u.full_name AS sender_name
                 FROM mentorship_messages mm
                 JOIN users u ON u.id = mm.sender_user_id
                 WHERE mm.request_id = ? ORDER BY mm.id ASC'
            );
            $mStmt->execute([$reqId]);
            $sendJson([
                'success' => true,
                'request_status' => (string) $reqRow['status'],
                'chat_connection_status' => (string) ($reqRow['chat_connection_status'] ?? 'idle'),
                'connecting_updated_at' => $reqRow['connecting_updated_at'],
                'meeting_link' => (string) ($reqRow['meeting_link'] ?? ''),
                'messages' => $mStmt->fetchAll(),
            ]);

        case 'add_message':
            $reqId = (int) ($body['request_id'] ?? 0);
            $msgText = trim((string) ($body['message_text'] ?? ''));
            if ($reqId <= 0 || $msgText === '') {
                $sendJson(['success' => false, 'error' => 'Message text is required.'], 422);
            }
            $rChk = $pdo->prepare('SELECT id, student_id, status FROM mentorship_requests WHERE id = ? LIMIT 1');
            $rChk->execute([$reqId]);
            $reqRow = $rChk->fetch();
            if (!$reqRow || (!$isStaff && (int) $reqRow['student_id'] !== $userId)) {
                $sendJson(['success' => false, 'error' => 'Access denied.'], 403);
            }
            if (($reqRow['status'] ?? '') === 'Completed') {
                $sendJson(['success' => false, 'error' => 'Chat is closed for completed sessions.'], 403);
            }
            $senderRole = $isStaff ? ($roleSlug === 'super_admin' || $roleSlug === 'admin' ? 'ADMIN' : 'MENTOR') : 'STUDENT';
            $pdo->prepare('INSERT INTO mentorship_messages (request_id, sender_user_id, sender_role, message_type, message_text) VALUES (?, ?, ?, "text", ?)')
                ->execute([$reqId, $userId, $senderRole, $msgText]);

            try {
                require_once __DIR__ . '/../includes/notification_helper.php';
                if ($senderRole === 'STUDENT') {
                    createNotification($pdo, [
                        'recipient_user_id' => null,
                        'recipient_role' => 'mentor',
                        'type' => 'booking',
                        'title' => 'New Student Message',
                        'message' => mb_substr($msgText, 0, 140),
                        'action_url' => BASE_URL . '/mentor.php',
                        'actor_user_id' => $userId,
                    ]);
                } else {
                    createNotification($pdo, [
                        'recipient_user_id' => (int) $reqRow['student_id'],
                        'recipient_role' => 'student',
                        'type' => 'booking',
                        'title' => 'Mentor Replied to Your Request',
                        'message' => mb_substr($msgText, 0, 140),
                        'action_url' => BASE_URL . '/student.php',
                        'actor_user_id' => $userId,
                    ]);
                }
            } catch (Throwable) {}

            $sendJson(['success' => true, 'message' => 'Message posted.']);

        // Mentor Portal endpoints (MENTOR / ADMIN roles)
        case 'mentor_requests':
            if (!$isStaff) {
                $sendJson(['success' => false, 'error' => 'Mentor or Admin role required.'], 403);
            }
            $mStmt = $pdo->prepare('SELECT id FROM mentors WHERE user_id = ? LIMIT 1');
            $mStmt->execute([$userId]);
            $assignedMentorId = (int) ($mStmt->fetchColumn() ?: 0);

            $sql = 'SELECT mr.*, u.full_name AS student_name, u.email AS student_email,
                           m.full_name AS mentor_name, t.title AS attempt_test_title, ta.score AS attempt_score, ta.accuracy_pct AS attempt_accuracy
                    FROM mentorship_requests mr
                    JOIN users u ON u.id = mr.student_id
                    JOIN mentors m ON m.id = mr.mentor_id
                    LEFT JOIN test_attempts ta ON ta.id = mr.attempt_id
                    LEFT JOIN tests t ON t.id = ta.test_id';
            $params = [];
            if ($assignedMentorId > 0 && !in_array($roleSlug, ['super_admin', 'admin'], true)) {
                $sql .= ' WHERE mr.mentor_id = ?';
                $params[] = $assignedMentorId;
            }
            $sql .= ' ORDER BY FIELD(mr.status, "Pending Approval", "Scheduled", "Completed", "Cancelled"), mr.id DESC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $sendJson(['success' => true, 'requests' => $stmt->fetchAll()]);

        case 'mentor_update_request':
            if (!$isStaff) {
                $sendJson(['success' => false, 'error' => 'Mentor or Admin role required.'], 403);
            }
            $reqId = (int) ($body['request_id'] ?? 0);
            $status = trim((string) ($body['status'] ?? 'Scheduled'));
            $preferredSlot = trim((string) ($body['preferred_slot'] ?? ''));
            $meetingLink = trim((string) ($body['meeting_link'] ?? ''));
            $mentorNotes = trim((string) ($body['mentor_notes'] ?? ''));

            if (!in_array($status, ['Pending Approval', 'Scheduled', 'Completed', 'Cancelled'], true)) {
                $sendJson(['success' => false, 'error' => 'Invalid status.'], 422);
            }

            $oldStmt = $pdo->prepare('SELECT student_id, status, mentor_id FROM mentorship_requests WHERE id = ? LIMIT 1');
            $oldStmt->execute([$reqId]);
            $oldRow = $oldStmt->fetch();
            if (!$oldRow) {
                $sendJson(['success' => false, 'error' => 'Request not found.'], 404);
            }

            $upd = $pdo->prepare(
                'UPDATE mentorship_requests
                 SET status = ?,
                     preferred_slot = COALESCE(NULLIF(?, ""), preferred_slot),
                     meeting_link = NULLIF(?, ""),
                     mentor_notes = NULLIF(?, "")
                 WHERE id = ?'
            );
            $upd->execute([$status, $preferredSlot, $meetingLink, $mentorNotes, $reqId]);

            if ($status === 'Completed' && $oldRow['status'] !== 'Completed') {
                $pdo->prepare('UPDATE mentorship_requests SET chat_connection_status = "idle" WHERE id = ?')->execute([$reqId]);
                $pdo->prepare('UPDATE mentors SET sessions_completed = sessions_completed + 1 WHERE id = ?')->execute([(int) $oldRow['mentor_id']]);
            }

            try {
                require_once __DIR__ . '/../includes/notification_helper.php';
                createNotification($pdo, [
                    'recipient_user_id' => (int) $oldRow['student_id'],
                    'recipient_role' => 'student',
                    'type' => 'booking',
                    'title' => 'Mentorship Session ' . $status,
                    'message' => 'Your mentorship session status was updated to ' . $status . ($preferredSlot !== '' ? " (Slot: {$preferredSlot})" : '') . '.',
                    'action_url' => BASE_URL . '/student.php',
                    'actor_user_id' => $userId,
                ]);
                logActivity($pdo, $userId, (string) $roleSlug, 'mentor.request_updated', "Request #{$reqId} updated to {$status}", false, ADMIN_URL . '/mentors.php');
            } catch (Throwable) {}

            $sendJson(['success' => true, 'message' => 'Session updated to ' . $status]);

        default:
            $sendJson(['success' => false, 'error' => 'Unknown action: ' . $action], 404);
    }
} catch (Throwable $e) {
    $sendJson(['success' => false, 'error' => $e->getMessage()], 500);
}
