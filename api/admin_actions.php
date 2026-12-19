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
require_once __DIR__ . '/controllers/PublicController.php';
require_once __DIR__ . '/controllers/AdminController.php';
require_once __DIR__ . '/controllers/ShowcasePaymentController.php';

$action = trim((string) ($_GET['action'] ?? $_GET['route'] ?? ''), '/');

// Enforce CSRF token on mutating requests when a session CSRF token is active (unless Bearer JWT is explicitly used)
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
        case 'dashboard': AdminController::dashboard($pdo, $user); break;
        case 'taxonomy': AdminController::taxonomy($pdo, $user); break;
        case 'taxonomy/exam': AdminController::createExam($pdo, $user); break;
        case 'taxonomy/exam/delete': AdminController::deleteExam($pdo, $user); break;
        case 'taxonomy/subject': AdminController::createSubject($pdo, $user); break;
        case 'taxonomy/subject/delete': AdminController::deleteSubject($pdo, $user); break;
        case 'taxonomy/topic': AdminController::createTopic($pdo, $user); break;
        case 'taxonomy/topic/delete': AdminController::deleteTopic($pdo, $user); break;

        case 'questions': AdminController::questions($pdo, $user); break;
        case 'questions/get': AdminController::getQuestion($pdo, $user); break;
        case 'questions/save': AdminController::saveQuestion($pdo, $user); break;
        case 'questions/status': AdminController::updateQuestionStatus($pdo, $user); break;
        case 'questions/delete': AdminController::deleteQuestion($pdo, $user); break;
        case 'questions/bulk-delete': AdminController::bulkDeleteQuestions($pdo, $user); break;
        case 'questions/bulk-subject': AdminController::bulkUpdateSubject($pdo, $user); break;
        case 'questions/bulk-import': AdminController::bulkImportQuestions($pdo, $user); break;
        case 'classify_subject': AdminController::classifySubject($pdo, $user); break;

        case 'tests': AdminController::tests($pdo, $user); break;
        case 'tests/get': AdminController::getTest($pdo, $user); break;
        case 'tests/save': AdminController::saveTest($pdo, $user); break;
        case 'tests/publish': AdminController::publishTest($pdo, $user); break;
        case 'tests/delete': AdminController::deleteTest($pdo, $user); break;

        case 'reports': AdminController::reports($pdo, $user); break;
        case 'reports/resolve': AdminController::resolveReport($pdo, $user); break;

        case 'analytics': AdminController::analytics($pdo, $user); break;

        case 'rbac': AdminController::getRbac($pdo, $user); break;
        case 'rbac/role': AdminController::saveRole($pdo, $user); break;
        case 'rbac/permissions': AdminController::saveRolePermissions($pdo, $user); break;
        case 'staff': AdminController::createStaff($pdo, $user); break;
        case 'staff/update': AdminController::updateStaff($pdo, $user); break;
        case 'staff/status': AdminController::toggleStaffStatus($pdo, $user); break;
        case 'staff/reset-password': AdminController::resetStaffPassword($pdo, $user); break;

        case 'passes': AdminController::getPasses($pdo, $user); break;
        case 'passes/save': AdminController::savePassPlan($pdo, $user); break;
        case 'passes/toggle': AdminController::togglePassPlan($pdo, $user); break;
        case 'passes/delete': AdminController::deletePassPlan($pdo, $user); break;
        case 'pricing/course/update': AdminController::updateSingleCourse($pdo, $user); break;
        case 'pricing/course/toggle': AdminController::toggleCourseStatus($pdo, $user); break;
        case 'pricing/course/create': AdminController::createSubCourse($pdo, $user); break;

        case 'payments': ShowcasePaymentController::getPayments($pdo, $user); break;
        case 'payments/gateway': ShowcasePaymentController::saveGateway($pdo, $user); break;
        case 'payments/order-status': ShowcasePaymentController::updateOrderStatus($pdo, $user); break;
        case 'payments/coupon': ShowcasePaymentController::saveCoupon($pdo, $user); break;
        case 'payments/coupon-delete': ShowcasePaymentController::deleteCoupon($pdo, $user); break;

        case 'upload': ShowcasePaymentController::uploadImage($pdo, $user); break;
        case 'showcase': ShowcasePaymentController::getShowcase($pdo, $user); break;
        case 'gallery/save': ShowcasePaymentController::saveGallery($pdo, $user); break;
        case 'gallery/delete': ShowcasePaymentController::deleteGallery($pdo, $user); break;
        case 'achievements/save': ShowcasePaymentController::saveAchievement($pdo, $user); break;
        case 'achievements/delete': ShowcasePaymentController::deleteAchievement($pdo, $user); break;
        case 'achievers/save': ShowcasePaymentController::saveAchiever($pdo, $user); break;
        case 'achievers/delete': ShowcasePaymentController::deleteAchiever($pdo, $user); break;
        case 'faqs/save': ShowcasePaymentController::saveFaq($pdo, $user); break;
        case 'faqs/delete': ShowcasePaymentController::deleteFaq($pdo, $user); break;

        case 'cms': AdminController::getCms($pdo, $user); break;
        case 'cms/save': AdminController::saveCms($pdo, $user); break;
        case 'landing': PublicController::landing($pdo); break;
        case 'profile/save': AdminController::updateProfile($pdo, $user); break;

        default:
            errorResponse('Unknown admin action: ' . $action, 404);
    }
} catch (Throwable $e) {
    errorResponse('Server error: ' . $e->getMessage(), 500);
}
