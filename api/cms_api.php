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

/**
 * Keep cms_settings.mentors_json synchronized with active rows in cms_mentors
 * so PublicController::landing() renders the latest mentor cards automatically.
 */
function syncMentorsJson(PDO $pdo, int $userId): void
{
    $rows = $pdo->query(
        'SELECT exam_label, mentor_name, credentials, bio, strategy_title, strategy_desc, initials, ribbon_class, pill_bg, prompt_text
         FROM cms_mentors WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
    )->fetchAll();

    $payload = array_map(static function (array $r): array {
        return [
            'exam' => $r['exam_label'],
            'name' => $r['mentor_name'],
            'initials' => $r['initials'],
            'badge' => $r['credentials'],
            'ribbon' => $r['ribbon_class'],
            'pillBg' => $r['pill_bg'],
            'bio' => $r['bio'],
            'hackTitle' => $r['strategy_title'],
            'hack' => $r['strategy_desc'],
            'prompt' => $r['prompt_text'],
        ];
    }, $rows);

    $stmt = $pdo->prepare(
        'INSERT INTO cms_settings (setting_key, setting_value, setting_group, is_active, updated_by)
         VALUES ("mentors_json", ?, "landing", 1, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
    );
    $stmt->execute([json_encode($payload, JSON_UNESCAPED_UNICODE), $userId]);
}

function computeInitials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $letters = '';
    foreach ($parts as $p) {
        $clean = preg_replace('/[^A-Za-z]/', '', $p);
        if ($clean === '' || in_array(strtolower($clean), ['dr', 'prof', 'mr', 'ms', 'mrs'], true)) {
            continue;
        }
        $letters .= strtoupper($clean[0]);
        if (strlen($letters) >= 2) {
            break;
        }
    }
    return $letters !== '' ? $letters : 'PM';
}

function requireSuperAdmin(array $user): void
{
    if (($user['role_slug'] ?? '') !== 'super_admin') {
        errorResponse('Super Admin access required.', 403);
    }
}

try {
    $user = AuthMiddleware::authenticate($pdo, $config);

    switch ($action) {
        case 'get_all':
            AuthMiddleware::requirePermission($user, 'dashboard.view');

            $orderedKeys = [
                'contact_email',
                'contact_phone',
                'website_url',
                'site_name',
                'hero_headline',
                'hero_subheadline',
                'announcement_banner',
                'razorpay_key_id',
                'razorpay_mode',
            ];

            $rows = $pdo->query(
                'SELECT setting_key, setting_value, setting_value_hi, setting_group, is_active, updated_at
                 FROM cms_settings'
            )->fetchAll();

            $byKey = [];
            foreach ($rows as $r) {
                $byKey[strtolower((string) $r['setting_key'])] = $r;
            }

            $settings = [];
            foreach ($orderedKeys as $k) {
                $row = $byKey[$k] ?? [
                    'setting_key' => $k,
                    'setting_value' => '',
                    'setting_value_hi' => '',
                    'setting_group' => str_starts_with($k, 'razorpay_') ? 'payment' : 'general',
                    'is_active' => 1,
                    'updated_at' => null,
                ];
                $settings[] = [
                    'setting_key' => $k,
                    'display_key' => strtoupper($k),
                    'setting_value' => (string) ($row['setting_value'] ?? ''),
                    'setting_value_hi' => (string) ($row['setting_value_hi'] ?? ''),
                    'setting_group' => (string) ($row['setting_group'] ?? 'general'),
                    'is_active' => (int) ($row['is_active'] ?? 1),
                    'updated_at' => $row['updated_at'],
                ];
            }

            $mentors = $pdo->query(
                'SELECT id, exam_label, mentor_name, credentials, bio, strategy_title, strategy_desc, initials, ribbon_class, pill_bg, prompt_text, sort_order, is_active, updated_at
                 FROM cms_mentors ORDER BY sort_order ASC, id ASC'
            )->fetchAll();

            $faqs = $pdo->query(
                'SELECT id, question_en, question_hi, answer_en, answer_hi, sort_order, is_visible, is_visible AS is_active, updated_at
                 FROM faqs ORDER BY sort_order ASC, id ASC'
            )->fetchAll();

            jsonResponse([
                'success' => true,
                'settings' => $settings,
                'mentors' => $mentors,
                'faqs' => $faqs,
            ]);

        case 'save_setting':
            requireSuperAdmin($user);
            $body = getJsonBody();
            $rawKey = trim((string) ($body['setting_key'] ?? ''));
            $key = strtolower($rawKey);
            if ($key === '' || !preg_match('/^[a-z0-9_]{2,80}$/', $key)) {
                errorResponse('Invalid setting_key.', 422);
            }
            $value = (string) ($body['setting_value'] ?? '');
            $valueHi = array_key_exists('setting_value_hi', $body) ? (string) $body['setting_value_hi'] : null;
            $isActive = array_key_exists('is_active', $body) ? ((int) $body['is_active'] ? 1 : 0) : null;
            $group = str_starts_with($key, 'razorpay_') ? 'payment' : 'general';

            if ($key === 'razorpay_mode' && !in_array($value, ['test', 'live'], true)) {
                errorResponse('razorpay_mode must be test or live.', 422);
            }

            $existing = $pdo->prepare('SELECT setting_value_hi, is_active FROM cms_settings WHERE setting_key = ? LIMIT 1');
            $existing->execute([$key]);
            $prev = $existing->fetch();

            $finalHi = $valueHi !== null ? $valueHi : ($prev['setting_value_hi'] ?? null);
            $finalActive = $isActive !== null ? $isActive : (int) ($prev['is_active'] ?? 1);

            $stmt = $pdo->prepare(
                'INSERT INTO cms_settings (setting_key, setting_value, setting_value_hi, setting_group, is_active, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   setting_value = VALUES(setting_value),
                   setting_value_hi = VALUES(setting_value_hi),
                   is_active = VALUES(is_active),
                   updated_by = VALUES(updated_by)'
            );
            $stmt->execute([$key, $value, $finalHi, $group, $finalActive, (int) $user['id']]);

            logAudit($pdo, (int) $user['id'], 'cms.setting_saved', 'cms_settings', $key, ['is_active' => $finalActive]);

            jsonResponse([
                'success' => true,
                'message' => strtoupper($key) . ' updated',
                'setting' => [
                    'setting_key' => $key,
                    'display_key' => strtoupper($key),
                    'setting_value' => $value,
                    'setting_value_hi' => (string) ($finalHi ?? ''),
                    'is_active' => $finalActive,
                ],
            ]);

        case 'save_mentor':
            requireSuperAdmin($user);
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            $examLabel = trim((string) ($body['exam_label'] ?? ''));
            $mentorName = trim((string) ($body['mentor_name'] ?? ''));
            $credentials = trim((string) ($body['credentials'] ?? ''));
            $bio = trim((string) ($body['bio'] ?? ''));
            $strategyTitle = trim((string) ($body['strategy_title'] ?? ''));
            $strategyDesc = trim((string) ($body['strategy_desc'] ?? ''));
            $isActive = array_key_exists('is_active', $body) ? ((int) $body['is_active'] ? 1 : 0) : 1;

            if ($examLabel === '' || $mentorName === '') {
                errorResponse('Exam category and mentor name are required.', 422);
            }

            $initials = computeInitials($mentorName);

            if ($id > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE cms_mentors
                     SET exam_label = ?, mentor_name = ?, credentials = ?, bio = ?, strategy_title = ?, strategy_desc = ?, initials = ?, is_active = ?
                     WHERE id = ?'
                );
                $stmt->execute([$examLabel, $mentorName, $credentials, $bio, $strategyTitle, $strategyDesc, $initials, $isActive, $id]);
            } else {
                $maxSort = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM cms_mentors')->fetchColumn();
                $stmt = $pdo->prepare(
                    'INSERT INTO cms_mentors (exam_label, mentor_name, credentials, bio, strategy_title, strategy_desc, initials, sort_order, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$examLabel, $mentorName, $credentials, $bio, $strategyTitle, $strategyDesc, $initials, $maxSort + 1, $isActive]);
                $id = (int) $pdo->lastInsertId();
            }

            syncMentorsJson($pdo, (int) $user['id']);
            logAudit($pdo, (int) $user['id'], 'cms.mentor_saved', 'cms_mentors', (string) $id, ['exam_label' => $examLabel]);

            $rowStmt = $pdo->prepare('SELECT * FROM cms_mentors WHERE id = ? LIMIT 1');
            $rowStmt->execute([$id]);

            jsonResponse([
                'success' => true,
                'message' => $examLabel . ' Mentor profile saved',
                'mentor' => $rowStmt->fetch(),
            ]);

        case 'add_faq':
            requireSuperAdmin($user);
            $body = getJsonBody();
            $qEn = trim((string) ($body['question_en'] ?? ''));
            $aEn = trim((string) ($body['answer_en'] ?? ''));
            $qHi = trim((string) ($body['question_hi'] ?? ''));
            $aHi = trim((string) ($body['answer_hi'] ?? ''));
            $isVisible = array_key_exists('is_visible', $body) ? ((int) $body['is_visible'] ? 1 : 0) : 1;

            if ($qEn === '' || $aEn === '') {
                errorResponse('Question (EN) and Answer (EN) are required.', 422);
            }

            $maxSort = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM faqs')->fetchColumn();
            $stmt = $pdo->prepare(
                'INSERT INTO faqs (question_en, question_hi, answer_en, answer_hi, sort_order, is_visible)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$qEn, $qHi !== '' ? $qHi : null, $aEn, $aHi !== '' ? $aHi : null, $maxSort + 1, $isVisible]);
            $newId = (int) $pdo->lastInsertId();

            logAudit($pdo, (int) $user['id'], 'cms.faq_added', 'faqs', (string) $newId);

            $rowStmt = $pdo->prepare('SELECT *, is_visible AS is_active FROM faqs WHERE id = ? LIMIT 1');
            $rowStmt->execute([$newId]);

            jsonResponse([
                'success' => true,
                'message' => 'FAQ #' . $newId . ' added',
                'faq' => $rowStmt->fetch(),
            ], 201);

        case 'update_faq':
            requireSuperAdmin($user);
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            $qEn = trim((string) ($body['question_en'] ?? ''));
            $aEn = trim((string) ($body['answer_en'] ?? ''));
            $qHi = trim((string) ($body['question_hi'] ?? ''));
            $aHi = trim((string) ($body['answer_hi'] ?? ''));
            $isVisible = array_key_exists('is_visible', $body) ? ((int) $body['is_visible'] ? 1 : 0) : null;

            if ($id <= 0 || $qEn === '' || $aEn === '') {
                errorResponse('Valid FAQ id, Question (EN), and Answer (EN) are required.', 422);
            }

            if ($isVisible !== null) {
                $stmt = $pdo->prepare(
                    'UPDATE faqs SET question_en = ?, question_hi = ?, answer_en = ?, answer_hi = ?, is_visible = ? WHERE id = ?'
                );
                $stmt->execute([$qEn, $qHi !== '' ? $qHi : null, $aEn, $aHi !== '' ? $aHi : null, $isVisible, $id]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE faqs SET question_en = ?, question_hi = ?, answer_en = ?, answer_hi = ? WHERE id = ?'
                );
                $stmt->execute([$qEn, $qHi !== '' ? $qHi : null, $aEn, $aHi !== '' ? $aHi : null, $id]);
            }

            logAudit($pdo, (int) $user['id'], 'cms.faq_updated', 'faqs', (string) $id);

            $rowStmt = $pdo->prepare('SELECT *, is_visible AS is_active FROM faqs WHERE id = ? LIMIT 1');
            $rowStmt->execute([$id]);

            jsonResponse([
                'success' => true,
                'message' => 'FAQ #' . $id . ' saved',
                'faq' => $rowStmt->fetch(),
            ]);

        case 'reorder_faq':
            requireSuperAdmin($user);
            $body = getJsonBody();
            $order = $body['order'] ?? null;
            if (!is_array($order) || empty($order)) {
                errorResponse('FAQ order array is required.', 422);
            }

            $pdo->beginTransaction();
            function requireSuperAdmin(array $user): void
{
    if (($user['role_slug'] ?? '') !== 'super_admin') {
        errorResponse('Super Admin access required.', 403);
    }
}

try {
                $stmt = $pdo->prepare('UPDATE faqs SET sort_order = ? WHERE id = ?');
                foreach (array_values($order) as $idx => $faqId) {
                    $stmt->execute([$idx + 1, (int) $faqId]);
                }
                $pdo->commit();
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            logAudit($pdo, (int) $user['id'], 'cms.faq_reordered', 'faqs', null, ['count' => count($order)]);
            jsonResponse(['success' => true, 'message' => 'FAQ order updated']);

        case 'delete_faq':
            requireSuperAdmin($user);
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                errorResponse('Valid FAQ id is required.', 422);
            }

            $stmt = $pdo->prepare('DELETE FROM faqs WHERE id = ?');
            $stmt->execute([$id]);
            logAudit($pdo, (int) $user['id'], 'cms.faq_deleted', 'faqs', (string) $id);

            jsonResponse(['success' => true, 'message' => 'FAQ #' . $id . ' deleted', 'deleted_id' => $id]);

        case 'toggle_status':
            requireSuperAdmin($user);
            $body = getJsonBody();
            $entity = trim((string) ($body['entity'] ?? ''));
            $isActive = !empty($body['is_active']) ? 1 : 0;

            if ($entity === 'setting') {
                $key = strtolower(trim((string) ($body['setting_key'] ?? '')));
                if ($key === '') {
                    errorResponse('setting_key is required.', 422);
                }
                $stmt = $pdo->prepare(
                    'INSERT INTO cms_settings (setting_key, setting_value, setting_group, is_active, updated_by)
                     VALUES (?, "", "general", ?, ?)
                     ON DUPLICATE KEY UPDATE is_active = VALUES(is_active), updated_by = VALUES(updated_by)'
                );
                $stmt->execute([$key, $isActive, (int) $user['id']]);
                logAudit($pdo, (int) $user['id'], 'cms.setting_toggled', 'cms_settings', $key, ['is_active' => $isActive]);
                jsonResponse([
                    'success' => true,
                    'message' => strtoupper($key) . ($isActive ? ' activated' : ' hidden'),
                    'is_active' => $isActive,
                ]);
            }

            if ($entity === 'mentor') {
                $id = (int) ($body['id'] ?? 0);
                if ($id <= 0) {
                    errorResponse('Valid mentor id is required.', 422);
                }
                $stmt = $pdo->prepare('UPDATE cms_mentors SET is_active = ? WHERE id = ?');
                $stmt->execute([$isActive, $id]);
                syncMentorsJson($pdo, (int) $user['id']);
                logAudit($pdo, (int) $user['id'], 'cms.mentor_toggled', 'cms_mentors', (string) $id, ['is_active' => $isActive]);
                jsonResponse([
                    'success' => true,
                    'message' => 'Mentor ' . ($isActive ? 'shown on homepage' : 'hidden from homepage'),
                    'is_active' => $isActive,
                ]);
            }

            if ($entity === 'faq') {
                $id = (int) ($body['id'] ?? 0);
                if ($id <= 0) {
                    errorResponse('Valid FAQ id is required.', 422);
                }
                $stmt = $pdo->prepare('UPDATE faqs SET is_visible = ? WHERE id = ?');
                $stmt->execute([$isActive, $id]);
                logAudit($pdo, (int) $user['id'], 'cms.faq_toggled', 'faqs', (string) $id, ['is_visible' => $isActive]);
                jsonResponse([
                    'success' => true,
                    'message' => 'FAQ #' . $id . ($isActive ? ' published' : ' unpublished'),
                    'is_active' => $isActive,
                ]);
            }

            errorResponse('Invalid entity for toggle_status.', 422);

        default:
            errorResponse('Unknown CMS API action: ' . $action, 404);
    }
} catch (Throwable $e) {
    errorResponse('Server error: ' . $e->getMessage(), 500);
}
