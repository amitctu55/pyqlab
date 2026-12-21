<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/ReferralService.php';

pyqlab_start_session();

$sendJson = static function (array $payload, int $status = 200): void {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

$userId = !empty($_SESSION['student_id']) ? (int) $_SESSION['student_id'] : (!empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0);
if ($userId <= 0) {
    $sendJson(['success' => false, 'error' => 'Authentication required.'], 401);
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    if ($method === 'GET') {
        $code = ReferralService::ensureUserReferralCode($pdo, $userId);
        $settings = ReferralService::getSettings($pdo);
        $balance = ReferralService::getUserBalance($pdo, $userId);

        $cStmt = $pdo->prepare('SELECT COUNT(*) AS total, SUM(status = "converted") AS converted FROM referrals WHERE referrer_id = ?');
        $cStmt->execute([$userId]);
        $counts = $cStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'converted' => 0];

        $lStmt = $pdo->prepare('SELECT * FROM referral_point_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 50');
        $lStmt->execute([$userId]);
        $ledger = $lStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $pStmt = $pdo->prepare('SELECT * FROM referral_payouts WHERE user_id = ? ORDER BY id DESC LIMIT 25');
        $pStmt->execute([$userId]);
        $payouts = $pStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $sendJson([
            'success'      => true,
            'referral_code'=> $code,
            'share_url'    => BASE_URL . '/login.php?tab=register&ref=' . urlencode($code),
            'balance'      => $balance,
            'point_value'  => (float) ($settings['point_value_inr'] ?? 1.00),
            'min_payout'   => (float) ($settings['min_payout_amount'] ?? 200.00),
            'total_refs'   => (int) ($counts['total'] ?? 0),
            'converted'    => (int) ($counts['converted'] ?? 0),
            'ledger'       => $ledger,
            'payouts'      => $payouts,
            'csrf_token'   => pyqlab_csrf_token(),
        ]);
    }

    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        $body = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            $body = $_POST;
        }
        $csrf = (string) ($body['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!pyqlab_verify_csrf($csrf)) {
            $sendJson(['success' => false, 'error' => 'Invalid CSRF token.'], 403);
        }

        $action = trim((string) ($body['action'] ?? ''));
        if ($action === 'request_payout') {
            $points = (int) ($body['points'] ?? 0);
            $methodType = trim((string) ($body['payout_method'] ?? 'upi'));
            $details = trim((string) ($body['payout_details'] ?? ''));
            $res = ReferralService::requestPayout($pdo, $userId, $points, $methodType, $details);
            $sendJson([
                'success'       => true,
                'payout_id'     => $res['payout_id'],
                'amount_inr'    => $res['amount_inr'],
                'balance_after' => $res['balance_after'],
                'message'       => 'Payout request #' . $res['payout_id'] . ' submitted for ₹' . number_format($res['amount_inr'], 2) . '.',
            ]);
        }

        $sendJson(['success' => false, 'error' => 'Unsupported action.'], 400);
    }

    $sendJson(['success' => false, 'error' => 'Method not allowed.'], 405);
} catch (Throwable $e) {
    $sendJson(['success' => false, 'error' => $e->getMessage()], 422);
}
