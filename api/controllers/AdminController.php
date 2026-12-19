<?php
declare(strict_types=1);

class AdminController
{
    public static function dashboard(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'dashboard.view');

        $metrics = [
            'total_students' => (int) $pdo->query('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = "student"')->fetchColumn(),
            'active_takers_today' => (int) $pdo->query('SELECT COUNT(DISTINCT user_id) FROM test_attempts WHERE DATE(started_at) = CURDATE()')->fetchColumn(),
            'total_pyqs' => (int) $pdo->query('SELECT COUNT(*) FROM questions')->fetchColumn(),
            'published_pyqs' => (int) $pdo->query('SELECT COUNT(*) FROM questions WHERE status = "published"')->fetchColumn(),
            'published_tests' => (int) $pdo->query('SELECT COUNT(*) FROM tests WHERE status = "published"')->fetchColumn(),
            'pending_approvals' => (int) $pdo->query('SELECT COUNT(*) FROM questions WHERE status IN ("draft", "pending_review")')->fetchColumn(),
            'open_disputes' => (int) $pdo->query('SELECT COUNT(*) FROM question_reports WHERE status IN ("open", "under_review")')->fetchColumn(),
            'total_attempts' => (int) $pdo->query('SELECT COUNT(*) FROM test_attempts')->fetchColumn(),
            'pass_subscribers' => (int) $pdo->query('SELECT COUNT(*) FROM subscriptions WHERE status = "active"')->fetchColumn(),
            'total_revenue' => (float) $pdo->query('SELECT COALESCE(SUM(amount_paid), 0) FROM subscriptions')->fetchColumn(),
        ];

        $examBreakdown = $pdo->query(
            'SELECT e.code, e.name, COUNT(q.id) AS question_count
             FROM exams e
             LEFT JOIN questions q ON q.exam_id = e.id
             GROUP BY e.id
             ORDER BY e.sort_order'
        )->fetchAll();

        $recentLogs = $pdo->query(
            'SELECT al.id, al.action, al.entity_type, al.entity_id, al.created_at, u.full_name
             FROM audit_logs al
             LEFT JOIN users u ON u.id = al.user_id
             ORDER BY al.id DESC LIMIT 10'
        )->fetchAll();

        jsonResponse([
            'success' => true,
            'metrics' => $metrics,
            'exam_breakdown' => $examBreakdown,
            'recent_logs' => $recentLogs,
        ]);
    }

    public static function getRbac(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.view');

        $roles = $pdo->query('SELECT * FROM roles ORDER BY id ASC')->fetchAll();
        $permissions = $pdo->query('SELECT * FROM permissions ORDER BY module, id')->fetchAll();
        $rpRows = $pdo->query('SELECT role_id, permission_id FROM role_permissions')->fetchAll();

        $rolePermissions = [];
        foreach ($rpRows as $row) {
            $rolePermissions[(int) $row['role_id']][] = (int) $row['permission_id'];
        }

        $staff = $pdo->query(
            'SELECT u.id, u.full_name, u.email, u.phone, u.status, u.last_login_at, u.role_id,
                    r.name AS role_name, r.slug AS role_slug
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE r.slug != "student"
             ORDER BY u.role_id ASC, u.id DESC'
        )->fetchAll();

        jsonResponse([
            'success' => true,
            'roles' => $roles,
            'permissions' => $permissions,
            'role_permissions' => $rolePermissions,
            'staff' => $staff,
        ]);
    }

    public static function saveRole(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.create');
        $body = getJsonBody();
        $name = trim((string) ($body['name'] ?? ''));
        $description = trim((string) ($body['description'] ?? ''));
        if ($name === '') {
            errorResponse('Role name is required.', 422);
        }
        $slug = slugify($name);
        $stmt = $pdo->prepare('INSERT INTO roles (name, slug, description, is_system) VALUES (?, ?, ?, 0)');
        $stmt->execute([$name, $slug, $description]);
        $roleId = (int) $pdo->lastInsertId();

        logAudit($pdo, (int) $user['id'], 'rbac.role_created', 'role', (string) $roleId, ['name' => $name]);
        jsonResponse(['success' => true, 'role_id' => $roleId]);
    }

    public static function saveRolePermissions(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $body = getJsonBody();
        $roleId = (int) ($body['role_id'] ?? 0);
        $permissionIds = array_map('intval', $body['permission_ids'] ?? []);

        if ($roleId <= 0) {
            errorResponse('Valid role_id is required.', 422);
        }
        if ($roleId === 1) {
            errorResponse('Super Admin permissions cannot be restricted.', 403);
        }

        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
        $ins = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
        foreach ($permissionIds as $pid) {
            if ($pid > 0) {
                $ins->execute([$roleId, $pid]);
            }
        }
        $pdo->commit();

        logAudit($pdo, (int) $user['id'], 'rbac.permissions_updated', 'role', (string) $roleId, ['count' => count($permissionIds)]);
        jsonResponse(['success' => true]);
    }

    public static function createStaff(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.create');
        $body = getJsonBody();
        $fullName = trim((string) ($body['full_name'] ?? ''));
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $phone = trim((string) ($body['phone'] ?? ''));
        $roleId = (int) ($body['role_id'] ?? 0);
        $password = (string) ($body['password'] ?? 'Password@123');

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $roleId <= 0) {
            errorResponse('Full name, valid email, and role are required.', 422);
        }
        if ($roleId === 1 && ($user['role_slug'] ?? '') !== 'super_admin') {
            errorResponse('Only Super Admin can create a Super Admin account.', 403);
        }

        $exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $exists->execute([$email]);
        if ($exists->fetch()) {
            errorResponse('Email already registered.', 409);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO users (role_id, full_name, email, phone, password_hash, status) VALUES (?, ?, ?, ?, ?, "active")'
        );
        $stmt->execute([$roleId, $fullName, $email, $phone ?: null, password_hash($password, PASSWORD_BCRYPT)]);
        $id = (int) $pdo->lastInsertId();
        logAudit($pdo, (int) $user['id'], 'staff.created', 'user', (string) $id, ['email' => $email, 'role_id' => $roleId]);
        jsonResponse(['success' => true, 'id' => $id], 201);
    }

    public static function updateStaff(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $fullName = trim((string) ($body['full_name'] ?? ''));
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $phone = trim((string) ($body['phone'] ?? ''));
        $roleId = (int) ($body['role_id'] ?? 0);

        if ($id <= 0 || $fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $roleId <= 0) {
            errorResponse('Valid user ID, full name, email, and role are required.', 422);
        }
        $tRoleStmt = $pdo->prepare('SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
        $tRoleStmt->execute([$id]);
        $targetRoleSlug = (string) ($tRoleStmt->fetchColumn() ?: '');
        if (($roleId === 1 || $targetRoleSlug === 'super_admin') && ($user['role_slug'] ?? '') !== 'super_admin') {
            errorResponse('Only Super Admin can modify or assign Super Admin accounts.', 403);
        }

        $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
        $dup->execute([$email, $id]);
        if ($dup->fetch()) {
            errorResponse('Email is already in use by another account.', 409);
        }

        $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, role_id = ? WHERE id = ?')
            ->execute([$fullName, $email, $phone ?: null, $roleId, $id]);
        logAudit($pdo, (int) $user['id'], 'staff.updated', 'user', (string) $id, ['role_id' => $roleId]);
        jsonResponse(['success' => true]);
    }

    public static function toggleStaffStatus(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $body = getJsonBody();
        $targetId = (int) ($body['user_id'] ?? 0);
        $status = in_array(($body['status'] ?? ''), ['active', 'suspended'], true) ? $body['status'] : '';

        if ($targetId <= 0 || $status === '') {
            errorResponse('Valid user_id and status required.', 422);
        }
        if ($targetId === (int) $user['id']) {
            errorResponse('You cannot suspend your own account.', 400);
        }
        $tRoleStmt = $pdo->prepare('SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
        $tRoleStmt->execute([$targetId]);
        if ((string) ($tRoleStmt->fetchColumn() ?: '') === 'super_admin' && ($user['role_slug'] ?? '') !== 'super_admin') {
            errorResponse('Only Super Admin can change a Super Admin account status.', 403);
        }

        $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$status, $targetId]);
        logAudit($pdo, (int) $user['id'], 'rbac.user_status_changed', 'user', (string) $targetId, ['status' => $status]);
        jsonResponse(['success' => true]);
    }

    public static function resetStaffPassword(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $body = getJsonBody();
        $targetId = (int) ($body['user_id'] ?? 0);
        $newPass = (string) ($body['new_password'] ?? 'Password@123');
        if ($targetId <= 0 || strlen($newPass) < 6) {
            errorResponse('Valid user_id and password (min 6 chars) required.', 422);
        }
        $tRoleStmt = $pdo->prepare('SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
        $tRoleStmt->execute([$targetId]);
        if ((string) ($tRoleStmt->fetchColumn() ?: '') === 'super_admin' && ($user['role_slug'] ?? '') !== 'super_admin') {
            errorResponse('Only Super Admin can reset a Super Admin password.', 403);
        }
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($newPass, PASSWORD_BCRYPT), $targetId]);
        logAudit($pdo, (int) $user['id'], 'rbac.password_reset', 'user', (string) $targetId);
        jsonResponse(['success' => true]);
    }

    public static function auditLogs(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'audit.view');
        $logs = $pdo->query(
            'SELECT al.*, u.full_name, u.email
             FROM audit_logs al
             LEFT JOIN users u ON u.id = al.user_id
             ORDER BY al.id DESC LIMIT 100'
        )->fetchAll();
        jsonResponse(['success' => true, 'logs' => $logs]);
    }

    public static function taxonomy(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'taxonomy.view');
        $exams = $pdo->query(
            'SELECT e.*,
                    (SELECT COUNT(*) FROM questions q WHERE q.exam_id = e.id) AS question_count,
                    (SELECT COUNT(*) FROM tests t WHERE t.exam_id = e.id) AS test_count
             FROM exams e
             ORDER BY e.sort_order, e.id'
        )->fetchAll();
        $stages = $pdo->query('SELECT * FROM exam_stages ORDER BY exam_id, sort_order')->fetchAll();
        $subjects = $pdo->query(
            "SELECT * FROM subjects
             WHERE is_active = 1
             ORDER BY FIELD(name, 'History', 'Polity', 'Geography', 'Economy', 'Science and Technology', 'Environment', 'Current Affairs'), id"
        )->fetchAll();
        $topics = $pdo->query(
            'SELECT t.*, s.name AS subject_name
             FROM topics t
             JOIN subjects s ON s.id = t.subject_id
             ORDER BY t.subject_id, t.parent_id, t.id'
        )->fetchAll();

        jsonResponse([
            'success' => true,
            'exams' => $exams,
            'stages' => $stages,
            'subjects' => $subjects,
            'topics' => $topics,
        ]);
    }

    public static function createExam(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'taxonomy.create');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $name = trim((string) ($body['name'] ?? ''));
        $code = strtoupper(trim((string) ($body['code'] ?? '')));
        $yearRange = trim((string) ($body['year_range'] ?? '2011-2026'));
        $negRatio = (float) ($body['default_negative_ratio'] ?? 0.333);
        if ($name === '' || $code === '') {
            errorResponse('Exam name and code are required.', 422);
        }
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE exams SET name = ?, code = ?, year_range = ?, default_negative_ratio = ? WHERE id = ?');
            $stmt->execute([$name, $code, $yearRange ?: '2011-2026', $negRatio, $id]);
            logAudit($pdo, (int) $user['id'], 'taxonomy.exam_updated', 'exam', (string) $id, ['code' => $code]);
            jsonResponse(['success' => true, 'id' => $id, 'updated' => true]);
        }
        $stmt = $pdo->prepare('INSERT INTO exams (name, code, year_range, default_negative_ratio) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $code, $yearRange ?: '2011-2026', $negRatio]);
        $newId = (int) $pdo->lastInsertId();
        logAudit($pdo, (int) $user['id'], 'taxonomy.exam_created', 'exam', (string) $newId, ['code' => $code]);
        jsonResponse(['success' => true, 'id' => $newId], 201);
    }

    public static function deleteExam(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'taxonomy.create');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            errorResponse('Exam ID is required.', 422);
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM tests WHERE exam_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM exam_papers WHERE exam_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM questions WHERE exam_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM exams WHERE id = ?')->execute([$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            errorResponse('Failed to delete exam: ' . $e->getMessage(), 500);
        }
        logAudit($pdo, (int) $user['id'], 'taxonomy.exam_deleted', 'exam', (string) $id);
        jsonResponse(['success' => true]);
    }

    public static function createSubject(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'taxonomy.create');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $name = trim((string) ($body['name'] ?? ''));
        $nameHi = trim((string) ($body['name_hi'] ?? ''));
        if ($name === '') {
            errorResponse('Subject name is required.', 422);
        }
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE subjects SET name = ?, name_hi = ?, slug = ? WHERE id = ?');
            $stmt->execute([$name, $nameHi ?: null, slugify($name), $id]);
            logAudit($pdo, (int) $user['id'], 'taxonomy.subject_updated', 'subject', (string) $id, ['name' => $name]);
            jsonResponse(['success' => true, 'id' => $id, 'updated' => true]);
        }
        $stmt = $pdo->prepare('INSERT INTO subjects (name, name_hi, slug) VALUES (?, ?, ?)');
        $stmt->execute([$name, $nameHi ?: null, slugify($name)]);
        $newId = (int) $pdo->lastInsertId();
        logAudit($pdo, (int) $user['id'], 'taxonomy.subject_created', 'subject', (string) $newId, ['name' => $name]);
        jsonResponse(['success' => true, 'id' => $newId], 201);
    }

    public static function deleteSubject(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'taxonomy.create');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            errorResponse('Subject ID is required.', 422);
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE questions SET subject_id = NULL WHERE subject_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM subjects WHERE id = ?')->execute([$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            errorResponse('Failed to delete subject: ' . $e->getMessage(), 500);
        }
        logAudit($pdo, (int) $user['id'], 'taxonomy.subject_deleted', 'subject', (string) $id);
        jsonResponse(['success' => true]);
    }

    public static function createTopic(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'taxonomy.create');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $subjectId = (int) ($body['subject_id'] ?? 0);
        $name = trim((string) ($body['name'] ?? ''));
        $nameHi = trim((string) ($body['name_hi'] ?? ''));
        $level = in_array(($body['level'] ?? 'topic'), ['unit', 'topic', 'subtopic'], true) ? $body['level'] : 'topic';
        $parentId = ($level !== 'unit' && !empty($body['parent_id'])) ? (int) $body['parent_id'] : null;

        if ($subjectId <= 0 || $name === '') {
            errorResponse('Subject and topic name are required.', 422);
        }
        if ($id > 0) {
            if ($parentId === $id) {
                $parentId = null;
            }
            $stmt = $pdo->prepare('UPDATE topics SET subject_id = ?, parent_id = ?, name = ?, name_hi = ?, slug = ?, level = ? WHERE id = ?');
            $stmt->execute([$subjectId, $parentId, $name, $nameHi ?: null, slugify($name), $level, $id]);
            logAudit($pdo, (int) $user['id'], 'taxonomy.topic_updated', 'topic', (string) $id, ['name' => $name]);
            jsonResponse(['success' => true, 'id' => $id, 'updated' => true]);
        }
        $stmt = $pdo->prepare('INSERT INTO topics (subject_id, parent_id, name, name_hi, slug, level) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$subjectId, $parentId, $name, $nameHi ?: null, slugify($name), $level]);
        $newId = (int) $pdo->lastInsertId();
        logAudit($pdo, (int) $user['id'], 'taxonomy.topic_created', 'topic', (string) $newId, ['name' => $name]);
        jsonResponse(['success' => true, 'id' => $newId], 201);
    }

    public static function deleteTopic(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'taxonomy.create');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            errorResponse('Topic ID is required.', 422);
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE questions SET topic_id = NULL WHERE topic_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM topics WHERE id = ?')->execute([$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            errorResponse('Failed to delete unit/topic: ' . $e->getMessage(), 500);
        }
        logAudit($pdo, (int) $user['id'], 'taxonomy.topic_deleted', 'topic', (string) $id);
        jsonResponse(['success' => true]);
    }

    public static function questions(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'questions.view');
        $examId = !empty($_GET['exam_id']) ? (int) $_GET['exam_id'] : null;
        $subjectId = !empty($_GET['subject_id']) ? (int) $_GET['subject_id'] : null;
        $status = !empty($_GET['status']) ? (string) $_GET['status'] : null;
        $year = !empty($_GET['year']) ? (int) $_GET['year'] : null;
        $qType = !empty($_GET['question_type']) ? (string) $_GET['question_type'] : null;
        $search = trim((string) ($_GET['q'] ?? ''));

        $sql = 'SELECT q.*, e.code AS exam_code, COALESCE(s.name, "General") AS subject_name, t.name AS topic_name,
                       ep.title AS paper_title, u.full_name AS creator_name
                FROM questions q
                JOIN exams e ON e.id = q.exam_id
                LEFT JOIN subjects s ON s.id = q.subject_id
                LEFT JOIN topics t ON t.id = q.topic_id
                LEFT JOIN exam_papers ep ON ep.id = q.paper_id
                LEFT JOIN users u ON u.id = q.created_by
                WHERE 1=1';
        $params = [];

        if ($examId) {
            $sql .= ' AND q.exam_id = ?';
            $params[] = $examId;
        }
        if ($subjectId) {
            $sql .= ' AND q.subject_id = ?';
            $params[] = $subjectId;
        }
        if ($status) {
            $sql .= ' AND q.status = ?';
            $params[] = $status;
        }
        if ($year) {
            $sql .= ' AND q.exam_year = ?';
            $params[] = $year;
        }
        if ($qType) {
            $sql .= ' AND q.question_type = ?';
            $params[] = $qType;
        }
        if ($search !== '') {
            $sql .= ' AND (q.question_en LIKE ? OR q.question_hi LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        $sql .= ' ORDER BY q.id DESC LIMIT 100';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $r['options_en'] = json_decode((string) $r['options_en'], true) ?: [];
            $r['options_hi'] = json_decode((string) ($r['options_hi'] ?? ''), true) ?: [];
        }

        $countRows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM questions GROUP BY status')->fetchAll();
        $counts = ['all' => 0, 'published' => 0, 'pending_review' => 0, 'draft' => 0, 'rejected' => 0];
        foreach ($countRows as $cr) {
            $counts[$cr['status']] = (int) $cr['cnt'];
            $counts['all'] += (int) $cr['cnt'];
        }

        jsonResponse(['success' => true, 'questions' => $rows, 'status_counts' => $counts]);
    }

    private static function fetchQuestionRow(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT q.*, e.code AS exam_code, COALESCE(s.name, "General") AS subject_name, t.name AS topic_name,
                    ep.title AS paper_title, u.full_name AS creator_name
             FROM questions q
             JOIN exams e ON e.id = q.exam_id
             LEFT JOIN subjects s ON s.id = q.subject_id
             LEFT JOIN topics t ON t.id = q.topic_id
             LEFT JOIN exam_papers ep ON ep.id = q.paper_id
             LEFT JOIN users u ON u.id = q.created_by
             WHERE q.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['options_en'] = json_decode((string) $row['options_en'], true) ?: [];
        $row['options_hi'] = json_decode((string) ($row['options_hi'] ?? ''), true) ?: [];
        return $row;
    }

    public static function getQuestion(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'questions.view');
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            errorResponse('Valid question id required.', 422);
        }
        $row = self::fetchQuestionRow($pdo, $id);
        if (!$row) {
            errorResponse('Question not found.', 404);
        }
        jsonResponse(['success' => true, 'question' => $row]);
    }

    public static function saveQuestion(PDO $pdo, array $user): void
    {
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id > 0) {
            AuthMiddleware::requirePermission($user, 'questions.edit');
        } else {
            AuthMiddleware::requirePermission($user, 'questions.create');
        }

        $examId = (int) ($body['exam_id'] ?? 0);
        $stageId = !empty($body['stage_id']) ? (int) $body['stage_id'] : null;
        $subjectId = !empty($body['subject_id']) ? (int) $body['subject_id'] : null;
        $topicId = !empty($body['topic_id']) ? (int) $body['topic_id'] : null;
        $examYear = (int) ($body['exam_year'] ?? date('Y'));
        $questionType = in_array(($body['question_type'] ?? 'mcq'), ['mcq', 'assertion_reason', 'match_following', 'comprehension'], true)
            ? $body['question_type'] : 'mcq';
        $questionEn = trim((string) ($body['question_en'] ?? ''));
        $questionHi = trim((string) ($body['question_hi'] ?? ''));
        $optionsEn = $body['options_en'] ?? [];
        $optionsHi = $body['options_hi'] ?? [];
        $correctOption = strtoupper(trim((string) ($body['correct_option'] ?? 'A')));
        $explanationEn = trim((string) ($body['explanation_en'] ?? ''));
        $explanationHi = trim((string) ($body['explanation_hi'] ?? ''));
        $difficulty = in_array(($body['difficulty'] ?? 'medium'), ['easy', 'medium', 'hard'], true) ? $body['difficulty'] : 'medium';
        $marks = (float) ($body['marks'] ?? 2.0);
        $negativeMarks = (float) ($body['negative_marks'] ?? 0.66);

        if ($examId <= 0 || $questionEn === '' || empty($optionsEn)) {
            errorResponse('Exam, English Question text, and Options are required.', 422);
        }

        // SMEs can only save as draft or pending_review; only users with questions.publish can publish directly
        $requestedStatus = (string) ($body['status'] ?? 'draft');
        $canPublish = ($user['role_slug'] === 'super_admin') || in_array('questions.publish', $user['permissions'], true);
        if ($requestedStatus === 'published' && !$canPublish) {
            $requestedStatus = 'pending_review';
        }
        if (!in_array($requestedStatus, ['draft', 'pending_review', 'published', 'rejected'], true)) {
            $requestedStatus = 'draft';
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE questions SET exam_id=?, stage_id=?, subject_id=?, topic_id=?, exam_year=?, question_type=?,
                 question_en=?, question_hi=?, options_en=?, options_hi=?, correct_option=?, explanation_en=?, explanation_hi=?,
                 difficulty=?, marks=?, negative_marks=?, status=? WHERE id=?'
            );
            $stmt->execute([
                $examId, $stageId, $subjectId, $topicId, $examYear, $questionType,
                $questionEn, $questionHi ?: null,
                json_encode($optionsEn, JSON_UNESCAPED_UNICODE),
                $optionsHi ? json_encode($optionsHi, JSON_UNESCAPED_UNICODE) : null,
                $correctOption, $explanationEn ?: null, $explanationHi ?: null,
                $difficulty, $marks, $negativeMarks, $requestedStatus, $id,
            ]);
            logAudit($pdo, (int) $user['id'], 'question.updated', 'question', (string) $id, ['status' => $requestedStatus]);
            jsonResponse(['success' => true, 'id' => $id, 'status' => $requestedStatus, 'question' => self::fetchQuestionRow($pdo, $id)]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO questions (exam_id, stage_id, subject_id, topic_id, exam_year, question_type,
                 question_en, question_hi, options_en, options_hi, correct_option, explanation_en, explanation_hi,
                 difficulty, marks, negative_marks, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $examId, $stageId, $subjectId, $topicId, $examYear, $questionType,
                $questionEn, $questionHi ?: null,
                json_encode($optionsEn, JSON_UNESCAPED_UNICODE),
                $optionsHi ? json_encode($optionsHi, JSON_UNESCAPED_UNICODE) : null,
                $correctOption, $explanationEn ?: null, $explanationHi ?: null,
                $difficulty, $marks, $negativeMarks, $requestedStatus, (int) $user['id'],
            ]);
            $newId = (int) $pdo->lastInsertId();
            logAudit($pdo, (int) $user['id'], 'question.created', 'question', (string) $newId, ['status' => $requestedStatus]);
            jsonResponse(['success' => true, 'id' => $newId, 'status' => $requestedStatus, 'question' => self::fetchQuestionRow($pdo, $newId)], 201);
        }
    }

    public static function updateQuestionStatus(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'questions.publish');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $status = in_array(($body['status'] ?? ''), ['draft', 'pending_review', 'published', 'rejected'], true) ? $body['status'] : '';

        if ($id <= 0 || $status === '') {
            errorResponse('Valid question id and status required.', 422);
        }

        $pdo->prepare('UPDATE questions SET status = ?, reviewed_by = ? WHERE id = ?')
            ->execute([$status, (int) $user['id'], $id]);

        logAudit($pdo, (int) $user['id'], 'question.status_changed', 'question', (string) $id, ['status' => $status]);
        jsonResponse(['success' => true]);
    }

    public static function deleteQuestion(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'questions.delete');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            errorResponse('Valid question id required.', 422);
        }
        $pdo->prepare('DELETE FROM questions WHERE id = ?')->execute([$id]);
        logAudit($pdo, (int) $user['id'], 'question.deleted', 'question', (string) $id);
        jsonResponse(['success' => true]);
    }

    public static function bulkDeleteQuestions(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'questions.delete');
        $body = getJsonBody();
        $rawIds = is_array($body['ids'] ?? null) ? $body['ids'] : [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids)) {
            errorResponse('Select at least one valid question to delete.', 422);
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("DELETE FROM questions WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        logAudit($pdo, (int) $user['id'], 'question.bulk_deleted', 'question', implode(',', $ids), ['count' => count($ids)]);
        jsonResponse(['success' => true, 'deleted' => $stmt->rowCount(), 'ids' => $ids]);
    }

    public static function classifySubject(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'questions.view');
        $body = getJsonBody();
        $qEn = trim((string) ($body['question_en'] ?? ''));
        $qHi = trim((string) ($body['question_hi'] ?? ''));
        if ($qEn === '' && $qHi === '') {
            errorResponse('Provide question_en or question_hi text to classify.', 422);
        }
        $result = classifyQuestionSubject($qEn, $qHi);
        $subjectId = resolveCoreSubjectId($pdo, $result['subject']);
        jsonResponse([
            'success' => true,
            'subject' => $result['subject'],
            'subject_id' => $subjectId,
            'confidence' => $result['confidence'],
        ]);
    }

    public static function bulkUpdateSubject(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'questions.edit');
        $body = getJsonBody();
        $rawIds = is_array($body['ids'] ?? null) ? $body['ids'] : [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn (int $id): bool => $id > 0)));
        $subjectId = (int) ($body['subject_id'] ?? 0);

        if (empty($ids) || $subjectId <= 0) {
            errorResponse('Select at least one question and a valid subject.', 422);
        }

        $chk = $pdo->prepare('SELECT id, name FROM subjects WHERE id = ? AND is_active = 1 LIMIT 1');
        $chk->execute([$subjectId]);
        $subRow = $chk->fetch();
        if (!$subRow) {
            errorResponse('Invalid or inactive subject selected.', 422);
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("UPDATE questions SET subject_id = ? WHERE id IN ({$placeholders})");
        $stmt->execute(array_merge([$subjectId], $ids));

        logAudit($pdo, (int) $user['id'], 'question.bulk_subject_updated', 'question', implode(',', $ids), [
            'subject_id' => $subjectId,
            'subject_name' => $subRow['name'],
            'count' => $stmt->rowCount(),
        ]);

        jsonResponse([
            'success' => true,
            'updated' => $stmt->rowCount(),
            'subject_id' => $subjectId,
            'subject_name' => $subRow['name'],
            'ids' => $ids,
        ]);
    }

    public static function bulkImportQuestions(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'questions.create');
        $body = getJsonBody();
        $rows = $body['rows'] ?? [];
        if (!is_array($rows) || empty($rows)) {
            errorResponse('No rows provided for bulk import.', 422);
        }

        $canPublish = ($user['role_slug'] === 'super_admin') || in_array('questions.publish', $user['permissions'], true);
        $defaultStatus = $canPublish ? 'published' : 'pending_review';

        // Preload exam & subject lookup maps so CSVs can pass either numeric IDs or codes/names
        $examById = [];
        $examByCode = [];
        foreach ($pdo->query('SELECT id, code FROM exams')->fetchAll() as $e) {
            $examById[(int) $e['id']] = (int) $e['id'];
            $examByCode[strtoupper(trim((string) $e['code']))] = (int) $e['id'];
        }
        $subjectById = [];
        $subjectByName = [];
        foreach ($pdo->query('SELECT id, name FROM subjects')->fetchAll() as $s) {
            $subjectById[(int) $s['id']] = (int) $s['id'];
            $subjectByName[strtolower(trim((string) $s['name']))] = (int) $s['id'];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO questions (exam_id, subject_id, exam_year, question_type, question_en, question_hi,
             options_en, options_hi, correct_option, explanation_en, explanation_hi, difficulty, marks, negative_marks, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $imported = 0;
        $skipped = 0;
        $pdo->beginTransaction();
        try {
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    $skipped++;
                    continue;
                }
                // Strip any stray UTF-8 BOM from keys
                $cleanRow = [];
                foreach ($row as $k => $v) {
                    $cleanKey = ltrim((string) $k, "\xEF\xBB\xBF");
                    $cleanRow[strtolower(trim($cleanKey))] = $v;
                }

                $rawExam = trim((string) ($cleanRow['exam_id'] ?? $cleanRow['exam_code'] ?? $cleanRow['exam'] ?? ''));
                $examId = ctype_digit($rawExam) ? ($examById[(int) $rawExam] ?? 0) : ($examByCode[strtoupper($rawExam)] ?? 0);

                $questionEn = trim((string) ($cleanRow['question_en'] ?? ''));
                $questionHi = trim((string) ($cleanRow['question_hi'] ?? ''));

                $rawSub = trim((string) ($cleanRow['subject_id'] ?? $cleanRow['subject_name'] ?? $cleanRow['subject'] ?? ''));
                $subjectId = ctype_digit($rawSub) ? ($subjectById[(int) $rawSub] ?? 0) : ($subjectByName[strtolower($rawSub)] ?? 0);
                if ($subjectId <= 0 && $rawSub !== '') {
                    $normSub = normalizeCoreSubjectName($rawSub);
                    if ($normSub !== null) {
                        $subjectId = $subjectByName[strtolower($normSub)] ?? 0;
                    }
                }
                if ($subjectId <= 0 && $questionEn !== '') {
                    $autoCls = classifyQuestionSubject($questionEn, $questionHi);
                    $subjectId = $subjectByName[strtolower($autoCls['subject'])] ?? (resolveCoreSubjectId($pdo, $autoCls['subject']) ?? 0);
                }

                if ($questionEn === '' || $examId <= 0 || $subjectId <= 0) {
                    $skipped++;
                    continue;
                }

                $optsEn = [
                    'A' => trim((string) ($cleanRow['option_a_en'] ?? '')),
                    'B' => trim((string) ($cleanRow['option_b_en'] ?? '')),
                    'C' => trim((string) ($cleanRow['option_c_en'] ?? '')),
                    'D' => trim((string) ($cleanRow['option_d_en'] ?? '')),
                ];
                $hasHiOpts = trim((string) ($cleanRow['option_a_hi'] ?? '')) !== ''
                    || trim((string) ($cleanRow['option_b_hi'] ?? '')) !== ''
                    || trim((string) ($cleanRow['option_c_hi'] ?? '')) !== ''
                    || trim((string) ($cleanRow['option_d_hi'] ?? '')) !== '';
                $optsHi = $hasHiOpts ? [
                    'A' => trim((string) ($cleanRow['option_a_hi'] ?? '')),
                    'B' => trim((string) ($cleanRow['option_b_hi'] ?? '')),
                    'C' => trim((string) ($cleanRow['option_c_hi'] ?? '')),
                    'D' => trim((string) ($cleanRow['option_d_hi'] ?? '')),
                ] : null;

                $qType = strtolower(trim((string) ($cleanRow['question_type'] ?? 'mcq')));
                if (!in_array($qType, ['mcq', 'assertion_reason', 'match_following'], true)) {
                    $qType = 'mcq';
                }
                $correctOpt = strtoupper(trim((string) ($cleanRow['correct_option'] ?? 'A')));
                if (!in_array($correctOpt, ['A', 'B', 'C', 'D'], true)) {
                    $correctOpt = 'A';
                }
                $difficulty = strtolower(trim((string) ($cleanRow['difficulty'] ?? 'medium')));
                if (!in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
                    $difficulty = 'medium';
                }
                $examYear = (int) ($cleanRow['exam_year'] ?? 2024);
                if ($examYear < 1990 || $examYear > 2035) {
                    $examYear = 2024;
                }

                $stmt->execute([
                    $examId,
                    $subjectId,
                    $examYear,
                    $qType,
                    $questionEn,
                    !empty($cleanRow['question_hi']) ? trim((string) $cleanRow['question_hi']) : null,
                    json_encode($optsEn, JSON_UNESCAPED_UNICODE),
                    $optsHi ? json_encode($optsHi, JSON_UNESCAPED_UNICODE) : null,
                    $correctOpt,
                    !empty($cleanRow['explanation_en']) ? trim((string) $cleanRow['explanation_en']) : null,
                    !empty($cleanRow['explanation_hi']) ? trim((string) $cleanRow['explanation_hi']) : null,
                    $difficulty,
                    (float) ($cleanRow['marks'] ?? 2.0),
                    (float) ($cleanRow['negative_marks'] ?? 0.66),
                    $defaultStatus,
                    (int) $user['id'],
                ]);
                $imported++;
            }

            if ($imported === 0) {
                $pdo->rollBack();
                errorResponse('0 rows imported. Ensure CSV has valid exam_id (or exam_code), subject_id (or subject_name), and question_en.', 422);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            errorResponse('Bulk import failed: ' . $e->getMessage(), 500);
        }

        logAudit($pdo, (int) $user['id'], 'question.bulk_imported', 'question', null, ['count' => $imported, 'skipped' => $skipped]);
        jsonResponse(['success' => true, 'imported' => $imported, 'skipped' => $skipped, 'status' => $defaultStatus]);
    }

    public static function tests(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'tests.view');
        $tests = $pdo->query(
            'SELECT t.*, e.code AS exam_code, s.name AS subject_name, COUNT(tq.id) AS question_count
             FROM tests t
             JOIN exams e ON e.id = t.exam_id
             LEFT JOIN subjects s ON s.id = t.subject_id
             LEFT JOIN test_questions tq ON tq.test_id = t.id
             GROUP BY t.id
             ORDER BY t.id DESC'
        )->fetchAll();
        jsonResponse(['success' => true, 'tests' => $tests]);
    }

    public static function getTest(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'tests.view');
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            errorResponse('Valid test id required.', 422);
        }
        $stmt = $pdo->prepare('SELECT * FROM tests WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $test = $stmt->fetch();
        if (!$test) {
            errorResponse('Test not found.', 404);
        }
        $qStmt = $pdo->prepare('SELECT question_id FROM test_questions WHERE test_id = ? ORDER BY sort_order ASC, id ASC');
        $qStmt->execute([$id]);
        $test['question_ids'] = array_map('intval', $qStmt->fetchAll(PDO::FETCH_COLUMN));
        jsonResponse(['success' => true, 'test' => $test]);
    }

    public static function saveTest(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'tests.create');
        $body = getJsonBody();
        $editId = (int) ($body['id'] ?? 0);
        $title = trim((string) ($body['title'] ?? ''));
        $examId = (int) ($body['exam_id'] ?? 0);
        $subjectId = !empty($body['subject_id']) ? (int) $body['subject_id'] : null;
        $testType = in_array(($body['test_type'] ?? 'year_wise'), ['year_wise', 'topic_wise', 'mock'], true) ? $body['test_type'] : 'year_wise';
        $examYear = !empty($body['exam_year']) ? (int) $body['exam_year'] : null;
        $duration = max(5, (int) ($body['duration_minutes'] ?? 30));
        $negRatio = max(0.0, (float) ($body['negative_marking_ratio'] ?? 0.333));
        $accessType = in_array(($body['access_type'] ?? 'free'), ['free', 'paid'], true) ? $body['access_type'] : 'free';
        $disablePalette = !empty($body['disable_question_palette']) ? 1 : 0;
        $allowPause = isset($body['allow_test_pause']) ? (!empty($body['allow_test_pause']) ? 1 : 0) : 1;
        $questionIds = array_values(array_unique(array_filter(array_map('intval', $body['question_ids'] ?? []), static fn (int $q): bool => $q > 0)));

        if ($title === '' || $examId <= 0 || empty($questionIds)) {
            errorResponse('Title, Exam, and at least one Question are required.', 422);
        }

        $canPublish = ($user['role_slug'] === 'super_admin') || in_array('tests.publish', $user['permissions'], true);
        $requestedStatus = (string) ($body['status'] ?? (($body['publish_now'] ?? false) ? 'published' : 'draft'));
        $status = ($canPublish && $requestedStatus === 'published') ? 'published' : 'draft';

        // Compute total marks from selected questions
        $placeholders = implode(',', array_fill(0, count($questionIds), '?'));
        $mStmt = $pdo->prepare("SELECT SUM(marks) FROM questions WHERE id IN ($placeholders)");
        $mStmt->execute($questionIds);
        $totalMarks = (float) $mStmt->fetchColumn();
        $computedMarks = $totalMarks ?: (count($questionIds) * 2);

        $pdo->beginTransaction();
        if ($editId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE tests SET title=?, test_type=?, exam_id=?, subject_id=?, exam_year=?,
                 duration_minutes=?, total_marks=?, negative_marking_ratio=?, access_type=?, status=?,
                 disable_question_palette=?, allow_test_pause=? WHERE id=?'
            );
            $stmt->execute([
                $title, $testType, $examId, $subjectId, $examYear,
                $duration, $computedMarks, $negRatio, $accessType, $status,
                $disablePalette, $allowPause, $editId,
            ]);
            $testId = $editId;
            $pdo->prepare('DELETE FROM test_questions WHERE test_id = ?')->execute([$testId]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO tests (title, title_hi, slug, description, test_type, exam_id, subject_id, exam_year,
                 duration_minutes, total_marks, negative_marking_ratio, access_type, status, disable_question_palette, allow_test_pause, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $slug = slugify($title) . '-' . substr((string) time(), -4);
            $stmt->execute([
                $title,
                $body['title_hi'] ?? null,
                $slug,
                $body['description'] ?? null,
                $testType,
                $examId,
                $subjectId,
                $examYear,
                $duration,
                $computedMarks,
                $negRatio,
                $accessType,
                $status,
                $disablePalette,
                $allowPause,
                (int) $user['id'],
            ]);
            $testId = (int) $pdo->lastInsertId();
        }

        $tqStmt = $pdo->prepare('INSERT INTO test_questions (test_id, question_id, sort_order) VALUES (?, ?, ?)');
        foreach ($questionIds as $idx => $qid) {
            $tqStmt->execute([$testId, $qid, $idx + 1]);
        }
        $pdo->commit();

        logAudit($pdo, (int) $user['id'], $editId > 0 ? 'test.updated' : 'test.created', 'test', (string) $testId, ['title' => $title, 'questions' => count($questionIds)]);
        jsonResponse(['success' => true, 'test_id' => $testId, 'status' => $status], $editId > 0 ? 200 : 201);
    }

    public static function publishTest(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'tests.publish');
        $body = getJsonBody();
        $testId = (int) ($body['test_id'] ?? 0);
        $status = in_array(($body['status'] ?? 'published'), ['draft', 'published'], true) ? $body['status'] : 'published';
        if ($testId <= 0) {
            errorResponse('Valid test_id required.', 422);
        }
        $pdo->prepare('UPDATE tests SET status = ?, publish_at = NOW() WHERE id = ?')->execute([$status, $testId]);
        logAudit($pdo, (int) $user['id'], 'test.status_changed', 'test', (string) $testId, ['status' => $status]);
        jsonResponse(['success' => true]);
    }

    public static function deleteTest(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'tests.create');
        $body = getJsonBody();
        $testId = (int) ($body['test_id'] ?? 0);
        if ($testId <= 0) {
            errorResponse('Valid test_id required.', 422);
        }
        $pdo->prepare('UPDATE exam_papers SET test_id = NULL WHERE test_id = ?')->execute([$testId]);
        $pdo->prepare('DELETE FROM tests WHERE id = ?')->execute([$testId]);
        logAudit($pdo, (int) $user['id'], 'test.deleted', 'test', (string) $testId);
        jsonResponse(['success' => true]);
    }

    public static function reports(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'reports.view');
        $exams = $pdo->query('SELECT id, code, name FROM exams ORDER BY sort_order, id')->fetchAll();
        $rows = $pdo->query(
            'SELECT qr.*,
                    q.question_en, q.question_hi, q.options_en, q.options_hi, q.correct_option,
                    q.explanation_en, q.explanation_hi, q.exam_year, q.exam_id,
                    e.code AS exam_code, e.name AS exam_name,
                    s.name AS subject_name,
                    u.full_name AS student_name, u.email AS student_email,
                    t.title AS test_title,
                    ru.full_name AS resolved_by_name,
                    (SELECT COUNT(*) FROM question_reports qr2 WHERE qr2.question_id = qr.question_id) AS question_report_count
             FROM question_reports qr
             JOIN questions q ON q.id = qr.question_id
             JOIN exams e ON e.id = q.exam_id
             LEFT JOIN subjects s ON s.id = q.subject_id
             JOIN users u ON u.id = qr.user_id
             LEFT JOIN test_attempts ta ON ta.id = qr.attempt_id
             LEFT JOIN tests t ON t.id = ta.test_id
             LEFT JOIN users ru ON ru.id = qr.resolved_by
             ORDER BY FIELD(qr.status, "open", "under_review", "resolved", "dismissed"), qr.id DESC'
        )->fetchAll();
        jsonResponse(['success' => true, 'reports' => $rows, 'exams' => $exams]);
    }

    public static function resolveReport(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'reports.edit');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $status = in_array(($body['status'] ?? ''), ['under_review', 'resolved', 'dismissed'], true) ? $body['status'] : '';
        $note = trim((string) ($body['resolution_note'] ?? ''));
        $notifyStudent = !empty($body['notify_student']);
        $recalculate = !empty($body['recalculate_scores']);
        if ($id <= 0 || $status === '') {
            errorResponse('Valid report id and status required.', 422);
        }

        $pdo->prepare('UPDATE question_reports SET status = ?, resolved_by = ?, resolution_note = ? WHERE id = ?')
            ->execute([$status, (int) $user['id'], $note ?: null, $id]);

        $recalculatedAttempts = 0;
        if ($recalculate && $status === 'resolved') {
            $qStmt = $pdo->prepare(
                'SELECT q.id, q.correct_option, q.marks, q.negative_marks
                 FROM question_reports qr
                 JOIN questions q ON q.id = qr.question_id
                 WHERE qr.id = ?'
            );
            $qStmt->execute([$id]);
            $qRow = $qStmt->fetch();
            if ($qRow) {
                $qid = (int) $qRow['id'];
                $correctOpt = strtoupper((string) $qRow['correct_option']);
                $marks = (float) $qRow['marks'];
                $neg = (float) $qRow['negative_marks'];

                $saStmt = $pdo->prepare(
                    'SELECT sa.id, sa.attempt_id, sa.selected_option
                     FROM student_answers sa
                     JOIN test_attempts ta ON ta.id = sa.attempt_id
                     WHERE sa.question_id = ? AND ta.status IN ("submitted", "auto_submitted")'
                );
                $saStmt->execute([$qid]);
                $affectedAttempts = [];
                $updSa = $pdo->prepare('UPDATE student_answers SET is_correct = ?, marks_awarded = ? WHERE id = ?');

                foreach ($saStmt->fetchAll() as $sa) {
                    $sel = strtoupper((string) ($sa['selected_option'] ?? ''));
                    if ($sel === '') {
                        $updSa->execute([null, 0.00, (int) $sa['id']]);
                    } elseif ($sel === $correctOpt) {
                        $updSa->execute([1, $marks, (int) $sa['id']]);
                    } else {
                        $updSa->execute([0, -$neg, (int) $sa['id']]);
                    }
                    $affectedAttempts[(int) $sa['attempt_id']] = true;
                }

                $sumStmt = $pdo->prepare(
                    'SELECT COALESCE(SUM(marks_awarded), 0) AS total_score,
                            SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) AS c_cnt,
                            SUM(CASE WHEN is_correct = 0 THEN 1 ELSE 0 END) AS i_cnt
                     FROM student_answers WHERE attempt_id = ?'
                );
                $updAtt = $pdo->prepare(
                    'UPDATE test_attempts SET score = ?, correct_count = ?, incorrect_count = ?, accuracy_pct = ? WHERE id = ?'
                );
                foreach (array_keys($affectedAttempts) as $attId) {
                    $sumStmt->execute([$attId]);
                    $agg = $sumStmt->fetch();
                    $c = (int) ($agg['c_cnt'] ?? 0);
                    $i = (int) ($agg['i_cnt'] ?? 0);
                    $acc = ($c + $i) > 0 ? round(($c / ($c + $i)) * 100, 2) : 0.00;
                    $updAtt->execute([(float) ($agg['total_score'] ?? 0), $c, $i, $acc, $attId]);
                    $recalculatedAttempts++;
                }
            }
        }

        logAudit($pdo, (int) $user['id'], 'report.resolved', 'question_report', (string) $id, [
            'status' => $status,
            'notify_student' => $notifyStudent,
            'recalculated_attempts' => $recalculatedAttempts,
        ]);
        jsonResponse([
            'success' => true,
            'recalculated_attempts' => $recalculatedAttempts,
            'notified' => $notifyStudent,
        ]);
    }

    public static function analytics(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'analytics.view');

        $examId = (int) ($_GET['exam_id'] ?? 0);
        $testId = (int) ($_GET['test_id'] ?? 0);
        $dateRange = trim((string) ($_GET['date_range'] ?? 'all'));
        $hideAdmin = !empty($_GET['hide_admin']);

        $where = ['ta.status IN ("submitted", "auto_submitted")'];
        $params = [];
        if ($examId > 0) {
            $where[] = 'COALESCE(ywp.exam_category_id, t.exam_id) = ?';
            $params[] = $examId;
        }
        if ($testId > 0) {
            $where[] = 'ta.test_id = ?';
            $params[] = $testId;
        }
        if ($hideAdmin) {
            $where[] = 'r.slug = "student"';
        }
        if (in_array($dateRange, ['7d', '30d', '90d'], true)) {
            $days = (int) rtrim($dateRange, 'd');
            $where[] = "ta.submitted_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)";
        }
        $whereSql = implode(' AND ', $where);

        $attStmt = $pdo->prepare(
            "SELECT ta.id, ta.test_id, ta.score, ta.correct_count, ta.incorrect_count, ta.unattempted_count,
                    ta.accuracy_pct, ta.air_rank, ta.submitted_at,
                    u.full_name AS student_name, r.name AS role_name, r.slug AS role_slug,
                    t.title AS test_title,
                    COALESCE(ywp.exam_category_id, t.exam_id) AS exam_id,
                    COALESCE(REPLACE(ec.exam_code, '_', ' '), e.code, 'EXAM') AS exam_code
             FROM test_attempts ta
             JOIN users u ON u.id = ta.user_id
             JOIN roles r ON r.id = u.role_id
             JOIN tests t ON t.id = ta.test_id
             LEFT JOIN year_wise_papers ywp ON (ta.paper_id = ywp.id OR t.slug = CONCAT('ywp-', ywp.id))
             LEFT JOIN exam_categories ec ON ec.id = ywp.exam_category_id
             LEFT JOIN exams e ON e.id = t.exam_id
             WHERE {$whereSql}
             ORDER BY ta.id DESC LIMIT 100"
        );
        $attStmt->execute($params);
        $attempts = $attStmt->fetchAll();

        $kpiStmt = $pdo->prepare(
            "SELECT COUNT(ta.id) AS total_attempts,
                    COALESCE(ROUND(AVG(ta.accuracy_pct), 1), 0) AS avg_accuracy,
                    COUNT(DISTINCT ta.user_id) AS active_students
             FROM test_attempts ta
             JOIN users u ON u.id = ta.user_id
             JOIN roles r ON r.id = u.role_id
             JOIN tests t ON t.id = ta.test_id
             LEFT JOIN year_wise_papers ywp ON (ta.paper_id = ywp.id OR t.slug = CONCAT('ywp-', ywp.id))
             WHERE {$whereSql}"
        );
        $kpiStmt->execute($params);
        $kpiRow = $kpiStmt->fetch() ?: ['total_attempts' => 0, 'avg_accuracy' => 0, 'active_students' => 0];

        // Dual-axis chart: aggregate submitted attempts per active exam_category
        $eaWhere = ['ta.status IN ("submitted", "auto_submitted")'];
        $eaParams = [];
        if ($examId > 0) {
            $eaWhere[] = 'COALESCE(ywp.exam_category_id, t.exam_id) = ?';
            $eaParams[] = $examId;
        }
        if ($testId > 0) {
            $eaWhere[] = 'ta.test_id = ?';
            $eaParams[] = $testId;
        }
        if ($hideAdmin) {
            $eaWhere[] = 'r.slug = "student"';
        }
        if (in_array($dateRange, ['7d', '30d', '90d'], true)) {
            $days = (int) rtrim($dateRange, 'd');
            $eaWhere[] = "ta.submitted_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)";
        }
        $eaWhereSql = implode(' AND ', $eaWhere);

        $eaStmt = $pdo->prepare(
            "SELECT ec.id, REPLACE(ec.exam_code, '_', ' ') AS exam_code, ec.exam_name,
                    COALESCE(agg.attempt_count, 0) AS attempt_count,
                    COALESCE(agg.avg_accuracy, 0) AS avg_accuracy
             FROM exam_categories ec
             LEFT JOIN (
                 SELECT COALESCE(ywp.exam_category_id, t.exam_id) AS cat_id,
                        COUNT(ta.id) AS attempt_count,
                        ROUND(AVG(ta.accuracy_pct), 1) AS avg_accuracy
                 FROM test_attempts ta
                 JOIN users u ON u.id = ta.user_id
                 JOIN roles r ON r.id = u.role_id
                 JOIN tests t ON t.id = ta.test_id
                 LEFT JOIN year_wise_papers ywp ON (ta.paper_id = ywp.id OR t.slug = CONCAT('ywp-', ywp.id))
                 WHERE {$eaWhereSql}
                 GROUP BY cat_id
             ) agg ON agg.cat_id = ec.id
             WHERE ec.is_active = 1
             ORDER BY ec.id ASC"
        );
        $eaStmt->execute($eaParams);
        $examAccuracy = $eaStmt->fetchAll();

        $topExam = '—';
        $bestAcc = -1.0;
        foreach ($examAccuracy as $ea) {
            if ((int) $ea['attempt_count'] > 0 && (float) $ea['avg_accuracy'] > $bestAcc) {
                $bestAcc = (float) $ea['avg_accuracy'];
                $topExam = $ea['exam_code'] . ' (' . $ea['avg_accuracy'] . '%)';
            }
        }

        // Most-missed PYQs (< 50% accuracy) from pyq_questions + student_answers
        $hqWhere = ['sa.selected_option IS NOT NULL', 'ta.status IN ("submitted", "auto_submitted")'];
        $hqParams = [];
        if ($examId > 0) {
            $hqWhere[] = 'pq.exam_category_id = ?';
            $hqParams[] = $examId;
        }
        if ($testId > 0) {
            $hqWhere[] = 'ta.test_id = ?';
            $hqParams[] = $testId;
        }
        if ($hideAdmin) {
            $hqWhere[] = 'r.slug = "student"';
        }
        if (in_array($dateRange, ['7d', '30d', '90d'], true)) {
            $days = (int) rtrim($dateRange, 'd');
            $hqWhere[] = "ta.submitted_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)";
        }
        $hqWhereSql = implode(' AND ', $hqWhere);

        $hqSql = "SELECT pq.id, LEFT(pq.question_en, 130) AS snippet,
                         REPLACE(ec.exam_code, '_', ' ') AS exam_code,
                         COALESCE(ywp.paper_year, 0) AS exam_year,
                         pq.subject_name,
                         COUNT(sa.id) AS total_responses,
                         SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) AS correct_responses,
                         ROUND((SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) / COUNT(sa.id)) * 100, 1) AS accuracy_pct
                  FROM pyq_questions pq
                  JOIN exam_categories ec ON ec.id = pq.exam_category_id
                  LEFT JOIN year_wise_papers ywp ON ywp.id = pq.paper_id
                  JOIN student_answers sa ON sa.question_id = pq.id
                  JOIN test_attempts ta ON ta.id = sa.attempt_id
                  JOIN users u ON u.id = ta.user_id
                  JOIN roles r ON r.id = u.role_id
                  WHERE {$hqWhereSql}
                  GROUP BY pq.id
                  HAVING COUNT(sa.id) >= 2 AND (SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) / COUNT(sa.id)) < 0.50
                  ORDER BY accuracy_pct ASC, total_responses DESC
                  LIMIT 10";
        $hqStmt = $pdo->prepare($hqSql);
        $hqStmt->execute($hqParams);
        $hardQuestions = $hqStmt->fetchAll();

        if (!$hardQuestions) {
            $hqFallbackSql = str_replace('HAVING COUNT(sa.id) >= 2 AND ', 'HAVING ', $hqSql);
            $hqFbStmt = $pdo->prepare($hqFallbackSql);
            $hqFbStmt->execute($hqParams);
            $hardQuestions = $hqFbStmt->fetchAll();
        }

        $exams = $pdo->query(
            'SELECT id, REPLACE(exam_code, "_", " ") AS code, exam_name AS name
             FROM exam_categories
             WHERE is_active = 1
             ORDER BY id ASC'
        )->fetchAll();

        $tests = $pdo->query(
            'SELECT t.id, t.title, COALESCE(ywp.exam_category_id, t.exam_id) AS exam_id
             FROM tests t
             LEFT JOIN year_wise_papers ywp ON t.slug = CONCAT("ywp-", ywp.id)
             WHERE t.status = "published"
             ORDER BY t.id DESC LIMIT 200'
        )->fetchAll();

        jsonResponse([
            'success' => true,
            'kpis' => [
                'total_attempts' => (int) $kpiRow['total_attempts'],
                'avg_accuracy' => (float) $kpiRow['avg_accuracy'],
                'active_students' => (int) $kpiRow['active_students'],
                'top_exam' => $topExam,
            ],
            'exams' => $exams,
            'tests' => $tests,
            'attempts' => $attempts,
            'hard_questions' => $hardQuestions,
            'exam_accuracy' => $examAccuracy,
        ]);
    }

    public static function getCms(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.view');
        $rows = $pdo->query('SELECT * FROM cms_settings ORDER BY setting_group, id')->fetchAll();
        jsonResponse(['success' => true, 'settings' => $rows]);
    }

    public static function saveCms(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.edit');
        $body = getJsonBody();
        $settings = $body['settings'] ?? [];
        $stmt = $pdo->prepare(
            'INSERT INTO cms_settings (setting_key, setting_value, is_active, updated_by) VALUES (?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_active = 1, updated_by = VALUES(updated_by)'
        );
        foreach ($settings as $key => $val) {
            $k = (string) $key;
            if (str_starts_with($k, 'show_')) {
                if (is_bool($val)) {
                    $strVal = $val ? '1' : '0';
                } else {
                    $norm = strtolower(trim((string) $val));
                    $strVal = in_array($norm, ['0', 'false', 'off', 'no', ''], true) ? '0' : '1';
                }
            } elseif (is_bool($val)) {
                $strVal = $val ? '1' : '0';
            } else {
                $strVal = (string) $val;
            }
            $stmt->execute([$k, $strVal, (int) $user['id']]);
        }
        logAudit($pdo, (int) $user['id'], 'cms.updated', 'cms_settings', null, ['keys' => array_keys($settings)]);
        jsonResponse(['success' => true]);
    }

    public static function getPasses(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'dashboard.view');
        $plans = $pdo->query(
            'SELECT p.*,
                    (SELECT COUNT(*) FROM subscriptions s WHERE s.plan_id = p.id AND s.status = "active") AS active_subscribers
             FROM pass_plans p
             ORDER BY p.sort_order ASC, p.id ASC'
        )->fetchAll();
        foreach ($plans as &$p) {
            $p['features'] = json_decode((string) ($p['features_json'] ?? '[]'), true) ?: [];
        }
        $exams = $pdo->query('SELECT id, code, name FROM exams ORDER BY sort_order, id')->fetchAll();
        $subCourses = $pdo->query('SELECT * FROM sub_course_pricing ORDER BY FIELD(exam_category, "UPSC","UPPSC","BPSC","UGC NET"), id ASC')->fetchAll();
        $subs = $pdo->query(
            'SELECT s.*, u.full_name, u.email, p.name AS plan_name
             FROM subscriptions s
             JOIN users u ON u.id = s.user_id
             JOIN pass_plans p ON p.id = s.plan_id
             ORDER BY s.id DESC LIMIT 50'
        )->fetchAll();
        jsonResponse(['success' => true, 'plans' => $plans, 'exams' => $exams, 'sub_courses' => $subCourses, 'subscriptions' => $subs]);
    }

    public static function savePassPlan(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $name = trim((string) ($body['name'] ?? ''));
        $durationDays = max(1, (int) ($body['duration_days'] ?? 30));
        $priceInr = max(0, (float) ($body['price_inr'] ?? 299));
        $mrpInr = max(0, (float) ($body['mrp_inr'] ?? 599));
        $badge = trim((string) ($body['badge'] ?? ''));
        $isActive = isset($body['is_active']) ? (int) (bool) $body['is_active'] : 1;
        $features = is_array($body['features'] ?? null) ? array_values(array_filter(array_map('trim', $body['features']))) : [];
        $featuresJson = json_encode($features, JSON_UNESCAPED_UNICODE);

        if ($name === '') {
            errorResponse('Plan name is required.', 422);
        }

        if ($id > 0) {
            $pdo->prepare('UPDATE pass_plans SET name=?, duration_days=?, price_inr=?, mrp_inr=?, badge=?, features_json=?, is_active=? WHERE id=?')
                ->execute([$name, $durationDays, $priceInr, $mrpInr, $badge ?: null, $featuresJson, $isActive, $id]);
        } else {
            $slug = slugify($name) . '-' . substr((string) time(), -4);
            $pdo->prepare('INSERT INTO pass_plans (name, slug, duration_days, price_inr, mrp_inr, badge, features_json, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$name, $slug, $durationDays, $priceInr, $mrpInr, $badge ?: null, $featuresJson, $isActive]);
            $id = (int) $pdo->lastInsertId();
        }
        $planStmt = $pdo->prepare('SELECT * FROM pass_plans WHERE id = ?');
        $planStmt->execute([$id]);
        $saved = $planStmt->fetch();
        $saved['features'] = json_decode((string) ($saved['features_json'] ?? '[]'), true) ?: [];

        logAudit($pdo, (int) $user['id'], 'pass_plan.saved', 'pass_plans', (string) $id, ['name' => $name]);
        jsonResponse(['success' => true, 'plan' => $saved]);
    }

    public static function togglePassPlan(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $isActive = !empty($body['is_active']) ? 1 : 0;
        if ($id <= 0) {
            errorResponse('Valid plan id required.', 422);
        }
        $pdo->prepare('UPDATE pass_plans SET is_active = ? WHERE id = ?')->execute([$isActive, $id]);
        logAudit($pdo, (int) $user['id'], 'pass_plan.toggled', 'pass_plans', (string) $id, ['is_active' => $isActive]);
        jsonResponse(['success' => true, 'is_active' => $isActive]);
    }

    public static function deletePassPlan(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            errorResponse('Valid plan id required.', 422);
        }
        $pdo->prepare('DELETE FROM pass_plans WHERE id = ?')->execute([$id]);
        logAudit($pdo, (int) $user['id'], 'pass_plan.deleted', 'pass_plans', (string) $id);
        jsonResponse(['success' => true]);
    }

    public static function updateSingleCourse(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'tests.edit');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $selling = max(0, (float) ($body['selling_price'] ?? 499));
        $mrp = max(0, (float) ($body['mrp_price'] ?? 999));
        if ($id <= 0) {
            errorResponse('Valid sub_course id required.', 422);
        }
        $pdo->prepare('UPDATE sub_course_pricing SET selling_price = ?, mrp_price = ? WHERE id = ?')
            ->execute([$selling, $mrp, $id]);
        $row = $pdo->query("SELECT * FROM sub_course_pricing WHERE id = {$id}")->fetch();
        logAudit($pdo, (int) $user['id'], 'sub_course.updated', 'sub_course_pricing', (string) $id, ['selling_price' => $selling]);
        jsonResponse(['success' => true, 'sub_course' => $row]);
    }

    public static function toggleCourseStatus(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'tests.edit');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $isActive = !empty($body['is_active']) ? 1 : 0;
        if ($id <= 0) {
            errorResponse('Valid sub_course id required.', 422);
        }
        $pdo->prepare('UPDATE sub_course_pricing SET is_active = ? WHERE id = ?')->execute([$isActive, $id]);
        logAudit($pdo, (int) $user['id'], 'sub_course.toggled', 'sub_course_pricing', (string) $id, ['is_active' => $isActive]);
        jsonResponse(['success' => true, 'is_active' => $isActive]);
    }

    public static function createSubCourse(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'tests.edit');
        $body = getJsonBody();
        $exam = trim((string) ($body['exam_category'] ?? ''));
        $name = trim((string) ($body['sub_course_name'] ?? ''));
        $selling = max(0, (float) ($body['selling_price'] ?? 499));
        $mrp = max(0, (float) ($body['mrp_price'] ?? 999));
        if ($exam === '' || $name === '') {
            errorResponse('Exam category and sub-course name are required.', 422);
        }
        $stmt = $pdo->prepare(
            'INSERT INTO sub_course_pricing (exam_category, sub_course_name, selling_price, mrp_price, is_active)
             VALUES (?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE selling_price = VALUES(selling_price), mrp_price = VALUES(mrp_price), is_active = 1'
        );
        $stmt->execute([$exam, $name, $selling, $mrp]);
        $rowStmt = $pdo->prepare('SELECT * FROM sub_course_pricing WHERE exam_category = ? AND sub_course_name = ?');
        $rowStmt->execute([$exam, $name]);
        $row = $rowStmt->fetch();
        logAudit($pdo, (int) $user['id'], 'sub_course.created', 'sub_course_pricing', (string) $row['id'], ['name' => $name]);
        jsonResponse(['success' => true, 'sub_course' => $row], 201);
    }

    public static function saveCoursePrices(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'tests.edit');
        $body = getJsonBody();
        $prices = $body['prices'] ?? [];
        if (!is_array($prices)) {
            errorResponse('Invalid prices payload.', 422);
        }

        // Merge with existing course prices so single-item updates work cleanly
        $existingRaw = $pdo->query('SELECT setting_value FROM cms_settings WHERE setting_key = "course_prices"')->fetchColumn();
        $merged = json_decode((string) ($existingRaw ?: '{}'), true) ?: [];
        foreach ($prices as $k => $v) {
            $merged[(string) $k] = max(0, (float) $v);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO cms_settings (setting_key, setting_value, setting_group, updated_by)
             VALUES ("course_prices", ?, "pricing", ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
        );
        $stmt->execute([json_encode($merged, JSON_UNESCAPED_UNICODE), (int) $user['id']]);
        logAudit($pdo, (int) $user['id'], 'course_prices.updated', 'cms_settings', 'course_prices', $prices);
        jsonResponse(['success' => true, 'course_prices' => $merged]);
    }

    public static function updateProfile(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'dashboard.view');
        $body = getJsonBody();
        $fullName = trim((string) ($body['full_name'] ?? ''));
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $phone = trim((string) ($body['phone'] ?? ''));
        $currentPassword = (string) ($body['current_password'] ?? '');
        $newPassword = (string) ($body['new_password'] ?? '');

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            errorResponse('Valid full name and email are required.', 422);
        }

        $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
        $dup->execute([$email, (int) $user['id']]);
        if ($dup->fetch()) {
            errorResponse('Another account already uses this email.', 409);
        }

        if ($newPassword !== '') {
            if (strlen($newPassword) < 6) {
                errorResponse('New password must be at least 6 characters.', 422);
            }
            if ($currentPassword !== '') {
                $pwdStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
                $pwdStmt->execute([(int) $user['id']]);
                $hash = (string) ($pwdStmt->fetchColumn() ?: '');
                if ($hash !== '' && !password_verify($currentPassword, $hash)) {
                    errorResponse('Current password is incorrect.', 422);
                }
            }
            $pdo->prepare('UPDATE users SET full_name=?, email=?, phone=?, password_hash=? WHERE id=?')
                ->execute([$fullName, $email, $phone ?: null, password_hash($newPassword, PASSWORD_BCRYPT), (int) $user['id']]);
        } else {
            $pdo->prepare('UPDATE users SET full_name=?, email=?, phone=? WHERE id=?')
                ->execute([$fullName, $email, $phone ?: null, (int) $user['id']]);
        }

        logAudit($pdo, (int) $user['id'], 'admin.profile_updated', 'user', (string) $user['id']);
        jsonResponse([
            'success' => true,
            'user' => [
                'id' => (int) $user['id'],
                'full_name' => $fullName,
                'email' => $email,
                'phone' => $phone,
                'role_name' => $user['role_name'],
                'role_slug' => $user['role_slug'],
                'permissions' => $user['permissions'],
            ],
        ]);
    }
}
