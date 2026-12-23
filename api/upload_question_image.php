<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/AuditService.php';

header('Content-Type: application/json; charset=utf-8');

$respond = static function (array $payload, int $code = 200): never {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
};

try {
    if (!$sessionUser || ($sessionUser['role_slug'] ?? 'student') === 'student' || ($sessionUser['status'] ?? '') !== 'active') {
        $respond(['success' => false, 'error' => 'Admin authorization required.'], 403);
    }
    if (!hasAdminPerm($sessionUser, 'questions.edit') && !hasAdminPerm($sessionUser, 'questions.create') && ($sessionUser['role_slug'] ?? '') !== 'super_admin') {
        $respond(['success' => false, 'error' => 'Insufficient permissions for question images.'], 403);
    }

    $action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? 'upload'));

    if ($action === 'list_questions') {
        $ywpId = (int) ($_GET['ywp_id'] ?? 0);
        $missingOnly = !empty($_GET['missing_only']);
        if ($ywpId <= 0) {
            $respond(['success' => false, 'error' => 'Please select a Year-Wise Paper.'], 422);
        }

        $pStmt = $pdo->prepare('SELECT id, paper_year, paper_title FROM year_wise_papers WHERE id = ? LIMIT 1');
        $pStmt->execute([$ywpId]);
        $paper = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$paper) {
            $respond(['success' => false, 'error' => 'Paper not found.'], 404);
        }

        $where = 'pq.paper_id = ?';
        if ($missingOnly) {
            $where .= ' AND (pq.has_image = 1 OR (pq.image_alt IS NOT NULL AND pq.image_alt <> "")) AND (pq.image_path IS NULL OR pq.image_path = "")';
        }

        $qStmt = $pdo->prepare(
            "SELECT pq.id, pq.question_number, pq.subject_name, pq.has_image, pq.image_path, pq.image_alt,
                    LEFT(pq.question_en, 200) AS question_snippet
             FROM pyq_questions pq
             WHERE {$where}
             ORDER BY CAST(pq.question_number AS UNSIGNED) ASC, pq.id ASC"
        );
        $qStmt->execute([$ywpId]);
        $questions = $qStmt->fetchAll(PDO::FETCH_ASSOC);

        $baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
        foreach ($questions as &$q) {
            $q['image_url'] = !empty($q['image_path']) ? ($baseUrl . '/' . ltrim((string) $q['image_path'], '/')) : '';
        }
        unset($q);

        $respond(['success' => true, 'paper' => $paper, 'questions' => $questions]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $respond(['success' => false, 'error' => 'POST required.'], 405);
    }
    $csrf = (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!pyqlab_verify_csrf($csrf)) {
        $respond(['success' => false, 'error' => 'Invalid CSRF token.'], 403);
    }

    $ywpId = (int) ($_POST['ywp_id'] ?? 0);
    if ($ywpId <= 0) {
        $respond(['success' => false, 'error' => 'Target paper (ywp_id) is required.'], 422);
    }

    $pStmt = $pdo->prepare('SELECT id, paper_year, paper_title FROM year_wise_papers WHERE id = ? LIMIT 1');
    $pStmt->execute([$ywpId]);
    $paper = $pStmt->fetch(PDO::FETCH_ASSOC);
    if (!$paper) {
        $respond(['success' => false, 'error' => 'Target paper not found.'], 404);
    }
    $year = (int) $paper['paper_year'];

    // Resolve target question IDs (supports explicit question_ids AND comma-separated apply_qnos like "14, 15")
    $targetIds = [];
    $rawIds = $_POST['question_ids'] ?? ($_POST['question_id'] ?? '');
    if (is_array($rawIds)) {
        foreach ($rawIds as $v) {
            if ((int) $v > 0) $targetIds[] = (int) $v;
        }
    } elseif (is_string($rawIds) && trim($rawIds) !== '') {
        foreach (explode(',', $rawIds) as $v) {
            if ((int) trim($v) > 0) $targetIds[] = (int) trim($v);
        }
    }

    $applyQnosRaw = trim((string) ($_POST['apply_qnos'] ?? ''));
    if ($applyQnosRaw !== '') {
        $qnos = array_values(array_unique(array_filter(array_map('trim', explode(',', $applyQnosRaw)), static fn (string $s): bool => $s !== '')));
        if (!empty($qnos)) {
            $ph = implode(',', array_fill(0, count($qnos), '?'));
            $qLookup = $pdo->prepare("SELECT id FROM pyq_questions WHERE paper_id = ? AND question_number IN ({$ph})");
            $qLookup->execute(array_merge([$ywpId], $qnos));
            foreach ($qLookup->fetchAll(PDO::FETCH_COLUMN) as $qid) {
                $targetIds[] = (int) $qid;
            }
        }
    }

    $targetIds = array_values(array_unique(array_filter($targetIds)));
    if (empty($targetIds)) {
        $respond(['success' => false, 'error' => 'Select at least one valid question or enter Q# numbers.'], 422);
    }

    // Read image bytes from uploaded file or base64 payload
    $imgBytes = null;
    if (!empty($_FILES['image']['tmp_name']) && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        if ((int) $_FILES['image']['size'] > 5 * 1024 * 1024) {
            $respond(['success' => false, 'error' => 'Cropped image must be 5 MB or smaller.'], 422);
        }
        $imgBytes = file_get_contents($_FILES['image']['tmp_name']);
    } elseif (!empty($_POST['image_base64'])) {
        $b64 = (string) $_POST['image_base64'];
        if (preg_match('#^data:image/(png|jpeg|jpg|webp);base64,(.+)$#i', $b64, $bm)) {
            $imgBytes = base64_decode($bm[2], true);
        }
    }

    if (!$imgBytes || strlen($imgBytes) < 32) {
        $respond(['success' => false, 'error' => 'No valid image data received.'], 422);
    }
    if (strlen($imgBytes) > 5 * 1024 * 1024) {
        $respond(['success' => false, 'error' => 'Cropped image exceeds 5 MB limit.'], 422);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->buffer($imgBytes);
    $extMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    if (!isset($extMap[$mime])) {
        $respond(['success' => false, 'error' => 'Invalid image MIME type. Allowed: PNG, JPG, WEBP.'], 422);
    }
    $ext = $extMap[$mime];

    // Derive sanitized filename from preferred_name (image_description_or_ref) if provided
    $prefRaw = trim((string) ($_POST['preferred_name'] ?? ''));
    if (str_contains($prefRaw, '|')) {
        $prefRaw = trim(explode('|', $prefRaw)[0]);
    }
    $baseName = '';
    if ($prefRaw !== '' && preg_match('/([a-zA-Z0-9_-]+)\.(?:png|jpe?g|webp)/i', $prefRaw, $pm)) {
        $baseName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $pm[1]);
    }
    if ($baseName === '') {
        $baseName = 'q_' . implode('_', array_slice($targetIds, 0, 3)) . '_' . substr(bin2hex(random_bytes(4)), 0, 6);
    }

    $relDir = 'uploads/questions/' . $year;
    $absDir = dirname(__DIR__) . '/' . $relDir;
    if (!is_dir($absDir) && !@mkdir($absDir, 0755, true)) {
        $respond(['success' => false, 'error' => 'Failed to create upload directory.'], 500);
    }

    $fileName = $baseName . '.' . $ext;
    $destPath = $absDir . '/' . $fileName;
    if (@file_put_contents($destPath, $imgBytes) === false) {
        $respond(['success' => false, 'error' => 'Failed to save cropped image to disk.'], 500);
    }

    $relPath = $relDir . '/' . $fileName;
    $baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
    $imageUrl = $baseUrl . '/' . $relPath;

    // Update all selected questions atomically in a single PDO transaction
    $pdo->beginTransaction();
    try {
        $ph = implode(',', array_fill(0, count($targetIds), '?'));
        $upd = $pdo->prepare("UPDATE pyq_questions SET image_path = ?, has_image = 1 WHERE paper_id = ? AND id IN ({$ph})");
        $upd->execute(array_merge([$relPath, $ywpId], $targetIds));
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    AuditService::logActivity(
        $pdo,
        (int) $sessionUser['id'],
        (string) ($sessionUser['role_slug'] ?? 'admin'),
        'pyq.image_attached',
        "Attached {$relPath} to " . count($targetIds) . " question(s) in Paper #{$ywpId}"
    );

    $respond([
        'success' => true,
        'image_path' => $relPath,
        'image_url' => $imageUrl,
        'updated_ids' => $targetIds,
    ]);
} catch (Throwable $e) {
    $respond(['success' => false, 'error' => $e->getMessage()], 500);
}
