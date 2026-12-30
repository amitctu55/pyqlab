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

$action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? ''), '/');

function getPyqQuestionColumns(PDO $pdo): array
{
    static $cols = null;
    if ($cols !== null) {
        return $cols;
    }
    $cols = [];
    try {
        foreach ($pdo->query('SHOW COLUMNS FROM pyq_questions')->fetchAll(PDO::FETCH_COLUMN) as $c) {
            $cols[(string) $c] = true;
        }
    } catch (Throwable) {}
    return $cols;
}

/**
 * Flag placeholder question stems (e.g. "(exact formula/diagram in attached PDF)")
 * or bare "(a)/(b)/(c)/(d)" options when no option images are attached.
 *
 * @return array<int, string>
 */
function detectQuestionPlaceholderWarnings(string $qEn, array $optsEn, array $optImgs = []): array
{
    $warnings = [];
    if (preg_match('/exact\s+formula\/diagram\s+in\s+attached\s+pdf|\battached\s+pdf\b|\bsee\s+attached\s+pdf\b/i', $qEn)) {
        $warnings[] = 'Question stem contains a PDF placeholder (e.g. "exact formula/diagram in attached PDF").';
    }

    $bareCount = 0;
    $hasAnyOptImg = false;
    foreach (['A', 'B', 'C', 'D'] as $k) {
        if (trim((string) ($optImgs[$k] ?? '')) !== '') {
            $hasAnyOptImg = true;
        }
        $val = strtolower(trim((string) ($optsEn[$k] ?? '')));
        $lk = strtolower($k);
        if ($val === "({$lk})" || $val === $lk || $val === "{$lk}.") {
            $bareCount++;
        }
    }
    if ($bareCount >= 2 && !$hasAnyOptImg) {
        $warnings[] = 'Options contain bare labels like (a)/(b)/(c)/(d) without option text or option images.';
    }
    return $warnings;
}

function syncSubExamToCourse(PDO $pdo, int $subExamId): void
{
    $stmt = $pdo->prepare(
        'SELECT se.*, ec.exam_code
         FROM sub_exams se
         JOIN exam_categories ec ON ec.id = se.exam_category_id
         WHERE se.id = ? LIMIT 1'
    );
    $stmt->execute([$subExamId]);
    $se = $stmt->fetch();
    if (!$se) {
        return;
    }

    $examCat = str_replace('_', ' ', strtoupper((string) $se['exam_code']));
    $subCode = (string) $se['sub_exam_code'];
    $title = trim($examCat . ' ' . $subCode . ' (2011–2026)');
    $slug = slugify($examCat . '-' . $subCode);
    $price = $se['access_type'] === 'free' ? 0.00 : (float) $se['selling_price'];
    $mrp = (float) $se['mrp_price'];
    $isActive = ((int) $se['is_active'] === 1 && (int) $se['is_purchasable'] === 1) ? 1 : 0;
    $firstFree = isset($se['first_paper_free']) ? ((int) $se['first_paper_free'] ? 1 : 0) : 1;

    $chk = $pdo->prepare('SELECT id FROM courses WHERE REPLACE(UPPER(exam_category), "_", " ") = ? AND UPPER(sub_course_name) = UPPER(?) LIMIT 1');
    $chk->execute([$examCat, $subCode]);
    $cid = $chk->fetchColumn();
    if ($cid) {
        $pdo->prepare('UPDATE courses SET title = ?, price_inr = ?, mrp_inr = ?, first_test_free = ?, is_active = ? WHERE id = ?')
            ->execute([$title, $price, $mrp, $firstFree, $isActive, (int) $cid]);
    } else {
        $pdo->prepare('INSERT INTO courses (exam_category, sub_course_name, title, slug, price_inr, mrp_inr, first_test_free, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$examCat, $subCode, $title, $slug . '-' . $subExamId, $price, $mrp, $firstFree, $isActive]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['csrf_token'])) {
    $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!$authHeader && !hash_equals($_SESSION['csrf_token'], (string) $csrfHeader)) {
        errorResponse('Invalid or missing CSRF token.', 403);
    }
}

try {
    $user = AuthMiddleware::authenticateStaff($pdo, $config);

    switch ($action) {
        case 'tree':
            AuthMiddleware::requirePermission($user, 'taxonomy.view');
            $categories = $pdo->query(
                'SELECT ec.*,
                        (SELECT COUNT(*) FROM sub_exams se WHERE se.exam_category_id = ec.id AND se.is_active = 1) AS sub_exam_count,
                        (SELECT COUNT(*) FROM year_wise_papers ywp WHERE ywp.exam_category_id = ec.id) AS paper_count,
                        (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.exam_category_id = ec.id) AS question_count
                 FROM exam_categories ec
                 ORDER BY ec.id ASC'
            )->fetchAll();

            $subExams = $pdo->query(
                'SELECT se.*, ec.exam_name, ec.exam_code,
                        (SELECT COUNT(*) FROM year_wise_papers ywp WHERE ywp.sub_exam_id = se.id) AS paper_count,
                        (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.sub_exam_id = se.id) AS question_count,
                        (SELECT MIN(ywp.paper_year) FROM year_wise_papers ywp WHERE ywp.sub_exam_id = se.id) AS min_year,
                        (SELECT MAX(ywp.paper_year) FROM year_wise_papers ywp WHERE ywp.sub_exam_id = se.id) AS max_year
                 FROM sub_exams se
                 JOIN exam_categories ec ON ec.id = se.exam_category_id
                 ORDER BY se.exam_category_id ASC, se.id ASC'
            )->fetchAll();

            $subjectCountsRaw = $pdo->query('SELECT subject_name, COUNT(*) AS cnt FROM pyq_questions GROUP BY subject_name')->fetchAll();
            $subjectCounts = [];
            foreach ($subjectCountsRaw as $sc) {
                $sKey = trim((string) $sc['subject_name']);
                if ($sKey !== '') {
                    $subjectCounts[$sKey] = (int) $sc['cnt'];
                }
            }
            $baseSubjects = array_merge(CORE_SUBJECTS, [
                'Decision Making',
                'English Comprehension',
                'Logical Reasoning',
                'Comprehension',
                'Reading Comprehension',
                'Quantitative Aptitude',
                'Data Interpretation',
            ]);
            foreach (array_keys($subjectCounts) as $dbSubj) {
                if (!in_array($dbSubj, $baseSubjects, true)) {
                    $baseSubjects[] = $dbSubj;
                }
            }
            $subjects = [];
            foreach ($baseSubjects as $idx => $sName) {
                $subjects[] = [
                    'id' => $idx + 1,
                    'name' => $sName,
                    'question_count' => $subjectCounts[$sName] ?? 0,
                ];
            }

            jsonResponse([
                'success' => true,
                'categories' => $categories,
                'sub_exams' => $subExams,
                'subjects' => $subjects,
            ]);
            break;

        case 'categories/save':
            AuthMiddleware::requirePermission($user, 'taxonomy.create');
            $isMultipart = !empty($_POST) || !empty($_FILES);
            $body = $isMultipart ? $_POST : getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            $examName = trim((string) ($body['exam_name'] ?? ''));
            $examCode = strtoupper(preg_replace('/[^A-Za-z0-9_]+/', '_', trim((string) ($body['exam_code'] ?? ''))) ?? '');
            $badgeIcon = trim((string) ($body['badge_icon'] ?? 'graduation-cap')) ?: 'graduation-cap';
            $removeLogo = !empty($body['remove_logo']);
            if ($examName === '' || $examCode === '') {
                errorResponse('Exam Name and Exam Code are required.', 422);
            }

            $oldLogo = null;
            if ($id > 0) {
                $oldStmt = $pdo->prepare('SELECT logo FROM exam_categories WHERE id = ? LIMIT 1');
                $oldStmt->execute([$id]);
                $oldLogo = $oldStmt->fetchColumn() ?: null;
            }
            $newLogoPath = $removeLogo ? null : $oldLogo;

            if (!empty($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['logo'];
                if ((int) $file['error'] !== UPLOAD_ERR_OK) {
                    errorResponse('Logo upload failed (code ' . (int) $file['error'] . ').', 422);
                }
                if ((int) $file['size'] > 2 * 1024 * 1024) {
                    errorResponse('Exam logo must be 2 MB or smaller.', 422);
                }
                $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
                $allowedExts = ['png', 'jpg', 'jpeg', 'webp'];
                if (!in_array($ext, $allowedExts, true)) {
                    errorResponse('Invalid logo format. Allowed: PNG, JPG, JPEG, WEBP.', 422);
                }
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = $finfo ? (string) finfo_file($finfo, (string) $file['tmp_name']) : '';
                if ($finfo) {
                    finfo_close($finfo);
                }
                if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                    errorResponse('Uploaded file MIME type is not a valid image.', 422);
                }

                $uploadDir = dirname(__DIR__) . '/uploads/exam_logos';
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                    errorResponse('Failed to create uploads/exam_logos directory.', 500);
                }
                $safeSlug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $examCode) ?? 'exam');
                $filename = 'exam_' . trim($safeSlug, '_') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
                $destPath = $uploadDir . '/' . $filename;
                if (!move_uploaded_file((string) $file['tmp_name'], $destPath)) {
                    errorResponse('Could not save uploaded logo file.', 500);
                }
                $newLogoPath = 'uploads/exam_logos/' . $filename;
            }

            if (($removeLogo || ($newLogoPath !== $oldLogo)) && $oldLogo && str_starts_with((string) $oldLogo, 'uploads/exam_logos/')) {
                $oldAbs = dirname(__DIR__) . '/' . $oldLogo;
                if (is_file($oldAbs)) {
                    @unlink($oldAbs);
                }
            }

            if ($id > 0) {
                $pdo->prepare('UPDATE exam_categories SET exam_name = ?, exam_code = ?, badge_icon = ?, logo = ? WHERE id = ?')
                    ->execute([$examName, $examCode, $badgeIcon, $newLogoPath, $id]);
                jsonResponse(['success' => true, 'id' => $id, 'logo' => $newLogoPath]);
            }
            $pdo->prepare('INSERT INTO exam_categories (exam_name, exam_code, badge_icon, logo, is_active) VALUES (?, ?, ?, ?, 1)')
                ->execute([$examName, $examCode, $badgeIcon, $newLogoPath]);
            jsonResponse(['success' => true, 'id' => (int) $pdo->lastInsertId(), 'logo' => $newLogoPath], 201);
            break;

        case 'categories/delete':
            AuthMiddleware::requirePermission($user, 'taxonomy.create');
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                errorResponse('Category ID is required.', 422);
            }
            $oldStmt = $pdo->prepare('SELECT logo FROM exam_categories WHERE id = ? LIMIT 1');
            $oldStmt->execute([$id]);
            $oldLogo = $oldStmt->fetchColumn() ?: '';
            if ($oldLogo && str_starts_with((string) $oldLogo, 'uploads/exam_logos/')) {
                $oldAbs = dirname(__DIR__) . '/' . $oldLogo;
                if (is_file($oldAbs)) {
                    @unlink($oldAbs);
                }
            }
            $pdo->prepare('DELETE FROM exam_categories WHERE id = ?')->execute([$id]);
            jsonResponse(['success' => true]);
            break;

        case 'sub_exams/list':
            AuthMiddleware::requirePermission($user, 'taxonomy.view');
            $catId = (int) ($_GET['exam_category_id'] ?? 0);
            $sql = 'SELECT se.*, ec.exam_name, ec.exam_code,
                           (SELECT COUNT(*) FROM year_wise_papers ywp WHERE ywp.sub_exam_id = se.id) AS paper_count
                    FROM sub_exams se
                    JOIN exam_categories ec ON ec.id = se.exam_category_id';
            $params = [];
            if ($catId > 0) {
                $sql .= ' WHERE se.exam_category_id = ?';
                $params[] = $catId;
            }
            $sql .= ' ORDER BY se.id ASC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            jsonResponse(['success' => true, 'sub_exams' => $stmt->fetchAll()]);
            break;

        case 'sub_exams/save':
        case 'create_sub_exam':
            AuthMiddleware::requirePermission($user, 'taxonomy.create');
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            $catId = (int) ($body['exam_category_id'] ?? 0);
            $code = strtoupper(preg_replace('/[^A-Za-z0-9_]+/', '_', trim((string) ($body['sub_exam_code'] ?? ''))) ?? '');
            $fullName = trim((string) ($body['sub_exam_full_name'] ?? ''));
            $accessType = ($body['access_type'] ?? 'paid') === 'free' ? 'free' : 'paid';
            $sellingPrice = $accessType === 'free' ? 0.00 : max(0.0, (float) ($body['selling_price'] ?? 499.00));
            $mrpPrice = max(0.0, (float) ($body['mrp_price'] ?? 999.00));
            $validityDays = max(1, (int) ($body['validity_days'] ?? 365));
            $isPurchasable = isset($body['is_purchasable']) ? ((int) $body['is_purchasable'] ? 1 : 0) : 1;
            $firstPaperFree = isset($body['first_paper_free']) ? ((int) $body['first_paper_free'] ? 1 : 0) : 1;
            $isActive = isset($body['is_active']) ? ((int) $body['is_active'] ? 1 : 0) : 1;

            if ($catId <= 0 || $code === '' || $fullName === '') {
                errorResponse('Exam Category, Sub-Exam Code, and Full Name are required.', 422);
            }
            if ($accessType === 'paid' && $mrpPrice > 0 && $sellingPrice > $mrpPrice) {
                errorResponse('Selling Price cannot exceed MRP.', 422);
            }
            if ($mrpPrice < $sellingPrice) {
                $mrpPrice = $sellingPrice;
            }
            if ($id > 0) {
                $pdo->prepare(
                    'UPDATE sub_exams
                     SET exam_category_id = ?, sub_exam_code = ?, sub_exam_full_name = ?,
                         access_type = ?, selling_price = ?, mrp_price = ?, validity_days = ?,
                         is_purchasable = ?, first_paper_free = ?, is_active = ?
                     WHERE id = ?'
                )->execute([$catId, $code, $fullName, $accessType, $sellingPrice, $mrpPrice, $validityDays, $isPurchasable, $firstPaperFree, $isActive, $id]);
                syncSubExamToCourse($pdo, $id);
                jsonResponse(['success' => true, 'id' => $id, 'message' => 'Sub-Exam updated successfully!']);
            }
            $pdo->prepare(
                'INSERT INTO sub_exams
                 (exam_category_id, sub_exam_code, sub_exam_full_name, access_type, selling_price, mrp_price, validity_days, is_purchasable, first_paper_free, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$catId, $code, $fullName, $accessType, $sellingPrice, $mrpPrice, $validityDays, $isPurchasable, $firstPaperFree, $isActive]);
            $newId = (int) $pdo->lastInsertId();
            syncSubExamToCourse($pdo, $newId);
            jsonResponse(['success' => true, 'id' => $newId, 'message' => 'Sub-Exam created successfully!'], 201);
            break;

        case 'update_sub_exam_pricing':
            AuthMiddleware::requirePermission($user, 'taxonomy.create');
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? $body['sub_exam_id'] ?? 0);
            if ($id <= 0) {
                errorResponse('Sub-Exam ID is required.', 422);
            }
            $accessType = ($body['access_type'] ?? 'paid') === 'free' ? 'free' : 'paid';
            $sellingPrice = $accessType === 'free' ? 0.00 : max(0.0, (float) ($body['selling_price'] ?? 499.00));
            $mrpPrice = max(0.0, (float) ($body['mrp_price'] ?? 999.00));
            if ($accessType === 'paid' && $mrpPrice > 0 && $sellingPrice > $mrpPrice) {
                errorResponse('Selling Price cannot exceed MRP.', 422);
            }
            if ($mrpPrice < $sellingPrice) {
                $mrpPrice = $sellingPrice;
            }
            $validityDays = max(1, (int) ($body['validity_days'] ?? 365));
            $isPurchasable = isset($body['is_purchasable']) ? ((int) $body['is_purchasable'] ? 1 : 0) : 1;
            $firstPaperFree = isset($body['first_paper_free']) ? ((int) $body['first_paper_free'] ? 1 : 0) : 1;

            $pdo->prepare(
                'UPDATE sub_exams
                 SET access_type = ?, selling_price = ?, mrp_price = ?, validity_days = ?, is_purchasable = ?, first_paper_free = ?
                 WHERE id = ?'
            )->execute([$accessType, $sellingPrice, $mrpPrice, $validityDays, $isPurchasable, $firstPaperFree, $id]);
            syncSubExamToCourse($pdo, $id);
            jsonResponse(['success' => true, 'id' => $id, 'selling_price' => $sellingPrice, 'mrp_price' => $mrpPrice, 'message' => 'Sub-Exam pricing saved & synced!']);
            break;

        case 'toggle_sub_exam_payment':
            AuthMiddleware::requirePermission($user, 'taxonomy.create');
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? $body['sub_exam_id'] ?? 0);
            $isPurchasable = !empty($body['is_purchasable']) ? 1 : 0;
            if ($id <= 0) {
                errorResponse('Sub-Exam ID is required.', 422);
            }
            $pdo->prepare('UPDATE sub_exams SET is_purchasable = ? WHERE id = ?')->execute([$isPurchasable, $id]);
            syncSubExamToCourse($pdo, $id);
            jsonResponse(['success' => true, 'id' => $id, 'is_purchasable' => $isPurchasable]);
            break;

        case 'sub_exams/delete':
        case 'delete_sub_exam':
            if (($user['role_slug'] ?? '') !== 'super_admin') {
                errorResponse('Only Super Admin can delete Sub-Exams.', 403);
            }
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? $body['sub_exam_id'] ?? 0);
            if ($id <= 0) {
                errorResponse('Sub-Exam ID is required.', 422);
            }

            $seStmt = $pdo->prepare(
                'SELECT se.id, se.sub_exam_code, ec.exam_code
                 FROM sub_exams se
                 JOIN exam_categories ec ON ec.id = se.exam_category_id
                 WHERE se.id = ? LIMIT 1'
            );
            $seStmt->execute([$id]);
            $seRow = $seStmt->fetch();
            if (!$seRow) {
                errorResponse('Sub-Exam not found.', 404);
            }

            $pChk = $pdo->prepare('SELECT COUNT(*) FROM year_wise_papers WHERE sub_exam_id = ?');
            $pChk->execute([$id]);
            $paperCount = (int) $pChk->fetchColumn();

            $qChk = $pdo->prepare('SELECT COUNT(*) FROM pyq_questions WHERE sub_exam_id = ?');
            $qChk->execute([$id]);
            $questionCount = (int) $qChk->fetchColumn();

            if ($paperCount > 0 || $questionCount > 0) {
                errorResponse(
                    "Cannot delete: {$paperCount} paper(s) and {$questionCount} question(s) are linked. Move or delete them first, or Archive this Sub-Exam via Edit.",
                    409
                );
            }

            $pdo->beginTransaction();
            try {
                $examCat = str_replace('_', ' ', strtoupper((string) $seRow['exam_code']));
                $subCode = (string) $seRow['sub_exam_code'];
                $pdo->prepare('DELETE FROM courses WHERE REPLACE(UPPER(exam_category), "_", " ") = ? AND UPPER(sub_course_name) = UPPER(?)')
                    ->execute([$examCat, $subCode]);
                $pdo->prepare('DELETE FROM sub_exams WHERE id = ?')->execute([$id]);
                $pdo->commit();
            } catch (Throwable $txErr) {
                $pdo->rollBack();
                errorResponse('Could not delete Sub-Exam: ' . $txErr->getMessage(), 409);
            }

            jsonResponse(['success' => true, 'message' => 'Sub-Exam deleted successfully.']);
            break;

        case 'papers/list':
            AuthMiddleware::requirePermission($user, 'tests.view');
            $catId = (int) ($_GET['exam_category_id'] ?? 0);
            $subId = (int) ($_GET['sub_exam_id'] ?? 0);
            $sql = 'SELECT ywp.*,
                           COALESCE(ec.exam_name, "Unassigned") AS exam_name,
                           COALESCE(ec.exam_code, "NONE") AS exam_code,
                           COALESCE(se.sub_exam_code, "GENERAL") AS sub_exam_code,
                           COALESCE(se.sub_exam_full_name, "General") AS sub_exam_full_name,
                           (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id) AS question_count
                    FROM year_wise_papers ywp
                    LEFT JOIN exam_categories ec ON ec.id = ywp.exam_category_id
                    LEFT JOIN sub_exams se ON se.id = ywp.sub_exam_id
                    WHERE 1=1';
            $params = [];
            if ($catId > 0) {
                $sql .= ' AND ywp.exam_category_id = ?';
                $params[] = $catId;
            }
            if ($subId > 0) {
                $sql .= ' AND ywp.sub_exam_id = ?';
                $params[] = $subId;
            }
            $sql .= ' ORDER BY ywp.paper_year ASC, ywp.id ASC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            jsonResponse(['success' => true, 'papers' => $stmt->fetchAll()]);
            break;

        case 'papers/get':
            AuthMiddleware::requirePermission($user, 'tests.view');
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare(
                'SELECT ywp.*, ec.exam_name, ec.exam_code, se.sub_exam_code, se.sub_exam_full_name
                 FROM year_wise_papers ywp
                 JOIN exam_categories ec ON ec.id = ywp.exam_category_id
                 JOIN sub_exams se ON se.id = ywp.sub_exam_id
                 WHERE ywp.id = ? LIMIT 1'
            );
            $stmt->execute([$id]);
            $paper = $stmt->fetch();
            if (!$paper) {
                errorResponse('Paper not found.', 404);
            }
            jsonResponse(['success' => true, 'paper' => $paper]);
            break;

        case 'papers/save':
            AuthMiddleware::requirePermission($user, 'tests.create');
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            $catId = (int) ($body['exam_category_id'] ?? 0);
            $subId = (int) ($body['sub_exam_id'] ?? 0);
            $year = (int) ($body['paper_year'] ?? date('Y'));
            $title = trim((string) ($body['paper_title'] ?? ''));
            $duration = max(10, (int) ($body['duration_mins'] ?? 120));
            $totalMarks = (float) ($body['total_marks'] ?? 200.0);
            $negMarks = max(0.0, (float) ($body['negative_marks'] ?? 0.66));
            $isFreeTrial = !empty($body['is_free_trial']) ? 1 : 0;
            $paperPriceRaw = $body['paper_price'] ?? null;
            $paperPrice = ($paperPriceRaw !== null && $paperPriceRaw !== '' && (float) $paperPriceRaw > 0)
                ? round((float) $paperPriceRaw, 2)
                : null;
            $status = ($body['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
            $isLive = array_key_exists('is_live', $body)
                ? (!empty($body['is_live']) ? 1 : 0)
                : ($status === 'published' ? 1 : 0);

            if ($catId <= 0 || $subId <= 0 || $title === '') {
                errorResponse('Exam Category, Sub-Exam, and Paper Title are required.', 422);
            }
            if ($year < 1900 || $year > 2100) {
                errorResponse('Please enter a valid 4-digit Paper Year (1900–2100).', 422);
            }

            if ($id > 0) {
                $pdo->prepare(
                    'UPDATE year_wise_papers
                     SET exam_category_id = ?, sub_exam_id = ?, paper_year = ?, paper_title = ?,
                         duration_mins = ?, total_marks = ?, negative_marks = ?, is_free_trial = ?, paper_price = ?, status = ?, is_live = ?
                     WHERE id = ?'
                )->execute([$catId, $subId, $year, $title, $duration, $totalMarks, $negMarks, $isFreeTrial, $paperPrice, $status, $isLive, $id]);
                jsonResponse(['success' => true, 'id' => $id]);
            }

            $pdo->prepare(
                'INSERT INTO year_wise_papers
                 (exam_category_id, sub_exam_id, paper_year, paper_title, duration_mins, total_marks, negative_marks, is_free_trial, paper_price, status, is_live)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$catId, $subId, $year, $title, $duration, $totalMarks, $negMarks, $isFreeTrial, $paperPrice, $status, $isLive]);
            jsonResponse(['success' => true, 'id' => (int) $pdo->lastInsertId()], 201);
            break;

        case 'papers/toggle_live':
            AuthMiddleware::requirePermission($user, 'tests.create');
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            $isLive = !empty($body['is_live']) ? 1 : 0;
            if ($id <= 0) {
                errorResponse('Paper ID is required.', 422);
            }
            if ($isLive === 1) {
                $pdo->prepare('UPDATE year_wise_papers SET is_live = 1, status = "published" WHERE id = ?')->execute([$id]);
            } else {
                $pdo->prepare('UPDATE year_wise_papers SET is_live = 0 WHERE id = ?')->execute([$id]);
            }
            jsonResponse(['success' => true, 'id' => $id, 'is_live' => $isLive]);
            break;

        case 'papers/delete':
            AuthMiddleware::requirePermission($user, 'tests.create');
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                errorResponse('Paper ID is required.', 422);
            }
            $pdo->prepare('DELETE FROM year_wise_papers WHERE id = ?')->execute([$id]);
            jsonResponse(['success' => true]);
            break;

        case 'papers/bulk_generate':
            AuthMiddleware::requirePermission($user, 'tests.create');
            $body = getJsonBody();
            $catId = (int) ($body['exam_category_id'] ?? 0);
            $subId = (int) ($body['sub_exam_id'] ?? 0);
            $startYear = max(1990, (int) ($body['start_year'] ?? 2011));
            $endYear = min(2035, (int) ($body['end_year'] ?? 2026));
            $duration = max(10, (int) ($body['duration_mins'] ?? 120));
            $totalMarks = (float) ($body['total_marks'] ?? 200.0);
            $negMarks = max(0.0, (float) ($body['negative_marks'] ?? 0.66));
            $status = ($body['status'] ?? 'published') === 'published' ? 'published' : 'draft';

            if ($catId <= 0 || $subId <= 0 || $startYear > $endYear) {
                errorResponse('Valid Exam Category, Sub-Exam, and Year range are required.', 422);
            }

            $metaStmt = $pdo->prepare(
                'SELECT ec.exam_code, se.sub_exam_code
                 FROM sub_exams se
                 JOIN exam_categories ec ON ec.id = se.exam_category_id
                 WHERE se.id = ? AND ec.id = ? LIMIT 1'
            );
            $metaStmt->execute([$subId, $catId]);
            $meta = $metaStmt->fetch();
            if (!$meta) {
                errorResponse('Sub-Exam does not belong to selected Exam Category.', 422);
            }

            $ins = $pdo->prepare(
                'INSERT IGNORE INTO year_wise_papers
                 (exam_category_id, sub_exam_id, paper_year, paper_title, duration_mins, total_marks, negative_marks, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $created = 0;
            for ($yr = $startYear; $yr <= $endYear; $yr++) {
                $title = "{$meta['exam_code']} {$meta['sub_exam_code']} {$yr} Paper";
                $ins->execute([$catId, $subId, $yr, $title, $duration, $totalMarks, $negMarks, $status]);
                if ($ins->rowCount() > 0) {
                    $created++;
                }
            }
            jsonResponse(['success' => true, 'created' => $created]);
            break;

        case 'questions/list':
            AuthMiddleware::requirePermission($user, 'questions.view');
            $catId = (int) ($_GET['exam_category_id'] ?? 0);
            $subId = (int) ($_GET['sub_exam_id'] ?? 0);
            $paperId = (int) ($_GET['paper_id'] ?? 0);
            $subj = trim((string) ($_GET['subject_name'] ?? ''));
            $status = trim((string) ($_GET['status'] ?? ''));
            $qSearch = trim((string) ($_GET['q'] ?? ''));

            $sql = 'SELECT pq.*, ec.exam_code, ec.exam_name, se.sub_exam_code, ywp.paper_year, ywp.paper_title
                    FROM pyq_questions pq
                    JOIN exam_categories ec ON ec.id = pq.exam_category_id
                    JOIN sub_exams se ON se.id = pq.sub_exam_id
                    JOIN year_wise_papers ywp ON ywp.id = pq.paper_id
                    WHERE 1=1';
            $params = [];
            if ($catId > 0) { $sql .= ' AND pq.exam_category_id = ?'; $params[] = $catId; }
            if ($subId > 0) { $sql .= ' AND pq.sub_exam_id = ?'; $params[] = $subId; }
            if ($paperId > 0) { $sql .= ' AND pq.paper_id = ?'; $params[] = $paperId; }
            if ($subj !== '') { $sql .= ' AND pq.subject_name = ?'; $params[] = $subj; }
            if ($status !== '') { $sql .= ' AND pq.status = ?'; $params[] = $status; }
            if ($qSearch !== '') {
                $sql .= ' AND (pq.question_en LIKE ? OR pq.question_hi LIKE ? OR pq.question_number LIKE ?)';
                $like = '%' . $qSearch . '%';
                $params[] = $like; $params[] = $like; $params[] = $like;
            }
            $sql .= ' ORDER BY pq.paper_id DESC, pq.id DESC LIMIT 500';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            foreach ($rows as &$r) {
                $r['options'] = json_decode((string) $r['options_json'], true) ?: [];
                $r['question_image'] = trim((string) ($r['question_image'] ?? '')) !== ''
                    ? (string) $r['question_image']
                    : (string) ($r['image_path'] ?? '');
                $r['placeholder_warnings'] = detectQuestionPlaceholderWarnings(
                    (string) ($r['question_en'] ?? ''),
                    $r['options']['en'] ?? [],
                    [
                        'A' => (string) ($r['option_a_image'] ?? ''),
                        'B' => (string) ($r['option_b_image'] ?? ''),
                        'C' => (string) ($r['option_c_image'] ?? ''),
                        'D' => (string) ($r['option_d_image'] ?? ''),
                    ]
                );
            }
            unset($r);
            jsonResponse(['success' => true, 'questions' => $rows]);
            break;

        case 'questions/get':
            AuthMiddleware::requirePermission($user, 'questions.view');
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare(
                'SELECT pq.*, ec.exam_code, se.sub_exam_code, ywp.paper_year, ywp.paper_title
                 FROM pyq_questions pq
                 JOIN exam_categories ec ON ec.id = pq.exam_category_id
                 JOIN sub_exams se ON se.id = pq.sub_exam_id
                 JOIN year_wise_papers ywp ON ywp.id = pq.paper_id
                 WHERE pq.id = ? LIMIT 1'
            );
            $stmt->execute([$id]);
            $q = $stmt->fetch();
            if (!$q) {
                errorResponse('Question not found.', 404);
            }
            $q['options'] = json_decode((string) $q['options_json'], true) ?: [];
            jsonResponse(['success' => true, 'question' => $q]);
            break;

        case 'questions/save':
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            AuthMiddleware::requirePermission($user, $id > 0 ? 'questions.edit' : 'questions.create');

            $paperId = (int) ($body['paper_id'] ?? 0);
            $pStmt = $pdo->prepare('SELECT id, exam_category_id, sub_exam_id FROM year_wise_papers WHERE id = ? LIMIT 1');
            $pStmt->execute([$paperId]);
            $paperRow = $pStmt->fetch();
            if (!$paperRow) {
                errorResponse('Valid Year-Wise Paper is required.', 422);
            }
            $catId = (int) $paperRow['exam_category_id'];
            $subId = (int) $paperRow['sub_exam_id'];

            $qNum = trim((string) ($body['question_number'] ?? ''));
            if ($qNum === '') {
                $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM pyq_questions WHERE paper_id = ?');
                $cntStmt->execute([$paperId]);
                $qNum = 'Q' . (((int) $cntStmt->fetchColumn()) + 1);
            }

            $qEn = trim((string) ($body['question_en'] ?? ''));
            $qHi = trim((string) ($body['question_hi'] ?? ''));
            if ($qEn === '') {
                errorResponse('English question stem is required.', 422);
            }

            $rawSubj = trim((string) ($body['subject_name'] ?? ''));
            $subjectName = normalizeCoreSubjectName($rawSubj);
            if ($subjectName === null) {
                $cls = classifyQuestionSubject($qEn, $qHi);
                $subjectName = $cls['subject'];
            }

            $qType = trim((string) ($body['question_type'] ?? 'MCQ'));
            if ($qType === '') {
                $qType = 'MCQ';
            }
            $qType = mb_substr($qType, 0, 60);
            $correct = strtoupper(trim((string) ($body['correct_option'] ?? 'A')));
            if (!in_array($correct, ['A', 'B', 'C', 'D'], true)) {
                $correct = 'A';
            }
            $status = ($body['status'] ?? 'published') === 'draft' ? 'draft' : 'published';
            $options = $body['options'] ?? [];
            $optionsJson = json_encode($options, JSON_UNESCAPED_UNICODE);
            $expEn = trim((string) ($body['explanation_en'] ?? ''));
            $expHi = trim((string) ($body['explanation_hi'] ?? ''));

            $qImg = mb_substr(trim((string) ($body['question_image_en'] ?? $body['question_image'] ?? $body['image_path'] ?? '')), 0, 500);
            $qImgHi = mb_substr(trim((string) ($body['question_image_hi'] ?? $body['image_hi'] ?? '')), 0, 500);
            $optAImg = mb_substr(trim((string) ($body['option_a_image'] ?? '')), 0, 500);
            $optBImg = mb_substr(trim((string) ($body['option_b_image'] ?? '')), 0, 500);
            $optCImg = mb_substr(trim((string) ($body['option_c_image'] ?? '')), 0, 500);
            $optDImg = mb_substr(trim((string) ($body['option_d_image'] ?? '')), 0, 500);
            $hasImgOpts = !empty($body['has_image_options']) ? 1 : 0;
            $hasImg = ($qImg !== '' || $qImgHi !== '') ? 1 : 0;

            $warnings = detectQuestionPlaceholderWarnings(
                $qEn,
                is_array($options['en'] ?? null) ? $options['en'] : [],
                ['A' => $optAImg, 'B' => $optBImg, 'C' => $optCImg, 'D' => $optDImg]
            );
            if (!empty($warnings) && $status === 'published' && empty($body['confirm_publish_with_warnings'])) {
                jsonResponse([
                    'success' => false,
                    'warning_confirm_required' => true,
                    'warnings' => $warnings,
                    'error' => implode(' ', $warnings),
                ], 422);
            }

            $pqCols = getPyqQuestionColumns($pdo);
            $hasOptImgCols = isset($pqCols['question_image'], $pqCols['option_a_image'], $pqCols['option_b_image'], $pqCols['option_c_image'], $pqCols['option_d_image'], $pqCols['has_image_options']);
            $hasImgHiCol = isset($pqCols['image_hi']);

            if ($id > 0) {
                if ($hasOptImgCols) {
                    $hiSet = $hasImgHiCol ? ', image_hi = ?' : '';
                    $params = [$catId, $subId, $paperId, $qNum, $subjectName, $qType, $hasImg, $qImg ?: null, $qImg ?: null];
                    if ($hasImgHiCol) {
                        $params[] = $qImgHi ?: null;
                    }
                    array_push($params, $optAImg ?: null, $optBImg ?: null, $optCImg ?: null, $optDImg ?: null, $hasImgOpts, $qEn, $qHi ?: null, $optionsJson, $correct, $expEn ?: null, $expHi ?: null, $status, $id);
                    $pdo->prepare(
                        "UPDATE pyq_questions
                         SET exam_category_id = ?, sub_exam_id = ?, paper_id = ?, question_number = ?,
                             subject_name = ?, question_type = ?,
                             has_image = ?, image_path = ?, question_image = ?{$hiSet},
                             option_a_image = ?, option_b_image = ?, option_c_image = ?, option_d_image = ?, has_image_options = ?,
                             question_en = ?, question_hi = ?,
                             options_json = ?, correct_option = ?, explanation_en = ?, explanation_hi = ?, status = ?
                         WHERE id = ?"
                    )->execute($params);
                } else {
                    $hiSet = $hasImgHiCol ? ', image_hi = ?' : '';
                    $params = [$catId, $subId, $paperId, $qNum, $subjectName, $qType, $hasImg, $qImg ?: null];
                    if ($hasImgHiCol) {
                        $params[] = $qImgHi ?: null;
                    }
                    array_push($params, $qEn, $qHi ?: null, $optionsJson, $correct, $expEn ?: null, $expHi ?: null, $status, $id);
                    $pdo->prepare(
                        "UPDATE pyq_questions
                         SET exam_category_id = ?, sub_exam_id = ?, paper_id = ?, question_number = ?,
                             subject_name = ?, question_type = ?,
                             has_image = ?, image_path = ?{$hiSet},
                             question_en = ?, question_hi = ?,
                             options_json = ?, correct_option = ?, explanation_en = ?, explanation_hi = ?, status = ?
                         WHERE id = ?"
                    )->execute($params);
                }
                jsonResponse(['success' => true, 'id' => $id, 'warnings' => $warnings]);
            }

            if ($hasOptImgCols) {
                $hiColSql = $hasImgHiCol ? ', image_hi' : '';
                $hiValSql = $hasImgHiCol ? ', ?' : '';
                $params = [$catId, $subId, $paperId, $qNum, $subjectName, $qType, $hasImg, $qImg ?: null, $qImg ?: null];
                if ($hasImgHiCol) {
                    $params[] = $qImgHi ?: null;
                }
                array_push($params, $optAImg ?: null, $optBImg ?: null, $optCImg ?: null, $optDImg ?: null, $hasImgOpts, $qEn, $qHi ?: null, $optionsJson, $correct, $expEn ?: null, $expHi ?: null, $status);
                $pdo->prepare(
                    "INSERT INTO pyq_questions
                     (exam_category_id, sub_exam_id, paper_id, question_number, subject_name, question_type,
                      has_image, image_path, question_image{$hiColSql},
                      option_a_image, option_b_image, option_c_image, option_d_image, has_image_options,
                      question_en, question_hi, options_json, correct_option, explanation_en, explanation_hi, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?{$hiValSql}, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute($params);
            } else {
                $hiColSql = $hasImgHiCol ? ', image_hi' : '';
                $hiValSql = $hasImgHiCol ? ', ?' : '';
                $params = [$catId, $subId, $paperId, $qNum, $subjectName, $qType, $hasImg, $qImg ?: null];
                if ($hasImgHiCol) {
                    $params[] = $qImgHi ?: null;
                }
                array_push($params, $qEn, $qHi ?: null, $optionsJson, $correct, $expEn ?: null, $expHi ?: null, $status);
                $pdo->prepare(
                    "INSERT INTO pyq_questions
                     (exam_category_id, sub_exam_id, paper_id, question_number, subject_name, question_type,
                      has_image, image_path{$hiColSql},
                      question_en, question_hi, options_json, correct_option, explanation_en, explanation_hi, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?{$hiValSql}, ?, ?, ?, ?, ?, ?, ?)"
                )->execute($params);
            }
            jsonResponse(['success' => true, 'id' => (int) $pdo->lastInsertId(), 'warnings' => $warnings], 201);
            break;

        case 'questions/upload_image':
            AuthMiddleware::requirePermission($user, 'questions.create');
            if (empty($_FILES['image']) || (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                errorResponse('Please select an image file to upload.', 422);
            }
            if ((int) ($_FILES['image']['size'] ?? 0) > 5 * 1024 * 1024) {
                errorResponse('Image must be 5 MB or smaller.', 422);
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file((string) $_FILES['image']['tmp_name']);
            $mimeMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            if (!isset($mimeMap[$mime])) {
                errorResponse('Only PNG, JPG, WEBP, or GIF images are allowed.', 422);
            }
            $subDir = 'uploads/questions/' . date('Y');
            $absDir = __DIR__ . '/../' . $subDir;
            if (!is_dir($absDir)) {
                mkdir($absDir, 0775, true);
            }
            $fileName = 'qimg_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $mimeMap[$mime];
            if (!move_uploaded_file($_FILES['image']['tmp_name'], $absDir . '/' . $fileName)) {
                errorResponse('Failed to save uploaded image.', 500);
            }
            jsonResponse(['success' => true, 'path' => $subDir . '/' . $fileName]);
            break;

        case 'questions/status':
            AuthMiddleware::requirePermission($user, 'questions.publish');
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            $status = ($body['status'] ?? 'published') === 'published' ? 'published' : 'draft';
            $pdo->prepare('UPDATE pyq_questions SET status = ? WHERE id = ?')->execute([$status, $id]);
            jsonResponse(['success' => true]);
            break;

        case 'questions/delete':
            AuthMiddleware::requirePermission($user, 'questions.delete');
            $body = getJsonBody();
            $id = (int) ($body['id'] ?? 0);
            $pdo->prepare('DELETE FROM pyq_questions WHERE id = ?')->execute([$id]);
            jsonResponse(['success' => true]);
            break;

        case 'questions/bulk_delete':
            AuthMiddleware::requirePermission($user, 'questions.delete');
            $body = getJsonBody();
            $ids = array_values(array_unique(array_filter(array_map('intval', $body['ids'] ?? []), static fn ($v) => $v > 0)));
            if (empty($ids)) {
                errorResponse('Select at least one question.', 422);
            }
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("DELETE FROM pyq_questions WHERE id IN ({$ph})");
            $stmt->execute($ids);
            jsonResponse(['success' => true, 'deleted' => $stmt->rowCount()]);
            break;

        case 'questions/bulk_subject':
            AuthMiddleware::requirePermission($user, 'questions.edit');
            $body = getJsonBody();
            $ids = array_values(array_unique(array_filter(array_map('intval', $body['ids'] ?? []), static fn ($v) => $v > 0)));
            $subjectName = normalizeCoreSubjectName((string) ($body['subject_name'] ?? ''));
            if (empty($ids) || $subjectName === null) {
                errorResponse('Select questions and a valid core subject.', 422);
            }
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("UPDATE pyq_questions SET subject_name = ? WHERE id IN ({$ph})");
            $stmt->execute(array_merge([$subjectName], $ids));
            jsonResponse(['success' => true, 'updated' => $stmt->rowCount(), 'subject_name' => $subjectName]);
            break;

        case 'questions/bulk_upload_csv':
            AuthMiddleware::requirePermission($user, 'questions.create');
            $body = getJsonBody();
            $paperId = (int) ($body['paper_id'] ?? 0);
            $rows = is_array($body['rows'] ?? null) ? $body['rows'] : [];
            if ($paperId <= 0 || empty($rows)) {
                errorResponse('Select a target Year-Wise Paper and provide at least one question row.', 422);
            }
            $pStmt = $pdo->prepare('SELECT id, exam_category_id, sub_exam_id FROM year_wise_papers WHERE id = ? LIMIT 1');
            $pStmt->execute([$paperId]);
            $paperRow = $pStmt->fetch();
            if (!$paperRow) {
                errorResponse('Target Year-Wise Paper not found.', 404);
            }

            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM pyq_questions WHERE paper_id = ?');
            $cntStmt->execute([$paperId]);
            $nextNum = ((int) $cntStmt->fetchColumn()) + 1;

            $pqCols = getPyqQuestionColumns($pdo);
            $hasOptImgCols = isset($pqCols['question_image'], $pqCols['option_a_image'], $pqCols['option_b_image'], $pqCols['option_c_image'], $pqCols['option_d_image'], $pqCols['has_image_options']);
            $hasImgHiCol = isset($pqCols['image_hi']);
            $hiColSql = $hasImgHiCol ? ', image_hi' : '';
            $hiValSql = $hasImgHiCol ? ', ?' : '';

            $ins = $hasOptImgCols
                ? $pdo->prepare(
                    "INSERT INTO pyq_questions
                     (exam_category_id, sub_exam_id, paper_id, question_number, subject_name, question_type,
                      has_image, image_path, question_image{$hiColSql},
                      option_a_image, option_b_image, option_c_image, option_d_image, has_image_options,
                      question_en, question_hi, options_json, correct_option, explanation_en, explanation_hi, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?{$hiValSql}, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )
                : $pdo->prepare(
                    "INSERT INTO pyq_questions
                     (exam_category_id, sub_exam_id, paper_id, question_number, subject_name, question_type,
                      has_image, image_path{$hiColSql},
                      question_en, question_hi, options_json, correct_option, explanation_en, explanation_hi, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?{$hiValSql}, ?, ?, ?, ?, ?, ?, ?)"
                );

            $inserted = 0;
            $warnings = [];
            $pdo->beginTransaction();
            try {
                foreach ($rows as $idx => $r) {
                    $qEn = trim((string) ($r['question_en'] ?? ''));
                    if ($qEn === '') {
                        continue;
                    }
                    $qHi = trim((string) ($r['question_hi'] ?? ''));
                    $subj = normalizeCoreSubjectName((string) ($r['subject'] ?? $r['subject_name'] ?? ''));
                    if ($subj === null) {
                        $cls = classifyQuestionSubject($qEn, $qHi);
                        $subj = $cls['subject'];
                    }
                    $qType = trim((string) ($r['question_type'] ?? 'MCQ'));
                    if ($qType === '') {
                        $qType = 'MCQ';
                    }
                    $qType = mb_substr($qType, 0, 60);
                    $correct = strtoupper(trim((string) ($r['correct_option'] ?? 'A')));
                    if (!in_array($correct, ['A', 'B', 'C', 'D'], true)) {
                        $correct = 'A';
                    }
                    $opts = [
                        'en' => [
                            'A' => trim((string) ($r['opt_a_en'] ?? $r['option_a_en'] ?? '')),
                            'B' => trim((string) ($r['opt_b_en'] ?? $r['option_b_en'] ?? '')),
                            'C' => trim((string) ($r['opt_c_en'] ?? $r['option_c_en'] ?? '')),
                            'D' => trim((string) ($r['opt_d_en'] ?? $r['option_d_en'] ?? '')),
                        ],
                        'hi' => [
                            'A' => trim((string) ($r['opt_a_hi'] ?? $r['option_a_hi'] ?? '')),
                            'B' => trim((string) ($r['opt_b_hi'] ?? $r['option_b_hi'] ?? '')),
                            'C' => trim((string) ($r['opt_c_hi'] ?? $r['option_c_hi'] ?? '')),
                            'D' => trim((string) ($r['opt_d_hi'] ?? $r['option_d_hi'] ?? '')),
                        ],
                    ];
                    $qImg = mb_substr(trim((string) ($r['question_image_en'] ?? $r['question_image'] ?? $r['image_path'] ?? $r['embedded_image'] ?? '')), 0, 500);
                    $qImgHi = mb_substr(trim((string) ($r['question_image_hi'] ?? $r['image_hi'] ?? '')), 0, 500);
                    $optAImg = mb_substr(trim((string) ($r['option_a_image'] ?? $r['opt_a_image'] ?? '')), 0, 500);
                    $optBImg = mb_substr(trim((string) ($r['option_b_image'] ?? $r['opt_b_image'] ?? '')), 0, 500);
                    $optCImg = mb_substr(trim((string) ($r['option_c_image'] ?? $r['opt_c_image'] ?? '')), 0, 500);
                    $optDImg = mb_substr(trim((string) ($r['option_d_image'] ?? $r['opt_d_image'] ?? '')), 0, 500);
                    $rawHasImgOpts = strtolower(trim((string) ($r['has_image_options'] ?? '')));
                    $hasImgOpts = in_array($rawHasImgOpts, ['1', 'true', 'yes'], true)
                        || ($optAImg !== '' || $optBImg !== '' || $optCImg !== '' || $optDImg !== '')
                        ? 1 : 0;

                    $rowWarnings = detectQuestionPlaceholderWarnings(
                        $qEn,
                        $opts['en'],
                        ['A' => $optAImg, 'B' => $optBImg, 'C' => $optCImg, 'D' => $optDImg]
                    );
                    $qNum = trim((string) ($r['question_number'] ?? $r['q_no'] ?? '')) ?: ('Q' . $nextNum++);
                    foreach ($rowWarnings as $rw) {
                        $warnings[] = "Row " . ($idx + 1) . " ({$qNum}): {$rw}";
                    }

                    $hasAnyQImg = ($qImg !== '' || $qImgHi !== '') ? 1 : 0;
                    if ($hasOptImgCols) {
                        $insParams = [
                            (int) $paperRow['exam_category_id'],
                            (int) $paperRow['sub_exam_id'],
                            $paperId,
                            $qNum,
                            $subj,
                            $qType,
                            $hasAnyQImg,
                            $qImg ?: null,
                            $qImg ?: null,
                        ];
                        if ($hasImgHiCol) {
                            $insParams[] = $qImgHi ?: null;
                        }
                        array_push(
                            $insParams,
                            $optAImg ?: null,
                            $optBImg ?: null,
                            $optCImg ?: null,
                            $optDImg ?: null,
                            $hasImgOpts,
                            $qEn,
                            $qHi ?: null,
                            json_encode($opts, JSON_UNESCAPED_UNICODE),
                            $correct,
                            trim((string) ($r['explanation_en'] ?? '')) ?: null,
                            trim((string) ($r['explanation_hi'] ?? '')) ?: null,
                            'published'
                        );
                        $ins->execute($insParams);
                    } else {
                        $insParams = [
                            (int) $paperRow['exam_category_id'],
                            (int) $paperRow['sub_exam_id'],
                            $paperId,
                            $qNum,
                            $subj,
                            $qType,
                            $hasAnyQImg,
                            $qImg ?: null,
                        ];
                        if ($hasImgHiCol) {
                            $insParams[] = $qImgHi ?: null;
                        }
                        array_push(
                            $insParams,
                            $qEn,
                            $qHi ?: null,
                            json_encode($opts, JSON_UNESCAPED_UNICODE),
                            $correct,
                            trim((string) ($r['explanation_en'] ?? '')) ?: null,
                            trim((string) ($r['explanation_hi'] ?? '')) ?: null,
                            'published'
                        );
                        $ins->execute($insParams);
                    }
                    $inserted++;
                }
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
            jsonResponse(['success' => true, 'inserted' => $inserted, 'warnings' => $warnings]);
            break;

        case 'questions/upload_pdf':
            AuthMiddleware::requirePermission($user, 'questions.create');
            $paperId = (int) ($_POST['paper_id'] ?? 0);
            if ($paperId <= 0) {
                errorResponse('Select a target Year-Wise Paper.', 422);
            }
            $pStmt = $pdo->prepare('SELECT id, exam_category_id, sub_exam_id FROM year_wise_papers WHERE id = ? LIMIT 1');
            $pStmt->execute([$paperId]);
            $paperRow = $pStmt->fetch();
            if (!$paperRow) {
                errorResponse('Target Year-Wise Paper not found.', 404);
            }

            $pdfUrl = null;
            if (!empty($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] === UPLOAD_ERR_OK) {
                if ((int) ($_FILES['pdf_file']['size'] ?? 0) > 20 * 1024 * 1024) {
                    errorResponse('PDF file must be 20 MB or smaller.', 422);
                }
                $ext = strtolower(pathinfo((string) ($_FILES['pdf_file']['name'] ?? ''), PATHINFO_EXTENSION));
                if ($ext !== 'pdf') {
                    errorResponse('Only .pdf files are allowed.', 422);
                }
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = (string) $finfo->file((string) $_FILES['pdf_file']['tmp_name']);
                $header = (string) file_get_contents((string) $_FILES['pdf_file']['tmp_name'], false, null, 0, 5);
                if ($mime !== 'application/pdf' || $header !== '%PDF-') {
                    errorResponse('Uploaded file is not a valid PDF document.', 422);
                }
                $uploadDir = __DIR__ . '/../uploads/papers';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }
                $fileName = 'paper_' . $paperId . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.pdf';
                if (!move_uploaded_file($_FILES['pdf_file']['tmp_name'], $uploadDir . '/' . $fileName)) {
                    errorResponse('Failed to save uploaded PDF file.', 500);
                }
                $pdfUrl = 'uploads/papers/' . $fileName;
                $pdo->prepare('UPDATE year_wise_papers SET pdf_asset_url = ? WHERE id = ?')->execute([$pdfUrl, $paperId]);
            }

            $stagedRows = json_decode((string) ($_POST['staged_rows'] ?? '[]'), true);
            $inserted = 0;
            if (is_array($stagedRows) && !empty($stagedRows)) {
                $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM pyq_questions WHERE paper_id = ?');
                $cntStmt->execute([$paperId]);
                $nextNum = ((int) $cntStmt->fetchColumn()) + 1;
                $ins = $pdo->prepare(
                    'INSERT INTO pyq_questions
                     (exam_category_id, sub_exam_id, paper_id, question_number, subject_name, question_type,
                      question_en, question_hi, options_json, correct_option, explanation_en, explanation_hi, status)
                     VALUES (?, ?, ?, ?, ?, "MCQ", ?, ?, ?, ?, ?, ?, "published")'
                );
                foreach ($stagedRows as $sr) {
                    $qEn = trim((string) ($sr['question_en'] ?? ''));
                    if ($qEn === '') {
                        continue;
                    }
                    $subj = normalizeCoreSubjectName((string) ($sr['subject_name'] ?? '')) ?? classifyQuestionSubject($qEn)['subject'];
                    $opts = [
                        'en' => $sr['options_en'] ?? ['A' => '', 'B' => '', 'C' => '', 'D' => ''],
                        'hi' => $sr['options_hi'] ?? ['A' => '', 'B' => '', 'C' => '', 'D' => ''],
                    ];
                    $ins->execute([
                        (int) $paperRow['exam_category_id'],
                        (int) $paperRow['sub_exam_id'],
                        $paperId,
                        'Q' . $nextNum++,
                        $subj,
                        $qEn,
                        trim((string) ($sr['question_hi'] ?? '')) ?: null,
                        json_encode($opts, JSON_UNESCAPED_UNICODE),
                        strtoupper(trim((string) ($sr['correct_option'] ?? 'A'))) ?: 'A',
                        trim((string) ($sr['explanation_en'] ?? '')) ?: null,
                        trim((string) ($sr['explanation_hi'] ?? '')) ?: null,
                    ]);
                    $inserted++;
                }
            }

            jsonResponse(['success' => true, 'pdf_asset_url' => $pdfUrl, 'inserted' => $inserted]);
            break;

        case 'classify_subject':
            AuthMiddleware::requirePermission($user, 'questions.view');
            $body = getJsonBody();
            $qEn = trim((string) ($body['question_en'] ?? ''));
            $qHi = trim((string) ($body['question_hi'] ?? ''));
            if ($qEn === '' && $qHi === '') {
                errorResponse('Provide question text to classify.', 422);
            }
            $res = classifyQuestionSubject($qEn, $qHi);
            jsonResponse(['success' => true, 'subject' => $res['subject'], 'confidence' => $res['confidence']]);
            break;

        default:
            errorResponse('Unknown hierarchy action: ' . $action, 404);
    }
} catch (Throwable $e) {
    errorResponse($e->getMessage(), 500);
}
