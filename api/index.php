<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
header('Content-Type: application/json; charset=utf-8');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/helpers.php';
setCorsHeaders();

$config = require __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/middleware/AuthMiddleware.php';
require_once __DIR__ . '/controllers/PublicController.php';
require_once __DIR__ . '/controllers/AdminController.php';
require_once __DIR__ . '/controllers/StudentController.php';
require_once __DIR__ . '/controllers/ShowcasePaymentController.php';

$route = trim((string) ($_GET['route'] ?? ''), '/');

try {
    $pdo = Database::getConnection();

    switch ($route) {
        // Public & Auth Routes
        case 'public/landing':
            PublicController::landing($pdo);
            break;
        case 'public/search':
            PublicController::search($pdo);
            break;
        case 'public/checkout/apply-coupon':
        case 'public/checkout/create-order':
        case 'public/checkout/verify-payment':
            errorResponse('Legacy checkout endpoint is disabled. Please use the Dynamic UPI QR checkout flow.', 410);
            break;
        case 'auth/login':
            PublicController::login($pdo, $config);
            break;
        case 'auth/register':
            PublicController::register($pdo, $config);
            break;
        case 'auth/me':
            $user = AuthMiddleware::authenticate($pdo, $config);
            jsonResponse(['success' => true, 'user' => $user]);
            break;
        case 'auth/logout':
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            jsonResponse(['success' => true]);
            break;

        // Admin & Staff RBAC Routes
        case 'admin/dashboard':
            AdminController::dashboard($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/rbac':
            AdminController::getRbac($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/rbac/role':
            AdminController::saveRole($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/rbac/permissions':
            AdminController::saveRolePermissions($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/staff':
            AdminController::createStaff($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/staff/status':
            AdminController::toggleStaffStatus($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/staff/reset-password':
            AdminController::resetStaffPassword($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/audit-logs':
            AdminController::auditLogs($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/taxonomy':
            AdminController::taxonomy($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/taxonomy/exam':
            AdminController::createExam($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/taxonomy/subject':
            AdminController::createSubject($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/taxonomy/topic':
            AdminController::createTopic($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/questions':
            AdminController::questions($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/questions/get':
            AdminController::getQuestion($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/questions/save':
            AdminController::saveQuestion($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/questions/status':
            AdminController::updateQuestionStatus($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/questions/delete':
            AdminController::deleteQuestion($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/questions/bulk-import':
            AdminController::bulkImportQuestions($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/tests':
            AdminController::tests($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/tests/save':
            AdminController::saveTest($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/tests/publish':
            AdminController::publishTest($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/reports':
            AdminController::reports($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/reports/resolve':
            AdminController::resolveReport($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/analytics':
            AdminController::analytics($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/cms':
            AdminController::getCms($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/cms/save':
            AdminController::saveCms($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/passes':
            AdminController::getPasses($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/passes/save':
            AdminController::savePassPlan($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/passes/toggle':
            AdminController::togglePassPlan($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/passes/delete':
            AdminController::deletePassPlan($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/pricing/course/update':
            AdminController::updateSingleCourse($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/pricing/course/toggle':
            AdminController::toggleCourseStatus($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/pricing/course/create':
            AdminController::createSubCourse($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/course-prices/save':
            AdminController::saveCoursePrices($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/profile/save':
            AdminController::updateProfile($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/payments':
            ShowcasePaymentController::getPayments($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/payments/gateway':
            ShowcasePaymentController::saveGateway($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/payments/order-status':
            ShowcasePaymentController::updateOrderStatus($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/payments/coupon':
            ShowcasePaymentController::saveCoupon($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/payments/coupon-delete':
            ShowcasePaymentController::deleteCoupon($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/upload':
            ShowcasePaymentController::uploadImage($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/showcase':
            ShowcasePaymentController::getShowcase($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/gallery/save':
            ShowcasePaymentController::saveGallery($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/gallery/delete':
            ShowcasePaymentController::deleteGallery($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/achievements/save':
            ShowcasePaymentController::saveAchievement($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/achievements/delete':
            ShowcasePaymentController::deleteAchievement($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/achievers/save':
            ShowcasePaymentController::saveAchiever($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/achievers/delete':
            ShowcasePaymentController::deleteAchiever($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/faqs/save':
            ShowcasePaymentController::saveFaq($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'admin/faqs/delete':
            ShowcasePaymentController::deleteFaq($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;

        // Student & CBT Exam Routes
        case 'student/dashboard':
            StudentController::dashboard($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'cbt/start':
            StudentController::startCbt($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'cbt/save-answer':
            StudentController::saveAnswer($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'cbt/submit':
            StudentController::submitCbt($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'cbt/result':
            StudentController::getResult($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'student/bookmark':
            StudentController::toggleBookmark($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'student/bookmarks':
            StudentController::getBookmarks($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;
        case 'student/report-question':
            StudentController::reportQuestion($pdo, AuthMiddleware::authenticate($pdo, $config));
            break;

        default:
            errorResponse('API route not found: ' . $route, 404);
    }
} catch (Throwable $e) {
    errorResponse('Server error: ' . $e->getMessage(), 500);
}
