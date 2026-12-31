<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';

if (!$sessionUser || ($sessionUser['status'] ?? '') !== 'active' || ($sessionUser['role_slug'] ?? '') === 'student') {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode(['success' => false, 'error' => 'Admin authentication required.']);
    exit;
}

$canFinance = hasAdminPerm($sessionUser, 'rbac.view') || hasAdminPerm($sessionUser, 'analytics.view') || (($sessionUser['role_slug'] ?? '') === 'super_admin');
if (!$canFinance) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode(['success' => false, 'error' => 'Insufficient RBAC permissions for financial and staff sales reports.']);
    exit;
}

/**
 * Resolve current date range and matching previous period for MoM/PoP growth.
 */
function resolveDashboardDateRange(string $range, string $fromIn, string $toIn): array
{
    $now = new DateTimeImmutable('now');
    $todayStart = $now->setTime(0, 0, 0);
    $todayEnd = $now->setTime(23, 59, 59);

    switch ($range) {
        case 'today':
            $start = $todayStart;
            $end = $todayEnd;
            $prevStart = $todayStart->modify('-1 day');
            $prevEnd = $todayEnd->modify('-1 day');
            $label = 'Today';
            break;
        case '7d':
            $start = $todayStart->modify('-6 days');
            $end = $todayEnd;
            $prevStart = $start->modify('-7 days');
            $prevEnd = $start->modify('-1 second');
            $label = 'Last 7 Days';
            break;
        case 'month':
            $start = $todayStart->modify('first day of this month');
            $end = $todayEnd;
            $prevStart = $start->modify('-1 month');
            $prevEnd = $start->modify('-1 second');
            $label = 'This Month';
            break;
        case 'year':
            $start = $todayStart->setDate((int) $now->format('Y'), 1, 1);
            $end = $todayEnd;
            $prevStart = $start->modify('-1 year');
            $prevEnd = $start->modify('-1 second');
            $label = 'This Year';
            break;
        case 'custom':
            $sDt = DateTimeImmutable::createFromFormat('Y-m-d', $fromIn) ?: $todayStart->modify('-29 days');
            $eDt = DateTimeImmutable::createFromFormat('Y-m-d', $toIn) ?: $todayEnd;
            if ($eDt < $sDt) {
                [$sDt, $eDt] = [$eDt, $sDt];
            }
            $start = $sDt->setTime(0, 0, 0);
            $end = $eDt->setTime(23, 59, 59);
            $days = max(1, (int) $start->diff($end)->days + 1);
            $prevStart = $start->modify("-{$days} days");
            $prevEnd = $start->modify('-1 second');
            $label = $start->format('d M') . ' – ' . $end->format('d M Y');
            break;
        case '30d':
        default:
            $range = '30d';
            $start = $todayStart->modify('-29 days');
            $end = $todayEnd;
            $prevStart = $start->modify('-30 days');
            $prevEnd = $start->modify('-1 second');
            $label = 'Last 30 Days';
            break;
    }

    return [
        'range' => $range,
        'label' => $label,
        'start' => $start->format('Y-m-d H:i:s'),
        'end' => $end->format('Y-m-d H:i:s'),
        'prev_start' => $prevStart->format('Y-m-d H:i:s'),
        'prev_end' => $prevEnd->format('Y-m-d H:i:s'),
        'from_date' => $start->format('Y-m-d'),
        'to_date' => $end->format('Y-m-d'),
    ];
}

function calcGrowthPct(float $cur, float $prev): ?float
{
    if ($prev <= 0.0) {
        return $cur > 0.0 ? 100.0 : 0.0;
    }
    return round((($cur - $prev) / $prev) * 100, 1);
}

$action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? 'summary'));
$staffMonth = trim((string) ($_GET['staff_month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $staffMonth)) {
    $staffMonth = date('Y-m');
}

// POST Actions: Save Monthly Target & Commission Rate OR Record Commission Payout
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $input = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
    $postAction = trim((string) ($input['action'] ?? $action));

    if (!pyqlab_verify_csrf((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf_token'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']);
        exit;
    }
    if (!hasAdminPerm($sessionUser, 'rbac.edit') && ($sessionUser['role_slug'] ?? '') !== 'super_admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Only Super Admin or authorized managers can modify targets and payouts.']);
        exit;
    }

    if ($postAction === 'save_target') {
        $sid = (int) ($input['staff_id'] ?? 0);
        $my = trim((string) ($input['month_year'] ?? date('Y-m')));
        $targetAmt = max(0.0, round((float) ($input['target_amount'] ?? 0), 2));
        $commRate = max(0.0, min(100.0, round((float) ($input['commission_rate'] ?? 0), 2)));
        if ($sid <= 0 || !preg_match('/^\d{4}-\d{2}$/', $my)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Valid staff_id and month_year (YYYY-MM) are required.']);
            exit;
        }
        $pdo->prepare(
            'INSERT INTO staff_targets (staff_id, month_year, target_amount, commission_rate)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE target_amount = VALUES(target_amount), commission_rate = VALUES(commission_rate)'
        )->execute([$sid, $my, $targetAmt, $commRate]);
        echo json_encode(['success' => true, 'message' => 'Monthly target & commission rate saved.']);
        exit;
    }

    if ($postAction === 'record_payout') {
        $sid = (int) ($input['staff_id'] ?? 0);
        $my = trim((string) ($input['month_year'] ?? date('Y-m')));
        $payoutAmt = max(0.0, round((float) ($input['payout_amount'] ?? 0), 2));
        $status = in_array(($input['status'] ?? 'paid'), ['pending', 'partial', 'paid'], true) ? (string) $input['status'] : 'paid';
        $ref = trim((string) ($input['payment_reference'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));
        if ($sid <= 0 || !preg_match('/^\d{4}-\d{2}$/', $my)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Valid staff_id and month_year are required.']);
            exit;
        }

        // Compute authoritative monthly sales & commission earned for that staff member
        $mStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(CASE WHEN o.payment_status IN ('paid', 'success') THEN COALESCE(o.final_amount, o.total_amount, 0) ELSE 0 END), 0) AS m_rev
             FROM orders o
             WHERE o.verified_by = ? AND DATE_FORMAT(COALESCE(o.paid_at, o.created_at), '%Y-%m') = ?"
        );
        $mStmt->execute([$sid, $my]);
        $mRev = (float) ($mStmt->fetchColumn() ?: 0);

        $tStmt = $pdo->prepare('SELECT commission_rate FROM staff_targets WHERE staff_id = ? AND month_year = ? LIMIT 1');
        $tStmt->execute([$sid, $my]);
        $cRate = (float) ($tStmt->fetchColumn() ?: 0);
        $commEarned = round($mRev * ($cRate / 100), 2);
        $paidAt = ($status === 'paid' || $status === 'partial') ? date('Y-m-d H:i:s') : null;

        $pdo->prepare(
            'INSERT INTO staff_payouts (staff_id, month_year, total_sales_amount, commission_earned, payout_amount, status, paid_at, payment_reference, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               total_sales_amount = VALUES(total_sales_amount),
               commission_earned = VALUES(commission_earned),
               payout_amount = VALUES(payout_amount),
               status = VALUES(status),
               paid_at = VALUES(paid_at),
               payment_reference = VALUES(payment_reference),
               notes = VALUES(notes)'
        )->execute([$sid, $my, $mRev, $commEarned, $payoutAmt, $status, $paidAt, $ref !== '' ? $ref : null, $notes !== '' ? $notes : null]);

        echo json_encode(['success' => true, 'message' => 'Commission payout recorded.']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Unsupported action.']);
    exit;
}

$dr = resolveDashboardDateRange(
    strtolower(trim((string) ($_GET['range'] ?? '30d'))),
    trim((string) ($_GET['from'] ?? '')),
    trim((string) ($_GET['to'] ?? ''))
);

$start = $dr['start'];
$end = $dr['end'];
$prevStart = $dr['prev_start'];
$prevEnd = $dr['prev_end'];

// Action: Staff Sales Drill-Down Modal
if ($action === 'staff_orders') {
    header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $staffId = (int) ($_GET['staff_id'] ?? 0);
    if ($staffId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Invalid staff_id']);
        exit;
    }
    $stmt = $pdo->prepare(
        "SELECT o.id, COALESCE(o.order_number, o.order_uid) AS order_no,
                COALESCE(o.final_amount, o.total_amount, 0) AS amount,
                o.payment_method, o.payment_status, o.status, o.created_at, o.paid_at,
                u.full_name AS student_name, u.email AS student_email,
                (SELECT GROUP_CONCAT(oi.item_title SEPARATOR ', ') FROM order_items oi WHERE oi.order_id = o.id) AS items_title
         FROM orders o
         LEFT JOIN users u ON u.id = o.user_id
         WHERE o.verified_by = ?
           AND COALESCE(o.paid_at, o.created_at) BETWEEN ? AND ?
         ORDER BY o.id DESC
         LIMIT 100"
    );
    $stmt->execute([$staffId, $start, $end]);
    echo json_encode(['success' => true, 'orders' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    exit;
}

// Action: Export Financial & Staff Sales CSV
if ($action === 'export_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pyqlab_executive_report_' . $dr['from_date'] . '_to_' . $dr['to_date'] . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Order #', 'Date', 'Student', 'Email', 'Course / Test Series', 'Amount (INR)', 'GST (INR)', 'Payment Method', 'Status', 'Attributed Staff']);

    $stmt = $pdo->prepare(
        "SELECT COALESCE(o.order_number, o.order_uid) AS order_no,
                COALESCE(o.paid_at, o.created_at) AS dt,
                u.full_name AS student_name, u.email AS student_email,
                (SELECT GROUP_CONCAT(oi.item_title SEPARATOR ', ') FROM order_items oi WHERE oi.order_id = o.id) AS items_title,
                COALESCE(o.final_amount, o.total_amount, 0) AS amount,
                COALESCE(o.gst_total, 0) AS gst_total,
                COALESCE(o.payment_method, 'UPI / QR') AS payment_method,
                o.payment_status,
                COALESCE(st.full_name, 'Direct') AS staff_name
         FROM orders o
         LEFT JOIN users u ON u.id = o.user_id
         LEFT JOIN users st ON st.id = o.verified_by
         WHERE COALESCE(o.paid_at, o.created_at) BETWEEN ? AND ?
         ORDER BY o.id DESC"
    );
    $stmt->execute([$start, $end]);
    while ($r = $stmt->fetch()) {
        fputcsv($out, [
            $r['order_no'],
            $r['dt'],
            $r['student_name'] ?: 'Student',
            $r['student_email'] ?: '',
            $r['items_title'] ?: 'Course Purchase',
            number_format((float) $r['amount'], 2, '.', ''),
            number_format((float) $r['gst_total'], 2, '.', ''),
            $r['payment_method'],
            $r['payment_status'],
            $r['staff_name'],
        ]);
    }
    fclose($out);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    // 1. Current & Previous Period Financial KPIs
    $kpiSql = "SELECT
            COALESCE(SUM(CASE WHEN payment_status IN ('paid', 'success') THEN COALESCE(final_amount, total_amount, 0) ELSE 0 END), 0) AS revenue,
            SUM(CASE WHEN payment_status IN ('paid', 'success') THEN 1 ELSE 0 END) AS completed_orders,
            COALESCE(SUM(CASE WHEN payment_status IN ('paid', 'success') AND verified_by IS NOT NULL THEN COALESCE(final_amount, total_amount, 0) ELSE 0 END), 0) AS staff_revenue,
            COALESCE(SUM(CASE WHEN payment_status IN ('pending', 'pending_verification') THEN COALESCE(final_amount, total_amount, 0) ELSE 0 END), 0) AS pending_amount,
            SUM(CASE WHEN payment_status IN ('pending', 'pending_verification') THEN 1 ELSE 0 END) AS pending_count,
            COALESCE(SUM(CASE WHEN payment_status IN ('failed', 'rejected', 'refunded') THEN COALESCE(final_amount, total_amount, 0) ELSE 0 END), 0) AS failed_amount,
            SUM(CASE WHEN payment_status IN ('failed', 'rejected', 'refunded') THEN 1 ELSE 0 END) AS failed_count
        FROM orders
        WHERE COALESCE(paid_at, created_at) BETWEEN ? AND ?";

    $curStmt = $pdo->prepare($kpiSql);
    $curStmt->execute([$start, $end]);
    $curFin = $curStmt->fetch() ?: [];

    $prevStmt = $pdo->prepare($kpiSql);
    $prevStmt->execute([$prevStart, $prevEnd]);
    $prevFin = $prevStmt->fetch() ?: [];

    $curRev = (float) ($curFin['revenue'] ?? 0);
    $prevRev = (float) ($prevFin['revenue'] ?? 0);
    $curOrders = (int) ($curFin['completed_orders'] ?? 0);
    $prevOrders = (int) ($prevFin['completed_orders'] ?? 0);
    $aov = $curOrders > 0 ? round($curRev / $curOrders, 2) : 0.0;
    $staffRev = (float) ($curFin['staff_revenue'] ?? 0);
    $staffSharePct = $curRev > 0 ? round(($staffRev / $curRev) * 100, 1) : 0.0;

    // 2. User & Activity Analytics
    $totalStudents = (int) $pdo->query(
        "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'student'"
    )->fetchColumn();

    $newStuStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'student' AND u.created_at BETWEEN ? AND ?"
    );
    $newStuStmt->execute([$start, $end]);
    $newStudents = (int) $newStuStmt->fetchColumn();

    $prevStuStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'student' AND u.created_at BETWEEN ? AND ?"
    );
    $prevStuStmt->execute([$prevStart, $prevEnd]);
    $prevNewStudents = (int) $prevStuStmt->fetchColumn();

    $paidConvStmt = $pdo->prepare(
        "SELECT COUNT(DISTINCT o.user_id)
         FROM orders o
         WHERE o.payment_status IN ('paid', 'success')
           AND COALESCE(o.paid_at, o.created_at) BETWEEN ? AND ?"
    );
    $paidConvStmt->execute([$start, $end]);
    $paidBuyersInPeriod = (int) $paidConvStmt->fetchColumn();

    $totalPaidEver = (int) $pdo->query(
        "SELECT COUNT(DISTINCT user_id) FROM orders WHERE payment_status IN ('paid', 'success')"
    )->fetchColumn();
    $conversionRatePct = $totalStudents > 0 ? round(($totalPaidEver / $totalStudents) * 100, 1) : 0.0;

    $actStmt = $pdo->prepare(
        "SELECT COUNT(DISTINCT user_id) AS active_students, COUNT(*) AS attempts_count
         FROM test_attempts
         WHERE started_at BETWEEN ? AND ?"
    );
    $actStmt->execute([$start, $end]);
    $actRow = $actStmt->fetch() ?: [];

    // Top Subscribed Exams
    $topSubs = $pdo->query(
        "SELECT item_name, COUNT(*) AS sub_count
         FROM user_subscriptions
         WHERE status = 'active'
         GROUP BY item_name
         ORDER BY sub_count DESC
         LIMIT 5"
    )->fetchAll();

    // 3. Revenue & Sales Trend (Daily or Monthly depending on span)
    $useMonthly = ($dr['range'] === 'year');
    $grpExpr = $useMonthly
        ? "DATE_FORMAT(COALESCE(paid_at, created_at), '%Y-%m')"
        : "DATE(COALESCE(paid_at, created_at))";

    $trendStmt = $pdo->prepare(
        "SELECT {$grpExpr} AS bucket,
                COALESCE(SUM(CASE WHEN payment_status IN ('paid', 'success') THEN COALESCE(final_amount, total_amount, 0) ELSE 0 END), 0) AS rev,
                SUM(CASE WHEN payment_status IN ('paid', 'success') THEN 1 ELSE 0 END) AS cnt
         FROM orders
         WHERE COALESCE(paid_at, created_at) BETWEEN ? AND ?
         GROUP BY bucket
         ORDER BY bucket ASC"
    );
    $trendStmt->execute([$start, $end]);
    $trendRows = $trendStmt->fetchAll();

    // 4. Revenue by Exam / Test Series (Donut Chart)
    $examRevStmt = $pdo->prepare(
        "SELECT COALESCE(NULLIF(TRIM(oi.item_title), ''), 'Other Courses') AS exam_label,
                COALESCE(SUM(oi.unit_price), 0) AS rev,
                COUNT(*) AS cnt
         FROM order_items oi
         JOIN orders o ON o.id = oi.order_id
         WHERE o.payment_status IN ('paid', 'success')
           AND COALESCE(o.paid_at, o.created_at) BETWEEN ? AND ?
         GROUP BY exam_label
         ORDER BY rev DESC
         LIMIT 7"
    );
    $examRevStmt->execute([$start, $end]);
    $examBreakdown = $examRevStmt->fetchAll();

    // 5. Staff Sales, Monthly Targets & Commission Payouts (Aggregated subqueries + deduplicated by staff name/role)
    $staffStmt = $pdo->prepare(
        "SELECT MAX(u.id) AS id,
                TRIM(u.full_name) AS full_name,
                SUBSTRING_INDEX(GROUP_CONCAT(u.email ORDER BY (u.email LIKE '%@pyqlab.in') DESC, u.id DESC), ',', 1) AS email,
                r.name AS role_name,
                r.slug AS role_slug,
                COALESCE(SUM(ord.sales_count), 0) AS sales_count,
                COALESCE(SUM(ord.revenue), 0) AS revenue,
                COALESCE(SUM(ord.pending_count), 0) AS pending_count,
                COALESCE(MAX(tgt.target_amount), 0) AS target_amount,
                COALESCE(MAX(tgt.commission_rate), 0) AS commission_rate,
                COALESCE(SUM(pay.payout_amount), 0) AS payout_amount,
                COALESCE(SUBSTRING_INDEX(GROUP_CONCAT(pay.status ORDER BY pay.id DESC), ',', 1), 'pending') AS payout_status,
                COALESCE(SUBSTRING_INDEX(GROUP_CONCAT(pay.payment_reference ORDER BY pay.id DESC), ',', 1), '') AS payment_reference,
                COALESCE(SUBSTRING_INDEX(GROUP_CONCAT(pay.notes ORDER BY pay.id DESC), ',', 1), '') AS payout_notes
         FROM users u
         JOIN roles r ON r.id = u.role_id
         LEFT JOIN (
             SELECT verified_by AS staff_id,
                    SUM(CASE WHEN payment_status IN ('paid', 'success') THEN 1 ELSE 0 END) AS sales_count,
                    COALESCE(SUM(CASE WHEN payment_status IN ('paid', 'success') THEN COALESCE(final_amount, total_amount, 0) ELSE 0 END), 0) AS revenue,
                    SUM(CASE WHEN payment_status IN ('pending', 'pending_verification') THEN 1 ELSE 0 END) AS pending_count
             FROM orders
             WHERE verified_by IS NOT NULL
               AND DATE_FORMAT(COALESCE(paid_at, created_at), '%Y-%m') = ?
             GROUP BY verified_by
         ) ord ON ord.staff_id = u.id
         LEFT JOIN staff_targets tgt ON tgt.staff_id = u.id AND tgt.month_year = ?
         LEFT JOIN staff_payouts pay ON pay.staff_id = u.id AND pay.month_year = ?
         WHERE r.slug != 'student' AND u.status = 'active'
         GROUP BY TRIM(u.full_name), r.id, r.name, r.slug
         ORDER BY revenue DESC, sales_count DESC, id ASC"
    );
    $staffStmt->execute([$staffMonth, $staffMonth, $staffMonth]);
    $staffSales = $staffStmt->fetchAll();
    $totalCommEarned = 0.0;
    $totalCommPaid = 0.0;
    $totalCommPayable = 0.0;
    $totalStaffSalesCount = 0;
    $totalStaffMonthlyRev = 0.0;
    $totalTargetAmt = 0.0;
    $topPerformer = ['name' => '—', 'revenue' => 0.0];

    foreach ($staffSales as &$stRow) {
        $stRevenue = (float) ($stRow['revenue'] ?? 0);
        $targetAmt = (float) ($stRow['target_amount'] ?? 0);
        $commRate = (float) ($stRow['commission_rate'] ?? 0);
        $commEarned = round($stRevenue * ($commRate / 100), 2);
        $payoutAmt = (float) ($stRow['payout_amount'] ?? 0);
        $pStatus = (string) ($stRow['payout_status'] ?? 'pending');

        $stRow['id'] = (int) $stRow['id'];
        $stRow['revenue'] = $stRevenue;
        $stRow['sales_count'] = (int) ($stRow['sales_count'] ?? 0);
        $stRow['pending_count'] = (int) ($stRow['pending_count'] ?? 0);
        $stRow['target_amount'] = $targetAmt;
        $stRow['commission_rate'] = $commRate;
        $stRow['target_progress_pct'] = $targetAmt > 0 ? round(($stRevenue / $targetAmt) * 100, 1) : 0.0;
        $stRow['commission_earned'] = $commEarned;
        $stRow['payout_amount'] = $payoutAmt;
        $stRow['payout_status'] = $pStatus;
        $stRow['share_pct'] = $curRev > 0 ? round(($stRevenue / $curRev) * 100, 1) : 0.0;

        $totalStaffSalesCount += $stRow['sales_count'];
        $totalStaffMonthlyRev += $stRevenue;
        $totalTargetAmt += $targetAmt;
        if ($stRevenue > $topPerformer['revenue']) {
            $topPerformer = ['name' => (string) $stRow['full_name'], 'revenue' => $stRevenue];
        }

        $totalCommEarned += $commEarned;
        if ($pStatus === 'paid') {
            $totalCommPaid += ($payoutAmt > 0 ? $payoutAmt : $commEarned);
        } elseif ($pStatus === 'partial') {
            $totalCommPaid += $payoutAmt;
            $totalCommPayable += max(0.0, $commEarned - $payoutAmt);
        } else {
            $totalCommPayable += $commEarned;
        }
    }
    unset($stRow);

    $overallTargetPct = $totalTargetAmt > 0 ? round(($totalStaffMonthlyRev / $totalTargetAmt) * 100, 1) : 0.0;

    // 6. Payment Mode Aggregated Breakdown (for Sales & Transactions Report Card)
    $pmStmt = $pdo->prepare(
        "SELECT COALESCE(NULLIF(TRIM(payment_method), ''), 'UPI / QR') AS mode,
                COUNT(*) AS cnt,
                COALESCE(SUM(COALESCE(final_amount, total_amount, 0)), 0) AS rev
         FROM orders
         WHERE payment_status IN ('paid', 'success')
           AND COALESCE(paid_at, created_at) BETWEEN ? AND ?
         GROUP BY mode
         ORDER BY rev DESC"
    );
    $pmStmt->execute([$start, $end]);
    $paymentModes = $pmStmt->fetchAll();

    echo json_encode([
        'success' => true,
        'period' => $dr,
        'staff_month' => $staffMonth,
        'kpis' => [
            'total_revenue' => $curRev,
            'revenue_growth_pct' => calcGrowthPct($curRev, $prevRev),
            'total_orders' => $curOrders,
            'orders_growth_pct' => calcGrowthPct((float) $curOrders, (float) $prevOrders),
            'aov' => $aov,
            'total_students' => $totalStudents,
            'new_students' => $newStudents,
            'students_growth_pct' => calcGrowthPct((float) $newStudents, (float) $prevNewStudents),
            'staff_revenue' => $staffRev,
            'direct_revenue' => round(max(0.0, $curRev - $staffRev), 2),
            'staff_share_pct' => $staffSharePct,
            'commissions_earned' => round($totalCommEarned, 2),
            'commissions_paid' => round($totalCommPaid, 2),
            'commissions_payable' => round($totalCommPayable, 2),
        ],
        'financial_health' => [
            'completed_amount' => $curRev,
            'completed_count' => $curOrders,
            'pending_amount' => (float) ($curFin['pending_amount'] ?? 0),
            'pending_count' => (int) ($curFin['pending_count'] ?? 0),
            'failed_amount' => (float) ($curFin['failed_amount'] ?? 0),
            'failed_count' => (int) ($curFin['failed_count'] ?? 0),
            'commissions_payable' => round($totalCommPayable, 2),
            'net_revenue' => round(max(0.0, $curRev - $totalCommEarned), 2),
        ],
        'user_analytics' => [
            'new_registrations' => $newStudents,
            'paid_conversions_period' => $paidBuyersInPeriod,
            'total_paid_users' => $totalPaidEver,
            'conversion_rate_pct' => $conversionRatePct,
            'active_students' => (int) ($actRow['active_students'] ?? 0),
            'attempts_count' => (int) ($actRow['attempts_count'] ?? 0),
            'top_exams' => $topSubs,
        ],
        'staff_summary' => [
            'total_sales_count' => $totalStaffSalesCount,
            'total_staff_revenue' => round($totalStaffMonthlyRev, 2),
            'total_comm_earned' => round($totalCommEarned, 2),
            'total_comm_pending' => round($totalCommPayable, 2),
            'total_target_amount' => round($totalTargetAmt, 2),
            'overall_target_pct' => $overallTargetPct,
            'top_performer' => $topPerformer,
        ],
        'payment_modes' => $paymentModes,
        'trend' => $trendRows,
        'exam_breakdown' => $examBreakdown,
        'staff_sales' => $staffSales,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Dashboard report error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to load dashboard reports.']);
}
