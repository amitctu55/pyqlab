<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';

$sendJson = static function (array $payload, int $code = 200): never {
    if (ob_get_length()) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
};

$sanitizeCsv = static function (string $raw): string {
    $parts = array_filter(
        array_map(static fn (string $v): string => trim($v), explode(',', $raw)),
        static fn (string $v): bool => $v !== ''
    );
    return implode(', ', $parts);
};

$normalizeSlot = static function (string $raw): string {
    $val = strtolower(trim($raw));
    return match ($val) {
        'limited', 'limited slots', 'limited_slots' => 'Limited Slots',
        'busy', 'unavailable' => 'Busy',
        default => 'Available',
    };
};

try {
    if (!$sessionUser || ($sessionUser['role_slug'] ?? 'student') === 'student' || ($sessionUser['status'] ?? '') !== 'active') {
        $sendJson(['success' => false, 'error' => 'Admin authorization required.'], 403);
    }
    if (!hasAdminPerm($sessionUser, 'mentors.view') && !hasAdminPerm($sessionUser, 'cms.view') && ($sessionUser['role_slug'] ?? '') !== 'super_admin') {
        $sendJson(['success' => false, 'error' => 'Insufficient permissions for Mentors module.'], 403);
    }

    $rawBody = file_get_contents('php://input');
    $body = is_string($rawBody) && trim($rawBody) !== '' ? json_decode($rawBody, true) : null;
    if (!is_array($body)) {
        $body = $_POST;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submittedCsrf = (string) ($body['csrf_token'] ?? $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!pyqlab_verify_csrf($submittedCsrf)) {
            $sendJson(['success' => false, 'error' => 'Invalid CSRF token.'], 403);
        }
    }

    $action = trim((string) ($_GET['action'] ?? $body['action'] ?? 'overview'));

    switch ($action) {
        case 'overview':
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $mentors = $pdo->query('SELECT * FROM mentors ORDER BY is_active DESC, id DESC')->fetchAll();
            $requests = $pdo->query(
                'SELECT mr.*, u.full_name AS student_name, u.email AS student_email,
                        m.full_name AS mentor_name, t.title AS attempt_test_title, ta.score AS attempt_score, ta.accuracy_pct AS attempt_accuracy
                 FROM mentorship_requests mr
                 JOIN users u ON u.id = mr.student_id
                 JOIN mentors m ON m.id = mr.mentor_id
                 LEFT JOIN test_attempts ta ON ta.id = mr.attempt_id
                 LEFT JOIN tests t ON t.id = ta.test_id
                 ORDER BY mr.id DESC
                 LIMIT 300'
            )->fetchAll();

            $activeMentors = count(array_filter($mentors, static fn (array $m): bool => (int) ($m['is_active'] ?? 0) === 1));
            $inactiveMentors = count($mentors) - $activeMentors;
            $pendingCount = count(array_filter($requests, static fn (array $r): bool => ($r['status'] ?? '') === 'Pending Approval'));
            $scheduledCount = count(array_filter($requests, static fn (array $r): bool => ($r['status'] ?? '') === 'Scheduled'));
            $completedCount = count(array_filter($requests, static fn (array $r): bool => ($r['status'] ?? '') === 'Completed'));

            $kpis = [
                'total_mentors' => $activeMentors,
                'inactive_mentors' => $inactiveMentors,
                'all_mentors' => count($mentors),
                'active_requests' => $pendingCount + $scheduledCount,
                'pending_requests' => $pendingCount,
                'upcoming_sessions' => $scheduledCount,
                'completed_sessions' => $completedCount,
            ];

            $sendJson(['success' => true, 'kpis' => $kpis, 'mentors' => $mentors, 'requests' => $requests]);

        case 'save_mentor':
            $id = (int) ($body['id'] ?? 0);
            $fullName = trim((string) ($body['full_name'] ?? ''));
            $titleBio = trim((string) ($body['title_bio'] ?? ''));
            $examsCsv = $sanitizeCsv((string) ($body['exams_csv'] ?? ''));
            $subjectsCsv = $sanitizeCsv((string) ($body['subjects_csv'] ?? ''));
            $expYears = max(1, min(60, (int) ($body['experience_years'] ?? 5)));
            $slotStatus = $normalizeSlot((string) ($body['slot_status'] ?? 'Available'));

            if ($fullName === '' || $titleBio === '' || $examsCsv === '' || $subjectsCsv === '') {
                $sendJson(['success' => false, 'error' => 'Full name, credentials/bio, exam expertise, and subject expertise are required.'], 422);
            }

            if ($id > 0) {
                $chk = $pdo->prepare('SELECT id FROM mentors WHERE id = ? LIMIT 1');
                $chk->execute([$id]);
                if (!$chk->fetchColumn()) {
                    $sendJson(['success' => false, 'error' => 'Mentor not found.'], 404);
                }

                $stmt = $pdo->prepare(
                    'UPDATE mentors
                     SET full_name = ?, title_bio = ?, exams_csv = ?, subjects_csv = ?, experience_years = ?, slot_status = ?
                     WHERE id = ?'
                );
                $stmt->execute([$fullName, $titleBio, $examsCsv, $subjectsCsv, $expYears, $slotStatus, $id]);

                $mStmt = $pdo->prepare('SELECT * FROM mentors WHERE id = ? LIMIT 1');
                $mStmt->execute([$id]);
                require_once __DIR__ . '/../includes/AuditService.php';
                AuditService::logActivity($pdo, (int) ($user['id'] ?? 0) ?: null, (string) ($user['role_slug'] ?? 'admin'), 'mentor.updated', "Updated mentor #{$id} ({$fullName})");
                $sendJson(['success' => true, 'mentor' => $mStmt->fetch(), 'message' => 'Mentor updated.']);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO mentors (full_name, title_bio, exams_csv, subjects_csv, experience_years, slot_status, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, 1)'
                );
                $stmt->execute([$fullName, $titleBio, $examsCsv, $subjectsCsv, $expYears, $slotStatus]);
                $newId = (int) $pdo->lastInsertId();

                $mStmt = $pdo->prepare('SELECT * FROM mentors WHERE id = ? LIMIT 1');
                $mStmt->execute([$newId]);
                require_once __DIR__ . '/../includes/AuditService.php';
                AuditService::logActivity($pdo, (int) ($user['id'] ?? 0) ?: null, (string) ($user['role_slug'] ?? 'admin'), 'mentor.created', "Created mentor #{$newId} ({$fullName})");
                $sendJson(['success' => true, 'id' => $newId, 'mentor' => $mStmt->fetch(), 'message' => 'Mentor created.']);
            }

        case 'toggle_mentor':
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                $sendJson(['success' => false, 'error' => 'Valid mentor ID is required.'], 422);
            }
            $chk = $pdo->prepare('SELECT is_active FROM mentors WHERE id = ? LIMIT 1');
            $chk->execute([$id]);
            $current = $chk->fetchColumn();
            if ($current === false) {
                $sendJson(['success' => false, 'error' => 'Mentor not found.'], 404);
            }
            $nextActive = ((int) $current === 1) ? 0 : 1;
            $pdo->prepare('UPDATE mentors SET is_active = ? WHERE id = ?')->execute([$nextActive, $id]);
            require_once __DIR__ . '/../includes/AuditService.php';
            AuditService::logActivity($pdo, (int) ($user['id'] ?? 0) ?: null, (string) ($user['role_slug'] ?? 'admin'), 'mentor.toggled', "Mentor #{$id} set active={$nextActive}");
            $sendJson([
                'success' => true,
                'is_active' => $nextActive,
                'message' => $nextActive === 1 ? 'Mentor activated.' : 'Mentor deactivated and hidden from students.',
            ]);

        case 'assign_mentor':
            $reqId = (int) ($body['request_id'] ?? 0);
            $mentorId = (int) ($body['mentor_id'] ?? 0);
            if ($reqId <= 0 || $mentorId <= 0) {
                $sendJson(['success' => false, 'error' => 'Valid request_id and mentor_id required.'], 422);
            }
            $mChk = $pdo->prepare('SELECT id, is_active FROM mentors WHERE id = ? LIMIT 1');
            $mChk->execute([$mentorId]);
            $mRow = $mChk->fetch();
            if (!$mRow || (int) $mRow['is_active'] !== 1) {
                $sendJson(['success' => false, 'error' => 'Selected mentor is inactive or unavailable.'], 422);
            }
            $upd = $pdo->prepare('UPDATE mentorship_requests SET mentor_id = ? WHERE id = ?');
            $upd->execute([$mentorId, $reqId]);
            require_once __DIR__ . '/../includes/AuditService.php';
            AuditService::logActivity($pdo, (int) ($user['id'] ?? 0) ?: null, (string) ($user['role_slug'] ?? 'admin'), 'mentor.assigned', "Assigned mentor #{$mentorId} to request #{$reqId}");
            $sendJson(['success' => true, 'message' => 'Mentor assigned to request.']);

        case 'update_request_status':
            $reqId = (int) ($body['request_id'] ?? 0);
            $status = trim((string) ($body['status'] ?? ''));
            $notes = trim((string) ($body['mentor_notes'] ?? ''));
            if ($reqId <= 0 || !in_array($status, ['Pending Approval', 'Scheduled', 'Completed', 'Cancelled'], true)) {
                $sendJson(['success' => false, 'error' => 'Valid request_id and status required.'], 422);
            }
            $oldStmt = $pdo->prepare('SELECT status, mentor_id FROM mentorship_requests WHERE id = ? LIMIT 1');
            $oldStmt->execute([$reqId]);
            $oldRow = $oldStmt->fetch();
            if (!$oldRow) {
                $sendJson(['success' => false, 'error' => 'Request not found.'], 404);
            }
            $pdo->prepare('UPDATE mentorship_requests SET status = ?, mentor_notes = COALESCE(NULLIF(?, ""), mentor_notes) WHERE id = ?')
                ->execute([$status, $notes, $reqId]);
            if ($status === 'Completed' && ($oldRow['status'] ?? '') !== 'Completed') {
                $pdo->prepare('UPDATE mentors SET sessions_completed = sessions_completed + 1 WHERE id = ?')
                    ->execute([(int) $oldRow['mentor_id']]);
            }
            require_once __DIR__ . '/../includes/AuditService.php';
            AuditService::logActivity($pdo, (int) ($user['id'] ?? 0) ?: null, (string) ($user['role_slug'] ?? 'admin'), 'mentor.request_status', "Mentorship request #{$reqId} updated to {$status}");
            $sendJson(['success' => true, 'message' => 'Request status updated to ' . $status]);

        case 'export_csv':
            if (ob_get_length()) {
                ob_clean();
            }
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="pyqlab_mentors_' . date('Ymd_His') . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Full Name', 'Credentials / Bio', 'Exam Expertise', 'Subject Expertise', 'Experience (Years)', 'Availability', 'Status', 'Assigned Requests', 'Created At']);
            $rows = $pdo->query(
                'SELECT m.id, m.full_name, m.title_bio, m.exams_csv, m.subjects_csv, m.experience_years,
                        m.slot_status,
                        CASE WHEN m.is_active = 1 THEN "Active" ELSE "Inactive" END AS active_status,
                        COUNT(mr.id) AS total_requests,
                        m.created_at
                 FROM mentors m
                 LEFT JOIN mentorship_requests mr ON mr.mentor_id = m.id
                 GROUP BY m.id
                 ORDER BY m.is_active DESC, m.id DESC'
            )->fetchAll(PDO::FETCH_NUM);
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
            exit;

        default:
            $sendJson(['success' => false, 'error' => 'Unknown action: ' . $action], 404);
    }
} catch (Throwable $e) {
    $sendJson(['success' => false, 'error' => $e->getMessage()], 500);
}
