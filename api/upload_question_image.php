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

    $pqCols = [];
    try {
        foreach ($pdo->query('SHOW COLUMNS FROM pyq_questions')->fetchAll(PDO::FETCH_COLUMN) as $colName) {
            $pqCols[(string) $colName] = true;
        }
    } catch (Throwable) {}
    $hasImgHiCol = isset($pqCols['image_hi']);
    $hasQImgCol = isset($pqCols['question_image']);

    if (!$hasImgHiCol) {
        try {
            $pdo->exec('ALTER TABLE `pyq_questions` ADD COLUMN `image_hi` VARCHAR(500) NULL DEFAULT NULL AFTER `image_path`');
            $hasImgHiCol = true;
        } catch (Throwable $e) {
            $hasImgHiCol = (bool) $pdo->query("SHOW COLUMNS FROM pyq_questions LIKE 'image_hi'")->fetch();
        }
    }

    if ($action === 'list_questions') {
        $ywpId = (int) ($_GET['ywp_id'] ?? 0);
        $missingOnly = !empty($_GET['missing_only']);
        $missingMode = strtolower(trim((string) ($_GET['missing_mode'] ?? 'any')));
        if (!in_array($missingMode, ['any', 'en', 'hi', 'both'], true)) {
            $missingMode = 'any';
        }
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
            $enMissing = '(pq.image_path IS NULL OR pq.image_path = "")';
            $hiMissing = $hasImgHiCol ? '(pq.image_hi IS NULL OR pq.image_hi = "")' : '1=1';
            if ($missingMode === 'en') {
                $where .= " AND {$enMissing}";
            } elseif ($missingMode === 'hi') {
                $where .= $hasImgHiCol ? " AND {$hiMissing}" : " AND {$enMissing}";
            } elseif ($missingMode === 'both') {
                $where .= $hasImgHiCol ? " AND ({$enMissing} AND {$hiMissing})" : " AND {$enMissing}";
            } else {
                // 'any': missing either EN or HI
                $where .= $hasImgHiCol ? " AND ({$enMissing} OR {$hiMissing})" : " AND {$enMissing}";
            }
        }

        $selImgHi = $hasImgHiCol ? 'pq.image_hi' : 'NULL AS image_hi';
        $qStmt = $pdo->prepare(
            "SELECT pq.id, pq.question_number, pq.subject_name, pq.has_image, pq.image_path, {$selImgHi}, pq.image_alt,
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
            $q['image_hi_url'] = !empty($q['image_hi']) ? ($baseUrl . '/' . ltrim((string) $q['image_hi'], '/')) : '';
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

    if ($action === 'delete_image') {
        $qId = (int) ($_POST['question_id'] ?? 0);
        $lang = strtolower(trim((string) ($_POST['language'] ?? 'en')));
        if ($qId <= 0) {
            $respond(['success' => false, 'error' => 'Valid question_id is required.'], 422);
        }
        if (!in_array($lang, ['en', 'hi'], true)) {
            $respond(['success' => false, 'error' => 'Invalid language. Use en or hi.'], 422);
        }

        $selCols = 'id, question_number, image_path' . ($hasImgHiCol ? ', image_hi' : '') . ($hasQImgCol ? ', question_image' : '');
        $qRowStmt = $pdo->prepare("SELECT {$selCols} FROM pyq_questions WHERE id = ? AND paper_id = ? LIMIT 1");
        $qRowStmt->execute([$qId, $ywpId]);
        $qRow = $qRowStmt->fetch(PDO::FETCH_ASSOC);
        if (!$qRow) {
            $respond(['success' => false, 'error' => 'Question not found in this paper.'], 404);
        }

        $relPath = $lang === 'hi'
            ? trim((string) ($qRow['image_hi'] ?? ''))
            : trim((string) ($qRow['image_path'] ?? ($qRow['question_image'] ?? '')));

        $remainingEn = $lang === 'en' ? '' : trim((string) ($qRow['image_path'] ?? ''));
        $remainingHi = $lang === 'hi' ? '' : trim((string) ($qRow['image_hi'] ?? ''));
        $nextHasImg = ($remainingEn !== '' || $remainingHi !== '') ? 1 : 0;

        $pdo->beginTransaction();
        try {
            if ($lang === 'hi') {
                $upd = $pdo->prepare('UPDATE pyq_questions SET image_hi = NULL, has_image = ? WHERE id = ? AND paper_id = ?');
                $upd->execute([$nextHasImg, $qId, $ywpId]);
            } else {
                $setQImg = $hasQImgCol ? ', question_image = NULL' : '';
                $upd = $pdo->prepare("UPDATE pyq_questions SET image_path = NULL{$setQImg}, has_image = ? WHERE id = ? AND paper_id = ?");
                $upd->execute([$nextHasImg, $qId, $ywpId]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $fileDeleted = false;
        if ($relPath !== '' && !preg_match('#^https?://#i', $relPath) && !str_contains($relPath, '..')) {
            $cleanRel = ltrim(str_replace('\\', '/', $relPath), '/');
            if (str_starts_with($cleanRel, 'uploads/questions/')) {
                $refSql = $hasImgHiCol
                    ? 'SELECT COUNT(*) FROM pyq_questions WHERE (image_path = ? OR image_hi = ?) AND id <> ?'
                    : 'SELECT COUNT(*) FROM pyq_questions WHERE image_path = ? AND id <> ?';
                $refStmt = $pdo->prepare($refSql);
                $refStmt->execute($hasImgHiCol ? [$relPath, $relPath, $qId] : [$relPath, $qId]);
                $otherRefs = (int) $refStmt->fetchColumn();

                if ($otherRefs === 0) {
                    $uploadsRoot = realpath(dirname(__DIR__) . '/uploads/questions');
                    $absFile = realpath(dirname(__DIR__) . '/' . $cleanRel);
                    if ($uploadsRoot !== false && $absFile !== false && str_starts_with($absFile, $uploadsRoot . DIRECTORY_SEPARATOR) && is_file($absFile)) {
                        $fileDeleted = @unlink($absFile);
                    }
                }
            }
        }

        $langLabel = $lang === 'hi' ? 'Hindi' : 'English';
        AuditService::logActivity(
            $pdo,
            (int) $sessionUser['id'],
            (string) ($sessionUser['role_slug'] ?? 'admin'),
            'pyq.image_deleted',
            "Deleted {$langLabel} image ({$relPath}) from Q{$qRow['question_number']} in Paper #{$ywpId}"
        );

        $respond([
            'success' => true,
            'question_id' => $qId,
            'language' => $lang,
            'file_deleted' => $fileDeleted,
            'message' => "{$langLabel} image deleted for Q{$qRow['question_number']}.",
        ]);
    }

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

    $lang = strtolower(trim((string) ($_POST['language'] ?? 'en')));
    if (!in_array($lang, ['en', 'hi'], true)) {
        $lang = 'en';
    }
    if ($lang === 'hi' && !$hasImgHiCol) {
        $respond(['success' => false, 'error' => 'Unable to initialize image_hi column in DB. Please run database/migration_question_image_hi.sql.'], 500);
    }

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
    $baseName = preg_replace('/_(en|hi)$/i', '', $baseName);
    $baseName .= '_' . $lang;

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
        if ($lang === 'hi') {
            $upd = $pdo->prepare("UPDATE pyq_questions SET image_hi = ?, has_image = 1 WHERE paper_id = ? AND id IN ({$ph})");
            $upd->execute(array_merge([$relPath, $ywpId], $targetIds));
        } else {
            $setQImg = $hasQImgCol ? ', question_image = ?' : '';
            $params = $hasQImgCol
                ? array_merge([$relPath, $relPath, $ywpId], $targetIds)
                : array_merge([$relPath, $ywpId], $targetIds);
            $upd = $pdo->prepare("UPDATE pyq_questions SET image_path = ?{$setQImg}, has_image = 1 WHERE paper_id = ? AND id IN ({$ph})");
            $upd->execute($params);
        }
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
        "Attached {$relPath} ({$lang}) to " . count($targetIds) . " question(s) in Paper #{$ywpId}"
    );

    $respond([
        'success' => true,
        'language' => $lang,
        'image_path' => $relPath,
        'image_url' => $imageUrl,
        'updated_ids' => $targetIds,
    ]);
} catch (Throwable $e) {
    $respond(['success' => false, 'error' => $e->getMessage()], 500);
}
