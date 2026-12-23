<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/XlsxPaperImporter.php';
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
    if (!hasAdminPerm($sessionUser, 'questions.create') && ($sessionUser['role_slug'] ?? '') !== 'super_admin') {
        $respond(['success' => false, 'error' => 'Insufficient permission to import questions.'], 403);
    }

    $action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');

    if ($action === 'download_template') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="pyqlab_26col_passage_image_template.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, XlsxPaperImporter::EXPECTED_COLUMNS);
        fputcsv($out, [
            '1', '2011', 'CSAT', 'Comprehension', 'Reading Comprehension',
            'YES', 'P1', 'Sample English passage...', 'नमूना हिंदी गद्यांश...',
            'NO', '', '',
            'According to the passage, which statement is correct?',
            'लेखांश के अनुसार कौन सा कथन सही है?',
            'Option A EN', 'विकल्प A', 'Option B EN', 'विकल्प B',
            'Option C EN', 'विकल्प C', 'Option D EN', 'विकल्प D',
            'A', 'Explanation EN', 'व्याख्या हिंदी', '',
        ]);
        fclose($out);
        exit;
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
        $respond(['success' => false, 'error' => 'Please select a valid Year-Wise Paper.'], 422);
    }

    $pStmt = $pdo->prepare('SELECT id, paper_year, paper_title FROM year_wise_papers WHERE id = ? LIMIT 1');
    $pStmt->execute([$ywpId]);
    $paper = $pStmt->fetch(PDO::FETCH_ASSOC);
    if (!$paper) {
        $respond(['success' => false, 'error' => 'Target Year-Wise Paper not found.'], 404);
    }
    $paperYear = (int) $paper['paper_year'];

    if ($action === 'preview' || $action === 'import') {
        if (empty($_FILES['spreadsheet']['tmp_name']) || (int) ($_FILES['spreadsheet']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $respond(['success' => false, 'error' => 'Please upload a valid .xlsx or .csv file.'], 422);
        }
        $origName = (string) ($_FILES['spreadsheet']['name'] ?? '');
        $ext = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'csv'], true)) {
            $respond(['success' => false, 'error' => 'Only .xlsx and .csv files are supported.'], 422);
        }

        $saveImages = ($action === 'import');
        $parsed = XlsxPaperImporter::parseSpreadsheet($_FILES['spreadsheet']['tmp_name'], $ext, $paperYear, $saveImages, dirname(__DIR__));

        if ($action === 'preview') {
            $respond([
                'success' => true,
                'total_rows' => count($parsed['rows']),
                'extracted_images' => $parsed['extracted_images'],
                'warnings' => $parsed['warnings'],
                'rows' => $parsed['rows'],
            ]);
        }

        $mode = ($_POST['import_mode'] ?? 'replace') === 'upsert' ? 'upsert' : 'replace';
        $posMarks = max(0.25, (float) ($_POST['positive_marks'] ?? 2.00));
        $negMarks = abs((float) ($_POST['negative_marks'] ?? 0.83));

        $result = XlsxPaperImporter::importRowsToPaper($pdo, $ywpId, $parsed['rows'], $mode, $posMarks, $negMarks);

        AuditService::logActivity(
            $pdo,
            (int) $sessionUser['id'],
            (string) ($sessionUser['role_slug'] ?? 'admin'),
            'pyq.xlsx_imported',
            "Imported {$result['total']} Qs into {$paper['paper_title']} (mode={$mode}, images={$parsed['extracted_images']})"
        );

        $respond([
            'success' => true,
            'message' => "Imported {$result['inserted']} new and {$result['updated']} updated questions (Total: {$result['total']}, Images extracted: {$parsed['extracted_images']}).",
            'result' => $result,
            'extracted_images' => $parsed['extracted_images'],
            'warnings' => $parsed['warnings'],
        ]);
    }

    $respond(['success' => false, 'error' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    $respond(['success' => false, 'error' => $e->getMessage()], 500);
}
