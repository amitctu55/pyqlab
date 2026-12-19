<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/helpers.php';
setCorsHeaders();

$config = require __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/middleware/AuthMiddleware.php';

$action = trim((string) ($_GET['action'] ?? ''), '/');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['csrf_token'])) {
    $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!$authHeader && !hash_equals($_SESSION['csrf_token'], $csrfHeader)) {
        errorResponse('Invalid or missing CSRF token.', 403);
    }
}

try {
    $user = AuthMiddleware::authenticateStaff($pdo, $config);

    switch ($action) {
        case 'list_courses':
            AuthMiddleware::requirePermission($user, 'dashboard.view');
            $exam = trim((string) ($_GET['exam'] ?? 'ALL'));
            $search = trim((string) ($_GET['search'] ?? ''));
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $rawLimit = (int) ($_GET['limit'] ?? 10);
            $allowedLimits = [10, 20, 50, 100];
            $limit = in_array($rawLimit, $allowedLimits, true) ? $rawLimit : 10;
            $offset = ($page - 1) * $limit;

            $where = 'WHERE 1=1';
            $params = [];
            if ($exam !== '' && strtoupper($exam) !== 'ALL') {
                $examNorm = ($exam === 'UGC_NET') ? 'UGC NET' : $exam;
                $where .= ' AND exam_category = ?';
                $params[] = $examNorm;
            }
            if ($search !== '') {
                $where .= ' AND (sub_course_name LIKE ? OR exam_category LIKE ?)';
                $params[] = '%' . $search . '%';
                $params[] = '%' . $search . '%';
            }

            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM sub_course_pricing {$where}");
            $cntStmt->execute($params);
            $total = (int) $cntStmt->fetchColumn();

            $sql = "SELECT id, exam_category, sub_course_name, selling_price, mrp_price, is_active, updated_at
                    FROM sub_course_pricing {$where}
                    ORDER BY FIELD(exam_category, 'UPSC', 'UPPSC', 'BPSC', 'UGC NET'), sub_course_name ASC, id ASC
                    LIMIT {$limit} OFFSET {$offset}";
            $dataStmt = $pdo->prepare($sql);
            $dataStmt->execute($params);
            $rows = $dataStmt->fetchAll();

            // Fast grouped counts using composite index
            $grpRows = $pdo->query('SELECT exam_category, COUNT(*) AS cnt FROM sub_course_pricing GROUP BY exam_category')->fetchAll();
            $examCounts = ['ALL' => 0, 'UPSC' => 0, 'UPPSC' => 0, 'BPSC' => 0, 'UGC NET' => 0];
            foreach ($grpRows as $g) {
                $examCounts[$g['exam_category']] = (int) $g['cnt'];
                $examCounts['ALL'] += (int) $g['cnt'];
            }

            jsonResponse([
                'success' => true,
                'data' => $rows,
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'total_pages' => max(1, (int) ceil($total / $limit)),
                'exam_counts' => $examCounts,
            ]);
            break;

        case 'update_single_course':
            AuthMiddleware::requirePermission($user, 'tests.edit');
            $b = getJsonBody();
            $id = (int) ($b['id'] ?? 0);
            $selling = max(0, (float) ($b['selling_price'] ?? 499));
            $mrp = max(0, (float) ($b['mrp_price'] ?? 999));
            if ($id <= 0) {
                errorResponse('Valid course id required.', 422);
            }
            $pdo->prepare('UPDATE sub_course_pricing SET selling_price = ?, mrp_price = ? WHERE id = ?')
                ->execute([$selling, $mrp, $id]);
            $row = $pdo->query("SELECT * FROM sub_course_pricing WHERE id = {$id}")->fetch();
            logAudit($pdo, (int) $user['id'], 'sub_course.updated', 'sub_course_pricing', (string) $id, ['selling_price' => $selling]);
            jsonResponse(['success' => true, 'sub_course' => $row]);
            break;

        case 'bulk_update_prices':
            AuthMiddleware::requirePermission($user, 'tests.edit');
            $b = getJsonBody();
            $items = $b['items'] ?? [];
            if (!is_array($items) || empty($items)) {
                errorResponse('No modified items provided.', 422);
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('UPDATE sub_course_pricing SET selling_price = ?, mrp_price = ? WHERE id = ?');
            $updated = 0;
            foreach ($items as $item) {
                $id = (int) ($item['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $stmt->execute([
                    max(0, (float) ($item['selling_price'] ?? 499)),
                    max(0, (float) ($item['mrp_price'] ?? 999)),
                    $id,
                ]);
                $updated++;
            }
            $pdo->commit();
            logAudit($pdo, (int) $user['id'], 'sub_course.bulk_updated', 'sub_course_pricing', null, ['count' => $updated]);
            jsonResponse(['success' => true, 'updated' => $updated]);
            break;

        case 'toggle_course_status':
            AuthMiddleware::requirePermission($user, 'tests.edit');
            $b = getJsonBody();
            $id = (int) ($b['id'] ?? 0);
            $isActive = !empty($b['is_active']) ? 1 : 0;
            if ($id <= 0) {
                errorResponse('Valid course id required.', 422);
            }
            $pdo->prepare('UPDATE sub_course_pricing SET is_active = ? WHERE id = ?')->execute([$isActive, $id]);
            logAudit($pdo, (int) $user['id'], 'sub_course.toggled', 'sub_course_pricing', (string) $id, ['is_active' => $isActive]);
            jsonResponse(['success' => true, 'is_active' => $isActive]);
            break;

        case 'create_course':
            AuthMiddleware::requirePermission($user, 'tests.edit');
            $b = getJsonBody();
            $exam = trim((string) ($b['exam_category'] ?? ''));
            $name = trim((string) ($b['sub_course_name'] ?? ''));
            $selling = max(0, (float) ($b['selling_price'] ?? 499));
            $mrp = max(0, (float) ($b['mrp_price'] ?? 999));
            if ($exam === '' || $name === '') {
                errorResponse('Exam category and sub-course name required.', 422);
            }
            $pdo->prepare(
                'INSERT INTO sub_course_pricing (exam_category, sub_course_name, selling_price, mrp_price, is_active)
                 VALUES (?, ?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE selling_price = VALUES(selling_price), mrp_price = VALUES(mrp_price), is_active = 1'
            )->execute([$exam, $name, $selling, $mrp]);
            $stmt = $pdo->prepare('SELECT * FROM sub_course_pricing WHERE exam_category = ? AND sub_course_name = ?');
            $stmt->execute([$exam, $name]);
            $row = $stmt->fetch();
            logAudit($pdo, (int) $user['id'], 'sub_course.created', 'sub_course_pricing', (string) $row['id'], ['name' => $name]);
            jsonResponse(['success' => true, 'sub_course' => $row], 201);
            break;

        case 'delete_course':
            AuthMiddleware::requirePermission($user, 'tests.edit');
            $id = (int) (getJsonBody()['id'] ?? 0);
            if ($id <= 0) {
                errorResponse('Valid course id required.', 422);
            }
            $pdo->prepare('DELETE FROM sub_course_pricing WHERE id = ?')->execute([$id]);
            logAudit($pdo, (int) $user['id'], 'sub_course.deleted', 'sub_course_pricing', (string) $id);
            jsonResponse(['success' => true]);
            break;

        case 'list_plans':
            AuthMiddleware::requirePermission($user, 'dashboard.view');
            $search = trim((string) ($_GET['search'] ?? ''));
            $status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $rawLimit = (int) ($_GET['limit'] ?? 10);
            $allowedLimits = [10, 20, 50, 100];
            $limit = in_array($rawLimit, $allowedLimits, true) ? $rawLimit : 10;
            $offset = ($page - 1) * $limit;

            $where = 'WHERE 1=1';
            $params = [];
            if ($status === 'active') {
                $where .= ' AND is_active = 1';
            } elseif ($status === 'inactive') {
                $where .= ' AND is_active = 0';
            }
            if ($search !== '') {
                $where .= ' AND (name LIKE ? OR badge LIKE ? OR features_json LIKE ? OR exam_scope LIKE ?)';
                $like = '%' . $search . '%';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM pass_plans {$where}");
            $cntStmt->execute($params);
            $total = (int) $cntStmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT * FROM pass_plans {$where} ORDER BY sort_order ASC, id ASC LIMIT {$limit} OFFSET {$offset}");
            $stmt->execute($params);
            $plans = $stmt->fetchAll();
            foreach ($plans as &$p) {
                $p['features'] = json_decode((string) ($p['features_json'] ?? '[]'), true) ?: [];
            }

            jsonResponse([
                'success' => true,
                'data' => $plans,
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'total_pages' => max(1, (int) ceil($total / $limit)),
            ]);
            break;

        case 'create_plan':
        case 'create_pass_plan':
        case 'update_pass_plan':
            AuthMiddleware::requirePermission($user, 'rbac.edit');
            $b = getJsonBody();
            $id = $action === 'update_pass_plan' ? (int) ($b['id'] ?? 0) : 0;
            $name = trim((string) ($b['name'] ?? ''));
            $days = (int) ($b['duration_days'] ?? 0);
            $price = (float) ($b['selling_price'] ?? ($b['price_inr'] ?? -1));
            $mrp = (float) ($b['mrp_inr'] ?? ($b['mrp_price'] ?? -1));
            $badge = trim((string) ($b['badge'] ?? ''));
            $badgeTheme = trim((string) ($b['badge_theme'] ?? 'amber'));
            if (!in_array($badgeTheme, ['amber', 'emerald', 'orange', 'blue'], true)) {
                $badgeTheme = 'amber';
            }
            $examScope = trim((string) ($b['exam_scope'] ?? 'All Exams Pass')) ?: 'All Exams Pass';
            $isActive = isset($b['is_active']) ? (int) (bool) $b['is_active'] : 1;
            $features = is_array($b['features'] ?? null) ? array_values(array_filter(array_map('trim', $b['features']))) : [];
            $fJson = json_encode($features, JSON_UNESCAPED_UNICODE);

            if ($name === '') {
                errorResponse('Plan name is required.', 422);
            }
            if ($days <= 0) {
                errorResponse('Duration days must be greater than 0.', 422);
            }
            if ($price < 0 || $mrp < 0 || $price > $mrp) {
                errorResponse('Selling price must be >= 0 and less than or equal to MRP.', 422);
            }
            if ($id > 0) {
                $pdo->prepare('UPDATE pass_plans SET name=?, duration_days=?, price_inr=?, mrp_inr=?, badge=?, badge_theme=?, exam_scope=?, features_json=?, is_active=? WHERE id=?')
                    ->execute([$name, $days, $price, $mrp, $badge ?: null, $badgeTheme, $examScope, $fJson, $isActive, $id]);
            } else {
                $slug = slugify($name) . '-' . substr((string) time(), -4);
                $pdo->prepare('INSERT INTO pass_plans (name, slug, duration_days, price_inr, mrp_inr, badge, badge_theme, exam_scope, features_json, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$name, $slug, $days, $price, $mrp, $badge ?: null, $badgeTheme, $examScope, $fJson, $isActive]);
                $id = (int) $pdo->lastInsertId();
            }
            $pStmt = $pdo->prepare('SELECT * FROM pass_plans WHERE id = ?');
            $pStmt->execute([$id]);
            $saved = $pStmt->fetch();
            $saved['features'] = json_decode((string) ($saved['features_json'] ?? '[]'), true) ?: [];
            logAudit($pdo, (int) $user['id'], $action === 'update_pass_plan' ? 'pass_plan.updated' : 'pass_plan.created', 'pass_plans', (string) $id, ['name' => $name, 'exam_scope' => $examScope]);
            jsonResponse(['success' => true, 'id' => $id, 'plan' => $saved], $action === 'update_pass_plan' ? 200 : 201);
            break;

        case 'toggle_pass_plan':
            AuthMiddleware::requirePermission($user, 'rbac.edit');
            $b = getJsonBody();
            $id = (int) ($b['id'] ?? 0);
            $isActive = !empty($b['is_active']) ? 1 : 0;
            $pdo->prepare('UPDATE pass_plans SET is_active = ? WHERE id = ?')->execute([$isActive, $id]);
            jsonResponse(['success' => true, 'is_active' => $isActive]);
            break;

        case 'delete_pass_plan':
            AuthMiddleware::requirePermission($user, 'rbac.edit');
            $id = (int) (getJsonBody()['id'] ?? 0);
            $pdo->prepare('DELETE FROM pass_plans WHERE id = ?')->execute([$id]);
            jsonResponse(['success' => true]);
            break;

        default:
            errorResponse('Unknown pricing API action: ' . $action, 404);
    }
} catch (Throwable $e) {
    errorResponse('Server error: ' . $e->getMessage(), 500);
}
