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

try {
    if (!$sessionUser || ($sessionUser['role_slug'] ?? 'student') === 'student' || ($sessionUser['status'] ?? '') !== 'active') {
        $sendJson(['success' => false, 'error' => 'Admin authorization required.'], 403);
    }
    if (!hasAdminPerm($sessionUser, 'mentors.view') && !hasAdminPerm($sessionUser, 'cms.view') && ($sessionUser['role_slug'] ?? '') !== 'super_admin') {
        $sendJson(['success' => false, 'error' => 'Insufficient permissions for Mentors module.'], 403);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !pyqlab_verify_csrf()) {
        $sendJson(['success' => false, 'error' => 'Invalid CSRF token.'], 403);
    }

    $rawBody = file_get_contents('php://input');
    $body = is_string($rawBody) && trim($rawBody) !== '' ? json_decode($rawBody, true) : null;
    if (!is_array($body)) {
        $body = $_POST;
    }

    $action = trim((string) ($_GET['action'] ?? $body['action'] ?? 'overview'));

    switch ($action) {
        case 'overview':
            $mentors = $pdo->query('SELECT * FROM mentors ORDER BY id DESC')->fetchAll();
            $requests = $pdo->query(
                'SELECT mr.*, u.full_name AS student_name, u.email AS student_email,
                        m.full_name AS mentor_name, t.title AS attempt_test_title, ta.score AS attempt_score, ta.accuracy_pct AS attempt_accuracy
                 FROM mentorship_requests mr
                 JOIN users u ON u.id = mr.student_id
                 JOIN mentors m ON m.id = mr.mentor_id
                 LEFT JOIN test_attempts ta ON ta.id = mr.attempt_id
                 LEFT JOIN tests t ON t.id = ta.test_id
                 ORDER BY mr.id DESC'
            )->fetchAll();

            $kpis = [
                'total_mentors' => count($mentors),
                'pending_requests' => count(array_filter($requests, static fn ($r) => $r['status'] === 'Pending Approval')),
                'upcoming_sessions' => count(array_filter($requests, static fn ($r) => $r['status'] === 'Scheduled')),
                'completed_sessions' => count(array_filter($requests, static fn ($r) => $r['status'] === 'Completed')),
            ];

            $sendJson(['success' => true, 'kpis' => $kpis, 'mentors' => $mentors, 'requests' => $requests]);

        case 'save_mentor':
            $id = (int) ($body['id'] ?? 0);
            $fullName = trim((string) ($body['full_name'] ?? ''));
            $titleBio = trim((string) ($body['title_bio'] ?? ''));
            $examsCsv = trim((string) ($body['exams_csv'] ?? 'UPSC'));
            $subjectsCsv = trim((string) ($body['subjects_csv'] ?? 'Prelims Strategy'));
            $expYears = max(1, (int) ($body['experience_years'] ?? 5));
            $slotStatus = in_array(($body['slot_status'] ?? 'Available'), ['Available', 'Limited Slots', 'Busy'], true)
                ? $body['slot_status'] : 'Available';

            if ($fullName === '' || $titleBio === '') {
                $sendJson(['success' => false, 'error' => 'Mentor full name and bio are required.'], 422);
            }

            if ($id > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE mentors SET full_name=?, title_bio=?, exams_csv=?, subjects_csv=?, experience_years=?, slot_status=? WHERE id=?'
                );
                $stmt->execute([$fullName, $titleBio, $examsCsv, $subjectsCsv, $expYears, $slotStatus, $id]);
                $sendJson(['success' => true, 'message' => 'Mentor updated.']);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO mentors (full_name, title_bio, exams_csv, subjects_csv, experience_years, slot_status, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, 1)'
                );
                $stmt->execute([$fullName, $titleBio, $examsCsv, $subjectsCsv, $expYears, $slotStatus]);
                $sendJson(['success' => true, 'id' => (int) $pdo->lastInsertId(), 'message' => 'Mentor created.']);
            }

        case 'toggle_mentor':
            $id = (int) ($body['id'] ?? 0);
            $pdo->prepare('UPDATE mentors SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
            $sendJson(['success' => true, 'message' => 'Mentor status updated.']);

        case 'assign_mentor':
            $reqId = (int) ($body['request_id'] ?? 0);
            $mentorId = (int) ($body['mentor_id'] ?? 0);
            if ($reqId <= 0 || $mentorId <= 0) {
                $sendJson(['success' => false, 'error' => 'Valid request_id and mentor_id required.'], 422);
            }
            $pdo->prepare('UPDATE mentorship_requests SET mentor_id = ? WHERE id = ?')->execute([$mentorId, $reqId]);
            $sendJson(['success' => true, 'message' => 'Request reassigned.']);

        case 'update_request_status':
            $reqId = (int) ($body['request_id'] ?? 0);
            $status = trim((string) ($body['status'] ?? ''));
            $notes = trim((string) ($body['mentor_notes'] ?? ''));
            if (!in_array($status, ['Pending Approval', 'Scheduled', 'Completed', 'Cancelled'], true)) {
                $sendJson(['success' => false, 'error' => 'Invalid status.'], 422);
            }
            $pdo->prepare('UPDATE mentorship_requests SET status = ?, mentor_notes = COALESCE(NULLIF(?, ""), mentor_notes) WHERE id = ?')
                ->execute([$status, $notes, $reqId]);
            $sendJson(['success' => true, 'message' => 'Request status updated to ' . $status]);

        case 'export_csv':
            if (ob_get_length()) {
                ob_clean();
            }
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="pyqlab_mentorship_requests_' . date('Ymd') . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Student', 'Email', 'Mentor', 'Target Exam', 'Session Type', 'Preferred Slot', 'Status', 'Rating', 'Created At']);
            $rows = $pdo->query(
                'SELECT mr.id, u.full_name, u.email, m.full_name AS mentor_name, mr.target_exam, mr.session_type, mr.preferred_slot, mr.status, mr.student_rating, mr.created_at
                 FROM mentorship_requests mr
                 JOIN users u ON u.id = mr.student_id
                 JOIN mentors m ON m.id = mr.mentor_id
                 ORDER BY mr.id DESC'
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
