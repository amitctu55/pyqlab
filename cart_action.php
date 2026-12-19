<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/student_access.php';

$isAjax = (
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
    || str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
    || ($_POST['ajax'] ?? '') === '1'
);

function respondCartAction(bool $isAjax, array $payload, string $redirectUrl, int $status = 200): never
{
    if ($isAjax) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Location: ' . $redirectUrl);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respondCartAction($isAjax, ['success' => false, 'error' => 'Method not allowed'], 'index.php', 405);
}

$rawType = strtolower(trim((string) ($_POST['item_type'] ?? '')));
$itemType = match ($rawType) {
    'pass', 'pass_plan', 'plan' => 'pass',
    'course', 'sub_course' => 'course',
    default => '',
};

$rawId = trim((string) ($_POST['item_id'] ?? ''));
$actionMode = ($_POST['action_mode'] ?? 'add') === 'buy_now' ? 'buy_now' : 'add';

if ($itemType === 'pass' && !ENABLE_PASS_PLANS) {
    respondCartAction($isAjax, ['success' => false, 'error' => 'Pass plans are currently disabled. Please select an individual exam or test series.'], 'test-series.php', 403);
}

if ($itemType === '' || $rawId === '') {
    respondCartAction($isAjax, ['success' => false, 'error' => 'Invalid cart item.'], 'index.php', 422);
}

$resolvedItem = null;

if ($itemType === 'course') {
    if (ctype_digit($rawId)) {
        $stmt = $pdo->prepare('SELECT id, title, exam_category, sub_course_name, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([(int) $rawId]);
        $row = $stmt->fetch();
    } else {
        // Support fallback key format "UPSC::CSE"
        $parts = explode('::', $rawId, 2);
        $stmt = $pdo->prepare('SELECT id, title, exam_category, sub_course_name, price_inr FROM courses WHERE exam_category = ? AND sub_course_name = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([trim((string) ($parts[0] ?? '')), trim((string) ($parts[1] ?? ''))]);
        $row = $stmt->fetch();
    }
    if ($row) {
        $sessUid = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
        if ($sessUid > 0 && isStudentCoursePurchased($pdo, $sessUid, (int) $row['id'], 0, (string) ($row['exam_category'] ?? ''), (string) ($row['sub_course_name'] ?? ''))) {
            $_SESSION['portal_error'] = 'You have already purchased this course.';
            respondCartAction($isAjax, [
                'success' => false,
                'error' => 'You have already purchased this course.',
            ], 'courses.php', 422);
        }
        $paperCnt = countSubExamPublishedPapers($pdo, 0, (string) ($row['exam_category'] ?? ''), (string) ($row['sub_course_name'] ?? ''));
        if ($paperCnt < 1) {
            $_SESSION['portal_error'] = 'This course is not available for purchase yet because no papers have been uploaded.';
            respondCartAction($isAjax, [
                'success' => false,
                'error' => 'This course is not available for purchase yet because no papers have been uploaded.',
            ], 'courses.php', 422);
        }
        $resolvedItem = [
            'item_type' => 'course',
            'item_id' => (int) $row['id'],
            'item_title' => (string) $row['title'],
            'unit_price' => round((float) $row['price_inr'], 2),
        ];
    }
} else {
    $stmt = $pdo->prepare('SELECT id, name, price_inr FROM plans WHERE id = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([(int) $rawId]);
    $row = $stmt->fetch();
    if (!$row) {
        $stmt = $pdo->prepare('SELECT id, name, price_inr FROM pass_plans WHERE id = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([(int) $rawId]);
        $row = $stmt->fetch();
    }
    if ($row) {
        $resolvedItem = [
            'item_type' => 'pass',
            'item_id' => (int) $row['id'],
            'item_title' => (string) $row['name'],
            'unit_price' => round((float) $row['price_inr'], 2),
        ];
    }
}

if (!$resolvedItem) {
    respondCartAction($isAjax, ['success' => false, 'error' => 'Selected course or pass plan was not found.'], 'index.php', 404);
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$cartKey = $resolvedItem['item_type'] . ':' . $resolvedItem['item_id'];
$_SESSION['cart'][$cartKey] = $resolvedItem;

$sessionId = session_id();
$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

$upsert = $pdo->prepare(
    'INSERT INTO cart (user_id, session_id, item_type, item_id, item_title, unit_price, quantity)
     VALUES (?, ?, ?, ?, ?, ?, 1)
     ON DUPLICATE KEY UPDATE
       user_id = COALESCE(VALUES(user_id), user_id),
       item_title = VALUES(item_title),
       unit_price = VALUES(unit_price)'
);
$upsert->execute([
    $userId,
    $sessionId,
    $resolvedItem['item_type'],
    $resolvedItem['item_id'],
    $resolvedItem['item_title'],
    $resolvedItem['unit_price'],
]);

$count = count($_SESSION['cart']);
$subtotal = array_reduce($_SESSION['cart'], static fn (float $sum, array $i): float => $sum + (float) $i['unit_price'], 0.0);
$redirect = $actionMode === 'buy_now' ? 'checkout.php' : 'cart.php';

respondCartAction($isAjax, [
    'success' => true,
    'message' => $resolvedItem['item_title'] . ' added to cart',
    'item' => $resolvedItem,
    'count' => $count,
    'subtotal' => round($subtotal, 2),
    'redirect' => $redirect,
], $redirect);
